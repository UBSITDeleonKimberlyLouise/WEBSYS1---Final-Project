<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/student_context.php';

requireRole(['Student']);

$student = currentStudent($pdo);
$enrollment = currentEnrollment($pdo, $student['student_lrn']);
$subjects = isEnrolledInClass($enrollment)
    ? learnerGrades($pdo, (int)$enrollment['enrollment_id'], (int)$enrollment['section_id'])
    : [];
$average = generalAverage(array_column($subjects, 'final'));
=======

requireRole(['Student']);

$q = $pdo->prepare('SELECT student_lrn FROM students WHERE user_id = ?');
$q->execute([$_SESSION['user_id']]);
$lrn = $q->fetchColumn();

if (!$lrn) {
    http_response_code(404);
    exit('Student profile not found.');
}

$q = $pdo->prepare("
    SELECT
        sy.school_year_name,
        e.grade_level,
        cs.section_name,
        s.subject_name,
        ss.section_subject_id,
        g.grading_period,
        g.grade_value,
        g.result_status,
        g.remarks
    FROM enrollments e
    JOIN school_years sy
        ON sy.school_year_id = e.school_year_id
    JOIN class_sections cs
        ON cs.section_id = e.section_id
        AND cs.school_year_id = e.school_year_id
    JOIN section_subjects ss
        ON ss.section_id = cs.section_id
    JOIN subjects s
        ON s.subject_id = ss.subject_id
    LEFT JOIN grades g
        ON g.enrollment_id = e.enrollment_id
        AND g.section_subject_id = ss.section_subject_id
    WHERE e.student_lrn = ?
        AND sy.year_status = 'Current'
    ORDER BY s.subject_name
");

$q->execute([$lrn]);
$rows = $q->fetchAll(PDO::FETCH_ASSOC);

$terms = ['Term 1', 'Term 2', 'Term 3'];
$subjects = [];
$termTotals = array_fill_keys($terms, 0.0);
$termCounts = array_fill_keys($terms, 0);

foreach ($rows as $r) {
    $id = (int) $r['section_subject_id'];

    if (!isset($subjects[$id])) {
        $subjects[$id] = [
            'name' => $r['subject_name'],
            'grades' => []
        ];
    }

    if ($r['grading_period'] !== null) {
        $period = ['Prelim' => 'Term 1', 'Midterm' => 'Term 2', 'Finals' => 'Term 3'][$r['grading_period']] ?? $r['grading_period'];
        $val = $r['grade_value'] ?? $r['result_status'];
        $subjects[$id]['grades'][$period] = $val;

        if (in_array($period, $terms, true) && is_numeric($val)) {
            $termTotals[$period] += (float) $val;
            $termCounts[$period]++;
        }
    }
}

$gwaPerTerm = [];
foreach ($terms as $p) {
    $gwaPerTerm[$p] = $termCounts[$p] > 0
        ? number_format($termTotals[$p] / $termCounts[$p], 2)
        : null;
}
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Grades</h1>
<<<<<<< HEAD
        <p>Grades for the current school year. A dash means no grade has been encoded yet.</p>
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    </div>
</div>

<div class="card p-3">
<<<<<<< HEAD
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
=======
    <?php if (!$rows): ?>
        <p class="text-muted mb-0">No current subjects or grades available.</p>
    <?php else: ?>
        <h5>
            <?= e(
                $rows[0]['school_year_name'] . ' · ' .
                $rows[0]['grade_level'] . ' · ' .
                $rows[0]['section_name']
            ) ?>
        </h5>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Subject</th>
                        <?php foreach ($terms as $p): ?>
                            <th><?= e($p) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $s): ?>
                        <tr>
                            <td><?= e($s['name']) ?></td>

                            <?php foreach ($terms as $p): ?>
                                <td>
                                    <?= isset($s['grades'][$p]) && $s['grades'][$p] !== null
                                        ? e((string) $s['grades'][$p])
                                        : '—' ?>
                                </td>
                            <?php endforeach; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
<<<<<<< HEAD
                    <tr>
                        <th colspan="4" class="text-end">General Average</th>
                        <th class="text-center"><?= $average !== null ? e(number_format($average, 2)) : '—' ?></th>
                        <th></th>
=======
                    <tr class="table-light fw-bold">
                        <td>GWA</td>
                        <?php foreach ($terms as $p): ?>
                            <td><?= $gwaPerTerm[$p] !== null ? e($gwaPerTerm[$p]) : '—' ?></td>
                        <?php endforeach; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    </tr>
                </tfoot>
            </table>
        </div>
<<<<<<< HEAD
        <p class="small text-muted mb-0">The final grade and general average appear once all three terms are encoded.</p>
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
