<?php
chdir(dirname(__DIR__));

<<<<<<< HEAD
session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole([
    'Student',
    'Subject Teacher',
    'Teacher Adviser',
    'System Administrator',
    'School Registrar',
    'School Head',
    'Guidance Counselor',
]);

$role   = $_SESSION['role'];
$params = [];
$where  = "sy.year_status = 'Completed'";

if ($role === 'Student') {
    $q = $pdo->prepare('SELECT student_lrn FROM students WHERE user_id = ?');
    $q->execute([$_SESSION['user_id']]);
    $where .= ' AND e.student_lrn = ?';
    $params[] = (string)$q->fetchColumn();
} elseif (in_array($role, ['Subject Teacher', 'Teacher Adviser'], true)) {
    $q = $pdo->prepare('SELECT teacher_id FROM teachers WHERE user_id = ?');
    $q->execute([$_SESSION['user_id']]);
    $teacherId = (int)$q->fetchColumn();

    $where .= ' AND (cs.adviser_teacher_id = ?
                     OR EXISTS (SELECT 1 FROM section_subjects ss2 WHERE ss2.section_id = cs.section_id AND ss2.teacher_id = ?))';
    $params[] = $teacherId;
    $params[] = $teacherId;
}

$q = $pdo->prepare(
    "SELECT sy.school_year_name, e.grade_level, cs.section_name, e.student_lrn,
            CONCAT_WS(' ', st.first_name, st.middle_name, st.last_name) AS student_name,
            e.enrollment_status, e.final_result
     FROM enrollments e
     JOIN school_years sy ON sy.school_year_id = e.school_year_id
     LEFT JOIN class_sections cs ON cs.section_id = e.section_id
     JOIN students st ON st.student_lrn = e.student_lrn
     WHERE $where
     ORDER BY sy.school_year_name DESC, e.grade_level, cs.section_name, st.last_name, st.first_name"
);
$q->execute($params);

$groups = [];
foreach ($q->fetchAll() as $row) {
    $groups[$row['school_year_name']][$row['grade_level']][$row['section_name'] ?? 'Unassigned'][] = $row;
}

$scopeNote = [
    'Student'         => 'Your own records from completed school years.',
    'Subject Teacher' => 'Learners from sections you taught in completed school years.',
    'Teacher Adviser' => 'Learners from sections you advised or taught in completed school years.',
][$role] ?? 'All archived school-year records, grouped by school year, grade level and section.';

require 'includes/header.php';
?>

<div class="page-heading d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1>Past Records</h1>
        <p><?= e($scopeNote) ?></p>
    </div>
    <button type="button" class="btn btn-outline-primary print-action" onclick="window.print()" aria-label="Print this page">
        Print
    </button>
</div>

<?php if (!$groups): ?>
    <div class="card p-3 text-muted">No completed school-year records yet.</div>
<?php else: ?>
    <?php foreach ($groups as $year => $grades): ?>
        <details class="card p-3 mb-3" <?= $year === array_key_first($groups) ? 'open' : '' ?>>
            <summary class="h5 mb-0">
                <?= e($year) ?>
                <span class="badge text-bg-light">
                    <?= array_sum(array_map(static function ($sections) {
                        return array_sum(array_map('count', $sections));
                    }, $grades)) ?> learner(s)
                </span>
            </summary>

            <div class="mt-3">
                <?php foreach ($grades as $grade => $sections): ?>
                    <h5 class="mt-3"><?= e($grade) ?></h5>

                    <?php foreach ($sections as $section => $students): ?>
                        <h6 class="text-muted"><?= e($section) ?> · <?= count($students) ?> learner(s)</h6>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>LRN</th>
                                        <th>Student</th>
                                        <th>Enrollment</th>
                                        <th>Result</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($students as $i => $st): ?>
                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e($st['student_lrn']) ?></td>
                                            <td><?= e($st['student_name']) ?></td>
                                            <td><?= e($st['enrollment_status']) ?></td>
                                            <td><?= e($st['final_result'] ?? '—') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endforeach; ?>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
=======
session_start();require_once 'dbconn.php';require_once 'includes/functions.php';requireLogin();$role=$_SESSION['role'];$params=[];$where="sy.year_status='Completed'";
if($role==='Student'){$q=$pdo->prepare("SELECT s.student_lrn FROM students s WHERE s.user_id=?");$q->execute([$_SESSION['user_id']]);$lrn=$q->fetchColumn();$where.=' AND e.student_lrn=?';$params[]=$lrn;}
elseif(in_array($role,['Subject Teacher','Teacher Adviser'],true)){$q=$pdo->prepare('SELECT teacher_id FROM teachers WHERE user_id=?');$q->execute([$_SESSION['user_id']]);$tid=(int)$q->fetchColumn();$where.=' AND (EXISTS (SELECT 1 FROM section_subjects ss2 WHERE ss2.section_id=cs.section_id AND ss2.teacher_id=?) OR cs.adviser_teacher_id=?)';$params[]=$tid;$params[]=$tid;}
$sql="SELECT sy.school_year_name,e.grade_level,cs.section_name,e.student_lrn,CONCAT_WS(' ',st.first_name,st.middle_name,st.last_name) student_name,e.enrollment_status,e.final_result FROM enrollments e JOIN school_years sy ON sy.school_year_id=e.school_year_id LEFT JOIN class_sections cs ON cs.section_id=e.section_id JOIN students st ON st.student_lrn=e.student_lrn WHERE $where ORDER BY sy.school_year_name DESC,e.grade_level,cs.section_name,st.last_name,st.first_name";$q=$pdo->prepare($sql);$q->execute($params);$rows=$q->fetchAll();$groups=[];foreach($rows as $r)$groups[$r['school_year_name']][$r['grade_level']][$r['section_name']??'Unassigned'][]=$r;require 'includes/header.php';?><div class="page-heading"><div><h1>Past Records</h1><p>Archived school-year records grouped by school year, grade level, and section. These records remain available for history.</p></div><button type="button" class="btn btn-outline-primary print-action" onclick="window.print()" aria-label="Print this page" title="Print this page">🖨️ Print</button></div><?php if(!$groups):?><div class="card p-3">No completed school-year records yet.</div><?php else:foreach($groups as $year=>$grades):?><details class="card p-3 mb-3"><summary class="h5 mb-0"><?=e($year)?></summary><div class="mt-3"><?php foreach($grades as $grade=>$sections):?><h5 class="mt-3"><?=e($grade)?></h5><?php foreach($sections as $section=>$students):?><h6><?=e($section)?></h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>#</th><th>LRN</th><th>Student</th><th>Enrollment</th><th>Result</th></tr></thead><tbody><?php foreach($students as $i=>$st):?><tr><td><?=$i+1?></td><td><?=e($st['student_lrn'])?></td><td><?=e($st['student_name'])?></td><td><?=e($st['enrollment_status'])?></td><td><?=e($st['final_result']??'')?></td></tr><?php endforeach;?></tbody></table></div><?php endforeach;endforeach;?></div></details><?php endforeach;endif;?><?php require 'includes/footer.php';?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
