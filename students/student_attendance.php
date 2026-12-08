<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/student_context.php';

requireRole(['Student']);

const ATTENDANCE_BADGES = [
    'Present' => 'text-bg-success',
    'Absent'  => 'text-bg-danger',
    'Tardy'   => 'text-bg-warning',
    'Excused' => 'text-bg-secondary',
];

$student = currentStudent($pdo);
$enrollment = currentEnrollment($pdo, $student['student_lrn']);
$records = [];

if ($enrollment) {
    $q = $pdo->prepare(
        'SELECT attendance_date, attendance_status, remarks
         FROM official_daily_attendance
         WHERE enrollment_id = ?
         ORDER BY attendance_date DESC'
    );
    $q->execute([$enrollment['enrollment_id']]);
    $records = $q->fetchAll(PDO::FETCH_ASSOC);
}

$months = [];
foreach ($records as $record) {
    $key = substr($record['attendance_date'], 0, 7);
    $months[$key] ??= date('F Y', strtotime($key . '-01'));
}

$selectedMonth = (string)($_GET['month'] ?? '');
if (!isset($months[$selectedMonth])) {
    $selectedMonth = '';
}

$shown = $selectedMonth === ''
    ? $records
    : array_values(array_filter($records, static fn($r) => str_starts_with($r['attendance_date'], $selectedMonth)));

$summary = array_fill_keys(array_keys(ATTENDANCE_BADGES), 0);
foreach ($shown as $record) {
    if (isset($summary[$record['attendance_status']])) {
        $summary[$record['attendance_status']]++;
=======

requireRole(['Student']);

$sql = "
    SELECT
        sy.school_year_name,
        sy.school_year_id,
        sy.year_status,
        e.enrollment_id,
        e.grade_level,
        cs.section_name,
        s.subject_name,
        ss.section_subject_id,
        a.attendance_date,
        a.attendance_status,
        a.remarks
    FROM attendance a
    JOIN enrollments e ON e.enrollment_id=a.enrollment_id
    JOIN school_years sy ON sy.school_year_id=e.school_year_id
    LEFT JOIN class_sections cs ON cs.section_id=e.section_id
    JOIN section_subjects ss ON ss.section_subject_id=a.section_subject_id
    JOIN subjects s ON s.subject_id=ss.subject_id
    JOIN students st ON st.student_lrn=e.student_lrn
    WHERE st.user_id=?
    ORDER BY
        sy.school_year_name DESC,
        e.enrollment_id DESC,
        s.subject_name,
        a.attendance_date DESC
";

$q = $pdo->prepare($sql);
$q->execute([$_SESSION['user_id']]);
$rows = $q->fetchAll(PDO::FETCH_ASSOC);

$data = [];

foreach ($rows as $r) {
    $year = $r['school_year_name'];
    $groupKey = $r['enrollment_id'];

    if (!isset($data[$year][$groupKey])) {
        $data[$year][$groupKey] = [
            'grade' => $r['grade_level'],
            'section' => $r['section_name'] ?? 'Unassigned',
            'subjects' => []
        ];
    }

    $subjectKey = $r['section_subject_id'];

    if (!isset($data[$year][$groupKey]['subjects'][$subjectKey])) {
        $data[$year][$groupKey]['subjects'][$subjectKey] = [
            'name' => $r['subject_name'],
            'days' => []
        ];
    }

    $data[$year][$groupKey]['subjects'][$subjectKey]['days'][] = $r;
}

$selectedYear = (string)($_GET['school_year'] ?? '');

if ($selectedYear === '' || !array_key_exists($selectedYear, $data)) {
    $selectedYear = '';

    foreach ($rows as $row) {
        if (($row['year_status'] ?? '') === 'Current') {
            $selectedYear = (string)$row['school_year_name'];
            break;
        }
    }

    if ($selectedYear === '' && $data) {
        $selectedYear = (string)array_key_first($data);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    }
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Attendance</h1>
<<<<<<< HEAD
        <p>Daily attendance recorded by your adviser for the current school year · Read-only</p>
    </div>
</div>

<?php if (!$enrollment): ?>
    <div class="card p-4">
        <p class="text-muted mb-0">You have no enrollment record for the current school year.</p>
    </div>
<?php else: ?>
    <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0"><?= e(enrollmentLabel($enrollment)) ?></h5>

            <?php if ($months): ?>
                <form method="get" class="d-flex align-items-center gap-2">
                    <label class="small text-muted" for="month">Show</label>
                    <select class="form-select form-select-sm" id="month" name="month" onchange="this.form.submit()">
                        <option value="">Whole school year</option>
                        <?php foreach ($months as $value => $label): ?>
                            <option value="<?= e($value) ?>" <?= $selectedMonth === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <noscript><button class="btn btn-sm btn-outline-primary">Go</button></noscript>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <?php foreach ($summary as $status => $count): ?>
            <div class="col-6 col-md-3">
                <div class="card stat-card">
                    <div class="stat-label"><?= e($status) ?></div>
                    <div class="stat-value"><?= $count ?></div>
                    <div class="stat-note"><?= e($selectedMonth === '' ? 'This school year' : $months[$selectedMonth]) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card p-3">
        <h5 class="mb-3">Daily Records</h5>

        <?php if (!$shown): ?>
            <p class="text-muted mb-0">No attendance has been recorded yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($shown as $record): ?>
                            <tr>
                                <td><?= e(date('M d, Y (D)', strtotime($record['attendance_date']))) ?></td>
                                <td>
                                    <span class="badge <?= ATTENDANCE_BADGES[$record['attendance_status']] ?? 'text-bg-light' ?>">
                                        <?= e($record['attendance_status']) ?>
                                    </span>
                                </td>
                                <td><?= e($record['remarks'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
=======
        <p>Attendance records organized by school year and subject.</p>
    </div>

    <button
        type="button"
        class="btn btn-outline-primary print-action"
        onclick="window.print()"
    >
        🖨️ Print
    </button>
</div>

<?php if (!$data): ?>
    <div class="card p-4">No attendance records have been posted yet.</div>
<?php else: ?>
    <div class="card p-3 mb-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="school_year" class="form-label fw-semibold">School Year</label>

                <select
                    name="school_year"
                    id="school_year"
                    class="form-select"
                    onchange="this.form.submit()"
                >
                    <?php foreach ($data as $year => $groups): ?>
                        <option
                            value="<?= e($year) ?>"
                            <?= ((string)$year === $selectedYear) ? 'selected' : '' ?>
                        >
                            <?= e($year) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-6">
                <p class="text-muted small mb-1">
                    Select a school year to view current or past attendance records.
                </p>
            </div>
        </form>
    </div>

    <div class="card p-3 mb-3">
        <h5 class="mb-3">School Year <?= e($selectedYear) ?></h5>

        <?php foreach ($data[$selectedYear] as $group): ?>
            <div class="border rounded p-3 mb-3">
                <h6 class="mb-3">
                    <?= e($group['grade']) ?>
                    · Section <?= e($group['section']) ?>
                </h6>

                <?php foreach ($group['subjects'] as $subject): ?>
                    <details class="border rounded p-3 mb-2">
                        <summary class="fw-semibold">
                            <?= e($subject['name']) ?>
                            <span class="text-muted small">
                                (<?= count($subject['days']) ?> records)
                            </span>
                        </summary>

                        <div class="table-responsive mt-3">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($subject['days'] as $i => $day): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e($day['attendance_date']) ?></td>
                                            <td><?= e($day['attendance_status']) ?></td>
                                            <td><?= e($day['remarks'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
