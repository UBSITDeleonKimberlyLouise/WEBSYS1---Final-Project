<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['System Administrator', 'School Registrar', 'School Head']);

$canEdit = in_array($_SESSION['role'] ?? '', ['System Administrator', 'School Registrar'], true);

function assignmentRows(PDO $pdo, string $sql, array $args = []): array
{
    $q = $pdo->prepare($sql);
    $q->execute($args);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

$grades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];

$grade = in_array($_GET['grade'] ?? '', $grades, true) ? $_GET['grade'] : 'Grade 7';
$sectionId = (int)($_GET['section_id'] ?? 0);
$search = trim((string)($_GET['q'] ?? ''));

$selfUrl = static function (array $params): string {
    return 'teacher_assignments.php?' . http_build_query(array_filter($params, static function ($v) {
        return $v !== null && $v !== '' && $v !== 0;
    }));
};

$currentYears = assignmentRows($pdo, "SELECT school_year_id, school_year_name FROM school_years WHERE year_status = 'Current'");
$currentYear = count($currentYears) === 1 ? $currentYears[0] : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $grade = in_array($_POST['grade'] ?? '', $grades, true) ? $_POST['grade'] : $grade;
    $sectionId = (int)($_POST['section_id'] ?? 0);

    try {
        if (!$canEdit) {
            throw new RuntimeException('Your account can view assignments but cannot change them.');
        }

        $pdo->beginTransaction();

        $years = assignmentRows($pdo, "SELECT school_year_id FROM school_years WHERE year_status = 'Current' FOR UPDATE");
        if (count($years) !== 1) {
            throw new RuntimeException('Exactly one current school year is required.');
        }
        $yearId = (int)$years[0]['school_year_id'];

        $rows = assignmentRows(
            $pdo,
            'SELECT section_id FROM class_sections WHERE section_id = ? AND school_year_id = ? AND grade_level = ? FOR UPDATE',
            [$sectionId, $yearId, $grade]
        );
        if (!$rows) {
            throw new RuntimeException('Select a section in the current school year.');
        }

        $teacherId = (int)($_POST['teacher_id'] ?? 0);

        if ($teacherId) {
            $valid = assignmentRows(
                $pdo,
                "SELECT t.teacher_id FROM teachers t JOIN users u ON u.user_id = t.user_id
                 WHERE t.teacher_id = ? AND t.employment_status = 'Active' AND u.account_status = 'Active'
                   AND u.role = 'Teacher Adviser' FOR UPDATE",
                [$teacherId]
            );
            if (!$valid) {
                throw new RuntimeException('Only accounts with the Teacher Adviser role can advise a section. Change the role in Manage Accounts first.');
            }

            $other = assignmentRows(
                $pdo,
                'SELECT section_name FROM class_sections WHERE school_year_id = ? AND adviser_teacher_id = ? AND section_id <> ? FOR UPDATE',
                [$yearId, $teacherId, $sectionId]
            );
            if ($other) {
                throw new RuntimeException('This teacher already advises ' . $other[0]['section_name'] . '. Each adviser handles only one advisory section.');
            }
        }

        $pdo->prepare('UPDATE class_sections SET adviser_teacher_id = ? WHERE section_id = ? AND school_year_id = ?')
            ->execute([$teacherId ?: null, $sectionId, $yearId]);

        $pdo->commit();

        $_SESSION['assignments_flash'] = ['success', $teacherId
            ? 'Adviser assigned. The adviser adds the class subjects and schedule in Class Setup.'
            : 'Adviser removed from the section. Enrollment and grades were not changed.'];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($ex->getMessage());
        $_SESSION['assignments_flash'] = ['danger', $ex instanceof RuntimeException ? $ex->getMessage() : 'Unable to save the assignment.'];
    }

    header('Location: ' . $selfUrl(['grade' => $grade, 'section_id' => $sectionId]), true, 303);
    exit;
}

$flash = $_SESSION['assignments_flash'] ?? null;
unset($_SESSION['assignments_flash']);

$sections = $currentYear ? assignmentRows(
    $pdo,
    "SELECT cs.section_id, cs.section_name, cs.capacity, cs.section_status, cs.shs_track,
            t.teacher_id, t.first_name, t.last_name, t.employee_number, au.role AS adviser_role,
            (SELECT COUNT(*) FROM enrollments e
             WHERE e.section_id = cs.section_id
               AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')) AS enrolled
     FROM class_sections cs
     LEFT JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
     LEFT JOIN users au ON au.user_id = t.user_id
     WHERE cs.school_year_id = ? AND cs.grade_level = ?
     ORDER BY cs.section_name",
    [$currentYear['school_year_id'], $grade]
) : [];

$gradeSummary = $currentYear ? assignmentRows(
    $pdo,
    'SELECT grade_level, COUNT(*) total, SUM(adviser_teacher_id IS NULL) unassigned
     FROM class_sections WHERE school_year_id = ? GROUP BY grade_level',
    [$currentYear['school_year_id']]
) : [];
$gradeSummary = array_column($gradeSummary, null, 'grade_level');

$selected = null;
foreach ($sections as $s) {
    if ((int)$s['section_id'] === $sectionId) {
        $selected = $s;
    }
}

$teachers = [];
if ($canEdit && $selected && mb_strlen($search) >= 2) {
    $teachers = assignmentRows(
        $pdo,
        "SELECT t.teacher_id, t.employee_number, t.first_name, t.last_name, u.role,
                (SELECT cs2.section_name FROM class_sections cs2
                 WHERE cs2.adviser_teacher_id = t.teacher_id AND cs2.school_year_id = ? LIMIT 1) AS advisory_section
         FROM teachers t
         JOIN users u ON u.user_id = t.user_id
         WHERE t.employment_status = 'Active' AND u.account_status = 'Active'
           AND u.role = 'Teacher Adviser'
           AND (CONCAT_WS(' ', t.first_name, t.last_name) LIKE ?
                OR CONCAT_WS(' ', t.last_name, t.first_name) LIKE ?
                OR t.employee_number LIKE ?)
         ORDER BY t.last_name, t.first_name
         LIMIT 25",
        array_merge([$currentYear['school_year_id']], array_fill(0, 3, '%' . $search . '%'))
    );
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Teacher Assignments</h1>
        <p>
            <?= $currentYear ? 'School Year ' . e($currentYear['school_year_name']) . ' · ' : '' ?>
            Each adviser handles one advisory section.
            <?= $canEdit ? '' : 'View only.' ?>
        </p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash[0]) ?>"><?= e($flash[1]) ?></div>
<?php endif; ?>

<?php if (!$currentYear): ?>
    <div class="alert alert-warning">
        There is no current school year, so sections cannot be assigned yet.
        <?php if (($_SESSION['role'] ?? '') === 'System Administrator'): ?>
            <a href="school_years.php">Set the current school year</a>.
        <?php endif; ?>
    </div>
<?php else: ?>

    <ul class="nav nav-pills mb-3 gap-2">
        <?php foreach ($grades as $g): ?>
            <?php $info = $gradeSummary[$g] ?? null; ?>
            <li class="nav-item">
                <a class="nav-link border <?= $grade === $g ? 'active' : '' ?>" href="<?= e($selfUrl(['grade' => $g])) ?>">
                    <?= e($g) ?>
                    <?php if ($info && (int)$info['unassigned'] > 0): ?>
                        <span class="badge text-bg-warning ms-1" title="Sections without an adviser"><?= (int)$info['unassigned'] ?></span>
                    <?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <div class="row g-3">
        <div class="<?= $selected && $canEdit ? 'col-lg-7' : 'col-12' ?>">
            <div class="card p-3 h-100">
                <h5 class="mb-3"><?= e($grade) ?> Sections</h5>

                <?php if (!$sections): ?>
                    <p class="text-muted mb-0">
                        No <?= e($grade) ?> sections yet. Create them in
                        <a href="../shared/modules.php?module=enrollments">Enrollment &amp; Sections</a>.
                    </p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Section</th>
                                    <th>Adviser</th>
                                    <th class="text-center">Enrolled</th>
                                    <?php if ($canEdit): ?><th></th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sections as $s): ?>
                                    <?php
                                    $isSelected = $selected && (int)$s['section_id'] === (int)$selected['section_id'];
                                    $capacity = (int)$s['capacity'];
                                    $enrolled = (int)$s['enrolled'];
                                    ?>
                                    <tr class="<?= $isSelected ? 'table-primary' : '' ?>">
                                        <td>
                                            <strong><?= e($s['section_name']) ?></strong>
                                            <?php if ($s['shs_track']): ?>
                                                <div class="small text-muted"><?= e($s['shs_track']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($s['teacher_id']): ?>
                                                <?= e($s['first_name'] . ' ' . $s['last_name']) ?>
                                                <div class="small text-muted"><?= e($s['employee_number']) ?></div>
                                                <?php if ($s['adviser_role'] !== 'Teacher Adviser'): ?>
                                                    <span class="badge text-bg-danger">Not a Teacher Adviser account</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="badge text-bg-warning">No adviser</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <?= $enrolled ?><?= $capacity ? ' / ' . $capacity : '' ?>
                                            <?php if ($capacity && $enrolled >= $capacity): ?>
                                                <div><span class="badge text-bg-danger">Full</span></div>
                                            <?php endif; ?>
                                        </td>
                                        <?php if ($canEdit): ?>
                                            <td class="text-end">
                                                <a class="btn btn-sm <?= $isSelected ? 'btn-primary' : 'btn-outline-primary' ?>"
                                                   href="<?= e($selfUrl(['grade' => $grade, 'section_id' => (int)$s['section_id']])) ?>">
                                                    <?= $s['teacher_id'] ? 'Change' : 'Assign' ?>
                                                </a>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mt-2 mb-0">Enrolled counts officially and temporarily enrolled learners.</p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($selected && $canEdit): ?>
            <div class="col-lg-5">
                <div class="card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <h5 class="mb-0">Adviser for <?= e($selected['section_name']) ?></h5>
                        <a class="btn-close" href="<?= e($selfUrl(['grade' => $grade])) ?>" aria-label="Close"></a>
                    </div>

                    <p class="small text-muted">
                        Current adviser:
                        <strong><?= $selected['teacher_id'] ? e($selected['first_name'] . ' ' . $selected['last_name']) : 'none' ?></strong>
                    </p>

                    <form method="get" class="d-flex gap-2 mb-3">
                        <input type="hidden" name="grade" value="<?= e($grade) ?>">
                        <input type="hidden" name="section_id" value="<?= (int)$selected['section_id'] ?>">
                        <input class="form-control" name="q" minlength="2" required value="<?= e($search) ?>"
                               placeholder="Search teacher name or employee number" aria-label="Search teacher">
                        <button class="btn btn-primary" type="submit">Search</button>
                    </form>

                    <p class="small text-muted">Only accounts with the Teacher Adviser role are listed.</p>

                    <?php if (mb_strlen($search) >= 2 && !$teachers): ?>
                        <p class="text-muted">No matching active Teacher Advisers.</p>
                    <?php endif; ?>

                    <?php foreach ($teachers as $t): ?>
                        <?php
                        $advisesOther = $t['advisory_section'] && (int)$t['teacher_id'] !== (int)$selected['teacher_id'];
                        $isCurrent = (int)$t['teacher_id'] === (int)$selected['teacher_id'];
                        ?>
                        <form method="post" class="d-flex justify-content-between align-items-center border-bottom py-2 gap-2">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="grade" value="<?= e($grade) ?>">
                            <input type="hidden" name="section_id" value="<?= (int)$selected['section_id'] ?>">
                            <input type="hidden" name="teacher_id" value="<?= (int)$t['teacher_id'] ?>">
                            <span>
                                <?= e($t['first_name'] . ' ' . $t['last_name']) ?>
                                <span class="small text-muted">· <?= e($t['employee_number']) ?></span>
                                <?php if ($advisesOther): ?>
                                    <div class="small text-warning-emphasis">Already advises <?= e($t['advisory_section']) ?></div>
                                <?php endif; ?>
                            </span>
                            <?php if ($isCurrent): ?>
                                <span class="badge text-bg-success">Current</span>
                            <?php else: ?>
                                <button class="btn btn-sm btn-primary" type="submit" <?= $advisesOther ? 'disabled' : '' ?>
                                        onclick="return confirm('Assign this teacher as adviser of <?= e($selected['section_name']) ?>?');">
                                    Assign
                                </button>
                            <?php endif; ?>
                        </form>
                    <?php endforeach; ?>

                    <?php if ($selected['teacher_id']): ?>
                        <form method="post" class="mt-3">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="grade" value="<?= e($grade) ?>">
                            <input type="hidden" name="section_id" value="<?= (int)$selected['section_id'] ?>">
                            <input type="hidden" name="teacher_id" value="0">
                            <button class="btn btn-sm btn-outline-danger" type="submit"
                                    onclick="return confirm('Remove the current adviser from this section?');">
                                Remove adviser
                            </button>
                        </form>
                    <?php endif; ?>

                    <p class="small text-muted mt-3 mb-0">
                        Assigning an adviser to a Grade 7–10 section adds any missing standard JHS subjects.
                        SHS subjects are configured separately.
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
