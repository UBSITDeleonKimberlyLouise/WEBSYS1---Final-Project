<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/grade_helpers.php';

requireRole(['Teacher Adviser', 'Subject Teacher']);

$q = $pdo->prepare('SELECT teacher_id FROM teachers WHERE user_id = ?');
$q->execute([(int)$_SESSION['user_id']]);
$teacherId = (int)$q->fetchColumn();

$classes = [];
if ($teacherId) {
    $q = $pdo->prepare(
        "SELECT ss.section_subject_id, sy.school_year_name, sy.school_year_id, cs.section_id, cs.grade_level, cs.section_name, s.subject_name
         FROM section_subjects ss
         JOIN class_sections cs ON cs.section_id = ss.section_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         JOIN subjects s ON s.subject_id = ss.subject_id
         WHERE ss.teacher_id = ? AND sy.year_status = 'Completed'
         ORDER BY sy.school_year_name DESC, cs.grade_level, cs.section_name, s.subject_name"
    );
    $q->execute([$teacherId]);
    $classes = array_column($q->fetchAll(PDO::FETCH_ASSOC), null, 'section_subject_id');
}

$chosen = (int)($_GET['class_id'] ?? $_POST['class_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    header('Location: teacher_past_records.php' . ($chosen ? '?class_id=' . $chosen : ''), true, 303);
    exit;
}

$selected = $classes[$chosen] ?? null;
$learners = [];

if ($selected) {
    $q = $pdo->prepare(
        "SELECT e.enrollment_id, st.student_lrn, CONCAT_WS(' ', st.last_name, ',', st.first_name) AS student_name,
                MAX(CASE WHEN g.grading_period IN ('Term 1', 'Prelim')  THEN COALESCE(g.grade_value, g.result_status) END) AS t1,
                MAX(CASE WHEN g.grading_period IN ('Term 2', 'Midterm') THEN COALESCE(g.grade_value, g.result_status) END) AS t2,
                MAX(CASE WHEN g.grading_period IN ('Term 3', 'Finals')  THEN COALESCE(g.grade_value, g.result_status) END) AS t3
         FROM enrollments e
         JOIN students st ON st.student_lrn = e.student_lrn
         LEFT JOIN grades g ON g.enrollment_id = e.enrollment_id AND g.section_subject_id = ?
         WHERE e.section_id = ? AND e.school_year_id = ?
         GROUP BY e.enrollment_id, st.student_lrn, st.last_name, st.first_name, st.sex
         ORDER BY CASE WHEN st.sex = 'Male' THEN 0 ELSE 1 END, st.last_name, st.first_name"
    );
    $q->execute([$chosen, $selected['section_id'], $selected['school_year_id']]);
    $learners = $q->fetchAll(PDO::FETCH_ASSOC);
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Past Class Records</h1>
        <p>Read-only grades from subjects you taught in completed school years.</p>
    </div>
    <?php if ($selected): ?>
        <button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
    <?php endif; ?>
</div>

<div class="card p-3 mb-3">
    <h5 class="mb-3">Previous Classes</h5>
    <?php if (!$classes): ?>
        <p class="text-muted mb-0">No teaching assignments from completed school years.</p>
    <?php else: ?>
        <div class="row g-2">
            <?php foreach ($classes as $c): ?>
                <div class="col-md-6">
                    <a class="d-block border rounded p-3 text-decoration-none <?= $chosen === (int)$c['section_subject_id'] ? 'border-primary bg-light' : '' ?>"
                       href="?class_id=<?= (int)$c['section_subject_id'] ?>">
                        <strong><?= e($c['subject_name']) ?></strong>
                        <div class="small text-muted"><?= e($c['grade_level'] . ' · ' . $c['section_name'] . ' · ' . $c['school_year_name']) ?></div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($selected): ?>
    <div class="card p-3 mb-3">
        <h5><?= e($selected['subject_name'] . ' — ' . $selected['grade_level'] . ' ' . $selected['section_name'] . ' (' . $selected['school_year_name'] . ')') ?></h5>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead>
                    <tr><th>LRN</th><th>Learner</th><th>Term 1</th><th>Term 2</th><th>Term 3</th><th>Final</th><th>Remarks</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($learners as $l):
                        $terms = ['Term 1' => $l['t1'], 'Term 2' => $l['t2'], 'Term 3' => $l['t3']];
                        $final = finalGrade(array_map(static fn($v) => is_numeric($v) ? $v : null, $terms));
                    ?>
                        <tr>
                            <td><?= e($l['student_lrn']) ?></td>
                            <td><?= e(str_replace(' ,', ',', $l['student_name'])) ?></td>
                            <?php foreach ($terms as $value): ?>
                                <td><?= $value === null ? '—' : e((string)$value) ?></td>
                            <?php endforeach; ?>
                            <td class="fw-semibold"><?= $final === null ? '—' : $final ?></td>
                            <td><?= $final === null ? '' : ($final >= 75 ? 'Passed' : 'Failed') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$learners): ?>
                        <tr><td colspan="7" class="text-muted">No learners found for this class.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
