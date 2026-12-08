<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['School Registrar', 'System Administrator', 'School Head']);

const PER_PAGE = 25;

$years = $pdo->query('SELECT school_year_id, school_year_name, year_status FROM school_years ORDER BY school_year_id DESC')
    ->fetchAll(PDO::FETCH_ASSOC);

$currentYearId = 0;
foreach ($years as $y) {
    if ($y['year_status'] === 'Current') {
        $currentYearId = (int)$y['school_year_id'];
        break;
    }
}

$year = (int)($_GET['year'] ?? $currentYearId);
$grade = (string)($_GET['grade'] ?? '');
$section = isset($_GET['section']) ? (int)$_GET['section'] : -1;
$page = max(1, (int)($_GET['page'] ?? 1));

$grades = [];
$sections = [];
$rows = [];
$total = 0;
$pages = 1;

if ($year) {
    $q = $pdo->prepare(
        "SELECT grade_level, COUNT(*) AS total,
                SUM(enrollment_status = 'Officially Enrolled') AS official,
                SUM(enrollment_status = 'Temporarily Enrolled') AS temporary
         FROM enrollments WHERE school_year_id = ?
         GROUP BY grade_level
         ORDER BY CAST(SUBSTRING(grade_level, 7) AS UNSIGNED)"
    );
    $q->execute([$year]);
    $grades = $q->fetchAll(PDO::FETCH_ASSOC);
}

if (in_array($grade, array_column($grades, 'grade_level'), true)) {
    $q = $pdo->prepare(
        "SELECT COALESCE(e.section_id, 0) AS sid, COALESCE(cs.section_name, 'Unassigned') AS section_name,
                COALESCE(CONCAT(t.first_name, ' ', t.last_name), '') AS adviser, COUNT(*) AS total
         FROM enrollments e
         LEFT JOIN class_sections cs ON cs.section_id = e.section_id
         LEFT JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         WHERE e.school_year_id = ? AND e.grade_level = ?
         GROUP BY e.section_id, cs.section_name, t.first_name, t.last_name
         ORDER BY section_name"
    );
    $q->execute([$year, $grade]);
    $sections = $q->fetchAll(PDO::FETCH_ASSOC);
}

if (in_array($section, array_map('intval', array_column($sections, 'sid')), true)) {
    $where = ' WHERE e.school_year_id = ? AND e.grade_level = ? AND COALESCE(e.section_id, 0) = ?';
    $args = [$year, $grade, $section];

    $q = $pdo->prepare('SELECT COUNT(*) FROM enrollments e' . $where);
    $q->execute($args);
    $total = (int)$q->fetchColumn();
    $pages = max(1, (int)ceil($total / PER_PAGE));
    $page = min($page, $pages);

    $q = $pdo->prepare(
        'SELECT e.enrollment_id, e.student_lrn, e.enrollment_status, s.first_name, s.last_name, s.sex, s.is_4ps_beneficiary
         FROM enrollments e JOIN students s ON s.student_lrn = e.student_lrn'
        . $where .
        " ORDER BY CASE WHEN s.sex = 'Male' THEN 0 ELSE 1 END, s.last_name, s.first_name
          LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE)
    );
    $q->execute($args);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
} else {
    $section = -1;
}

function recordsLink(array $args): string
{
    return '?' . http_build_query($args);
}

$statusBadge = [
    'Officially Enrolled'  => 'text-bg-success',
    'Temporarily Enrolled' => 'text-bg-warning',
    'Withdrawn'            => 'text-bg-secondary',
    'Rejected'             => 'text-bg-danger',
    'Completed'            => 'text-bg-info',
];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Student Records</h1>
        <p>Browse learners by school year, grade level and section.</p>
    </div>
    <a class="btn btn-outline-primary" href="student_masterlist.php">Search by Name or LRN</a>
</div>

<div class="card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-6">
            <label class="form-label" for="year">School year</label>
            <select id="year" name="year" class="form-select">
                <?php foreach ($years as $y): ?>
                    <option value="<?= (int)$y['school_year_id'] ?>" <?= $year === (int)$y['school_year_id'] ? 'selected' : '' ?>>
                        <?= e($y['school_year_name'] . ($y['year_status'] === 'Current' ? ' (Current)' : '')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <button class="btn btn-primary w-100">Open</button>
        </div>
    </form>
</div>

<div class="card p-3 mb-3">
    <h5>Grade Levels</h5>
    <?php if (!$grades): ?>
        <p class="text-muted mb-0">No enrollment records for this school year.</p>
    <?php else: ?>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($grades as $g): ?>
                <a class="btn <?= $grade === $g['grade_level'] ? 'btn-primary' : 'btn-outline-primary' ?>"
                   href="<?= e(recordsLink(['year' => $year, 'grade' => $g['grade_level']])) ?>">
                    <?= e($g['grade_level']) ?>
                    <span class="badge text-bg-light ms-1"><?= (int)$g['total'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($sections): ?>
    <div class="card p-3 mb-3">
        <h5><?= e($grade) ?> Sections</h5>
        <div class="row g-2">
            <?php foreach ($sections as $s): ?>
                <div class="col-md-4">
                    <a class="d-block border rounded p-3 text-decoration-none <?= $section === (int)$s['sid'] ? 'border-primary bg-light' : '' ?>"
                       href="<?= e(recordsLink(['year' => $year, 'grade' => $grade, 'section' => $s['sid']])) ?>">
                        <strong><?= e($s['section_name']) ?></strong>
                        <span class="badge text-bg-secondary float-end"><?= (int)$s['total'] ?></span>
                        <div class="small text-muted"><?= e($s['adviser'] !== '' ? 'Adviser: ' . $s['adviser'] : 'No adviser') ?></div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($section >= 0): ?>
    <div class="card p-3 mb-3">
        <h5><?= e($total . ' learner' . ($total === 1 ? '' : 's')) ?></h5>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr><th>LRN</th><th>Learner</th><th>Sex</th><th>4Ps</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= e($r['student_lrn']) ?></td>
                            <td><?= e($r['last_name'] . ', ' . $r['first_name']) ?></td>
                            <td><?= e($r['sex']) ?></td>
                            <td><?= (int)$r['is_4ps_beneficiary'] ? 'Yes' : 'No' ?></td>
                            <td><span class="badge <?= $statusBadge[$r['enrollment_status']] ?? 'text-bg-light' ?>"><?= e($r['enrollment_status']) ?></span></td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-primary" href="student_masterlist.php?lrn=<?= urlencode($r['student_lrn']) ?>">Open Record</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="d-flex gap-2 align-items-center">
                <?php if ($page > 1): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(recordsLink(['year' => $year, 'grade' => $grade, 'section' => $section, 'page' => $page - 1])) ?>">Previous</a>
                <?php endif; ?>
                <span class="small">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(recordsLink(['year' => $year, 'grade' => $grade, 'section' => $section, 'page' => $page + 1])) ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
