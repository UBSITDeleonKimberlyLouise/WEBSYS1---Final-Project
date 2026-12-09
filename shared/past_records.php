<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['System Administrator', 'School Registrar', 'School Head']);

const ARCHIVE_TABS = [
    'years'     => 'Closed School Years',
    'graduates' => 'Graduates',
    'leavers'   => 'Transferred Out & Dropped',
];

function archiveRows(PDO $pdo, string $sql, array $args = []): array
{
    $q = $pdo->prepare($sql);
    $q->execute($args);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

$tab = array_key_exists($_GET['tab'] ?? '', ARCHIVE_TABS) ? $_GET['tab'] : 'years';
$search = trim((string)($_GET['q'] ?? ''));
$like = '%' . $search . '%';
$nameMatch = "(s.student_lrn LIKE ? OR CONCAT_WS(' ', s.first_name, s.last_name) LIKE ? OR CONCAT_WS(' ', s.last_name, s.first_name) LIKE ?)";

$closedYears = archiveRows(
    $pdo,
    "SELECT sy.school_year_id, sy.school_year_name, sy.closed_at,
            (SELECT COUNT(*) FROM enrollments e WHERE e.school_year_id = sy.school_year_id) AS learners
     FROM school_years sy WHERE sy.year_status = 'Completed' ORDER BY sy.school_year_name DESC"
);

$counts = [
    'years'     => count($closedYears),
    'graduates' => (int)$pdo->query(
        "SELECT COUNT(DISTINCT s.student_lrn) FROM students s
         LEFT JOIN enrollments e ON e.student_lrn = s.student_lrn AND e.grade_level = 'Grade 12'
         LEFT JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE s.student_status = 'Graduated' OR (sy.year_status = 'Completed' AND e.final_result IN ('Passed', 'Promoted'))"
    )->fetchColumn(),
    'leavers'   => (int)$pdo->query(
        "SELECT COUNT(DISTINCT s.student_lrn) FROM students s
         WHERE s.student_status IN ('Transferred', 'Dropped')
            OR EXISTS (SELECT 1 FROM learner_movements m JOIN enrollments e ON e.enrollment_id = m.enrollment_id
                       WHERE e.student_lrn = s.student_lrn AND m.movement_type IN ('Transferred Out', 'Dropped Out'))"
    )->fetchColumn(),
];

$rows = [];
$selectedYear = null;

if ($tab === 'years') {
    $yearId = (int)($_GET['year'] ?? ($closedYears[0]['school_year_id'] ?? 0));
    foreach ($closedYears as $y) {
        if ((int)$y['school_year_id'] === $yearId) {
            $selectedYear = $y;
        }
    }
    if ($selectedYear) {
        $rows = archiveRows(
            $pdo,
            "SELECT e.student_lrn, e.grade_level, e.enrollment_status, e.final_result, cs.section_name,
                    CONCAT(s.last_name, ', ', s.first_name, ' ', COALESCE(s.middle_name, '')) AS student_name
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             WHERE e.school_year_id = ?" . ($search !== '' ? " AND $nameMatch" : '') . "
             ORDER BY e.grade_level, cs.section_name, s.last_name, s.first_name",
            $search !== '' ? [$yearId, $like, $like, $like] : [$yearId]
        );
    }
} elseif ($tab === 'graduates') {
    $rows = archiveRows(
        $pdo,
        "SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name, ' ', COALESCE(s.middle_name, '')) AS student_name,
                MAX(sy.school_year_name) AS school_year_name, MAX(e.shs_track) AS shs_track
         FROM students s
         LEFT JOIN enrollments e ON e.student_lrn = s.student_lrn AND e.grade_level = 'Grade 12'
         LEFT JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE (s.student_status = 'Graduated' OR (sy.year_status = 'Completed' AND e.final_result IN ('Passed', 'Promoted')))"
            . ($search !== '' ? " AND $nameMatch" : '') . "
         GROUP BY s.student_lrn, s.last_name, s.first_name, s.middle_name
         ORDER BY school_year_name DESC, s.last_name, s.first_name",
        $search !== '' ? [$like, $like, $like] : []
    );
} else {
    $rows = archiveRows(
        $pdo,
        "SELECT s.student_lrn, s.student_status,
                CONCAT(s.last_name, ', ', s.first_name, ' ', COALESCE(s.middle_name, '')) AS student_name,
                m.movement_type, m.movement_date, m.remarks,
                (SELECT CONCAT(e2.grade_level, ' · ', COALESCE(cs.section_name, 'No section'), ' · ', sy.school_year_name)
                 FROM enrollments e2 JOIN school_years sy ON sy.school_year_id = e2.school_year_id
                 LEFT JOIN class_sections cs ON cs.section_id = e2.section_id
                 WHERE e2.student_lrn = s.student_lrn ORDER BY e2.school_year_id DESC LIMIT 1) AS last_enrollment
         FROM students s
         LEFT JOIN learner_movements m ON m.movement_id = (
             SELECT m2.movement_id FROM learner_movements m2 JOIN enrollments e ON e.enrollment_id = m2.enrollment_id
             WHERE e.student_lrn = s.student_lrn AND m2.movement_type IN ('Transferred Out', 'Dropped Out')
             ORDER BY m2.movement_date DESC, m2.movement_id DESC LIMIT 1)
         WHERE (s.student_status IN ('Transferred', 'Dropped') OR m.movement_id IS NOT NULL)"
            . ($search !== '' ? " AND $nameMatch" : '') . "
         ORDER BY m.movement_date DESC, s.last_name, s.first_name",
        $search !== '' ? [$like, $like, $like] : []
    );
}

$recordLink = static fn(string $lrn): string => '../registrar/student_masterlist.php?lrn=' . urlencode($lrn);

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Archived Records</h1>
        <p>Records of closed school years, graduates, and learners who transferred out or dropped out.</p>
    </div>
    <?php printButton(); ?>
</div>

<ul class="nav nav-tabs mb-3 no-print">
    <?php foreach (ARCHIVE_TABS as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $tab === $key ? 'active' : '' ?>" href="?tab=<?= $key ?>">
                <?= e($label) ?> <span class="badge text-bg-light"><?= (int)$counts[$key] ?></span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<form method="get" class="card p-3 mb-3 row g-2 flex-row mx-0 no-print">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <?php if ($tab === 'years' && $closedYears): ?>
        <div class="col-md-4">
            <select class="form-select" name="year" aria-label="School year" onchange="this.form.submit()">
                <?php foreach ($closedYears as $y): ?>
                    <option value="<?= (int)$y['school_year_id'] ?>" <?= $selectedYear && (int)$selectedYear['school_year_id'] === (int)$y['school_year_id'] ? 'selected' : '' ?>>
                        <?= e($y['school_year_name']) ?> (<?= (int)$y['learners'] ?> learners)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="col">
        <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search name or LRN" aria-label="Search">
    </div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary">Search</button></div>
</form>

<div class="card p-3">
    <?php if ($tab === 'years' && !$closedYears): ?>
        <p class="text-muted mb-0">No school year has been closed yet. Close a school year in School Year Management when it ends.</p>
    <?php elseif (!$rows): ?>
        <p class="text-muted mb-0">No matching records.</p>
    <?php elseif ($tab === 'years'): ?>
        <h5><?= e($selectedYear['school_year_name']) ?><?= $selectedYear['closed_at'] ? ' · closed ' . e(date('M j, Y', strtotime($selectedYear['closed_at']))) : '' ?></h5>
        <?php
        $byGrade = [];
        foreach ($rows as $r) {
            $byGrade[$r['grade_level']][$r['section_name'] ?? 'No section'][] = $r;
        }
        ?>
        <?php foreach ($byGrade as $gradeName => $sections): ?>
            <details class="border rounded p-2 mb-2" <?= $search !== '' ? 'open' : '' ?>>
                <summary class="fw-semibold"><?= e($gradeName) ?> <span class="badge text-bg-light"><?= array_sum(array_map('count', $sections)) ?></span></summary>
                <?php foreach ($sections as $sectionName => $learners): ?>
                    <h6 class="mt-3"><?= e($sectionName) ?></h6>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead><tr><th>LRN</th><th>Learner</th><th>Status</th><th>Result</th><th class="no-print"></th></tr></thead>
                            <tbody>
                                <?php foreach ($learners as $l): ?>
                                    <tr>
                                        <td><?= e($l['student_lrn']) ?></td>
                                        <td><?= e($l['student_name']) ?></td>
                                        <td><?= e($l['enrollment_status']) ?></td>
                                        <td><?= e($l['final_result'] ?: '—') ?></td>
                                        <td class="text-end no-print"><a class="btn btn-sm btn-outline-primary" href="<?= e($recordLink($l['student_lrn'])) ?>">Open Record</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    <?php elseif ($tab === 'graduates'): ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>LRN</th><th>Graduate</th><th>Track</th><th>School Year</th><th class="no-print"></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= e($r['student_lrn']) ?></td>
                            <td><?= e($r['student_name']) ?></td>
                            <td><?= e($r['shs_track'] ?: '—') ?></td>
                            <td><?= e($r['school_year_name'] ?: '—') ?></td>
                            <td class="text-end no-print"><a class="btn btn-sm btn-outline-primary" href="<?= e($recordLink($r['student_lrn'])) ?>">Open Record</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>LRN</th><th>Learner</th><th>Status</th><th>Date</th><th>Last Enrollment</th><th>Remarks</th><th class="no-print"></th></tr></thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= e($r['student_lrn']) ?></td>
                            <td><?= e($r['student_name']) ?></td>
                            <td><?= e($r['movement_type'] ?: $r['student_status']) ?></td>
                            <td><?= e($r['movement_date'] ? date('M j, Y', strtotime($r['movement_date'])) : '—') ?></td>
                            <td class="small"><?= e($r['last_enrollment'] ?: '—') ?></td>
                            <td class="small"><?= e($r['remarks'] ?: '') ?></td>
                            <td class="text-end no-print"><a class="btn btn-sm btn-outline-primary" href="<?= e($recordLink($r['student_lrn'])) ?>">Open Record</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
