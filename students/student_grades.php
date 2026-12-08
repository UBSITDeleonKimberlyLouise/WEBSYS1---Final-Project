<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/student_context.php';

requireRole(['Student']);

$student = currentStudent($pdo);
$enrollment = currentEnrollment($pdo, $student['student_lrn']);
$subjects = isEnrolledInClass($enrollment)
    ? learnerGrades($pdo, (int)$enrollment['enrollment_id'], (int)$enrollment['section_id'])
    : [];
$average = generalAverage(array_column($subjects, 'final'));

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Grades</h1>
        <p>Grades for the current school year. A dash means no grade has been encoded yet.</p>
    </div>
</div>

<div class="card p-3">
    <?php if (!$subjects): ?>
        <p class="text-muted mb-0">No subjects or grades are available for the current school year yet.</p>
    <?php else: ?>
        <h5><?= e(enrollmentLabel($enrollment)) ?></h5>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <?php foreach (GRADE_TERMS as $term): ?>
                            <th class="text-center"><?= e($term) ?></th>
                        <?php endforeach; ?>
                        <th class="text-center">Final Grade</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $subject): ?>
                        <tr>
                            <td><?= e($subject['name']) ?></td>
                            <?php foreach (GRADE_TERMS as $term): ?>
                                <td class="text-center"><?= e(termCell($subject, $term)) ?></td>
                            <?php endforeach; ?>
                            <td class="text-center fw-semibold"><?= $subject['final'] ?? '—' ?></td>
                            <td>
                                <?php if ($subject['final'] !== null): ?>
                                    <?= $subject['final'] >= 75 ? 'Passed' : 'Failed' ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4" class="text-end">General Average</th>
                        <th class="text-center"><?= $average !== null ? e(number_format($average, 2)) : '—' ?></th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="small text-muted mb-0">The final grade and general average appear once all three terms are encoded.</p>
    <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
