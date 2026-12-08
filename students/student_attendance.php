<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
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
    }
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Attendance</h1>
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
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
