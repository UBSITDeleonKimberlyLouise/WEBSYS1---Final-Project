<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/enrollment_helpers.php';

requireRole(['System Administrator', 'School Registrar', 'School Head']);

$canEdit = $_SESSION['role'] === 'System Administrator';
$tab = ($_GET['tab'] ?? '') === 'subjects' ? 'subjects' : 'sections';
$grade = in_array($_GET['grade'] ?? '', ENROLLMENT_GRADES, true) ? $_GET['grade'] : 'Grade 7';
$addOpen = isset($_GET['add']);
$editSection = (int)($_GET['edit'] ?? 0);
$gradeLink = static fn(array $extra = []): string => 'teacher_assignments.php?' . http_build_query(['grade' => $grade] + $extra);

function rowsOf(PDO $pdo, string $sql, array $args = []): array
{
    $q = $pdo->prepare($sql);
    $q->execute($args);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function lockedCurrentYear(PDO $pdo): int
{
    $years = rowsOf($pdo, "SELECT school_year_id FROM school_years WHERE year_status = 'Current' FOR UPDATE");
    if (count($years) !== 1) {
        throw new RuntimeException('Start the current school year first in School Year Management.');
    }

    return (int)$years[0]['school_year_id'];
}

function syncTeacherRole(PDO $pdo, int $teacherId): void
{
    $pdo->prepare(
        "UPDATE users u
         JOIN teachers t ON t.user_id = u.user_id
         SET u.role = IF(EXISTS (
                 SELECT 1 FROM class_sections cs JOIN school_years sy ON sy.school_year_id = cs.school_year_id
                 WHERE cs.adviser_teacher_id = t.teacher_id AND sy.year_status = 'Current'
             ), 'Teacher Adviser', 'Subject Teacher')
         WHERE t.teacher_id = ? AND u.role IN ('Subject Teacher', 'Teacher Adviser')"
    )->execute([$teacherId]);
}

function saveSection(PDO $pdo, array $input): string
{
    $yearId = lockedCurrentYear($pdo);
    $id = (int)($input['section_id'] ?? 0);
    $name = trim((string)($input['section_name'] ?? ''));
    $capacity = filter_var($input['capacity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);

    if ($name === '' || mb_strlen($name) > 50 || $capacity === false) {
        throw new RuntimeException('Enter a section name (up to 50 characters) and a capacity from 1 to 100.');
    }

    if ($id) {
        $old = rowsOf($pdo, 'SELECT * FROM class_sections WHERE section_id = ? AND school_year_id = ? FOR UPDATE', [$id, $yearId])[0] ?? null;
        if (!$old) {
            throw new RuntimeException('Section not found in the current school year.');
        }
        $grade = $old['grade_level'];
        $track = $old['shs_track'];
    } else {
        $grade = (string)($input['grade_level'] ?? '');
        $track = (string)($input['shs_track'] ?? '') ?: null;
        if (!in_array($grade, ENROLLMENT_GRADES, true)) {
            throw new RuntimeException('Choose a grade level.');
        }
        if (in_array($grade, SHS_GRADES, true) !== in_array($track, SHS_TRACKS, true)) {
            throw new RuntimeException('Grades 11 and 12 sections need a track; Grades 7 to 10 do not.');
        }
    }

    if (rowsOf($pdo, 'SELECT 1 FROM class_sections WHERE school_year_id = ? AND grade_level = ? AND section_name = ? AND section_id <> ?', [$yearId, $grade, $name, $id])) {
        throw new RuntimeException($grade . ' already has a section named ' . $name . '.');
    }

    if (!$id) {
        $pdo->prepare('INSERT INTO class_sections (school_year_id, grade_level, shs_track, section_name, capacity) VALUES (?, ?, ?, ?, ?)')
            ->execute([$yearId, $grade, $track, $name, $capacity]);

        return $grade . ' ' . $name . ' created. Assign its adviser below.';
    }

    $seats = sectionSeatsTaken($pdo, $id);
    if ($capacity < $seats) {
        throw new RuntimeException('Capacity cannot be lower than the ' . $seats . ' learners already in the section.');
    }
    $status = ($input['section_status'] ?? '') === 'Closed' ? 'Closed' : ($seats >= $capacity ? 'Full' : 'Open');
    $pdo->prepare('UPDATE class_sections SET section_name = ?, capacity = ?, section_status = ? WHERE section_id = ?')
        ->execute([$name, $capacity, $status, $id]);

    return $grade . ' ' . $name . ' updated.';
}

function assignAdviser(PDO $pdo, int $sectionId, int $teacherId): string
{
    $yearId = lockedCurrentYear($pdo);
    $section = rowsOf($pdo, 'SELECT * FROM class_sections WHERE section_id = ? AND school_year_id = ? FOR UPDATE', [$sectionId, $yearId])[0] ?? null;
    if (!$section) {
        throw new RuntimeException('Section not found in the current school year.');
    }

    if ($teacherId) {
        $teacher = rowsOf(
            $pdo,
            "SELECT t.teacher_id FROM teachers t JOIN users u ON u.user_id = t.user_id
             WHERE t.teacher_id = ? AND t.employment_status = 'Active' AND u.account_status = 'Active'
               AND u.role IN ('Subject Teacher', 'Teacher Adviser') FOR UPDATE",
            [$teacherId]
        );
        if (!$teacher) {
            throw new RuntimeException('Choose an active teacher account.');
        }
        $other = rowsOf($pdo, 'SELECT section_name FROM class_sections WHERE school_year_id = ? AND adviser_teacher_id = ? AND section_id <> ?', [$yearId, $teacherId, $sectionId]);
        if ($other) {
            throw new RuntimeException('This teacher already advises ' . $other[0]['section_name'] . '. Each adviser handles one section.');
        }
    }

    $previous = $section['adviser_teacher_id'] ? (int)$section['adviser_teacher_id'] : 0;
    $pdo->prepare('UPDATE class_sections SET adviser_teacher_id = ? WHERE section_id = ?')->execute([$teacherId ?: null, $sectionId]);

    foreach (array_unique(array_filter([$previous, $teacherId])) as $id) {
        syncTeacherRole($pdo, $id);
    }

    return $teacherId
        ? 'Adviser assigned to ' . $section['section_name'] . '. The teacher now has the advisory menu and sets up the class in Class Setup.'
        : 'Adviser removed from ' . $section['section_name'] . '.';
}

function saveTeacherSubjects(PDO $pdo, int $teacherId, array $subjectIds, int $userId): string
{
    $teacher = rowsOf(
        $pdo,
        "SELECT t.teacher_id, t.last_name, t.first_name FROM teachers t JOIN users u ON u.user_id = t.user_id
         WHERE t.teacher_id = ? AND u.role IN ('Subject Teacher', 'Teacher Adviser') FOR UPDATE",
        [$teacherId]
    )[0] ?? null;
    if (!$teacher) {
        throw new RuntimeException('Teacher not found.');
    }

    $valid = array_map('intval', array_column(rowsOf($pdo, "SELECT subject_id FROM subjects WHERE subject_status = 'Active'"), 'subject_id'));
    $wanted = array_values(array_intersect($valid, array_map('intval', $subjectIds)));
    $current = array_map('intval', array_column(rowsOf($pdo, 'SELECT subject_id FROM teacher_subjects WHERE teacher_id = ?', [$teacherId]), 'subject_id'));
    $removed = array_values(array_diff($current, $wanted));

    if ($removed) {
        $marks = implode(',', array_fill(0, count($removed), '?'));
        $busy = rowsOf(
            $pdo,
            "SELECT s.subject_name, cs.grade_level, cs.section_name
             FROM section_subjects ss
             JOIN subjects s ON s.subject_id = ss.subject_id
             JOIN class_sections cs ON cs.section_id = ss.section_id
             JOIN school_years sy ON sy.school_year_id = cs.school_year_id
             WHERE ss.teacher_id = ? AND sy.year_status = 'Current' AND ss.subject_id IN ($marks)",
            [$teacherId, ...$removed]
        );
        if ($busy) {
            $classes = array_map(static fn($b) => $b['subject_name'] . ' (' . $b['grade_level'] . ' ' . $b['section_name'] . ')', $busy);
            throw new RuntimeException('This teacher still teaches ' . implode(', ', $classes) . '. Ask the adviser to change the teacher first.');
        }
        $pdo->prepare("DELETE FROM teacher_subjects WHERE teacher_id = ? AND subject_id IN ($marks)")->execute([$teacherId, ...$removed]);
    }

    $insert = $pdo->prepare('INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, assigned_by) VALUES (?, ?, ?)');
    foreach (array_diff($wanted, $current) as $subjectId) {
        $insert->execute([$teacherId, $subjectId, $userId]);
    }

    return $teacher['last_name'] . ', ' . $teacher['first_name'] . ' now handles ' . count($wanted) . ' subject(s).';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');
    $back = 'teacher_assignments.php?' . http_build_query($action === 'teacher_subjects'
        ? ['tab' => 'subjects']
        : ['grade' => in_array($_POST['grade'] ?? '', ENROLLMENT_GRADES, true) ? $_POST['grade'] : $grade]);

    try {
        if (!$canEdit) {
            throw new RuntimeException('Only the System Administrator can change sections and teacher assignments.');
        }

        $pdo->beginTransaction();
        $message = match ($action) {
            'save_section'     => saveSection($pdo, $_POST),
            'assign_adviser'   => assignAdviser($pdo, (int)($_POST['section_id'] ?? 0), (int)($_POST['teacher_id'] ?? 0)),
            'teacher_subjects' => saveTeacherSubjects($pdo, (int)($_POST['teacher_id'] ?? 0), (array)($_POST['subject_ids'] ?? []), (int)$_SESSION['user_id']),
            default            => throw new RuntimeException('Unknown action.'),
        };
        $pdo->commit();

        flashRedirect($back, 'success', $message);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $reopen = $action === 'save_section' ? (!empty($_POST['section_id']) ? '&edit=' . (int)$_POST['section_id'] . '#section-' . (int)$_POST['section_id'] : '&add=1') : '';
        flashRedirect($back . $reopen, 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Teacher assignments: ' . $e->getMessage());
        flashRedirect($back, 'danger', 'Unable to save. Check that the database update (alter_tables.sql) was applied.');
    }
}

$currentYear = rowsOf($pdo, "SELECT school_year_id, school_year_name FROM school_years WHERE year_status = 'Current' LIMIT 1")[0] ?? null;
$yearId = (int)($currentYear['school_year_id'] ?? 0);

$teachers = rowsOf(
    $pdo,
    "SELECT t.teacher_id, t.first_name, t.last_name, t.employee_number,
            (SELECT CONCAT(cs.grade_level, ' ', cs.section_name) FROM class_sections cs
             WHERE cs.adviser_teacher_id = t.teacher_id AND cs.school_year_id = ? LIMIT 1) AS advises,
            (SELECT COUNT(*) FROM section_subjects ss JOIN class_sections cs ON cs.section_id = ss.section_id
             WHERE ss.teacher_id = t.teacher_id AND cs.school_year_id = ?) AS classes
     FROM teachers t
     JOIN users u ON u.user_id = t.user_id
     WHERE t.employment_status = 'Active' AND u.account_status = 'Active' AND u.role IN ('Subject Teacher', 'Teacher Adviser')
     ORDER BY t.last_name, t.first_name",
    [$yearId, $yearId]
);

if ($tab === 'sections') {
    $gradeCounts = array_column(rowsOf(
        $pdo,
        'SELECT grade_level, COUNT(*) AS total, SUM(adviser_teacher_id IS NULL) AS unassigned FROM class_sections WHERE school_year_id = ? GROUP BY grade_level',
        [$yearId]
    ), null, 'grade_level');

    $sections = rowsOf(
        $pdo,
        "SELECT cs.*, CONCAT(t.last_name, ', ', t.first_name) AS adviser_name,
                (SELECT COUNT(*) FROM enrollments e WHERE e.section_id = cs.section_id
                 AND e.enrollment_status IN ('Officially Enrolled', 'Pending', 'Temporarily Enrolled')) AS seats
         FROM class_sections cs
         LEFT JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         WHERE cs.school_year_id = ? AND cs.grade_level = ?
         ORDER BY cs.shs_track, cs.section_name",
        [$yearId, $grade]
    );
} else {
    $subjectsByGrade = [];
    foreach (rowsOf($pdo, "SELECT subject_id, subject_name, grade_level FROM subjects WHERE subject_status = 'Active' ORDER BY grade_level, subject_name") as $subject) {
        $subjectsByGrade[$subject['grade_level']][] = $subject;
    }
    $assigned = [];
    foreach (rowsOf($pdo, 'SELECT ts.teacher_id, ts.subject_id, s.subject_name FROM teacher_subjects ts JOIN subjects s ON s.subject_id = ts.subject_id ORDER BY s.subject_name') as $row) {
        $assigned[(int)$row['teacher_id']][(int)$row['subject_id']] = $row['subject_name'];
    }
}

$isShs = in_array($grade, SHS_GRADES, true);

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Sections &amp; Teachers</h1>
        <p>
            <?= $currentYear ? 'School Year ' . e($currentYear['school_year_name']) . ' · ' : '' ?>
            Create sections, assign one adviser per section, and choose the subjects each teacher can handle.
            <?= $canEdit ? '' : 'View only.' ?>
        </p>
    </div>
</div>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link <?= $tab === 'sections' ? 'active' : '' ?>" href="teacher_assignments.php">Sections &amp; Advisers</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'subjects' ? 'active' : '' ?>" href="teacher_assignments.php?tab=subjects">Teacher Subjects</a></li>
</ul>

<?php if (!$currentYear): ?>
    <div class="alert alert-warning">There is no current school year. Start one in School Year Management first.</div>
<?php elseif ($tab === 'sections'): ?>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach (ENROLLMENT_GRADES as $g): ?>
            <?php $info = $gradeCounts[$g] ?? null; ?>
            <a class="btn btn-sm <?= $g === $grade ? 'btn-primary' : 'btn-outline-primary' ?>" href="?grade=<?= urlencode($g) ?>">
                <?= e($g) ?> <span class="badge text-bg-light"><?= (int)($info['total'] ?? 0) ?></span>
                <?php if ($info && (int)$info['unassigned']): ?><span class="badge text-bg-warning" title="Without adviser"><?= (int)$info['unassigned'] ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h5 class="mb-0"><?= e($grade) ?> Sections</h5>
            <?php if ($canEdit): ?>
                <?php if (!$addOpen): ?>
                    <a class="btn btn-primary btn-sm" href="<?= e($gradeLink(['add' => 1])) ?>">Add Section</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if ($canEdit && $addOpen): ?>
            <form method="post" class="border rounded p-3 mb-3" id="new-section">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="save_section">
                <input type="hidden" name="grade" value="<?= e($grade) ?>">
                <input type="hidden" name="grade_level" value="<?= e($grade) ?>">
                <div class="row g-2 align-items-end">
                    <div class="col-md-<?= $isShs ? 4 : 6 ?>">
                        <label class="form-label" for="new-section-name">Section name</label>
                        <input class="form-control" id="new-section-name" name="section_name" maxlength="50" required>
                    </div>
                    <?php if ($isShs): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="new-section-track">Track</label>
                            <select class="form-select" id="new-section-track" name="shs_track" required>
                                <?php foreach (SHS_TRACKS as $t): ?><option><?= e($t) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-3">
                        <label class="form-label" for="new-section-capacity">Capacity</label>
                        <input class="form-control" type="number" id="new-section-capacity" name="capacity" min="1" max="100" value="40" required>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button class="btn btn-primary flex-fill">Create</button>
                        <a class="btn btn-outline-secondary" href="<?= e($gradeLink()) ?>">Cancel</a>
                    </div>
                </div>
            </form>
        <?php endif; ?>

        <?php if (!$sections): ?>
            <p class="text-muted mb-0">No <?= e($grade) ?> sections yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Section</th><th class="text-center">Learners</th><th>Status</th><th>Adviser</th><?php if ($canEdit): ?><th></th><?php endif; ?></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sections as $s): ?>
                            <?php $sid = (int)$s['section_id']; ?>
                            <tr>
                                <td><strong><?= e($s['section_name']) ?></strong><?php if ($s['shs_track']): ?><div class="small text-muted"><?= e($s['shs_track']) ?></div><?php endif; ?></td>
                                <td class="text-center"><?= (int)$s['seats'] ?> / <?= (int)$s['capacity'] ?></td>
                                <td><span class="badge <?= $s['section_status'] === 'Open' ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($s['section_status']) ?></span></td>
                                <td style="min-width: 260px;">
                                    <?php if ($canEdit): ?>
                                        <form method="post" class="d-flex gap-1">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="assign_adviser">
                                            <input type="hidden" name="grade" value="<?= e($grade) ?>">
                                            <input type="hidden" name="section_id" value="<?= $sid ?>">
                                            <select class="form-select form-select-sm" name="teacher_id" aria-label="Adviser of <?= e($s['section_name']) ?>" onchange="this.form.requestSubmit()">
                                                <option value="0">No adviser</option>
                                                <?php foreach ($teachers as $t): ?>
                                                    <?php $mine = (int)$t['teacher_id'] === (int)$s['adviser_teacher_id']; ?>
                                                    <option value="<?= (int)$t['teacher_id'] ?>" <?= $mine ? 'selected' : '' ?> <?= !$mine && $t['advises'] ? 'disabled' : '' ?>>
                                                        <?= e($t['last_name'] . ', ' . $t['first_name'] . (!$mine && $t['advises'] ? ' — advises ' . $t['advises'] : '')) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                    <?php else: ?>
                                        <?= $s['adviser_name'] ? e($s['adviser_name']) : '<span class="badge text-bg-warning">No adviser</span>' ?>
                                    <?php endif; ?>
                                </td>
                                <?php if ($canEdit): ?>
                                    <td class="text-end">
                                        <?php if ($editSection !== $sid): ?>
                                            <a class="btn btn-sm btn-outline-primary" href="<?= e($gradeLink(['edit' => $sid])) ?>#section-<?= $sid ?>">Edit</a>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                            <?php if ($canEdit && $editSection === $sid): ?>
                                <tr id="section-<?= $sid ?>">
                                    <td colspan="5" class="bg-light">
                                        <form method="post" class="row g-2 align-items-end">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="save_section">
                                            <input type="hidden" name="grade" value="<?= e($grade) ?>">
                                            <input type="hidden" name="section_id" value="<?= $sid ?>">
                                            <div class="col-md-5">
                                                <label class="form-label" for="name-<?= $sid ?>">Section name</label>
                                                <input class="form-control form-control-sm" id="name-<?= $sid ?>" name="section_name" maxlength="50" value="<?= e($s['section_name']) ?>" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label" for="capacity-<?= $sid ?>">Capacity</label>
                                                <input class="form-control form-control-sm" type="number" id="capacity-<?= $sid ?>" name="capacity" min="1" max="100" value="<?= (int)$s['capacity'] ?>" required>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label" for="status-<?= $sid ?>">Accepting learners</label>
                                                <select class="form-select form-select-sm" id="status-<?= $sid ?>" name="section_status">
                                                    <option value="Open" <?= $s['section_status'] !== 'Closed' ? 'selected' : '' ?>>Yes</option>
                                                    <option value="Closed" <?= $s['section_status'] === 'Closed' ? 'selected' : '' ?>>No (closed)</option>
                                                </select>
                                            </div>
                                            <div class="col-md-2 d-flex gap-1">
                                                <button class="btn btn-primary btn-sm flex-fill">Save</button>
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e($gradeLink()) ?>">Cancel</a>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($canEdit): ?>
                <p class="small text-muted mt-2 mb-0">Choosing an adviser makes that teacher a Teacher Adviser right away; removing them returns the account to Teacher.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="card p-3">
        <p class="small text-muted">A teacher can handle several subjects. Advisers can only choose teachers assigned to a subject when they build their class schedule.</p>

        <?php if (!$teachers): ?>
            <p class="text-muted mb-0">No active teacher accounts yet. Create them in Manage Accounts.</p>
        <?php endif; ?>

        <?php foreach ($teachers as $teacher): ?>
            <?php $tid = (int)$teacher['teacher_id']; $mine = $assigned[$tid] ?? []; ?>
            <details class="border rounded p-2 mb-2">
                <summary class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <span>
                        <strong><?= e($teacher['last_name'] . ', ' . $teacher['first_name']) ?></strong>
                        <span class="small text-muted"><?= $teacher['advises'] ? 'Adviser of ' . e($teacher['advises']) . ' · ' : '' ?><?= (int)$teacher['classes'] ?> class(es) this year</span>
                    </span>
                    <span class="small">
                        <?php foreach ($mine as $name): ?><span class="badge text-bg-light border me-1"><?= e($name) ?></span><?php endforeach; ?>
                        <?php if (!$mine): ?><span class="text-muted">No subjects yet</span><?php endif; ?>
                    </span>
                </summary>

                <?php if ($canEdit): ?>
                    <form method="post" class="mt-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="teacher_subjects">
                        <input type="hidden" name="teacher_id" value="<?= $tid ?>">
                        <div class="row g-3">
                            <?php foreach ($subjectsByGrade as $subjectGrade => $gradeSubjects): ?>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="fw-semibold small mb-1"><?= e($subjectGrade) ?></div>
                                    <?php foreach ($gradeSubjects as $subject): ?>
                                        <?php $sid = (int)$subject['subject_id']; ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="subject_ids[]" value="<?= $sid ?>" id="ts-<?= $tid ?>-<?= $sid ?>" <?= isset($mine[$sid]) ? 'checked' : '' ?>>
                                            <label class="form-check-label small" for="ts-<?= $tid ?>-<?= $sid ?>"><?= e($subject['subject_name']) ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="btn btn-primary btn-sm mt-3">Save Subjects</button>
                    </form>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
