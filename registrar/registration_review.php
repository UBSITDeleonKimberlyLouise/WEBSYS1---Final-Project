<?php
<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/flash.php';
require_once 'includes/enrollment_helpers.php';

requireRole(['School Registrar', 'System Administrator']);

const REVIEW_STATUSES = ['For Verification', 'Approved', 'Rejected'];
const MANDATORY_DOCUMENTS = ['SF9 / Report Card', 'PSA Birth Certificate'];

const STUDENT_COLUMNS = [
    'psa_birth_certificate_no', 'last_name', 'first_name', 'middle_name', 'extension_name',
    'birth_date', 'sex', 'place_of_birth', 'religion', 'mother_tongue',
    'is_ip_member', 'is_4ps_beneficiary',
    'current_house_no', 'current_street_sitio', 'current_barangay', 'current_municipality',
    'current_province', 'current_zip_code', 'permanent_same_as_current',
    'permanent_house_no', 'permanent_street_sitio', 'permanent_barangay', 'permanent_municipality',
    'permanent_province', 'permanent_zip_code',
    'father_first_name', 'father_middle_name', 'father_last_name', 'father_contact_number',
    'mother_maiden_first_name', 'mother_maiden_middle_name', 'mother_maiden_last_name', 'mother_contact_number',
    'guardian_first_name', 'guardian_middle_name', 'guardian_last_name', 'guardian_contact_number',
    'student_email', 'student_contact_number',
    'parent_guardian_name', 'parent_guardian_relationship', 'parent_guardian_contact', 'parent_guardian_email',
    'previous_school', 'last_grade_completed', 'last_school_year_attended',
    'health_conditions', 'current_medications', 'special_medical_concerns',
    'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number',
];

const APPLICATION_KEY_FOR = [
    'health_conditions'            => 'medical_conditions',
    'parent_guardian_name'         => 'parent_name',
    'parent_guardian_relationship' => 'parent_relationship',
    'parent_guardian_contact'      => 'parent_contact',
    'parent_guardian_email'        => 'parent_email',
];

const HIDDEN_DATA_KEYS = [
    'privacy_consent', 'privacy_consent_signed_by', 'privacy_consent_signer_role',
    'privacy_consent_signed_at', 'guidance_interview_required',
];

function studentValuesFrom(array $data): array
{
    $sameAddress = array_key_exists('permanent_same_as_current', $data)
        ? !empty($data['permanent_same_as_current'])
        : true;

    $values = [];
    foreach (STUDENT_COLUMNS as $column) {
        $value = $data[APPLICATION_KEY_FOR[$column] ?? $column] ?? null;

        if ($sameAddress && str_starts_with($column, 'permanent_') && $column !== 'permanent_same_as_current') {
            $value = $data['current_' . substr($column, 10)] ?? null;
        }
        if (in_array($column, ['is_ip_member', 'is_4ps_beneficiary'], true)) {
            $value = !empty($value) && $value !== 'No' ? 1 : 0;
        }
        if ($column === 'permanent_same_as_current') {
            $value = $sameAddress ? 1 : 0;
        }

        $values[$column] = $value === '' ? null : $value;
    }

    return $values;
}

function documentStatuses(PDO $pdo, string $lrn): array
{
    $q = $pdo->prepare(
        "SELECT document_name, verification_status FROM student_files
         WHERE student_lrn = ? AND file_path IS NOT NULL AND file_path <> ''"
    );
    $q->execute([$lrn]);

    return array_column($q->fetchAll(PDO::FETCH_ASSOC), 'verification_status', 'document_name');
}

function missingMandatoryDocuments(array $statuses): array
{
    return array_values(array_filter(
        MANDATORY_DOCUMENTS,
        static fn($doc) => !isset($statuses[$doc]) || $statuses[$doc] === 'Rejected'
    ));
}

function fieldLabel(string $key): string
{
    return ucwords(str_replace('_', ' ', $key));
}

$search = trim((string)($_GET['q'] ?? ''));
$status = $_GET['status'] ?? 'For Verification';
if ($status !== 'All' && !in_array($status, REVIEW_STATUSES, true)) {
    $status = 'For Verification';
}
$page = max(1, min(100000, (int)($_GET['page'] ?? 1)));
$returnUrl = currentPageUrl(['q', 'status', 'page']);
=======

requireRole(['School Registrar', 'System Administrator']);

$msg = '';
$err = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

<<<<<<< HEAD
    $id = (int)($_POST['application_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $notes = trim((string)($_POST['registrar_notes'] ?? ''));

    try {
        if (mb_strlen($notes) > 1000) {
            throw new RuntimeException('Registrar notes are limited to 1,000 characters.');
        }

        $pdo->beginTransaction();

        $q = $pdo->prepare(
            "SELECT * FROM student_registration_applications
             WHERE application_id = ? AND application_status = 'For Verification'
             FOR UPDATE"
        );
        $q->execute([$id]);
        $application = $q->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new RuntimeException('Application not found or already reviewed.');
        }

        if ($action === 'reject') {
            if ($notes === '') {
                throw new RuntimeException('Enter the reason for rejecting this registration in Registrar Notes.');
=======
    try {
        $id = (int)($_POST['application_id'] ?? 0);
        $action = $_POST['action'] ?? '';
        $notes = trim($_POST['registrar_notes'] ?? '');

        $q = $pdo->prepare(
            "SELECT *
             FROM student_registration_applications
             WHERE application_id = ?
               AND application_status = 'For Verification'"
        );
        $q->execute([$id]);

        $a = $q->fetch();

        if (!$a) {
            throw new Exception('Application not found or already reviewed.');
        }

        if ($action === 'reject') {
            $q = $pdo->prepare(
                "UPDATE student_registration_applications
                 SET application_status = 'Rejected',
                     registrar_notes = ?,
                     reviewed_by = ?,
                     reviewed_at = NOW()
                 WHERE application_id = ?"
            );

            $q->execute([
                $notes,
                $_SESSION['user_id'],
                $id
            ]);

            $msg = 'Application rejected.';

        } elseif ($action === 'approve') {
            $d = json_decode($a['application_data'], true);

            if (!is_array($d)) {
                throw new Exception('The submitted registration data is invalid.');
            }

            foreach (['first_name', 'last_name', 'birth_date', 'sex'] as $required) {
                if (empty($d[$required])) {
                    throw new Exception(
                        'Required application information is missing: ' . $required
                    );
                }
            }

            $pdo->beginTransaction();

            $existing = $pdo->prepare(
                'SELECT student_lrn
                 FROM students
                 WHERE student_lrn = ?
                 FOR UPDATE'
            );
            $existing->execute([$a['student_lrn']]);

            $columns = [
                'psa_birth_certificate_no',
                'last_name',
                'first_name',
                'middle_name',
                'extension_name',
                'birth_date',
                'sex',
                'place_of_birth',
                'religion',
                'mother_tongue',
                'is_ip_member',
                'is_4ps_beneficiary',
                'current_house_no',
                'current_street_sitio',
                'current_barangay',
                'current_municipality',
                'current_province',
                'current_zip_code',
                'permanent_same_as_current',
                'permanent_house_no',
                'permanent_street_sitio',
                'permanent_barangay',
                'permanent_municipality',
                'permanent_province',
                'permanent_zip_code',
                'father_first_name',
                'father_middle_name',
                'father_last_name',
                'father_contact_number',
                'mother_maiden_first_name',
                'mother_maiden_middle_name',
                'mother_maiden_last_name',
                'mother_contact_number',
                'guardian_first_name',
                'guardian_middle_name',
                'guardian_last_name',
                'guardian_contact_number',
                'student_email',
                'student_contact_number',
                'parent_guardian_name',
                'parent_guardian_relationship',
                'parent_guardian_contact',
                'parent_guardian_email',
                'previous_school',
                'last_grade_completed',
                'last_school_year_attended',
                'health_conditions',
                'current_medications',
                'special_medical_concerns',
                'emergency_contact_name',
                'emergency_contact_relationship',
                'emergency_contact_number'
            ];

            $values = [];

            foreach ($columns as $c) {
                $v = $d[$c] ?? null;

                if ($c === 'health_conditions') {
                    $v = $d['medical_conditions'] ?? null;
                }

                if (
                    str_starts_with($c, 'permanent_') &&
                    $c !== 'permanent_same_as_current' &&
                    !empty($d['permanent_same_as_current'])
                ) {
                    $suffix = substr($c, 10);
                    $v = $d['current_' . $suffix] ?? null;
                }

                if ($c === 'parent_guardian_name') {
                    $v = $d['parent_name'] ?? null;
                }

                if ($c === 'parent_guardian_relationship') {
                    $v = $d['parent_relationship'] ?? null;
                }

                if ($c === 'parent_guardian_contact') {
                    $v = $d['parent_contact'] ?? null;
                }

                if ($c === 'parent_guardian_email') {
                    $v = $d['parent_email'] ?? null;
                }

                if (in_array($c, ['is_ip_member', 'is_4ps_beneficiary'], true)) {
                    $v = !empty($v) ? 1 : 0;
                }

                if ($c === 'permanent_same_as_current') {
                    $v = array_key_exists($c, $d)
                        ? (!empty($d[$c]) ? 1 : 0)
                        : 1;
                }

                $values[] = $v === '' ? null : $v;
            }

            if (!$existing->fetch()) {
                $cols = array_merge(['student_lrn'], $columns);
                $vals = array_merge([$a['student_lrn']], $values);

                $sql = 'INSERT INTO students(' .
                    implode(',', $cols) .
                    ') VALUES(' .
                    implode(',', array_fill(0, count($cols), '?')) .
                    ')';

                $pdo->prepare($sql)->execute($vals);

            } else {
                $sets = [];
                $updateValues = [];

                foreach ($columns as $i => $c) {
                    $v = $values[$i];

                    if ($v !== null && $v !== '') {
                        $sets[] = "$c=?";
                        $updateValues[] = $v;
                    }
                }

                if ($sets) {
                    $updateValues[] = $a['student_lrn'];

                    $pdo->prepare(
                        'UPDATE students
                         SET ' . implode(',', $sets) . '
                         WHERE student_lrn = ?'
                    )->execute($updateValues);
                }
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            }

            $pdo->prepare(
                "UPDATE student_registration_applications
<<<<<<< HEAD
                 SET application_status = 'Rejected', registrar_notes = ?, reviewed_by = ?, reviewed_at = NOW()
                 WHERE application_id = ?"
            )->execute([$notes, $_SESSION['user_id'], $id]);

            $pdo->commit();
            flashRedirect($returnUrl, 'success', 'Registration rejected.');
        }

        if ($action !== 'approve') {
            throw new RuntimeException('Invalid action.');
        }

        $data = json_decode((string)$application['application_data'], true);
        if (!is_array($data)) {
            throw new RuntimeException('The submitted registration data is invalid.');
        }

        foreach (['first_name', 'last_name', 'birth_date', 'sex'] as $required) {
            if (empty($data[$required])) {
                throw new RuntimeException('Required information is missing: ' . fieldLabel($required) . '.');
            }
        }

        $lrn = (string)$application['student_lrn'];
        if (!preg_match('/^\d{12}$/D', $lrn)) {
            throw new RuntimeException('Invalid LRN.');
        }

        $exists = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_lrn = ? FOR UPDATE');
        $exists->execute([$lrn]);
        if ($exists->fetchColumn()) {
            throw new RuntimeException(
                'This LRN already has a student record. Registration is only for learners with no existing record; '
                . 'reject this application and process the learner through Re-enrollment or Enrollment Management.'
            );
        }

        if (empty($data['privacy_consent'])) {
            throw new RuntimeException('This registration has no signed Data Privacy Consent. Ask the parent or guardian to register again.');
        }

        $missing = missingMandatoryDocuments(documentStatuses($pdo, $lrn));
        if ($missing) {
            throw new RuntimeException(
                'Missing or rejected mandatory document(s): ' . implode(', ', $missing)
                . '. Upload them under View / Upload Documents before approving.'
            );
        }

        $values = studentValuesFrom($data);
        $columns = array_merge(['student_lrn'], array_keys($values));
        $pdo->prepare(
            'INSERT INTO students (' . implode(', ', $columns) . ')
             VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')'
        )->execute(array_merge([$lrn], array_values($values)));

        $pdo->prepare(
            "UPDATE student_registration_applications
             SET application_status = 'Approved', registrar_notes = ?, reviewed_by = ?, reviewed_at = NOW()
             WHERE application_id = ?"
        )->execute([$notes, $_SESSION['user_id'], $id]);

        $pdo->commit();

        $guidance = guidanceStatusFor((string)$application['enrollment_category']) === 'Pending'
            ? ' A guidance interview will be required once the learner is enrolled.'
            : '';

        flashRedirect(
            $returnUrl,
            'success',
            'Registration approved and student profile created. The learner is now in Prospective Enrollees, ready for sectioning.' . $guidance
        );
=======
                 SET application_status = 'Approved',
                     registrar_notes = ?,
                     reviewed_by = ?,
                     reviewed_at = NOW()
                 WHERE application_id = ?"
            )->execute([
                $notes,
                $_SESSION['user_id'],
                $id
            ]);

            $pdo->commit();

            $msg = 'Application approved. Student profile saved. Continue to Enrollment Management.';

        } else {
            throw new Exception('Invalid action.');
        }

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
<<<<<<< HEAD
        if ($e instanceof PDOException) {
            error_log('Registration review failed: ' . $e->getMessage());
        }

        flashRedirect(
            $returnUrl,
            'danger',
            $e instanceof PDOException ? 'Unable to save the review. Please try again.' : $e->getMessage()
        );
    }
}

$where = [];
$params = [];

if ($status !== 'All') {
    $where[] = 'application_status = ?';
    $params[] = $status;
}

if ($search !== '') {
    $where[] = "(student_lrn LIKE ?
        OR CONCAT_WS(' ', JSON_UNQUOTE(JSON_EXTRACT(application_data, '$.first_name')), JSON_UNQUOTE(JSON_EXTRACT(application_data, '$.last_name'))) LIKE ?
        OR CONCAT_WS(' ', JSON_UNQUOTE(JSON_EXTRACT(application_data, '$.last_name')), JSON_UNQUOTE(JSON_EXTRACT(application_data, '$.first_name'))) LIKE ?)";
    array_push($params, ...array_fill(0, 3, '%' . $search . '%'));
}

$offset = ($page - 1) * 25;
$q = $pdo->prepare(
    'SELECT * FROM student_registration_applications'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY FIELD(application_status, 'For Verification', 'Approved', 'Rejected'), submitted_at DESC
        LIMIT 26 OFFSET $offset"
);
$q->execute($params);
$rows = $q->fetchAll(PDO::FETCH_ASSOC);
$hasNext = count($rows) > 25;
$rows = array_slice($rows, 0, 25);

$counts = array_fill_keys(REVIEW_STATUSES, 0);
foreach ($pdo->query('SELECT application_status, COUNT(*) AS total FROM student_registration_applications GROUP BY application_status') as $c) {
    $counts[$c['application_status']] = (int)$c['total'];
}

$statusBadge = ['For Verification' => 'text-bg-warning', 'Approved' => 'text-bg-success', 'Rejected' => 'text-bg-danger'];
$docBadge = ['Accepted' => 'text-bg-success', 'Pending' => 'text-bg-warning', 'Rejected' => 'text-bg-danger'];

require 'includes/header.php';
=======

        $err = $e instanceof PDOException
            ? 'Database error: ' . ($e->errorInfo[2] ?? $e->getMessage())
            : $e->getMessage();
    }
}

$search = trim($_GET['lrn'] ?? '');

$sql = "SELECT * FROM student_registration_applications WHERE application_status = 'For Verification'";
$params = [];

if ($search !== '') {
    $sql .= ' AND student_lrn LIKE ?';
    $params[] = '%' . $search . '%';
}

$sql .= ' ORDER BY submitted_at DESC';

$q = $pdo->prepare($sql);
$q->execute($params);

$rows = $q->fetchAll();

require 'includes/header.php';

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
?>

<div class="page-heading">
    <div>
        <h1>Review Parent Registrations</h1>
<<<<<<< HEAD
        <p>Step 2 of enrollment: verify new learners' registrations. Approved learners move to Prospective Enrollees for sectioning.</p>
    </div>
</div>

<?php renderFlash(); ?>

<div class="card p-3 mb-3">
    <ul class="nav nav-pills mb-3">
        <?php foreach (array_merge(REVIEW_STATUSES, ['All']) as $tab): ?>
            <li class="nav-item">
                <a class="nav-link <?= $status === $tab ? 'active' : '' ?>"
                   href="?<?= e(http_build_query(['status' => $tab, 'q' => $search])) ?>">
                    <?= e($tab) ?>
                    <?php if ($tab !== 'All'): ?>
                        <span class="badge text-bg-light ms-1"><?= $counts[$tab] ?></span>
                    <?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <form method="get" class="row g-2">
        <input type="hidden" name="status" value="<?= e($status) ?>">
        <div class="col-md-8">
            <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search by learner name or LRN" maxlength="100">
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button class="btn btn-primary">Search</button>
            <a class="btn btn-outline-secondary" href="?<?= e(http_build_query(['status' => $status])) ?>">Clear</a>
        </div>
=======
    </div>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success">
        <?= e($msg) ?>
    </div>
<?php endif; ?>

<?php if ($err): ?>
    <div class="alert alert-danger">
        <?= e($err) ?>
    </div>
<?php endif; ?>

<div class="card p-3 mb-3">
    <form method="get" class="row g-2">

        <div class="col-md-8">
            <label class="form-label">Search by LRN</label>

            <input
                class="form-control"
                name="lrn"
                value="<?= e($search) ?>"
                placeholder="Enter full or partial 12-digit LRN"
            >
        </div>

        <div class="col-auto d-flex align-items-end">
            <button class="btn btn-primary">
                Search
            </button>

            <a
                class="btn btn-outline-secondary ms-2"
                href="../registrar/registration_review.php"
            >
                Clear
            </a>
        </div>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    </form>
</div>

<?php if (!$rows): ?>
    <div class="alert alert-info">
<<<<<<< HEAD
        <?= $status === 'For Verification' && $search === '' ? 'No registrations are waiting for review.' : 'No registrations found.' ?>
    </div>
<?php endif; ?>

<?php foreach ($rows as $r):
    $data = json_decode((string)$r['application_data'], true) ?: [];
    $docs = documentStatuses($pdo, $r['student_lrn']);
    $missing = missingMandatoryDocuments($docs);
    $hasConsent = !empty($data['privacy_consent']);
    $needsInterview = guidanceStatusFor((string)$r['enrollment_category']) === 'Pending';
    $isOpen = $r['application_status'] === 'For Verification';
?>
    <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
                <h5 class="mb-1"><?= e(($data['last_name'] ?? '') . ', ' . ($data['first_name'] ?? '') . ' ' . ($data['middle_name'] ?? '')) ?></h5>
                <div class="small text-muted">
                    LRN <strong><?= e($r['student_lrn']) ?></strong>
                    · <?= e($r['enrollment_category']) ?>
                    · Last grade completed: <?= e($data['last_grade_completed'] ?? '—') ?>
                    · Submitted <?= e($r['submitted_at']) ?>
                </div>
            </div>
            <span class="badge <?= $statusBadge[$r['application_status']] ?? 'text-bg-secondary' ?> align-self-start">
=======
        No registration applications found.
    </div>
<?php endif; ?>

<?php foreach ($rows as $i => $r): ?>

    <?php
    $d = json_decode($r['application_data'], true) ?: [];
    ?>

    <div class="card p-3 mb-3">

        <div class="d-flex justify-content-between flex-wrap">
            <h5>
                <?= ($i + 1) ?>.
                <?= e(($d['last_name'] ?? '') . ', ' . ($d['first_name'] ?? '')) ?>
            </h5>

            <span class="badge text-bg-secondary">
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                <?= e($r['application_status']) ?>
            </span>
        </div>

<<<<<<< HEAD
        <div class="d-flex flex-wrap gap-2 my-3">
            <?php foreach (MANDATORY_DOCUMENTS as $doc): ?>
                <span class="badge <?= isset($docs[$doc]) ? ($docBadge[$docs[$doc]] ?? 'text-bg-secondary') : 'text-bg-danger' ?>">
                    <?= e($doc) ?>: <?= e($docs[$doc] ?? 'Not uploaded') ?>
                </span>
            <?php endforeach; ?>
            <span class="badge <?= $hasConsent ? 'text-bg-success' : 'text-bg-danger' ?>">
                Data Privacy Consent: <?= $hasConsent ? 'Signed' : 'Missing' ?>
            </span>
            <span class="badge <?= $needsInterview ? 'text-bg-info' : 'text-bg-light' ?>">
                Guidance interview: <?= $needsInterview ? 'Required' : 'Not required' ?>
            </span>
        </div>

        <?php if ($hasConsent): ?>
            <p class="small text-muted mb-2">
                Consent signed by <?= e($data['privacy_consent_signed_by'] ?? '—') ?>
                (<?= e($data['privacy_consent_signer_role'] ?? '—') ?>) on <?= e($data['privacy_consent_signed_at'] ?? '—') ?>.
            </p>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2 mb-2">
            <a class="btn btn-sm btn-outline-primary" href="registration_files.php?lrn=<?= urlencode($r['student_lrn']) ?>">
                View / Upload Documents
            </a>
        </div>

        <details>
            <summary class="small fw-semibold text-primary">View complete submitted information</summary>
            <div class="row g-2 mt-2">
                <?php foreach ($data as $key => $value):
                    if ($value === '' || $value === null || in_array($key, HIDDEN_DATA_KEYS, true)) {
                        continue;
                    }
                ?>
                    <div class="col-md-4">
                        <small class="text-muted d-block"><?= e(fieldLabel((string)$key)) ?></small>
                        <?= e(is_array($value) ? implode(', ', $value) : $value) ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>

        <?php if ($isOpen): ?>
            <form method="post" class="mt-3">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="application_id" value="<?= (int)$r['application_id'] ?>">

                <label class="form-label" for="notes<?= (int)$r['application_id'] ?>">Registrar notes <span class="text-muted small">(required when rejecting)</span></label>
                <textarea class="form-control mb-2" id="notes<?= (int)$r['application_id'] ?>" name="registrar_notes" rows="2" maxlength="1000"><?= e($r['registrar_notes'] ?? '') ?></textarea>

                <?php if ($missing || !$hasConsent): ?>
                    <div class="small text-danger mb-2">
                        Cannot approve yet:
                        <?= e(implode('; ', array_filter([
                            $missing ? 'upload ' . implode(' and ', $missing) : '',
                            $hasConsent ? '' : 'Data Privacy Consent is missing',
                        ]))) ?>.
                    </div>
                <?php endif; ?>

                <button class="btn btn-success" name="action" value="approve"
                        <?= $missing || !$hasConsent ? 'disabled' : '' ?>
                        onclick="return confirm('Approve this registration and create the student profile?')">
                    Approve &amp; Create Profile
                </button>
                <button class="btn btn-outline-danger" name="action" value="reject"
                        onclick="return confirm('Reject this registration?')">
                    Reject
                </button>
            </form>
        <?php elseif ($r['registrar_notes']): ?>
            <p class="small mt-2 mb-0">Registrar notes: <?= e($r['registrar_notes']) ?></p>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<nav class="d-flex gap-2 align-items-center mb-3">
    <?php if ($page > 1): ?>
        <a class="btn btn-outline-secondary" href="?<?= e(http_build_query(['status' => $status, 'q' => $search, 'page' => $page - 1])) ?>">Previous</a>
    <?php endif; ?>
    <span>Page <?= $page ?></span>
    <?php if ($hasNext): ?>
        <a class="btn btn-outline-primary" href="?<?= e(http_build_query(['status' => $status, 'q' => $search, 'page' => $page + 1])) ?>">Next</a>
    <?php endif; ?>
</nav>

=======
        <p class="mb-2">
            <a
                class="btn btn-sm btn-outline-primary"
                href="../registrar/registration_files.php?lrn=<?= urlencode($r['student_lrn']) ?>"
            >
                View / Upload Documents
            </a>
        </p>

        <p class="small text-muted mb-2">
            LRN: <strong><?= e($r['student_lrn']) ?></strong>
            · <?= e($r['enrollment_category']) ?>
            · <?= e($r['submitted_at']) ?>
        </p>

        <details>
            <summary>View complete submitted information</summary>

            <div class="row g-2 mt-2">

                <?php foreach ($d as $k => $v): ?>

                    <?php
                    if ($v === '' || $v === null) {
                        continue;
                    }
                    ?>

                    <div class="col-md-4">
                        <small class="text-muted d-block">
                            <?= e(ucwords(str_replace('_', ' ', $k))) ?>
                        </small>

                        <?= e(is_array($v) ? implode(', ', $v) : $v) ?>
                    </div>

                <?php endforeach; ?>

            </div>
        </details>

        <?php if ($r['application_status'] === 'For Verification'): ?>

            <form method="post" class="mt-3">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrfToken()) ?>"
                >

                <input
                    type="hidden"
                    name="application_id"
                    value="<?= $r['application_id'] ?>"
                >

                <label class="form-label">
                    Registrar Notes
                </label>

                <textarea
                    class="form-control mb-2"
                    name="registrar_notes"
                    rows="2"
                ><?= e($r['registrar_notes'] ?? '') ?></textarea>

                <button
                    class="btn btn-success"
                    name="action"
                    value="approve"
                    onclick="return confirm('Approve this registration?')"
                >
                    Approve & Create Profile
                </button>

                <button
                    class="btn btn-outline-danger"
                    name="action"
                    value="reject"
                    onclick="return confirm('Reject this application?')"
                >
                    Reject
                </button>

            </form>

        <?php elseif ($r['registrar_notes']): ?>

            <p class="small mt-2 mb-0">
                Note: <?= e($r['registrar_notes']) ?>
            </p>

        <?php endif; ?>

    </div>

<?php endforeach; ?>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php require 'includes/footer.php'; ?>
