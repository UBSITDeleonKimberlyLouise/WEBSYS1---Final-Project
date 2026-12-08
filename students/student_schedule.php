<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/student_context.php';

requireRole(['Student']);

$student = currentStudent($pdo);
$enrollment = currentEnrollment($pdo, $student['student_lrn']);
$rows = [];

if (isEnrolledInClass($enrollment)) {
    $q = $pdo->prepare(
        "SELECT s.subject_code, s.subject_name, ss.schedule_days, ss.start_time, ss.end_time, ss.room,
                CONCAT_WS(' ', t.first_name, t.last_name) AS teacher_name
         FROM section_subjects ss
         JOIN subjects s ON s.subject_id = ss.subject_id
         LEFT JOIN teachers t ON t.teacher_id = ss.teacher_id
         WHERE ss.section_id = ? AND " . learnerSubjectsSql() . '
         ORDER BY ss.start_time IS NULL, ss.start_time, s.subject_name'
    );
    $q->execute([$enrollment['section_id'], $enrollment['enrollment_id']]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
}

function classTime(?string $start, ?string $end): string
{
    if (!$start || !$end) {
        return 'TBA';
    }

    return date('g:i A', strtotime($start)) . ' – ' . date('g:i A', strtotime($end));
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Schedule</h1>
        <p>Your subjects and class schedule for the current school year.</p>
    </div>
    <?php if ($rows): ?>
        <button type="button" class="btn btn-outline-primary print-action" onclick="window.print()">Print</button>
    <?php endif; ?>
</div>

<div class="card p-3">
    <?php if (!$rows): ?>
        <p class="text-muted mb-0">Your class schedule will appear here once you are placed in a section.</p>
    <?php else: ?>
        <h5><?= e(enrollmentLabel($enrollment)) ?></h5>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <th>Teacher</th>
                        <th>Days</th>
                        <th>Time</th>
                        <th>Room</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td>
                                <strong><?= e($row['subject_name']) ?></strong>
                                <div class="small text-muted"><?= e($row['subject_code']) ?></div>
                            </td>
                            <td><?= e($row['teacher_name'] ?: 'Not assigned') ?></td>
                            <td><?= e($row['schedule_days'] ?: 'TBA') ?></td>
                            <td><?= e(classTime($row['start_time'], $row['end_time'])) ?></td>
                            <td><?= e($row['room'] ?: 'TBA') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
