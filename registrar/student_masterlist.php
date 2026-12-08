<?php
<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

<<<<<<< HEAD
requireRole(['System Administrator', 'School Registrar', 'School Head']);

const MAX_RESULTS = 30;
const HIDDEN_FIELDS = ['user_id', 'created_at', 'updated_at'];
const YES_NO_FIELDS = ['is_ip_member', 'is_4ps_beneficiary', 'permanent_same_as_current'];

$canEdit = in_array($_SESSION['role'], ['System Administrator', 'School Registrar'], true);
$search = trim((string)($_GET['q'] ?? ''));
$selected = trim((string)($_GET['lrn'] ?? $_POST['student_lrn'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    header('Location: student_masterlist.php?lrn=' . urlencode($selected), true, 303);
    exit;
}

$student = null;
$results = [];

if ($selected !== '') {
    $q = $pdo->prepare('SELECT * FROM students WHERE student_lrn = ?');
    $q->execute([$selected]);
    $student = $q->fetch(PDO::FETCH_ASSOC) ?: null;
} elseif ($search !== '') {
    $term = '%' . $search . '%';
    $q = $pdo->prepare(
        "SELECT s.student_lrn, s.first_name, s.last_name, s.middle_name, s.student_status,
                (SELECT CONCAT(e.grade_level, ' · ', COALESCE(cs.section_name, 'No section'), ' · ', sy.school_year_name)
                 FROM enrollments e
                 JOIN school_years sy ON sy.school_year_id = e.school_year_id
                 LEFT JOIN class_sections cs ON cs.section_id = e.section_id
                 WHERE e.student_lrn = s.student_lrn
                 ORDER BY e.school_year_id DESC, e.enrollment_id DESC LIMIT 1) AS latest
         FROM students s
         WHERE s.student_lrn LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ?
            OR CONCAT(s.last_name, ' ', s.first_name) LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ?
         ORDER BY CASE WHEN s.student_lrn = ? THEN 0 ELSE 1 END, s.last_name, s.first_name
         LIMIT " . MAX_RESULTS
    );
    $q->execute([$term, $term, $term, $term, $term, $search]);
    $results = $q->fetchAll(PDO::FETCH_ASSOC);
}

$enrollments = [];
$studentFiles = [];
$enrollmentFiles = [];

if ($student) {
    $lrn = (string)$student['student_lrn'];

    $q = $pdo->prepare(
        'SELECT e.enrollment_id, e.grade_level, e.enrollment_status, e.enrollment_category, e.final_result,
                cs.section_name, sy.school_year_name
         FROM enrollments e
         JOIN school_years sy ON sy.school_year_id = e.school_year_id
         LEFT JOIN class_sections cs ON cs.section_id = e.section_id
         WHERE e.student_lrn = ?
         ORDER BY e.school_year_id DESC, e.enrollment_id DESC'
    );
    $q->execute([$lrn]);
    $enrollments = $q->fetchAll(PDO::FETCH_ASSOC);

    $q = $pdo->prepare(
        "SELECT file_id, document_name, verification_status FROM student_files
         WHERE student_lrn = ? AND file_path IS NOT NULL AND file_path <> ''
         ORDER BY document_name"
    );
    $q->execute([$lrn]);
    $studentFiles = $q->fetchAll(PDO::FETCH_ASSOC);

    $q = $pdo->prepare(
        "SELECT ed.enrollment_document_id, ed.document_name, ed.verification_status, sy.school_year_name
         FROM enrollment_documents ed
         JOIN enrollments e ON e.enrollment_id = ed.enrollment_id
         JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.student_lrn = ? AND ed.file_path IS NOT NULL AND ed.file_path <> ''
         ORDER BY sy.school_year_id DESC, ed.enrollment_document_id DESC"
    );
    $q->execute([$lrn]);
    $enrollmentFiles = $q->fetchAll(PDO::FETCH_ASSOC);
}

function masterLabel(string $key): string
{
    return ucwords(str_replace(['_', '4ps'], [' ', '4Ps'], $key));
}

function masterValue(string $key, $value): string
{
    return in_array($key, YES_NO_FIELDS, true) ? ((int)$value ? 'Yes' : 'No') : (string)$value;
}

require 'includes/header.php';
=======
requireLogin();
requireRole(['System Administrator', 'School Registrar']);

$search = trim((string)($_GET['q'] ?? ''));

$currentYear = $pdo->query(
    "SELECT school_year_id, school_year_name
     FROM school_years
     WHERE year_status = 'Current'
     ORDER BY school_year_id DESC
     LIMIT 1"
)->fetch(PDO::FETCH_ASSOC);

$yearId = (int)($currentYear['school_year_id'] ?? 0);

$students = [];
$maxResults = 30;

if ($search !== '') {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM students
         WHERE student_lrn = ?
            OR student_lrn LIKE ?
            OR first_name LIKE ?
            OR last_name LIKE ?
            OR CONCAT(last_name, ' ', first_name) LIKE ?
            OR CONCAT(first_name, ' ', last_name) LIKE ?
         ORDER BY
            CASE WHEN student_lrn = ? THEN 0 ELSE 1 END,
            last_name,
            first_name
         LIMIT $maxResults"
    );

    $term = '%' . $search . '%';

    $stmt->execute([
        $search,
        $term,
        $term,
        $term,
        $term,
        $term,
        $search
    ]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$enrollmentStmt = $pdo->prepare(
    'SELECT
        e.grade_level,
        e.enrollment_status,
        cs.section_name,
        sy.school_year_name
     FROM enrollments e
     JOIN school_years sy
        ON sy.school_year_id = e.school_year_id
     LEFT JOIN class_sections cs
        ON cs.section_id = e.section_id
     WHERE e.student_lrn = ?
       AND e.school_year_id = ?
     ORDER BY e.enrollment_id DESC'
);

$studentFilesStmt = $pdo->prepare(
    "SELECT
        file_id,
        document_name,
        verification_status
     FROM student_files
     WHERE student_lrn = ?
       AND file_path IS NOT NULL
       AND file_path <> ''
     ORDER BY uploaded_at DESC"
);

$enrollmentFilesStmt = $pdo->prepare(
    "SELECT
        ed.enrollment_document_id,
        ed.document_name,
        ed.verification_status,
        sy.school_year_name
     FROM enrollment_documents ed
     JOIN enrollments e
        ON e.enrollment_id = ed.enrollment_id
     JOIN school_years sy
        ON sy.school_year_id = e.school_year_id
     WHERE e.student_lrn = ?
       AND ed.file_path IS NOT NULL
       AND ed.file_path <> ''
     ORDER BY
        sy.school_year_id DESC,
        ed.enrollment_document_id DESC"
);

function masterLabel($key)
{
    return ucwords(str_replace('_', ' ', $key));
}

require 'includes/header.php';

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
?>

<div class="page-heading">
    <div>
<<<<<<< HEAD
        <h1>Student Search</h1>
        <p>Find a learner by name or LRN to see their profile, enrollment history and documents<?= $canEdit ? '' : ' (view only)' ?>.</p>
    </div>
    <a class="btn btn-outline-secondary" href="student_records.php">Browse by Section</a>
</div>

<div class="card p-3 mb-3">
    <form method="get" action="student_masterlist.php" class="d-flex gap-2">
        <input class="form-control" name="q" value="<?= e($search) ?>" maxlength="100"
               placeholder="Enter learner LRN or name" aria-label="Search learner by LRN or name" required autofocus>
        <button class="btn btn-primary" type="submit">Search</button>
    </form>
</div>

<?php if ($selected !== '' && !$student): ?>
    <div class="alert alert-warning">No student record found for that LRN.</div>

<?php elseif ($student): ?>
    <div class="card p-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
            <div>
                <h4 class="mb-1"><?= e($student['last_name'] . ', ' . $student['first_name'] . ' ' . ($student['middle_name'] ?? '')) ?></h4>
                <div class="text-muted">LRN <?= e($student['student_lrn']) ?> · <?= e($student['student_status'] ?? '') ?></div>
            </div>
            <div class="d-flex gap-2 align-items-start">
                <?php if ($search !== ''): ?>
                    <a class="btn btn-sm btn-outline-secondary" href="?q=<?= urlencode($search) ?>">Back to results</a>
                <?php endif; ?>
                <?php if ($canEdit): ?>
                    <a class="btn btn-sm btn-outline-primary" href="../shared/student_management.php?lrn=<?= urlencode($student['student_lrn']) ?>">Edit Student Profile</a>
                <?php endif; ?>
            </div>
        </div>

        <h6>Enrollment History</h6>
        <?php if (!$enrollments): ?>
            <p class="text-muted">No enrollment records yet. If this learner was just approved, they are waiting in Prospective Enrollees for sectioning.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr><th>School Year</th><th>Grade</th><th>Section</th><th>Category</th><th>Status</th><th>Result</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($enrollments as $en): ?>
                            <tr>
                                <td><?= e($en['school_year_name']) ?></td>
                                <td><?= e($en['grade_level']) ?></td>
                                <td><?= e($en['section_name'] ?? 'Unassigned') ?></td>
                                <td><?= e($en['enrollment_category'] ?? '') ?></td>
                                <td><?= e($en['enrollment_status']) ?></td>
                                <td><?= e($en['final_result'] ?? '—') ?></td>
                                <td><a class="btn btn-sm btn-outline-primary" href="academic_history.php?enrollment_id=<?= (int)$en['enrollment_id'] ?>">Academic History</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <hr>
        <h6>Student and Guardian Information</h6>
        <div class="row g-3">
            <?php foreach ($student as $key => $value):
                if (in_array($key, HIDDEN_FIELDS, true) || $value === null || $value === '') {
                    continue;
                }
            ?>
                <div class="col-md-4">
                    <div class="small text-muted"><?= e(masterLabel($key)) ?></div>
                    <div><?= e(masterValue($key, $value)) ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <hr>
        <h6>Uploaded Documents</h6>
        <?php if (!$studentFiles && !$enrollmentFiles): ?>
            <p class="text-muted mb-0">No uploaded documents found.</p>
        <?php else: ?>
            <?php if (!$canEdit): ?>
                <p class="small text-muted">Document files can be opened by the Registrar only.</p>
            <?php endif; ?>
            <div class="list-group list-group-flush">
                <?php foreach ($studentFiles as $f): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <strong><?= e($f['document_name']) ?></strong>
                            <div class="small text-muted"><?= e($f['verification_status']) ?></div>
                        </div>
                        <?php if ($canEdit): ?>
                            <a class="btn btn-sm btn-outline-primary" href="../students/student_file.php?id=<?= (int)$f['file_id'] ?>" target="_blank" rel="noopener noreferrer">View</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php foreach ($enrollmentFiles as $f): ?>
                    <div class="list-group-item d-flex justify-content-between align-items-center gap-2">
                        <div>
                            <strong><?= e($f['document_name']) ?></strong>
                            <div class="small text-muted"><?= e($f['school_year_name'] . ' · ' . $f['verification_status']) ?></div>
                        </div>
                        <?php if ($canEdit): ?>
                            <a class="btn btn-sm btn-outline-primary" href="enrollment_file.php?id=<?= (int)$f['enrollment_document_id'] ?>" target="_blank" rel="noopener noreferrer">View</a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($search === ''): ?>
    <div class="card p-3 text-muted">Enter a learner's name or LRN to search.</div>

<?php elseif (!$results): ?>
    <div class="alert alert-info">No matching learners found.</div>

<?php else: ?>
    <p class="small text-muted">
        <?= count($results) ?> matching learner<?= count($results) === 1 ? '' : 's' ?><?= count($results) === MAX_RESULTS ? ' (first ' . MAX_RESULTS . ' shown; refine your search)' : '' ?>.
    </p>
    <div class="list-group mb-3">
        <?php foreach ($results as $r): ?>
            <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
               href="?<?= e(http_build_query(['q' => $search, 'lrn' => $r['student_lrn']])) ?>">
                <span>
                    <strong><?= e($r['last_name'] . ', ' . $r['first_name'] . ' ' . ($r['middle_name'] ?? '')) ?></strong>
                    <span class="d-block small text-muted"><?= e($r['student_lrn'] . ' · ' . ($r['latest'] ?? 'Not yet enrolled')) ?></span>
                </span>
                <span class="badge text-bg-light"><?= e($r['student_status'] ?? '') ?></span>
            </a>
        <?php endforeach; ?>
    </div>
=======
        <h1>Student Masterlist</h1>
    </div>
</div>

<div class="card p-3 mb-3">
    <form
        method="get"
        action="../registrar/student_masterlist.php"
        class="d-flex gap-2"
    >
        <input
            class="form-control"
            name="q"
            value="<?= e($search) ?>"
            placeholder="Enter student LRN or name"
            aria-label="Search student by LRN or name"
            required
            autofocus
        >

        <button class="btn btn-primary" type="submit">
            Search
        </button>
    </form>

    <p class="small text-muted mt-2 mb-0">
        Press Enter to show the student details and documents below.
        No View button needed.
    </p>
</div>

<?php if ($search === ''): ?>

    <div class="card p-3 text-muted">
        Enter a student name or LRN and press Enter to search.
    </div>

<?php elseif (!$students): ?>

    <div class="alert alert-info">
        No matching students found.
    </div>

<?php else: ?>

    <p class="small text-muted">
        Showing <?= count($students) ?>
        matching student<?= count($students) === 1 ? '' : 's' ?>

        <?= count($students) === $maxResults
            ? ' (maximum ' . $maxResults . ' results; refine your search if needed)'
            : '' ?>.
    </p>

    <?php foreach ($students as $student): ?>

        <?php
        $lrn = (string)$student['student_lrn'];

        $enrollmentStmt->execute([$lrn, $yearId]);
        $currentEnrollments = $enrollmentStmt->fetchAll(PDO::FETCH_ASSOC);

        $studentFilesStmt->execute([$lrn]);
        $studentFiles = $studentFilesStmt->fetchAll(PDO::FETCH_ASSOC);

        $enrollmentFilesStmt->execute([$lrn]);
        $enrollmentFiles = $enrollmentFilesStmt->fetchAll(PDO::FETCH_ASSOC);
        ?>

        <div class="card p-3 mb-3">

            <h5 class="mb-1">
                <?= e(
                    $student['last_name'] . ', ' .
                    $student['first_name'] . ' ' .
                    ($student['middle_name'] ?? '')
                ) ?>
            </h5>

            <p class="text-muted mb-3">
                LRN: <?= e($lrn) ?>
            </p>

            <h6>Current Enrollment</h6>

            <?php if ($currentEnrollments): ?>

                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th>School Year</th>
                                <th>Grade</th>
                                <th>Section</th>
                                <th>Enrollment Status</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($currentEnrollments as $en): ?>
                                <tr>
                                    <td>
                                        <?= e($en['school_year_name']) ?>
                                    </td>

                                    <td>
                                        <?= e($en['grade_level']) ?>
                                    </td>

                                    <td>
                                        <?= e($en['section_name'] ?? 'Unassigned') ?>
                                    </td>

                                    <td>
                                        <?= e($en['enrollment_status']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>

                <p class="text-muted">
                    Not yet enrolled in the current school year
                    <?= $currentYear
                        ? ' (' . e($currentYear['school_year_name']) . ')'
                        : '' ?>.
                </p>

            <?php endif; ?>

            <hr>

            <h6>Student and Guardian Information</h6>

            <div class="row g-3">

                <?php foreach ($student as $key => $value): ?>

                    <?php
                    if (
                        in_array($key, ['user_id', 'created_at', 'updated_at'], true) ||
                        $value === null ||
                        $value === ''
                    ) {
                        continue;
                    }
                    ?>

                    <div class="col-md-4">
                        <div class="small text-muted">
                            <?= e(masterLabel($key)) ?>
                        </div>

                        <div>
                            <?= e((string)$value) ?>
                        </div>
                    </div>

                <?php endforeach; ?>

            </div>

            <hr>

            <h6>Uploaded Documents</h6>

            <?php if (!$studentFiles && !$enrollmentFiles): ?>

                <p class="text-muted mb-0">
                    No uploaded documents found.
                </p>

            <?php else: ?>

                <div class="list-group list-group-flush">

                    <?php foreach ($studentFiles as $f): ?>

                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2">

                            <div>
                                <strong>
                                    <?= e($f['document_name']) ?>
                                </strong>

                                <div class="small text-muted">
                                    <?= e($f['verification_status']) ?>
                                </div>
                            </div>

                            <a
                                class="btn btn-sm btn-outline-primary"
                                href="../students/student_file.php?id=<?= (int)$f['file_id'] ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                View Document
                            </a>

                        </div>

                    <?php endforeach; ?>

                    <?php foreach ($enrollmentFiles as $f): ?>

                        <div class="list-group-item d-flex justify-content-between align-items-center gap-2">

                            <div>
                                <strong>
                                    <?= e($f['document_name']) ?>
                                </strong>

                                <div class="small text-muted">
                                    <?= e(
                                        $f['school_year_name'] .
                                        ' · ' .
                                        $f['verification_status']
                                    ) ?>
                                </div>
                            </div>

                            <a
                                class="btn btn-sm btn-outline-primary"
                                href="../registrar/enrollment_file.php?id=<?= (int)$f['enrollment_document_id'] ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                View Document
                            </a>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    <?php endforeach; ?>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
