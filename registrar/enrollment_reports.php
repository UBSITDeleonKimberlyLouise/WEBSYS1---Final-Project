<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/school_info.php';
require_once 'includes/print_view.php';

requireRole(['School Registrar', 'School Head']);

const REPORT_GRADES = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
const REPORT_STATUSES = ['For Verification' => 'pending', 'Approved' => 'approved', 'Rejected' => 'rejected'];
const REPORT_CATEGORIES = ['Incoming', 'Returning', 'Transferee', 'Balik-Aral'];

function gradeAppliedFor(?string $enrolledGrade, ?string $lastCompleted): string
{
    if ($enrolledGrade && in_array($enrolledGrade, REPORT_GRADES, true)) {
        return $enrolledGrade;
    }
    if ($lastCompleted && preg_match('/(\d{1,2})/', $lastCompleted, $m)) {
        $next = 'Grade ' . ((int)$m[1] + 1);
        if (in_array($next, REPORT_GRADES, true)) {
            return $next;
        }
    }
    return 'Not specified';
}

function emptyTally(): array
{
    return ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
}

$school = schoolInfo();

$years = $pdo->query(
    'SELECT school_year_id, school_year_name, year_status, start_date, end_date FROM school_years ORDER BY school_year_name'
)->fetchAll(PDO::FETCH_ASSOC);

$yearParam = (string)($_GET['year_id'] ?? '');
$selectedYear = null;
$previousYear = null;
foreach ($years as $i => $y) {
    if (($yearParam === '' && $y['year_status'] === 'Current') || $yearParam === (string)$y['school_year_id']) {
        $selectedYear = $y;
        $previousYear = $years[$i - 1] ?? null;
    }
}
if ($yearParam === '' && !$selectedYear && $years) {
    $selectedYear = end($years);
    $previousYear = $years[count($years) - 2] ?? null;
}

$from = null;
$to = null;
if ($selectedYear) {
    if ($previousYear && $previousYear['end_date']) {
        $from = date('Y-m-d', strtotime($previousYear['end_date'] . ' +1 day'));
    }
    $to = $selectedYear['end_date'] ?: null;
}

$sql = "SELECT a.application_id, a.student_lrn, a.enrollment_category, a.application_status,
               JSON_UNQUOTE(JSON_EXTRACT(a.application_data, '$.last_grade_completed')) AS last_grade_completed,
               " . ($selectedYear ? '(SELECT e.grade_level FROM enrollments e WHERE e.student_lrn = a.student_lrn AND e.school_year_id = ? LIMIT 1)' : 'NULL') . " AS enrolled_grade
        FROM student_registration_applications a
        WHERE 1 = 1";
$params = $selectedYear ? [(int)$selectedYear['school_year_id']] : [];
if ($from) {
    $sql .= ' AND a.submitted_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to) {
    $sql .= ' AND a.submitted_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$q = $pdo->prepare($sql);
$q->execute($params);
$applications = $q->fetchAll(PDO::FETCH_ASSOC);

$byGrade = array_fill_keys(REPORT_GRADES, emptyTally());
$byCategory = array_fill_keys(REPORT_CATEGORIES, emptyTally());
$overall = emptyTally();

foreach ($applications as $app) {
    $grade = gradeAppliedFor($app['enrolled_grade'], $app['last_grade_completed']);
    $byGrade[$grade] = $byGrade[$grade] ?? emptyTally();
    $statusKey = REPORT_STATUSES[$app['application_status']] ?? null;

    foreach ([&$byGrade[$grade], &$byCategory[$app['enrollment_category']], &$overall] as &$tally) {
        $tally['total']++;
        if ($statusKey) {
            $tally[$statusKey]++;
        }
    }
    unset($tally);
}

if (isset($byGrade['Not specified']) && !$byGrade['Not specified']['total']) {
    unset($byGrade['Not specified']);
}

$periodLabel = $selectedYear ? 'School Year ' . $selectedYear['school_year_name'] : 'All school years';
$rangeLabel = match (true) {
    $from && $to => date('M j, Y', strtotime($from)) . ' to ' . date('M j, Y', strtotime($to)),
    (bool)$from  => 'From ' . date('M j, Y', strtotime($from)),
    (bool)$to    => 'Up to ' . date('M j, Y', strtotime($to)),
    default      => 'All submission dates',
};

$columns = ['total' => 'Total Applicants', 'pending' => 'Pending Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];

$guidanceWhere = "e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled', 'Completed') AND e.guidance_assessment_status <> 'Not Required'"
    . ($selectedYear ? ' AND e.school_year_id = ?' : '');
$guidanceParams = $selectedYear ? [(int)$selectedYear['school_year_id']] : [];

$q = $pdo->prepare(
    "SELECT e.grade_level, COUNT(*) AS total,
            SUM(e.guidance_assessment_status = 'Pending') AS pending,
            SUM(e.guidance_assessment_status = 'Passed') AS approved,
            SUM(e.guidance_assessment_status = 'Failed') AS rejected
     FROM enrollments e WHERE $guidanceWhere GROUP BY e.grade_level"
);
$q->execute($guidanceParams);
$guidanceByGrade = array_fill_keys(REPORT_GRADES, emptyTally());
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $guidanceByGrade[$row['grade_level']] = array_map('intval', array_intersect_key($row, emptyTally()));
}
$guidanceTotal = emptyTally();
foreach ($guidanceByGrade as $t) {
    foreach ($t as $key => $value) {
        $guidanceTotal[$key] += $value;
    }
}

$q = $pdo->prepare(
    "SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS learner, e.grade_level, e.enrollment_category,
            e.enrollment_status, e.guidance_assessment_remarks, e.guidance_assessment_date, cs.section_name
     FROM enrollments e
     JOIN students s ON s.student_lrn = e.student_lrn
     LEFT JOIN class_sections cs ON cs.section_id = e.section_id
     WHERE $guidanceWhere AND e.guidance_assessment_status = 'Failed'
     ORDER BY e.grade_level + 0, s.last_name, s.first_name"
);
$q->execute($guidanceParams);
$rejectedByGuidance = $q->fetchAll(PDO::FETCH_ASSOC);
$guidanceColumns = ['total' => 'To Interview', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'];

if (($_GET['download'] ?? '') === 'csv') {
    $fileName = 'enrollment-report-' . ($selectedYear ? $selectedYear['school_year_name'] : 'all-years') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$school['name']]);
    fputcsv($out, ['Enrollment Report - Applications', $periodLabel, $rangeLabel]);
    fputcsv($out, ['Generated', date('F j, Y g:i A')]);
    fputcsv($out, []);
    fputcsv($out, array_merge(['Grade Level'], array_values($columns)));
    foreach ($byGrade as $grade => $t) {
        fputcsv($out, [$grade, $t['total'], $t['pending'], $t['approved'], $t['rejected']]);
    }
    fputcsv($out, ['All Grades', $overall['total'], $overall['pending'], $overall['approved'], $overall['rejected']]);
    fputcsv($out, []);
    fputcsv($out, array_merge(['Enrollment Category'], array_values($columns)));
    foreach ($byCategory as $category => $t) {
        fputcsv($out, [$category, $t['total'], $t['pending'], $t['approved'], $t['rejected']]);
    }
    fputcsv($out, []);
    fputcsv($out, ['Guidance Interviews']);
    fputcsv($out, array_merge(['Grade Level'], array_values($guidanceColumns)));
    foreach ($guidanceByGrade as $grade => $t) {
        fputcsv($out, [$grade, $t['total'], $t['pending'], $t['approved'], $t['rejected']]);
    }
    fputcsv($out, ['All Grades', $guidanceTotal['total'], $guidanceTotal['pending'], $guidanceTotal['approved'], $guidanceTotal['rejected']]);
    fputcsv($out, []);
    fputcsv($out, ['Learners Rejected by Guidance']);
    fputcsv($out, ['LRN', 'Learner', 'Grade', 'Section', 'Category', 'Enrollment Status', 'Date', 'Reason']);
    foreach ($rejectedByGuidance as $r) {
        fputcsv($out, [$r['student_lrn'], $r['learner'], $r['grade_level'], $r['section_name'] ?? '', $r['enrollment_category'],
            $r['enrollment_status'], $r['guidance_assessment_date'] ?? '', $r['guidance_assessment_remarks'] ?? '']);
    }
    fclose($out);
    exit;
}

$downloadQuery = http_build_query(array_filter(['year_id' => $yearParam, 'download' => 'csv'], static fn($v) => $v !== ''));

require 'includes/header.php';
?>

<div class="page-heading d-flex justify-content-between align-items-start flex-wrap gap-2 no-print">
    <div>
        <h1>Enrollment Reports</h1>
        <p>Tally of online registration applications and guidance interviews, for all grades and per grade level.</p>
    </div>
    <div class="d-flex gap-2 no-print">
        <a class="btn btn-outline-secondary" href="../admin/principal_reports.php">All <?= $_SESSION['role'] === 'School Registrar' ? 'enrollment' : 'school' ?> reports</a>
        <a class="btn btn-outline-primary" href="enrollment_reports.php?<?= e($downloadQuery) ?>">Download (Excel CSV)</a>
        <?php printButton('Print', 'btn btn-primary'); ?>
    </div>
</div>

<form method="get" class="card p-3 mb-3 no-print">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label" for="year_id">School Year</label>
            <select class="form-select" id="year_id" name="year_id" onchange="this.form.submit()">
                <?php foreach (array_reverse($years) as $y): ?>
                    <option value="<?= (int)$y['school_year_id'] ?>" <?= $selectedYear && (int)$selectedYear['school_year_id'] === (int)$y['school_year_id'] ? 'selected' : '' ?>>
                        <?= e($y['school_year_name']) ?><?= $y['year_status'] === 'Current' ? ' (Current)' : '' ?>
                    </option>
                <?php endforeach; ?>
                <option value="all" <?= !$selectedYear ? 'selected' : '' ?>>All school years</option>
            </select>
        </div>
        <div class="col-md-8 small text-muted">
            Applications submitted <?= e(lcfirst($rangeLabel)) ?>. The grade is the one the learner was enrolled in, or the grade after their last completed grade if they are not enrolled yet.
        </div>
    </div>
</form>

<div class="card p-3 mb-3">
    <div class="text-center mb-3">
        <strong><?= e($school['name']) ?></strong><br>
        Enrollment Report · Registration Applications<br>
        <small><?= e($periodLabel) ?> · <?= e($rangeLabel) ?></small>
    </div>

    <div class="row g-3 mb-3">
        <?php foreach ($columns as $key => $label): ?>
            <div class="col-6 col-md-3">
                <div class="card stat-card h-100">
                    <div class="stat-label"><?= e($label) ?></div>
                    <div class="stat-value"><?= (int)$overall[$key] ?></div>
                    <div class="stat-note">All grades</div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <h5 class="mb-2">Per Grade Level</h5>
    <div class="table-responsive mb-4">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Grade Level</th>
                    <?php foreach ($columns as $label): ?><th class="text-center"><?= e($label) ?></th><?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($byGrade as $grade => $t): ?>
                    <tr>
                        <td><?= e($grade) ?></td>
                        <?php foreach (array_keys($columns) as $key): ?><td class="text-center"><?= (int)$t[$key] ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <tr class="table-light fw-bold">
                    <td>All Grades</td>
                    <?php foreach (array_keys($columns) as $key): ?><td class="text-center"><?= (int)$overall[$key] ?></td><?php endforeach; ?>
                </tr>
            </tbody>
        </table>
    </div>

    <h5 class="mb-2">Per Enrollment Category</h5>
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Category</th>
                    <?php foreach ($columns as $label): ?><th class="text-center"><?= e($label) ?></th><?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($byCategory as $category => $t): ?>
                    <tr>
                        <td><?= e($category) ?></td>
                        <?php foreach (array_keys($columns) as $key): ?><td class="text-center"><?= (int)$t[$key] ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h5 class="mb-2 mt-4">Guidance Interviews</h5>
    <p class="small text-muted">New students and transferees who are enrolled<?= $selectedYear ? ' in ' . e($selectedYear['school_year_name']) : '' ?>. Approving an incoming learner makes them officially enrolled.</p>
    <div class="table-responsive mb-3">
        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Grade Level</th>
                    <?php foreach ($guidanceColumns as $label): ?><th class="text-center"><?= e($label) ?></th><?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($guidanceByGrade as $grade => $t): ?>
                    <tr>
                        <td><?= e($grade) ?></td>
                        <?php foreach (array_keys($guidanceColumns) as $key): ?><td class="text-center"><?= (int)$t[$key] ?></td><?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                <tr class="table-light fw-bold">
                    <td>All Grades</td>
                    <?php foreach (array_keys($guidanceColumns) as $key): ?><td class="text-center"><?= (int)$guidanceTotal[$key] ?></td><?php endforeach; ?>
                </tr>
            </tbody>
        </table>
    </div>

    <h6 class="mb-2">Learners Rejected by Guidance</h6>
    <?php if (!$rejectedByGuidance): ?>
        <p class="text-muted small">No learners were rejected.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Learner</th><th>Grade &amp; Section</th><th>Category</th><th>Enrollment</th><th>Date</th><th>Reason</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rejectedByGuidance as $r): ?>
                        <tr>
                            <td><?= e($r['learner']) ?><div class="small text-muted"><?= e($r['student_lrn']) ?></div></td>
                            <td><?= e($r['grade_level'] . ' · ' . ($r['section_name'] ?? 'No section')) ?></td>
                            <td><?= e($r['enrollment_category']) ?></td>
                            <td><?= e($r['enrollment_status']) ?></td>
                            <td class="text-nowrap"><?= e($r['guidance_assessment_date'] ? date('M j, Y', strtotime($r['guidance_assessment_date'])) : '—') ?></td>
                            <td><?= e($r['guidance_assessment_remarks'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <p class="small text-muted mt-3 mb-0">Generated <?= e(date('F j, Y g:i A')) ?>.</p>
</div>

<?php require 'includes/footer.php'; ?>
