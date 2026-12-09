<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'classes/StudentFiles.php';
require_once 'classes/StudentAccount.php';
require_once 'classes/SectionTransfer.php';
require_once 'includes/notify.php';
require_once 'includes/scholarship_helpers.php';
require_once 'includes/print_view.php';

requireRole(['School Registrar']);

const OPEN_STATUSES = ['Pending', 'Temporarily Enrolled', 'For Guidance Approval', 'For Verification', 'Incomplete Requirements'];
const CLOSED_STATUSES = ['Withdrawn', 'Rejected', 'Completed'];
const CHECKLIST_STATUSES = ['Not Submitted', 'Pending', 'Accepted', 'Rejected', 'Not Required'];
const GUIDANCE_LABELS = ['Passed' => 'Approved', 'Failed' => 'Rejected', 'Not Required' => 'Not required', 'Pending' => 'Pending'];
const LIST_VIEWS = [
    'temporary' => 'Temporarily Enrolled',
    'waiting'   => 'Waiting for Section',
    'official'  => 'Officially Enrolled',
    'password'  => 'Password Not Issued',
    'all'       => 'All',
];
const CREDENTIALS_MINUTES = 30;

$files = new StudentFiles($pdo);
$embedded = ($_GET['embedded'] ?? '') === '1';

function pageUrl(int $enrollmentId, bool $embedded, string $search = ''): string
{
    $query = array_filter([
        'enrollment_id' => $enrollmentId ?: null,
        'search'        => $search !== '' ? $search : null,
        'embedded'      => $embedded ? '1' : null,
    ]);

    return 'registrar_requirements.php' . ($query ? '?' . http_build_query($query) : '');
}

function lockCurrentEnrollment(PDO $pdo, int $enrollmentId): array
{
    $q = $pdo->prepare(
        "SELECT e.* FROM enrollments e
         JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.enrollment_id = ? AND sy.year_status = 'Current'
         FOR UPDATE"
    );
    $q->execute([$enrollmentId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new RuntimeException('Only current school year enrollments can be changed here.');
    }

    return $row;
}

function acceptedFileExists(PDO $pdo, string $lrn, string $documentName): bool
{
    $q = $pdo->prepare(
        "SELECT COUNT(*) FROM student_files
         WHERE student_lrn = ? AND document_name = ? AND verification_status = 'Accepted'
           AND file_path IS NOT NULL AND file_path <> ''"
    );
    $q->execute([$lrn, $documentName]);

    return (bool)$q->fetchColumn();
}

function saveChecklist(PDO $pdo, int $enrollmentId, array $statuses, array $remarks, int $userId): string
{
    $enrollment = lockCurrentEnrollment($pdo, $enrollmentId);

    if (!in_array($enrollment['enrollment_status'], OPEN_STATUSES, true)) {
        throw new RuntimeException('Only unfinalized enrollments can have their checklist changed.');
    }

    $update = $pdo->prepare(
        'UPDATE enrollment_documents
         SET verification_status = ?, verified_by = ?, verified_at = NOW(), remarks = ?
         WHERE enrollment_document_id = ? AND enrollment_id = ?'
    );
    $names = $pdo->prepare('SELECT enrollment_document_id, document_name, is_required FROM enrollment_documents WHERE enrollment_id = ?');
    $names->execute([$enrollmentId]);
    $items = array_column($names->fetchAll(PDO::FETCH_ASSOC), null, 'enrollment_document_id');

    if (!$items) {
        throw new RuntimeException('No checklist items configured.');
    }

    foreach ($statuses as $docId => $status) {
        $item = $items[(int)$docId] ?? null;

        if (!$item || !in_array($status, CHECKLIST_STATUSES, true)) {
            throw new RuntimeException('Invalid checklist entry.');
        }
        if ($status === 'Accepted' && !acceptedFileExists($pdo, $enrollment['student_lrn'], $item['document_name'])) {
            throw new RuntimeException('Upload and accept the file first for: ' . $item['document_name']);
        }
        if ($status === 'Not Required' && (int)$item['is_required'] === 1) {
            throw new RuntimeException($item['document_name'] . ' is mandatory and cannot be marked Not Required.');
        }

        $note = trim((string)($remarks[$docId] ?? ''));
        $update->execute([$status, $userId, $note !== '' ? mb_substr($note, 0, 255) : null, (int)$docId, $enrollmentId]);
    }

    return 'Checklist saved. Enrollment status is still ' . $enrollment['enrollment_status'] . '.';
}

function finalizeEnrollment(PDO $pdo, int $enrollmentId, int $userId): string
{
    $q = $pdo->prepare(
        "SELECT e.*, cs.school_year_id AS section_year, cs.grade_level AS section_grade, cs.shs_track AS section_track,
                sy.year_status
         FROM enrollments e
         LEFT JOIN class_sections cs ON cs.section_id = e.section_id
         JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.enrollment_id = ?
         FOR UPDATE"
    );
    $q->execute([$enrollmentId]);
    $enrollment = $q->fetch(PDO::FETCH_ASSOC);

    if (!$enrollment) {
        throw new RuntimeException('Enrollment not found.');
    }
    if ($enrollment['year_status'] !== 'Current') {
        throw new RuntimeException('Only current school year enrollments can be finalized.');
    }
    if ($enrollment['enrollment_status'] === 'Officially Enrolled') {
        throw new RuntimeException('This learner is already officially enrolled.');
    }
    if (in_array($enrollment['enrollment_status'], CLOSED_STATUSES, true)) {
        throw new RuntimeException('This enrollment cannot be finalized.');
    }
    if (empty($enrollment['section_id'])
        || (int)$enrollment['section_year'] !== (int)$enrollment['school_year_id']
        || $enrollment['section_grade'] !== $enrollment['grade_level']
        || ($enrollment['shs_track'] && $enrollment['section_track'] !== $enrollment['shs_track'])) {
        throw new RuntimeException('Assign a valid section for the same grade and school year first.');
    }

    if (guidanceDecidesEnrollment($enrollment['enrollment_category'])) {
        if ($enrollment['guidance_assessment_status'] !== 'Passed') {
            throw new RuntimeException('Incoming learners become officially enrolled once the guidance interview is completed.');
        }
    } else {
        $q = $pdo->prepare('SELECT document_name, verification_status FROM enrollment_documents WHERE enrollment_id = ? AND is_required = 1');
        $q->execute([$enrollmentId]);
        $required = $q->fetchAll(PDO::FETCH_ASSOC);

        if (!$required) {
            throw new RuntimeException('The required document checklist is not configured.');
        }

        foreach ($required as $doc) {
            if ($doc['verification_status'] !== 'Accepted') {
                throw new RuntimeException('Requirement not verified: ' . $doc['document_name']);
            }
            if (!acceptedFileExists($pdo, $enrollment['student_lrn'], $doc['document_name'])) {
                throw new RuntimeException('Verified upload missing for: ' . $doc['document_name']);
            }
        }
    }

    $pdo->prepare("UPDATE enrollments SET enrollment_status = 'Officially Enrolled', processed_by = ? WHERE enrollment_id = ?")
        ->execute([$userId, $enrollmentId]);

    $password = StudentAccount::forEnrollment($pdo, $enrollmentId, $userId);
    if ($password !== null) {
        $pdo->prepare('UPDATE users u JOIN students s ON s.user_id = u.user_id SET u.credentials_issued_at = NOW() WHERE s.student_lrn = ?')
            ->execute([$enrollment['student_lrn']]);
        rememberCredentials($enrollment['student_lrn'], $password);
    }
    sendEnrollmentNotices($pdo, $enrollmentId);

    return 'Enrollment finalized: Officially Enrolled. The learner was notified.' . ($password !== null ? ' A student account was created; give the learner the login details shown below.' : '');
}

function rememberCredentials(string $lrn, string $password): void
{
    $_SESSION['issued_credentials'][$lrn] = ['password' => $password, 'at' => time()];
}

function issuedCredentials(string $lrn): ?array
{
    $entry = $_SESSION['issued_credentials'][$lrn] ?? null;
    if (!$entry || time() - $entry['at'] > CREDENTIALS_MINUTES * 60) {
        unset($_SESSION['issued_credentials'][$lrn]);
        return null;
    }
    return $entry;
}

function createStudentAccount(PDO $pdo, int $enrollmentId, int $userId): string
{
    $q = $pdo->prepare(
        'SELECT e.student_lrn, e.enrollment_status FROM enrollments e WHERE e.enrollment_id = ? FOR UPDATE'
    );
    $q->execute([$enrollmentId]);
    $record = $q->fetch(PDO::FETCH_ASSOC);

    if (!$record) {
        throw new RuntimeException('Enrollment record not found.');
    }
    if (!in_array($record['enrollment_status'], ['Temporarily Enrolled', 'Officially Enrolled'], true)) {
        throw new RuntimeException('Confirm temporary or official enrollment first.');
    }

    $password = StudentAccount::ensure($pdo, $record['student_lrn'], $userId);
    if ($password === null) {
        throw new RuntimeException('This learner already has an account. Use Issue Temporary Password instead.');
    }
    $pdo->prepare('UPDATE users u JOIN students s ON s.user_id = u.user_id SET u.credentials_issued_at = NOW() WHERE s.student_lrn = ?')
        ->execute([$record['student_lrn']]);
    rememberCredentials($record['student_lrn'], $password);
    sendEnrollmentNotices($pdo, $enrollmentId);

    return 'Student account created. Give the learner the login details shown below.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $eid = (int)($_POST['enrollment_id'] ?? 0);
    $userId = (int)$_SESSION['user_id'];
    $back = pageUrl($eid, $embedded);
    $actions = ['upload_student_file', 'verify_student_file', 'transfer_section', 'add_requirement', 'save_all_requirements',
                'finalize_enrollment', 'create_student_account', 'issue_password', 'clear_credentials'];
    $action = current(array_filter($actions, static fn($a) => isset($_POST[$a]))) ?: '';

    if ($action === '') {
        header('Location: ' . $back, true, 303);
        exit;
    }

    try {
        $q = $pdo->prepare('SELECT student_lrn FROM enrollments WHERE enrollment_id = ?');
        $q->execute([$eid]);
        $lrn = $q->fetchColumn();
        if (!$lrn) {
            throw new RuntimeException('Student enrollment not found.');
        }

        switch ($action) {
            case 'upload_student_file':
                $files->save_file($lrn, $_POST['document_name'] ?? '', $_FILES['document'] ?? [], $userId);
                $message = 'Document uploaded. Verification reset to Pending.';
                break;

            case 'verify_student_file':
                $fileId = (int)($_POST['file_id'] ?? 0);
                $q = $pdo->prepare('SELECT COUNT(*) FROM student_files WHERE file_id = ? AND student_lrn = ?');
                $q->execute([$fileId, $lrn]);
                if (!$q->fetchColumn()) {
                    throw new RuntimeException('That document does not belong to this learner.');
                }
                $note = trim((string)($_POST['file_note'] ?? ''));
                if (($_POST['file_status'] ?? '') === 'Rejected' && $note === '') {
                    throw new RuntimeException('Enter a remark explaining why the file was rejected.');
                }
                $files->update_status($fileId, $_POST['file_status'] ?? '', $note, $userId);
                sendEnrollmentNotices($pdo, $eid);
                $message = 'File review saved. The learner was notified of what is still missing.';
                break;

            case 'transfer_section':
                SectionTransfer::move($pdo, $eid, (int)($_POST['section_id'] ?? 0), trim((string)($_POST['transfer_reason'] ?? '')), $userId);
                $message = 'Section reassigned.';
                break;

            case 'add_requirement':
                $name = trim((string)($_POST['document_name'] ?? ''));
                if ($name === '' || mb_strlen($name) > 100) {
                    throw new RuntimeException('Enter a requirement name (up to 100 characters).');
                }
                $pdo->prepare('INSERT INTO enrollment_documents (enrollment_id, document_name, is_required) VALUES (?, ?, ?)')
                    ->execute([$eid, $name, isset($_POST['is_required']) ? 1 : 0]);
                $message = 'Requirement added to the checklist.';
                break;

            case 'save_all_requirements':
                $pdo->beginTransaction();
                $message = saveChecklist($pdo, $eid, (array)($_POST['verification_status'] ?? []), (array)($_POST['remarks'] ?? []), $userId);
                sendEnrollmentNotices($pdo, $eid);
                $pdo->commit();
                break;

            case 'finalize_enrollment':
                $pdo->beginTransaction();
                $message = finalizeEnrollment($pdo, $eid, $userId);
                $pdo->commit();
                break;

            case 'create_student_account':
                $pdo->beginTransaction();
                $message = createStudentAccount($pdo, $eid, $userId);
                $pdo->commit();
                break;

            case 'issue_password':
                $pdo->beginTransaction();
                rememberCredentials($lrn, StudentAccount::issuePassword($pdo, $lrn));
                $pdo->commit();
                $message = 'A new temporary password was issued. Give the learner the login details shown below.';
                break;

            case 'clear_credentials':
                unset($_SESSION['issued_credentials'][$lrn]);
                $message = 'Login details hidden.';
                break;
        }

        flashRedirect($back, 'success', $message);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException) {
            error_log('Requirements action failed: ' . $e->getMessage());
        }
        flashRedirect($back, 'danger', $e instanceof PDOException
            ? 'Unable to save this action. The record may already exist; please reload and try again.'
            : $e->getMessage());
    }
}

$search = trim((string)($_GET['search'] ?? ''));
$listView = array_key_exists($_GET['view'] ?? '', LIST_VIEWS) ? $_GET['view'] : 'temporary';
$listGrade = in_array($_GET['grade'] ?? '', ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'], true) ? $_GET['grade'] : '';
$listPage = max(1, (int)($_GET['page'] ?? 1));
$perPage = 40;

$viewConditions = [
    'temporary' => "e.enrollment_status = 'Temporarily Enrolled'",
    'waiting'   => "e.section_id IS NULL AND e.enrollment_status IN ('Pending', 'For Verification', 'For Guidance Approval', 'Incomplete Requirements')",
    'official'  => "e.enrollment_status = 'Officially Enrolled'",
    'password'  => "s.user_id IS NOT NULL AND u.credentials_issued_at IS NULL",
    'all'       => "e.enrollment_status NOT IN ('Rejected', 'Withdrawn')",
];

$listFrom = "FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             JOIN school_years sy ON sy.school_year_id = e.school_year_id AND sy.year_status = 'Current'
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             LEFT JOIN users u ON u.user_id = s.user_id";
$baseWhere = ' WHERE 1 = 1';
$baseParams = [];
if ($listGrade !== '') {
    $baseWhere .= ' AND e.grade_level = ?';
    $baseParams[] = $listGrade;
}
if ($search !== '') {
    $baseWhere .= " AND (s.student_lrn LIKE ? OR CONCAT(s.first_name, ' ', s.last_name) LIKE ? OR CONCAT(s.last_name, ', ', s.first_name) LIKE ?)";
    array_push($baseParams, ...array_fill(0, 3, '%' . $search . '%'));
}

$viewCounts = [];
$countSql = implode(', ', array_map(static fn($key, $condition) => "SUM($condition) AS `$key`", array_keys($viewConditions), $viewConditions));
$q = $pdo->prepare("SELECT $countSql $listFrom $baseWhere");
$q->execute($baseParams);
$viewCounts = array_map('intval', $q->fetch(PDO::FETCH_ASSOC) ?: []);

$q = $pdo->prepare(
    "SELECT e.enrollment_id, e.student_lrn, e.grade_level, e.enrollment_status, e.enrollment_category, e.guidance_assessment_status,
            s.first_name, s.last_name,
            s.is_4ps_beneficiary, s.user_id, u.credentials_issued_at, cs.section_name,
            (SELECT COUNT(*) FROM enrollment_documents d WHERE d.enrollment_id = e.enrollment_id AND d.is_required = 1) AS required_total,
            (SELECT COUNT(*) FROM enrollment_documents d WHERE d.enrollment_id = e.enrollment_id AND d.is_required = 1
                AND d.verification_status = 'Accepted') AS required_accepted,
            (SELECT COUNT(*) FROM student_files f WHERE f.student_lrn = e.student_lrn AND f.verification_status = 'Pending'
                AND f.file_path IS NOT NULL AND f.file_path <> '') AS files_pending
     $listFrom $baseWhere AND {$viewConditions[$listView]}
     ORDER BY e.grade_level + 0, cs.section_name IS NULL, cs.section_name, s.last_name, s.first_name
     LIMIT " . ($perPage + 1) . ' OFFSET ' . (($listPage - 1) * $perPage)
);
$q->execute($baseParams);
$enrollments = $q->fetchAll(PDO::FETCH_ASSOC);
$hasNextPage = count($enrollments) > $perPage;
$enrollments = array_slice($enrollments, 0, $perPage);

$listLink = static function (array $changes) use ($search, $listView, $listGrade, $embedded): string {
    $query = array_merge(['search' => $search, 'view' => $listView, 'grade' => $listGrade, 'embedded' => $embedded ? '1' : ''], $changes);
    return 'registrar_requirements.php?' . http_build_query(array_filter($query, static fn($v) => $v !== '' && $v !== null));
};

$selected = (int)($_GET['enrollment_id'] ?? 0);
if (!$selected && !empty($_SESSION['enrollment_lrn'])) {
    $q = $pdo->prepare('SELECT enrollment_id FROM enrollments WHERE student_lrn = ? ORDER BY enrollment_id DESC LIMIT 1');
    $q->execute([trim((string)$_SESSION['enrollment_lrn'])]);
    $selected = (int)($q->fetchColumn() ?: 0);
    unset($_SESSION['enrollment_lrn']);
}

$info = null;
$docs = [];
$studentFiles = [];

if ($selected) {
    $q = $pdo->prepare(
        'SELECT e.*, s.*, s.user_id AS student_user_id, u.credentials_issued_at, u.must_change_password AS account_must_change,
                sy.school_year_name, sy.year_status, cs.section_name
         FROM enrollments e
         JOIN students s ON s.student_lrn = e.student_lrn
         LEFT JOIN users u ON u.user_id = s.user_id
         JOIN school_years sy ON sy.school_year_id = e.school_year_id
         LEFT JOIN class_sections cs ON cs.section_id = e.section_id
         WHERE e.enrollment_id = ?'
    );
    $q->execute([$selected]);
    $info = $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

if ($info) {
    ensureRequirementChecklist($pdo, $selected);

    $q = $pdo->prepare('SELECT * FROM enrollment_documents WHERE enrollment_id = ? ORDER BY is_required DESC, enrollment_document_id');
    $q->execute([$selected]);
    $docs = $q->fetchAll(PDO::FETCH_ASSOC);

    foreach ($files->show_data($info['student_lrn']) as $file) {
        if (!empty($file['file_path'])) {
            $studentFiles[$file['document_name']] = $file;
        }
    }

    $requiredDocs = array_filter($docs, static fn($d) => (int)$d['is_required'] === 1);
    $requiredTotal = count($requiredDocs);
    $uploadedRequired = count(array_filter($requiredDocs, static fn($d) => isset($studentFiles[$d['document_name']])));
    $acceptedRequired = count(array_filter(
        $requiredDocs,
        static fn($d) => $d['verification_status'] === 'Accepted'
            && ($studentFiles[$d['document_name']]['verification_status'] ?? '') === 'Accepted'
    ));
    $uploadedPercent = $requiredTotal ? (int)round($uploadedRequired * 100 / $requiredTotal) : 0;

    $isCurrent = $info['year_status'] === 'Current';
    $isClosed = in_array($info['enrollment_status'], CLOSED_STATUSES, true);
    $byGuidance = guidanceDecidesEnrollment($info['enrollment_category'] ?? null);
    $canFinalize = $isCurrent && !$isClosed
        && $info['enrollment_status'] !== 'Officially Enrolled'
        && !empty($info['section_id'])
        && ($byGuidance
            ? ($info['guidance_assessment_status'] ?? '') === 'Passed'
            : $requiredTotal > 0 && $acceptedRequired === $requiredTotal);

    $credentials = issuedCredentials($info['student_lrn']);
    $scholarship = scholarshipSummary($pdo, $info['student_lrn']);
    $missing = officialEnrollmentGaps($pdo, $selected);

    $guidanceStatus = $info['guidance_assessment_status'] ?? 'Pending';
    $guidanceClass = ['Passed' => 'success', 'Failed' => 'danger', 'Not Required' => 'secondary'][$guidanceStatus] ?? 'warning';

    $sectionOptions = [];
    if ($isCurrent && !$isClosed) {
        $q = $pdo->prepare(
            "SELECT cs.section_id, cs.section_name, cs.capacity,
                    (SELECT COUNT(*) FROM enrollments x WHERE x.section_id = cs.section_id
                       AND x.enrollment_status NOT IN ('Withdrawn','Rejected','Completed')) AS enrolled
             FROM class_sections cs
             WHERE cs.school_year_id = ? AND cs.grade_level = ? AND cs.section_status <> 'Closed'
               AND (cs.shs_track <=> ?) AND cs.section_id <> ?
             ORDER BY cs.section_name"
        );
        $q->execute([$info['school_year_id'], $info['grade_level'], $info['shs_track'], (int)$info['section_id']]);
        $sectionOptions = $q->fetchAll(PDO::FETCH_ASSOC);
    }
}

$profileFields = [
    'birth_date' => 'Birth Date', 'sex' => 'Sex', 'psa_birth_certificate_no' => 'PSA Birth Certificate No.',
    'place_of_birth' => 'Place of Birth', 'religion' => 'Religion', 'mother_tongue' => 'Mother Tongue',
    'current_house_no' => 'House No.', 'current_street_sitio' => 'Street / Sitio', 'current_barangay' => 'Barangay',
    'current_municipality' => 'Municipality', 'current_province' => 'Province', 'current_zip_code' => 'ZIP Code',
    'father_first_name' => 'Father First Name', 'father_last_name' => 'Father Last Name', 'father_contact_number' => 'Father Contact',
    'mother_maiden_first_name' => 'Mother First Name', 'mother_maiden_last_name' => 'Mother Maiden Last Name',
    'mother_contact_number' => 'Mother Contact', 'guardian_first_name' => 'Guardian First Name',
    'guardian_last_name' => 'Guardian Last Name', 'guardian_contact_number' => 'Guardian Contact',
];

$badgeFor = ['Accepted' => 'success', 'Pending' => 'warning', 'Rejected' => 'danger', 'Not Required' => 'secondary', 'Not Submitted' => 'light'];

if ($info && isPrintView() && isset($_GET['slip'])):
    require 'includes/header.php'; ?>
    <?php if (!$credentials): ?>
        <p>The login details are no longer available. Issue a new temporary password from Requirements &amp; Accounts.</p>
    <?php else: ?>
        <div style="max-width: 520px; margin: 0 auto; border: 1px dashed #555; padding: 24px;">
            <div class="text-center mb-3">
                <strong>Eastern La Trinidad National High School</strong><br>
                Student Portal Account
            </div>
            <table class="table table-sm table-bordered mb-3">
                <tr><th style="width: 40%;">Learner</th><td><?= e($info['last_name'] . ', ' . $info['first_name']) ?></td></tr>
                <tr><th>Grade &amp; Section</th><td><?= e($info['grade_level'] . ' · ' . ($info['section_name'] ?: 'No section yet')) ?></td></tr>
                <tr><th>Username</th><td><strong><?= e($info['student_lrn']) ?></strong></td></tr>
                <tr><th>Temporary password</th><td><strong style="font-family: monospace; font-size: 15px;"><?= e($credentials['password']) ?></strong></td></tr>
                <tr><th>Issued</th><td><?= e(date('F j, Y g:i A', $credentials['at'])) ?></td></tr>
            </table>
            <ol class="small mb-0 ps-3">
                <li>Open the ELTNHS portal and log in with the username and temporary password above.</li>
                <li>You will be asked to set your own password right away.</li>
                <li>Keep this slip private. Ask the Registrar for a new password if you lose it.</li>
            </ol>
        </div>
    <?php endif; ?>
    <?php require 'includes/footer.php';
    exit;
endif;

if ($embedded): ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Requirements | ELTNHS</title>
    <link href="../assets/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/style.css" rel="stylesheet">
    <link href="../assets/portal.css" rel="stylesheet">
</head>
<body class="p-0" style="background:transparent">
<?php else:
    require 'includes/header.php'; ?>
<div class="page-heading">
    <div>
        <h1>Requirements &amp; Student Accounts</h1>
        <p>Verify each learner's documents, assign a section, and finalize official enrollment.</p>
    </div>
</div>
<?php endif; ?>

<?php renderFlash(); ?>

<?php if (!$info): ?>
<div class="card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end mb-3">
        <?php if ($embedded): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
        <input type="hidden" name="view" value="<?= e($listView) ?>">
        <div class="col-md-6">
            <label class="form-label" for="search">Search</label>
            <input class="form-control" id="search" name="search" placeholder="Name or LRN" value="<?= e($search) ?>" maxlength="100">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="grade">Grade Level</label>
            <select class="form-select" id="grade" name="grade" onchange="this.form.submit()">
                <option value="">All grades</option>
                <?php foreach (['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'] as $g): ?>
                    <option <?= $listGrade === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button class="btn btn-primary flex-fill">Search</button>
            <?php if ($search !== '' || $listGrade !== ''): ?>
                <a class="btn btn-outline-secondary" href="<?= e($listLink(['search' => '', 'grade' => ''])) ?>">Clear</a>
            <?php endif; ?>
        </div>
    </form>

    <ul class="nav nav-pills flex-wrap gap-1 mb-3">
        <?php foreach (LIST_VIEWS as $key => $label): ?>
            <li class="nav-item">
                <a class="nav-link py-1 px-2 <?= $listView === $key ? 'active' : '' ?>" href="<?= e($listLink(['view' => $key, 'page' => ''])) ?>">
                    <?= e($label) ?> <span class="badge <?= $listView === $key ? 'text-bg-light' : 'text-bg-secondary' ?>"><?= (int)($viewCounts[$key] ?? 0) ?></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (!$enrollments): ?>
        <p class="text-muted mb-0">No learners match this list.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Learner</th>
                        <th>Grade &amp; Section</th>
                        <th>Status</th>
                        <th class="text-center">Required Docs Accepted</th>
                        <th class="text-center">Files to Verify</th>
                        <th>Account</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($enrollments as $en): ?>
                        <tr>
                            <td>
                                <strong><?= e($en['last_name'] . ', ' . $en['first_name']) ?></strong>
                                <?php if ((int)$en['is_4ps_beneficiary']): ?><span class="badge text-bg-info">4Ps</span><?php endif; ?>
                                <div class="small text-muted"><?= e($en['student_lrn']) ?></div>
                            </td>
                            <td><?= e($en['grade_level']) ?> · <?= e($en['section_name'] ?? 'No section') ?></td>
                            <td><span class="badge text-bg-<?= $en['enrollment_status'] === 'Officially Enrolled' ? 'success' : ($en['enrollment_status'] === 'Temporarily Enrolled' ? 'warning' : 'secondary') ?>"><?= e($en['enrollment_status']) ?></span></td>
                            <td class="text-center">
                                <?= (int)$en['required_total'] ? (int)$en['required_accepted'] . ' / ' . (int)$en['required_total'] : '<span class="small text-muted">Not checked yet</span>' ?>
                                <?php if (guidanceDecidesEnrollment($en['enrollment_category'])): ?>
                                    <div class="small <?= $en['guidance_assessment_status'] === 'Passed' ? 'text-success' : 'text-danger' ?>">
                                        Interview: <?= e(GUIDANCE_LABELS[$en['guidance_assessment_status']] ?? $en['guidance_assessment_status']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?= (int)$en['files_pending'] ? '<span class="badge text-bg-warning">' . (int)$en['files_pending'] . '</span>' : '—' ?>
                            </td>
                            <td>
                                <?php if (!$en['user_id']): ?>
                                    <span class="small text-muted">None yet</span>
                                <?php elseif (!$en['credentials_issued_at']): ?>
                                    <span class="badge text-bg-danger">Password not issued</span>
                                <?php else: ?>
                                    <span class="badge text-bg-success">Issued</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a class="btn btn-sm btn-outline-primary" href="<?= e(pageUrl((int)$en['enrollment_id'], $embedded, $search)) ?>">Open</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($listPage > 1 || $hasNextPage): ?>
            <div class="d-flex justify-content-between mt-3">
                <?php if ($listPage > 1): ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e($listLink(['page' => $listPage - 1])) ?>">Previous</a>
                <?php else: ?><span></span><?php endif; ?>
                <?php if ($hasNextPage): ?>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e($listLink(['page' => $listPage + 1])) ?>">Next</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php else: ?>
    <a class="btn btn-sm btn-outline-secondary mb-3" href="<?= e($listLink([])) ?>">Back to learner list</a>
<?php endif; ?>

<?php if ($info): ?>

<div class="card p-3 mb-3">
    <div class="d-flex justify-content-between flex-wrap gap-2">
        <div>
            <h4 class="mb-1"><?= e($info['last_name'] . ', ' . $info['first_name']) ?></h4>
            <div class="small text-muted">
                LRN <?= e($info['student_lrn']) ?> · <?= e($info['grade_level']) ?> · <?= e($info['school_year_name']) ?>
                · <?= e($info['section_name'] ?: 'No section assigned') ?> · <?= e($info['enrollment_category'] ?? '') ?>
            </div>
        </div>
        <span class="badge text-bg-<?= $info['enrollment_status'] === 'Officially Enrolled' ? 'success' : 'warning' ?> align-self-start">
            <?= e($info['enrollment_status']) ?>
        </span>
    </div>

    <?php if (!$isCurrent): ?>
        <div class="alert alert-secondary mt-3 mb-0">This enrollment belongs to a past school year and is read-only.</div>
    <?php elseif (!$isClosed && empty($info['section_id'])): ?>
        <div class="alert alert-info mt-3 mb-0">
            Waiting for a section. A <?= e($info['grade_level'] . ($info['shs_track'] ? ' ' . $info['shs_track'] : '')) ?> adviser adds this learner to their section from Enrollment Management.
        </div>
    <?php elseif (!$isClosed && !empty($info['section_id'])): ?>
        <details class="mt-3">
            <summary class="small fw-semibold text-primary">Reassign section</summary>
            <form method="post" class="mt-2">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
                <label class="form-label">Destination section</label>
                <select name="section_id" class="form-select" required>
                    <option value="">Select section</option>
                    <?php foreach ($sectionOptions as $cs): ?>
                        <option value="<?= (int)$cs['section_id'] ?>"><?= e($cs['section_name'] . ' (' . $cs['enrolled'] . '/' . $cs['capacity'] . ')') ?></option>
                    <?php endforeach; ?>
                </select>
                <label class="form-label mt-2">Reason</label>
                <textarea name="transfer_reason" maxlength="500" required class="form-control"></textarea>
                <p class="small text-muted mt-1">Transfers with existing grades or special subject assignments require academic review.</p>
                <button class="btn btn-primary" name="transfer_section" value="1">Confirm reassignment</button>
            </form>
        </details>
    <?php endif; ?>

    <details class="mt-3">
        <summary class="small fw-semibold text-primary">View learner information</summary>
        <div class="row g-2 mt-2">
            <?php foreach ($profileFields as $field => $label): ?>
                <div class="col-md-4">
                    <small class="text-muted d-block"><?= e($label) ?></small>
                    <strong><?= e(($info[$field] ?? '') !== '' ? $info[$field] : '—') ?></strong>
                </div>
            <?php endforeach; ?>
            <div class="col-md-4">
                <small class="text-muted d-block">4Ps Beneficiary</small>
                <strong><?= !empty($info['is_4ps_beneficiary']) ? 'Yes' : 'No' ?></strong>
            </div>
        </div>
    </details>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card p-3 h-100">
            <h6>Guidance Interview</h6>
            <span class="badge text-bg-<?= $guidanceClass ?> align-self-start"><?= e(GUIDANCE_LABELS[$guidanceStatus] ?? $guidanceStatus) ?></span>
            <div class="small text-muted mt-2">
                <?= $guidanceStatus === 'Not Required'
                    ? 'Only new students and transferees are interviewed.'
                    : ($guidanceStatus === 'Failed' ? 'Reason for rejection: ' : 'Remarks: ') . e($info['guidance_assessment_remarks'] ?: 'none yet') ?>
            </div>
            <div class="small text-muted mt-1">
                <?= guidanceDecidesEnrollment($info['enrollment_category'] ?? null)
                    ? 'Recorded by the Guidance Counselor. Approval makes this incoming learner officially enrolled.'
                    : 'Recorded by the Guidance Counselor. It does not decide official enrollment for this learner.' ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card p-3 h-100">
            <h6>Student Account</h6>
            <?php if (!empty($info['student_user_id'])): ?>
                <?php if ($info['credentials_issued_at']): ?>
                    <span class="badge text-bg-success align-self-start">Password issued <?= e(date('M j, Y', strtotime($info['credentials_issued_at']))) ?></span>
                <?php else: ?>
                    <span class="badge text-bg-danger align-self-start">Password not issued yet</span>
                <?php endif; ?>
                <div class="small text-muted mt-2">Username is the LRN. Issuing a password replaces the old one, and the learner must change it at first login.</div>
                <?php if ($isCurrent): ?>
                    <form method="post" class="mt-2" onsubmit="return confirm('Issue a new temporary password? The old password stops working.');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
                        <button class="btn btn-primary btn-sm" name="issue_password" value="1">Issue Temporary Password</button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <span class="badge text-bg-warning align-self-start">Not created</span>
                <?php if ($isCurrent): ?>
                    <form method="post" class="mt-2" onsubmit="return confirm('Create the student account?');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
                        <button class="btn btn-primary btn-sm" name="create_student_account" value="1"
                            <?= in_array($info['enrollment_status'], ['Temporarily Enrolled', 'Officially Enrolled'], true) ? '' : 'disabled' ?>>
                            Create Student Account
                        </button>
                    </form>
                    <div class="small text-muted mt-1">Available once the learner is temporarily or officially enrolled.</div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($credentials): ?>
    <div class="card p-3 mb-3 border-primary">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h5 class="mb-1">Login Details for the Learner</h5>
                <div class="small text-muted">Shown for <?= CREDENTIALS_MINUTES ?> minutes after issuing. Give these to the learner privately.</div>
            </div>
            <div class="d-flex gap-2">
                <?php printButton('Print Account Slip', 'btn btn-primary btn-sm', ['slip' => '1']); ?>
                <form method="post" class="m-0">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
                    <button class="btn btn-outline-secondary btn-sm" name="clear_credentials" value="1">Done</button>
                </form>
            </div>
        </div>
        <div class="row g-3 mt-1">
            <div class="col-md-6"><small class="text-muted d-block">Username</small><strong class="fs-5"><?= e($info['student_lrn']) ?></strong></div>
            <div class="col-md-6"><small class="text-muted d-block">Temporary password</small><strong class="fs-5" style="font-family: monospace;"><?= e($credentials['password']) ?></strong></div>
        </div>
    </div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card p-3 h-100">
            <h6>Missing for Official Enrollment</h6>
            <?php if ($info['enrollment_status'] === 'Officially Enrolled'): ?>
                <span class="badge text-bg-success align-self-start">Officially enrolled</span>
            <?php elseif (!$missing): ?>
                <span class="badge text-bg-success align-self-start">Ready for official enrollment</span>
            <?php else: ?>
                <ul class="small mb-1 ps-3">
                    <?php foreach ($missing as $item): ?><li><?= e($item) ?></li><?php endforeach; ?>
                </ul>
                <div class="small text-muted">
                    <?= $byGuidance
                        ? 'Incoming learner: official enrollment depends on the guidance interview, not on documents. It updates automatically when the Guidance Counselor records the result.'
                        : 'The learner is notified of this list whenever you save a review.' ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card p-3 h-100">
            <h6>Scholarships</h6>
            <div class="small mb-1">4Ps beneficiary: <strong><?= !empty($info['is_4ps_beneficiary']) ? 'Yes' : 'No' ?></strong></div>
            <?php if (!$scholarship['awards']): ?>
                <span class="small text-muted">No scholarship awarded.</span>
            <?php else: ?>
                <?php foreach ($scholarship['awards'] as $aw): ?>
                    <div class="small">
                        <strong><?= e($aw['program_name']) ?></strong> · <?= e($aw['award_status']) ?> · Renewal: <?= e($aw['renewal_eligibility']) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
            <div class="small text-muted mt-1">Handled by the Scholarship Coordinator.</div>
        </div>
    </div>
</div>

<div class="card p-3 mb-3">
    <div class="d-flex justify-content-between align-items-start mb-2">
        <div>
            <h5 class="mb-1">Document Checklist</h5>
            <div class="small text-muted">Files submitted during registration or from the student portal appear automatically.</div>
        </div>
        <div class="text-end">
            <div class="fs-4 fw-bold"><?= $uploadedRequired ?>/<?= $requiredTotal ?></div>
            <div class="small text-muted">required uploaded</div>
        </div>
    </div>
    <div class="progress mb-3" role="progressbar" aria-valuenow="<?= $uploadedPercent ?>" aria-valuemin="0" aria-valuemax="100" style="height:8px">
        <div class="progress-bar bg-success" style="width: <?= $uploadedPercent ?>%"></div>
    </div>

    <div class="list-group list-group-flush">
        <?php foreach ($docs as $d):
            $file = $studentFiles[$d['document_name']] ?? null;
        ?>
            <details class="list-group-item">
                <summary class="d-flex justify-content-between align-items-center gap-2" style="cursor:pointer">
                    <div>
                        <strong><?= e($d['document_name']) ?></strong>
                        <span class="small text-muted">· <?= (int)$d['is_required'] ? 'Required' : 'Optional' ?></span>
                        <div class="small text-muted">
                            Checklist: <?= e($d['verification_status']) ?> · File: <?= $file ? e($file['verification_status']) : 'not uploaded' ?>
                        </div>
                    </div>
                    <span class="btn btn-sm btn-outline-secondary">Manage</span>
                </summary>

                <div class="row g-3 mt-1">
                    <div class="col-lg-5">
                        <?php if ($file): ?>
                            <a class="btn btn-sm btn-outline-primary mb-2" href="../students/student_file.php?id=<?= (int)$file['file_id'] ?>" target="_blank" rel="noopener">Preview file</a>
                            <?php if (preg_match('/\.(jpe?g|png)$/i', $file['file_path'] ?? '')): ?>
                                <div><img class="img-thumbnail" style="max-width:240px;max-height:170px;object-fit:contain"
                                          src="../students/student_file.php?id=<?= (int)$file['file_id'] ?>" alt="<?= e($d['document_name']) ?> preview"></div>
                            <?php endif; ?>
                            <?php if ($isCurrent): ?>
                                <form method="post" class="mt-2">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
                                    <input type="hidden" name="file_id" value="<?= (int)$file['file_id'] ?>">
                                    <label class="form-label small">File review</label>
                                    <select class="form-select form-select-sm mb-2" name="file_status">
                                        <?php foreach (['Pending', 'Accepted', 'Rejected'] as $status): ?>
                                            <option <?= $file['verification_status'] === $status ? 'selected' : '' ?>><?= $status ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input class="form-control form-control-sm mb-2" name="file_note" maxlength="255"
                                           value="<?= e($file['remarks'] ?? '') ?>" placeholder="Remarks (required if rejected)">
                                    <button class="btn btn-sm btn-primary" name="verify_student_file" value="1">Save File Review</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="small text-muted">No file submitted yet.</div>
                        <?php endif; ?>
                    </div>

                    <?php if ($isCurrent): ?>
                        <div class="col-lg-7">
                            <form method="post" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
                                <input type="hidden" name="document_name" value="<?= e($d['document_name']) ?>">
                                <label class="form-label small">Upload or replace (JPG, PNG or PDF, max 5 MB)</label>
                                <input class="form-control form-control-sm mb-2" type="file" name="document" accept=".jpg,.jpeg,.png,.pdf" required>
                                <button class="btn btn-sm btn-outline-primary" name="upload_student_file" value="1">Upload File</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </div>

    <?php if ($isCurrent && $docs && in_array($info['enrollment_status'], OPEN_STATUSES, true)): ?>
        <details class="mt-3">
            <summary class="small fw-semibold text-primary">Update checklist statuses</summary>
            <form method="post" class="mt-3">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Requirement</th><th>Status</th><th>Remarks</th></tr></thead>
                        <tbody>
                            <?php foreach ($docs as $d): $docId = (int)$d['enrollment_document_id']; ?>
                                <tr>
                                    <td><?= e($d['document_name']) ?><?= (int)$d['is_required'] ? ' <span class="small text-muted">· Required</span>' : '' ?></td>
                                    <td>
                                        <select class="form-select form-select-sm" name="verification_status[<?= $docId ?>]">
                                            <?php foreach (CHECKLIST_STATUSES as $st): ?>
                                                <option <?= $d['verification_status'] === $st ? 'selected' : '' ?>
                                                        <?= $st === 'Not Required' && (int)$d['is_required'] ? 'disabled' : '' ?>><?= $st ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input class="form-control form-control-sm" name="remarks[<?= $docId ?>]" maxlength="255" value="<?= e($d['remarks'] ?? '') ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <button class="btn btn-primary btn-sm" name="save_all_requirements" value="1">Save Checklist</button>
            </form>
        </details>
    <?php endif; ?>
</div>

<div class="card p-3 mb-3">
    <div class="d-flex justify-content-between align-items-start">
        <div>
            <h5 class="mb-1">Official Enrollment</h5>
            <div class="small text-muted">
                <?= $byGuidance
                    ? 'Incoming learner: needs a section and a completed guidance interview. Documents are still collected but do not decide this.'
                    : 'Needs a section and every required document accepted (' . $acceptedRequired . '/' . $requiredTotal . ' accepted).' ?>
            </div>
        </div>
        <span class="badge text-bg-<?= $canFinalize ? 'success' : 'secondary' ?>"><?= $info['enrollment_status'] === 'Officially Enrolled' ? 'Done' : ($canFinalize ? 'Ready' : 'Not ready') ?></span>
    </div>

    <?php if ($isCurrent && !$isClosed && $info['enrollment_status'] !== 'Officially Enrolled'): ?>
        <form method="post" class="mt-3" onsubmit="return confirm('Finalize this learner as Officially Enrolled?');">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="enrollment_id" value="<?= $selected ?>">
            <button class="btn btn-success" name="finalize_enrollment" value="1" <?= $canFinalize ? '' : 'disabled' ?>>Finalize Official Enrollment</button>
        </form>
    <?php endif; ?>
</div>

<?php endif; ?>

<?php if ($embedded): ?>
<script src="../assets/portal.js"></script>
<script src="../assets/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php else:
    require 'includes/footer.php';
endif;
