<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
<<<<<<< HEAD
require_once 'includes/functions.php';

requireRole(['School Registrar', 'System Administrator', 'School Head']);

const PER_PAGE = 25;

$years = $pdo->query('SELECT school_year_id, school_year_name, year_status FROM school_years ORDER BY school_year_id DESC')
    ->fetchAll(PDO::FETCH_ASSOC);

$currentYearId = 0;
foreach ($years as $y) {
    if ($y['year_status'] === 'Current') {
        $currentYearId = (int)$y['school_year_id'];
        break;
    }
}

$year = (int)($_GET['year'] ?? $currentYearId);
$grade = (string)($_GET['grade'] ?? '');
$section = isset($_GET['section']) ? (int)$_GET['section'] : -1;
$page = max(1, (int)($_GET['page'] ?? 1));

$grades = [];
$sections = [];
$rows = [];
$total = 0;
$pages = 1;

if ($year) {
    $q = $pdo->prepare(
        "SELECT grade_level, COUNT(*) AS total,
                SUM(enrollment_status = 'Officially Enrolled') AS official,
                SUM(enrollment_status = 'Temporarily Enrolled') AS temporary
         FROM enrollments WHERE school_year_id = ?
         GROUP BY grade_level
         ORDER BY CAST(SUBSTRING(grade_level, 7) AS UNSIGNED)"
    );
    $q->execute([$year]);
    $grades = $q->fetchAll(PDO::FETCH_ASSOC);
}

if (in_array($grade, array_column($grades, 'grade_level'), true)) {
    $q = $pdo->prepare(
        "SELECT COALESCE(e.section_id, 0) AS sid, COALESCE(cs.section_name, 'Unassigned') AS section_name,
                COALESCE(CONCAT(t.first_name, ' ', t.last_name), '') AS adviser, COUNT(*) AS total
         FROM enrollments e
         LEFT JOIN class_sections cs ON cs.section_id = e.section_id
         LEFT JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         WHERE e.school_year_id = ? AND e.grade_level = ?
         GROUP BY e.section_id, cs.section_name, t.first_name, t.last_name
         ORDER BY section_name"
    );
    $q->execute([$year, $grade]);
    $sections = $q->fetchAll(PDO::FETCH_ASSOC);
}

if (in_array($section, array_map('intval', array_column($sections, 'sid')), true)) {
    $where = ' WHERE e.school_year_id = ? AND e.grade_level = ? AND COALESCE(e.section_id, 0) = ?';
    $args = [$year, $grade, $section];

    $q = $pdo->prepare('SELECT COUNT(*) FROM enrollments e' . $where);
    $q->execute($args);
    $total = (int)$q->fetchColumn();
    $pages = max(1, (int)ceil($total / PER_PAGE));
    $page = min($page, $pages);

    $q = $pdo->prepare(
        'SELECT e.enrollment_id, e.student_lrn, e.enrollment_status, s.first_name, s.last_name, s.sex, s.is_4ps_beneficiary
         FROM enrollments e JOIN students s ON s.student_lrn = e.student_lrn'
        . $where .
        " ORDER BY CASE WHEN s.sex = 'Male' THEN 0 ELSE 1 END, s.last_name, s.first_name
          LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE)
    );
    $q->execute($args);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
} else {
    $section = -1;
}

function recordsLink(array $args): string
{
    return '?' . http_build_query($args);
}

$statusBadge = [
    'Officially Enrolled'  => 'text-bg-success',
    'Temporarily Enrolled' => 'text-bg-warning',
    'Withdrawn'            => 'text-bg-secondary',
    'Rejected'             => 'text-bg-danger',
    'Completed'            => 'text-bg-info',
];

=======
require_once 'classes/ELTNHS.php';
require_once 'includes/functions.php';

requireRole(['School Registrar']);

$system = new ELTNHS($pdo);

$enrollments = $system->getAll(
    'SELECT
        e.*,
        s.first_name,
        s.last_name,
        sy.school_year_name,
        cs.section_name
    FROM enrollments e
    JOIN students s ON e.student_lrn = s.student_lrn
    JOIN school_years sy ON e.school_year_id = sy.school_year_id
    LEFT JOIN class_sections cs ON e.section_id = cs.section_id
    ORDER BY
        e.grade_level,
        cs.section_name,
        s.last_name,
        s.first_name'
);

$documentsByEnrollment = [];
$documentsByLrn = [];

try {
    $existingDocs = $system->getAll(
        "SELECT
            enrollment_document_id,
            enrollment_id,
            document_name,
            file_path
        FROM enrollment_documents
        WHERE file_path IS NOT NULL
            AND file_path <> ''
        ORDER BY document_name"
    );

    foreach ($existingDocs as $document) {
        $documentsByEnrollment[(int) $document['enrollment_id']][] = $document;
    }
} catch (PDOException $documentError) {
    error_log('Enrollment document listing: ' . $documentError->getMessage());
}

try {
    $uploadedDocs = $system->getAll(
        "SELECT
            file_id,
            student_lrn,
            document_name,
            file_path
        FROM student_files
        WHERE file_path IS NOT NULL
            AND file_path <> ''
        ORDER BY
            student_lrn,
            document_name"
    );

    foreach ($uploadedDocs as $document) {
        $documentsByLrn[$document['student_lrn']][] = $document;
    }
} catch (PDOException $documentError) {
    error_log('Student document listing: ' . $documentError->getMessage());
}

$enrollmentGroups = [];

foreach ($enrollments as $en) {
    $enrollmentGroups[$en['grade_level']][$en['section_name'] ?? 'Unassigned'][] = $en;
}

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Student Records</h1>
<<<<<<< HEAD
        <p>Browse learners by school year, grade level and section.</p>
    </div>
    <a class="btn btn-outline-primary" href="student_masterlist.php">Search by Name or LRN</a>
</div>

<div class="card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-6">
            <label class="form-label" for="year">School year</label>
            <select id="year" name="year" class="form-select">
                <?php foreach ($years as $y): ?>
                    <option value="<?= (int)$y['school_year_id'] ?>" <?= $year === (int)$y['school_year_id'] ? 'selected' : '' ?>>
                        <?= e($y['school_year_name'] . ($y['year_status'] === 'Current' ? ' (Current)' : '')) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <button class="btn btn-primary w-100">Open</button>
        </div>
    </form>
</div>

<div class="card p-3 mb-3">
    <h5>Grade Levels</h5>
    <?php if (!$grades): ?>
        <p class="text-muted mb-0">No enrollment records for this school year.</p>
    <?php else: ?>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($grades as $g): ?>
                <a class="btn <?= $grade === $g['grade_level'] ? 'btn-primary' : 'btn-outline-primary' ?>"
                   href="<?= e(recordsLink(['year' => $year, 'grade' => $g['grade_level']])) ?>">
                    <?= e($g['grade_level']) ?>
                    <span class="badge text-bg-light ms-1"><?= (int)$g['total'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($sections): ?>
    <div class="card p-3 mb-3">
        <h5><?= e($grade) ?> Sections</h5>
        <div class="row g-2">
            <?php foreach ($sections as $s): ?>
                <div class="col-md-4">
                    <a class="d-block border rounded p-3 text-decoration-none <?= $section === (int)$s['sid'] ? 'border-primary bg-light' : '' ?>"
                       href="<?= e(recordsLink(['year' => $year, 'grade' => $grade, 'section' => $s['sid']])) ?>">
                        <strong><?= e($s['section_name']) ?></strong>
                        <span class="badge text-bg-secondary float-end"><?= (int)$s['total'] ?></span>
                        <div class="small text-muted"><?= e($s['adviser'] !== '' ? 'Adviser: ' . $s['adviser'] : 'No adviser') ?></div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($section >= 0): ?>
    <div class="card p-3 mb-3">
        <h5><?= e($total . ' learner' . ($total === 1 ? '' : 's')) ?></h5>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr><th>LRN</th><th>Learner</th><th>Sex</th><th>4Ps</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= e($r['student_lrn']) ?></td>
                            <td><?= e($r['last_name'] . ', ' . $r['first_name']) ?></td>
                            <td><?= e($r['sex']) ?></td>
                            <td><?= (int)$r['is_4ps_beneficiary'] ? 'Yes' : 'No' ?></td>
                            <td><span class="badge <?= $statusBadge[$r['enrollment_status']] ?? 'text-bg-light' ?>"><?= e($r['enrollment_status']) ?></span></td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-primary" href="student_masterlist.php?lrn=<?= urlencode($r['student_lrn']) ?>">Open Record</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="d-flex gap-2 align-items-center">
                <?php if ($page > 1): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(recordsLink(['year' => $year, 'grade' => $grade, 'section' => $section, 'page' => $page - 1])) ?>">Previous</a>
                <?php endif; ?>
                <span class="small">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(recordsLink(['year' => $year, 'grade' => $grade, 'section' => $section, 'page' => $page + 1])) ?>">Next</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
<?php endif; ?>

=======
        <p>Enrollment records by grade and section</p>
    </div>
</div>

<div class="card p-3">
    <h5>Enrollment Records</h5>

    <?php if (!$enrollmentGroups): ?>
        <p class="text-muted mb-0">No enrollment records yet.</p>
    <?php else: ?>
        <?php foreach ($enrollmentGroups as $grade => $sectionGroups): ?>
            <details class="border rounded p-3 mt-3">
                <summary class="fw-bold">
                    <?= e($grade) ?>
                    (<?= array_sum(array_map('count', $sectionGroups)) ?> learners)
                </summary>

                <?php foreach ($sectionGroups as $sectionName => $learners): ?>
                    <details class="card border p-3 mb-3 mt-2">
                        <summary class="fw-semibold">
                            Section: <?= e($sectionName) ?>
                            (<?= count($learners) ?> learners)
                        </summary>

                        <div class="table-responsive mt-2">
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>LRN</th>
                                        <th>Student</th>
                                        <th>School Year</th>
                                        <th>Enrollment Status</th>
                                        <th>Documents</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($learners as $i => $en): ?>
                                        <?php
                                        $fileDocs = $documentsByLrn[$en['student_lrn']] ?? [];
                                        $enrollmentDocs = $documentsByEnrollment[(int) $en['enrollment_id']] ?? [];
                                        $totalDocs = count($fileDocs) + count($enrollmentDocs);
                                        ?>

                                        <tr>
                                            <td><?= $i + 1 ?></td>
                                            <td><?= e($en['student_lrn']) ?></td>
                                            <td><?= e($en['last_name'] . ', ' . $en['first_name']) ?></td>
                                            <td><?= e($en['school_year_name']) ?></td>
                                            <td><?= e($en['enrollment_status']) ?></td>

                                            <td>
                                                <?php if ($totalDocs): ?>
                                                    <details>
                                                        <summary class="btn btn-sm btn-outline-primary">
                                                            View Documents (<?= $totalDocs ?>)
                                                        </summary>

                                                        <div
                                                            class="border rounded p-2 mt-2 bg-light"
                                                            style="min-width:230px;"
                                                        >
                                                            <?php foreach ($fileDocs as $doc): ?>
                                                                <div class="py-2 border-bottom">
                                                                    <a
                                                                        href="../students/student_file.php?id=<?= (int) $doc['file_id'] ?>"
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        class="text-decoration-underline fw-semibold"
                                                                    >
                                                                        <?= e($doc['document_name']) ?>
                                                                    </a>
                                                                </div>
                                                            <?php endforeach; ?>

                                                            <?php foreach ($enrollmentDocs as $doc): ?>
                                                                <div class="py-2 border-bottom">
                                                                    <a
                                                                        href="../registrar/enrollment_file.php?id=<?= (int) $doc['enrollment_document_id'] ?>"
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        class="text-decoration-underline fw-semibold"
                                                                    >
                                                                        <?= e($doc['document_name']) ?>
                                                                    </a>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </details>
                                                <?php else: ?>
                                                    <span class="text-muted">No documents uploaded</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endforeach; ?>
            </details>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php require 'includes/footer.php'; ?>
