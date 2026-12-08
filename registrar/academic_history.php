<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/grade_helpers.php';

requireRole(['System Administrator', 'School Registrar', 'School Head']);

$id = filter_var($_GET['enrollment_id'] ?? $_POST['enrollment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    header('Location: academic_history.php' . ($id ? '?enrollment_id=' . $id : ''), true, 303);
    exit;
}

if (!$id) {
    header('Location: student_masterlist.php');
    exit;
}

$q = $pdo->prepare(
    'SELECT e.*, s.first_name, s.last_name, s.middle_name, sy.school_year_name, cs.section_name,
            CONCAT_WS(" ", t.first_name, t.last_name) AS adviser_name
     FROM enrollments e
     JOIN students s ON s.student_lrn = e.student_lrn
     JOIN school_years sy ON sy.school_year_id = e.school_year_id
     LEFT JOIN class_sections cs ON cs.section_id = e.section_id
     LEFT JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
     WHERE e.enrollment_id = ?'
);
$q->execute([$id]);
$record = $q->fetch(PDO::FETCH_ASSOC);

if (!$record) {
    http_response_code(404);
    exit('Enrollment not found.');
}

$q = $pdo->prepare(
    'SELECT s.subject_name, g.grading_period, g.grade_value, g.result_status
     FROM grades g
     JOIN section_subjects ss ON ss.section_subject_id = g.section_subject_id
     JOIN subjects s ON s.subject_id = ss.subject_id
     WHERE g.enrollment_id = ?
     ORDER BY s.subject_name'
);
$q->execute([$id]);

$subjects = [];
foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $g) {
    $term = normalizePeriod($g['grading_period']);
    $subjects[$g['subject_name']][$term] = $g['grade_value'] ?? $g['result_status'];
}

$finals = [];
foreach ($subjects as $name => $terms) {
    $numeric = array_map(static fn($v) => is_numeric($v) ? $v : null, $terms);
    $finals[$name] = finalGrade($numeric);
}
$average = generalAverage(array_values($finals));

$q = $pdo->prepare('SELECT attendance_status, COUNT(*) AS total FROM official_daily_attendance WHERE enrollment_id = ? GROUP BY attendance_status');
$q->execute([$id]);
$attendance = array_column($q->fetchAll(PDO::FETCH_ASSOC), 'total', 'attendance_status');

$transfers = [];
$historyAvailable = true;
try {
    $q = $pdo->prepare(
        'SELECT h.transferred_at, h.reason, a.section_name AS old_section, b.section_name AS new_section
         FROM section_transfer_history h
         LEFT JOIN class_sections a ON a.section_id = h.from_section_id
         LEFT JOIN class_sections b ON b.section_id = h.to_section_id
         WHERE h.enrollment_id = ?
         ORDER BY h.transferred_at DESC, h.transfer_id DESC'
    );
    $q->execute([$id]);
    $transfers = $q->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    if ($ex->getCode() !== '42S02') {
        throw $ex;
    }
    $historyAvailable = false;
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Academic History</h1>
        <p>Read-only record for one school year.</p>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
        <a class="btn btn-outline-secondary" href="student_masterlist.php?lrn=<?= urlencode($record['student_lrn']) ?>">Back to Student Record</a>
    </div>
</div>

<div class="card p-3 mb-3">
    <h4 class="mb-1"><?= e($record['last_name'] . ', ' . $record['first_name'] . ' ' . ($record['middle_name'] ?? '')) ?></h4>
    <div class="text-muted">
        LRN <?= e($record['student_lrn']) ?> · <?= e($record['school_year_name']) ?> · <?= e($record['grade_level']) ?>
        · <?= e($record['section_name'] ?? 'Unassigned') ?>
        <?= $record['adviser_name'] ? ' · Adviser: ' . e($record['adviser_name']) : '' ?>
    </div>
    <div class="mt-2">
        <span class="badge text-bg-secondary"><?= e($record['enrollment_status']) ?></span>
        <?php if (!empty($record['final_result'])): ?>
            <span class="badge text-bg-info"><?= e($record['final_result']) ?></span>
        <?php endif; ?>
    </div>
</div>

<div class="card p-3 mb-3">
    <h5>Grades</h5>
    <?php if (!$subjects): ?>
        <p class="text-muted mb-0">No grades recorded.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th>Learning Area</th>
                        <?php foreach (GRADE_TERMS as $term): ?><th class="text-center"><?= e($term) ?></th><?php endforeach; ?>
                        <th class="text-center">Final</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $name => $terms): $final = $finals[$name]; ?>
                        <tr>
                            <td><?= e($name) ?></td>
                            <?php foreach (GRADE_TERMS as $term): ?>
                                <td class="text-center"><?= e((string)($terms[$term] ?? '—')) ?></td>
                            <?php endforeach; ?>
                            <td class="text-center fw-semibold"><?= $final === null ? '—' : $final ?></td>
                            <td><?= $final === null ? '' : ($final >= 75 ? 'Passed' : 'Failed') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4" class="text-end">General Average</th>
                        <th class="text-center"><?= $average === null ? '—' : number_format($average, 2) ?></th>
                        <th><?= e(promotionGuide(array_values($finals))) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="small text-muted mb-0">Final grade is the average of Terms 1–3. Remarks follow the JHS promotion guide and are for reference only.</p>
    <?php endif; ?>
</div>

<div class="card p-3 mb-3">
    <h5>Daily Attendance Summary</h5>
    <?php if (!$attendance): ?>
        <p class="text-muted mb-0">No attendance recorded.</p>
    <?php else: ?>
        <div class="row g-2">
            <?php foreach ($attendance as $status => $total): ?>
                <div class="col-6 col-md-3">
                    <div class="border rounded p-2 text-center">
                        <div class="small text-muted"><?= e($status) ?></div>
                        <div class="fs-5 fw-semibold"><?= (int)$total ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<div class="card p-3 mb-3">
    <h5>Section Transfer History</h5>
    <?php if (!$historyAvailable): ?>
        <p class="text-muted mb-0">The transfer history table is missing. Run alter_tables.sql to add it.</p>
    <?php elseif (!$transfers): ?>
        <p class="text-muted mb-0">No section transfers recorded.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>Date</th><th>From</th><th>To</th><th>Reason</th></tr></thead>
                <tbody>
                    <?php foreach ($transfers as $t): ?>
                        <tr>
                            <td><?= e($t['transferred_at']) ?></td>
                            <td><?= e($t['old_section'] ?? 'Unavailable') ?></td>
                            <td><?= e($t['new_section'] ?? 'Unavailable') ?></td>
                            <td><?= e($t['reason']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
