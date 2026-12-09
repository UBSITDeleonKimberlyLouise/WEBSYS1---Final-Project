<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/enrollment_helpers.php';

requireRole(['System Administrator', 'School Registrar']);

const SUBJECT_TYPES = [
    'core'     => 'Core subject',
    'Academic' => 'Elective — Academic track',
    'TechPro'  => 'Elective — TechPro track',
    'both'     => 'Elective — both tracks',
];

function electiveTracksFor(string $type): array
{
    return match ($type) {
        'Academic' => ['Academic'],
        'TechPro'  => ['TechPro'],
        'both'     => SHS_TRACKS,
        default    => [],
    };
}

function trackCluster(PDO $pdo, string $track): int
{
    $pdo->prepare('INSERT IGNORE INTO elective_clusters (cluster_name, track) VALUES (?, ?)')->execute([$track . ' Electives', $track]);
    $q = $pdo->prepare('SELECT cluster_id FROM elective_clusters WHERE cluster_name = ? AND track = ?');
    $q->execute([$track . ' Electives', $track]);

    return (int)$q->fetchColumn();
}

function addSubject(PDO $pdo, array $input): string
{
    $grade = (string)($input['grade_level'] ?? '');
    $code = strtoupper(trim((string)($input['subject_code'] ?? '')));
    $name = trim((string)($input['subject_name'] ?? ''));
    $type = (string)($input['subject_type'] ?? 'core');

    if (!in_array($grade, ENROLLMENT_GRADES, true)) {
        throw new RuntimeException('Choose a grade level.');
    }
    if (!preg_match('/^[A-Z0-9-]{2,20}$/', $code)) {
        throw new RuntimeException('The subject code must be 2–20 letters, numbers or dashes.');
    }
    if ($name === '' || mb_strlen($name) > 120) {
        throw new RuntimeException('Enter a subject name of up to 120 characters.');
    }
    if (!isset(SUBJECT_TYPES[$type]) || ($type !== 'core' && !in_array($grade, SHS_GRADES, true))) {
        throw new RuntimeException('Electives are for Grades 11 and 12 only.');
    }

    $q = $pdo->prepare('SELECT subject_code FROM subjects WHERE subject_code = ? OR (grade_level = ? AND subject_name = ?)');
    $q->execute([$code, $grade, $name]);
    if ($q->fetchColumn()) {
        throw new RuntimeException('A subject with that code or name already exists for this grade level.');
    }

    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO subjects (subject_code, subject_name, grade_level) VALUES (?, ?, ?)')->execute([$code, $name, $grade]);
    $subjectId = (int)$pdo->lastInsertId();

    $link = $pdo->prepare('INSERT IGNORE INTO subject_elective_clusters (subject_id, cluster_id) VALUES (?, ?)');
    foreach (electiveTracksFor($type) as $track) {
        $link->execute([$subjectId, trackCluster($pdo, $track)]);
    }
    $pdo->commit();

    return $name . ' added to ' . $grade . '.';
}

function removeSubject(PDO $pdo, int $subjectId): string
{
    $pdo->beginTransaction();

    $q = $pdo->prepare('SELECT subject_name, grade_level FROM subjects WHERE subject_id = ? FOR UPDATE');
    $q->execute([$subjectId]);
    $subject = $q->fetch(PDO::FETCH_ASSOC);
    if (!$subject) {
        throw new RuntimeException('Subject not found.');
    }

    $q = $pdo->prepare(
        "SELECT
            SUM(sy.year_status = 'Current') AS current_classes,
            COUNT(*) AS all_classes
         FROM section_subjects ss
         JOIN class_sections cs ON cs.section_id = ss.section_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE ss.subject_id = ?"
    );
    $q->execute([$subjectId]);
    $use = $q->fetch(PDO::FETCH_ASSOC);

    if ((int)$use['current_classes'] > 0) {
        throw new RuntimeException($subject['subject_name'] . ' is in ' . (int)$use['current_classes'] . ' class(es) this school year. Ask the advisers to remove it in Class Setup first.');
    }

    if ((int)$use['all_classes'] > 0) {
        $pdo->prepare("UPDATE subjects SET subject_status = 'Inactive' WHERE subject_id = ?")->execute([$subjectId]);
        $pdo->commit();

        return $subject['subject_name'] . ' was removed from ' . $subject['grade_level'] . '. It stays in past school-year records.';
    }

    $pdo->prepare('DELETE FROM subject_elective_clusters WHERE subject_id = ?')->execute([$subjectId]);
    $pdo->prepare('DELETE FROM teacher_subjects WHERE subject_id = ?')->execute([$subjectId]);
    $pdo->prepare('DELETE FROM subjects WHERE subject_id = ?')->execute([$subjectId]);
    $pdo->commit();

    return $subject['subject_name'] . ' was deleted.';
}

$grade = in_array($_GET['grade'] ?? '', ENROLLMENT_GRADES, true) ? $_GET['grade'] : 'Grade 7';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $postedGrade = in_array($_POST['grade_level'] ?? '', ENROLLMENT_GRADES, true) ? $_POST['grade_level'] : $grade;
    $back = 'subjects.php?grade=' . urlencode($postedGrade);

    try {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'add') {
            $message = addSubject($pdo, $_POST);
        } elseif ($action === 'remove') {
            $message = removeSubject($pdo, (int)($_POST['subject_id'] ?? 0));
        } elseif ($action === 'add_component') {
            $name = trim((string)($_POST['component_name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) {
                throw new RuntimeException('Enter a TLE component name of up to 120 characters.');
            }
            $exists = $pdo->prepare('SELECT 1 FROM tle_components WHERE component_name = ?');
            $exists->execute([$name]);
            if ($exists->fetchColumn()) {
                throw new RuntimeException($name . ' is already a TLE component.');
            }
            $pdo->prepare('INSERT INTO tle_components (component_name) VALUES (?)')->execute([$name]);
            $message = 'TLE component added. Grade 7–8 advisers can now use it in their group rotations.';
        } elseif ($action === 'delete_component') {
            $id = (int)($_POST['component_id'] ?? 0);
            $used = $pdo->prepare('SELECT 1 FROM tle_group_rotations WHERE component_id = ? LIMIT 1');
            $used->execute([$id]);
            if ($used->fetchColumn()) {
                throw new RuntimeException('That component is already used in group rotations, so it is kept.');
            }
            $pdo->prepare('DELETE FROM tle_components WHERE component_id = ?')->execute([$id]);
            $message = 'TLE component removed.';
        } elseif ($action === 'restore') {
            $pdo->prepare("UPDATE subjects SET subject_status = 'Active' WHERE subject_id = ?")->execute([(int)($_POST['subject_id'] ?? 0)]);
            $message = 'Subject restored.';
        } else {
            throw new RuntimeException('Unknown action.');
        }

        flashRedirect($back, 'success', $message);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flashRedirect($back, 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Subjects: ' . $e->getMessage());
        flashRedirect($back, 'danger', 'Unable to save the subject.');
    }
}

$counts = array_column(
    $pdo->query("SELECT grade_level, COUNT(*) AS total FROM subjects WHERE subject_status = 'Active' GROUP BY grade_level")->fetchAll(PDO::FETCH_ASSOC),
    'total',
    'grade_level'
);

$q = $pdo->prepare(
    "SELECT s.subject_id, s.subject_code, s.subject_name, s.subject_status,
            (SELECT GROUP_CONCAT(DISTINCT ec.track ORDER BY ec.track SEPARATOR ',')
             FROM subject_elective_clusters sec JOIN elective_clusters ec ON ec.cluster_id = sec.cluster_id
             WHERE sec.subject_id = s.subject_id AND ec.is_active = 1) AS elective_tracks,
            (SELECT COUNT(*) FROM section_subjects ss JOIN class_sections cs ON cs.section_id = ss.section_id
             JOIN school_years sy ON sy.school_year_id = cs.school_year_id
             WHERE ss.subject_id = s.subject_id AND sy.year_status = 'Current') AS current_classes,
            (SELECT COUNT(*) FROM teacher_subjects ts WHERE ts.subject_id = s.subject_id) AS teachers
     FROM subjects s
     WHERE s.grade_level = ?
     ORDER BY s.subject_status = 'Active' DESC, s.subject_name"
);
$q->execute([$grade]);
$subjects = $q->fetchAll(PDO::FETCH_ASSOC);
$isShs = in_array($grade, SHS_GRADES, true);
$isTleGrade = in_array($grade, ['Grade 7', 'Grade 8'], true);
$components = $isTleGrade ? $pdo->query(
    'SELECT c.component_id, c.component_name, (SELECT COUNT(*) FROM tle_group_rotations r WHERE r.component_id = c.component_id) AS used
     FROM tle_components c ORDER BY c.component_name'
)->fetchAll(PDO::FETCH_ASSOC) : [];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Subjects per Grade Level</h1>
        <p>Add or remove the subjects offered in each grade level. Advisers choose from these in Class Setup.</p>
    </div>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach (ENROLLMENT_GRADES as $g): ?>
        <a class="btn btn-sm <?= $g === $grade ? 'btn-primary' : 'btn-outline-primary' ?>" href="?grade=<?= urlencode($g) ?>">
            <?= e($g) ?> <span class="badge text-bg-light"><?= (int)($counts[$g] ?? 0) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<div class="card p-3 mb-3">
    <h5 class="mb-3">Add a <?= e($grade) ?> Subject</h5>
    <form method="post" class="row g-2 align-items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="grade_level" value="<?= e($grade) ?>">
        <div class="col-md-2">
            <label class="form-label" for="subject_code">Code</label>
            <input class="form-control" id="subject_code" name="subject_code" maxlength="20" pattern="[A-Za-z0-9-]{2,20}" placeholder="e.g. MATH7" required>
        </div>
        <div class="col-md-<?= $isShs ? 5 : 8 ?>">
            <label class="form-label" for="subject_name">Subject Name</label>
            <input class="form-control" id="subject_name" name="subject_name" maxlength="120" required>
        </div>
        <?php if ($isShs): ?>
            <div class="col-md-3">
                <label class="form-label" for="subject_type">Type</label>
                <select class="form-select" id="subject_type" name="subject_type">
                    <?php foreach (SUBJECT_TYPES as $value => $label): ?>
                        <option value="<?= e($value) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-2">
            <button class="btn btn-primary w-100">Add Subject</button>
        </div>
    </form>
</div>

<div class="card p-3">
    <h5 class="mb-3"><?= e($grade) ?> Subjects</h5>
    <?php if (!$subjects): ?>
        <p class="text-muted mb-0">No subjects for <?= e($grade) ?> yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Code</th>
                        <th>Subject</th>
                        <?php if ($isShs): ?><th>Type</th><?php endif; ?>
                        <th class="text-center">Classes this year</th>
                        <th class="text-center">Teachers</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $subject): ?>
                        <?php $active = $subject['subject_status'] === 'Active'; ?>
                        <tr class="<?= $active ? '' : 'text-muted' ?>">
                            <td><?= e($subject['subject_code']) ?></td>
                            <td><?= e($subject['subject_name']) ?><?= $active ? '' : ' <span class="badge text-bg-secondary">Removed</span>' ?></td>
                            <?php if ($isShs): ?>
                                <td>
                                    <?php if ($subject['elective_tracks']): ?>
                                        Elective · <?= e(str_replace(',', ' & ', $subject['elective_tracks'])) ?>
                                    <?php else: ?>
                                        Core
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td class="text-center"><?= (int)$subject['current_classes'] ?></td>
                            <td class="text-center"><?= (int)$subject['teachers'] ?></td>
                            <td class="text-end">
                                <form method="post" class="d-inline"
                                      <?= $active ? "onsubmit=\"return confirm('Remove " . e(addslashes($subject['subject_name'])) . " from " . e($grade) . "?');\"" : '' ?>>
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="<?= $active ? 'remove' : 'restore' ?>">
                                    <input type="hidden" name="grade_level" value="<?= e($grade) ?>">
                                    <input type="hidden" name="subject_id" value="<?= (int)$subject['subject_id'] ?>">
                                    <?php if ($active): ?>
                                        <button class="btn btn-sm btn-outline-danger" <?= (int)$subject['current_classes'] ? 'disabled title="Used in classes this school year"' : '' ?>>Remove</button>
                                    <?php else: ?>
                                        <button class="btn btn-sm btn-outline-success">Restore</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="small text-muted mt-2 mb-0">
            A subject used in this school year's classes must first be removed from those classes. Subjects used in past years are hidden instead of deleted so old records stay complete.
        </p>
    <?php endif; ?>
</div>

<?php if ($isTleGrade): ?>
    <div class="card p-3 mt-3" style="max-width: 640px;">
        <h5 class="mb-1">TLE Components (Grades 7–8)</h5>
        <p class="small text-muted">The TLE areas groups rotate through each term. Advisers assign them to their groups in TLE Groups.</p>
        <table class="table table-sm align-middle">
            <tbody>
                <?php foreach ($components as $c): ?>
                    <tr>
                        <td><?= e($c['component_name']) ?></td>
                        <td class="text-end">
                            <?php if ((int)$c['used']): ?>
                                <span class="small text-muted">Used in <?= (int)$c['used'] ?> rotation(s)</span>
                            <?php else: ?>
                                <form method="post" onsubmit="return confirm('Remove this TLE component?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete_component">
                                    <input type="hidden" name="grade_level" value="<?= e($grade) ?>">
                                    <input type="hidden" name="component_id" value="<?= (int)$c['component_id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$components): ?><tr><td class="text-muted">No TLE components yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <form method="post" class="d-flex gap-2">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="add_component">
            <input type="hidden" name="grade_level" value="<?= e($grade) ?>">
            <input class="form-control" name="component_name" maxlength="120" required placeholder="e.g. Cookery" aria-label="New TLE component">
            <button class="btn btn-primary">Add Component</button>
        </form>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
