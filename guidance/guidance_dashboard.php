<?php
chdir(dirname(__DIR__));

session_start();
<<<<<<< HEAD

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/announcement_audience.php';

requireRole(['Guidance Counselor']);

$userId = (int)$_SESSION['user_id'];

$stats = $pdo->query(
    "SELECT SUM(e.guidance_assessment_status = 'Pending') AS pending,
            SUM(e.guidance_assessment_status = 'Passed') AS passed,
            SUM(e.guidance_assessment_status = 'Failed') AS failed,
            SUM(e.guidance_assessment_status = 'Not Required') AS not_required
     FROM enrollments e
     JOIN school_years sy ON sy.school_year_id = e.school_year_id
     WHERE sy.year_status = 'Current' AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')"
)->fetch(PDO::FETCH_ASSOC);

$byGrade = $pdo->query(
    "SELECT e.grade_level, COUNT(*) AS total
     FROM enrollments e
     JOIN school_years sy ON sy.school_year_id = e.school_year_id
     WHERE sy.year_status = 'Current' AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')
       AND e.guidance_assessment_status = 'Pending'
     GROUP BY e.grade_level
     ORDER BY CAST(SUBSTRING(e.grade_level, 7) AS UNSIGNED)"
)->fetchAll(PDO::FETCH_ASSOC);

$q = $pdo->prepare(
    "SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS student_name, gr.interview_status, gr.assessed_at
     FROM guidance_records gr
     JOIN enrollments e ON e.enrollment_id = gr.enrollment_id
     JOIN school_years sy ON sy.school_year_id = e.school_year_id
     JOIN students s ON s.student_lrn = e.student_lrn
     WHERE sy.year_status = 'Current' AND gr.assessed_by = ?
     ORDER BY gr.assessed_at DESC, gr.guide_id DESC
     LIMIT 8"
);
$q->execute([$userId]);
$recent = $q->fetchAll(PDO::FETCH_ASSOC);

$announcements = array_slice(visibleAnnouncements($pdo, $_SESSION['role']), 0, 3);

$labels = ['Passed' => 'Completed', 'Failed' => 'For Follow-up', 'Pending' => 'Pending'];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Guidance Dashboard</h1>
        <p>Interview monitoring for the current school year.</p>
    </div>
    <a class="btn btn-primary" href="guidance.php">Open Interview Queue</a>
</div>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['Pending interviews', $stats['pending'], 'Incoming learners and transferees waiting'],
        ['Completed', $stats['passed'], 'Interviewed this school year'],
        ['For follow-up', $stats['failed'], 'Need another session'],
        ['Not required', $stats['not_required'], 'Returning and Balik-Aral learners'],
    ] as [$label, $value, $hint]): ?>
        <div class="col-6 col-lg-3">
            <div class="card stat-card h-100">
                <div class="stat-label"><?= e($label) ?></div>
                <div class="stat-value"><?= (int)$value ?></div>
                <div class="small text-muted"><?= e($hint) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card p-3 h-100">
            <h5>My Recent Interviews</h5>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Learner</th><th>Result</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php foreach ($recent as $r): ?>
                            <tr>
                                <td><?= e($r['student_name']) ?><div class="small text-muted"><?= e($r['student_lrn']) ?></div></td>
                                <td><?= e($labels[$r['interview_status']] ?? $r['interview_status']) ?></td>
                                <td><?= e(date('M j, Y', strtotime($r['assessed_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$recent): ?>
                            <tr><td colspan="3" class="text-muted">No interviews recorded yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card p-3 mb-3">
            <h5>Pending by Grade Level</h5>
            <?php if (!$byGrade): ?>
                <p class="text-muted mb-0">No pending interviews.</p>
            <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($byGrade as $g): ?>
                        <li class="list-group-item d-flex justify-content-between">
                            <?= e($g['grade_level']) ?> <span class="badge text-bg-warning"><?= (int)$g['total'] ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="card p-3">
            <h5>Announcements</h5>
            <?php if (!$announcements): ?>
                <p class="text-muted mb-0">No announcements.</p>
            <?php endif; ?>
            <?php foreach ($announcements as $a): ?>
                <div class="border-bottom py-2">
                    <strong><?= e($a['title']) ?></strong>
                    <div class="small text-muted"><?= e(mb_strimwidth((string)$a['content'], 0, 140, '…')) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

=======
require_once 'dbconn.php';
require_once 'includes/functions.php';
requireRole(['Guidance Counselor']);
$userId = (int)$_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT COUNT(DISTINCT enrollment_id) AS assessed, COUNT(DISTINCT CASE WHEN interview_status='Passed' THEN enrollment_id END) AS passed, COUNT(DISTINCT CASE WHEN interview_status='Failed' THEN enrollment_id END) AS failed FROM guidance_records gr WHERE assessed_by=? AND guide_id=(SELECT MAX(g2.guide_id) FROM guidance_records g2 WHERE g2.enrollment_id=gr.enrollment_id)");
$stmt->execute([$userId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['assessed'=>0,'passed'=>0,'failed'=>0];
$stmt = $pdo->prepare("SELECT s.student_lrn, CONCAT(s.last_name, ', ',s.first_name) AS student_name, gr.interview_status, gr.assessed_at FROM guidance_records gr JOIN enrollments e ON e.enrollment_id=gr.enrollment_id JOIN students s ON s.student_lrn=e.student_lrn WHERE gr.assessed_by=? ORDER BY gr.assessed_at DESC,gr.guide_id DESC LIMIT 8");
$stmt->execute([$userId]); $recentAssessments = $stmt->fetchAll(PDO::FETCH_ASSOC);
$recentViews = $_SESSION['guidance_recent_views'] ?? [];
require 'includes/header.php';
?>
<div class="page-heading"><div><h1>Guidance Dashboard</h1><p>Your interview assessments and recently viewed student profiles.</p></div></div>
<div class="row g-3 mb-4">
<?php foreach ([['Students Assessed',$stats['assessed']],['Passed',$stats['passed']],['Failed',$stats['failed']]] as $stat): ?><div class="col-md-4"><div class="card stat-card"><div class="stat-label"><?= e($stat[0]) ?></div><div class="stat-value"><?= (int)$stat[1] ?></div></div></div><?php endforeach; ?>
</div>
<div class="row g-3">
<div class="col-lg-7"><div class="card p-3 h-100"><h5>Recent Assessments</h5><div class="table-responsive"><table class="table align-middle"><thead><tr><th>Student</th><th>Result</th><th>Date</th></tr></thead><tbody><?php foreach ($recentAssessments as $r): ?><tr><td><?= e($r['student_name']) ?><div class="small text-muted"><?= e($r['student_lrn']) ?></div></td><td><?= e($r['interview_status']) ?></td><td><?= e($r['assessed_at']) ?></td></tr><?php endforeach; ?><?php if (!$recentAssessments): ?><tr><td colspan="3" class="text-muted">No assessments recorded yet.</td></tr><?php endif; ?></tbody></table></div><a href="../guidance/guidance.php" class="btn btn-outline-primary btn-sm align-self-start">Open Guidance Interview</a></div></div>
<div class="col-lg-5"><div class="card p-3 h-100"><h5>Recently Viewed Students</h5><p class="small text-muted">Profiles shown during searches in this login session.</p><?php foreach ($recentViews as $r): ?><div class="border-bottom py-2"><strong><?= e($r['name']) ?></strong><div class="small text-muted">LRN: <?= e($r['lrn']) ?> · <?= e($r['at']) ?></div></div><?php endforeach; ?><?php if (!$recentViews): ?><p class="text-muted">No profiles viewed in this session.</p><?php endif; ?><a href="../guidance/guidance_students.php" class="btn btn-outline-primary btn-sm mt-3 align-self-start">Open Student Masterlist</a></div></div>
</div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php require 'includes/footer.php'; ?>
