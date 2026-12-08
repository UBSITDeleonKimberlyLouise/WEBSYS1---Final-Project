<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/flash.php';
require_once 'includes/student_context.php';
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
require_once 'classes/StudentFiles.php';

requireRole(['Student']);

<<<<<<< HEAD
const DOCUMENT_BADGES = [
    'Accepted' => 'text-bg-success',
    'Rejected' => 'text-bg-danger',
    'Pending'  => 'text-bg-warning',
];

$student = currentStudent($pdo);
$lrn = (string)$student['student_lrn'];
$files = new StudentFiles($pdo);
$readOnly = ($student['student_status'] ?? 'Active') !== 'Active';
=======
$prep = $pdo->prepare(
    'SELECT student_lrn, student_status, first_name, last_name
     FROM students
     WHERE user_id = ?'
);

$prep->execute([$_SESSION['user_id']]);
$student = $prep->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    http_response_code(404);
    exit('Student profile not found.');
}

$lrn = $student['student_lrn'];

$files = new StudentFiles($pdo);
$msg = '';
$err = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
<<<<<<< HEAD
        if ($readOnly) {
            throw new RuntimeException('Your record is read-only. Please contact the Registrar to update documents.');
        }

        $type = (string)($_POST['document_name'] ?? '');
        $existing = filesByName($files->show_data($lrn))[$type] ?? null;

        if (($existing['verification_status'] ?? '') === 'Accepted') {
            throw new RuntimeException('This document is already verified. Contact the Registrar if it needs to be replaced.');
        }

        $files->save_file($lrn, $type, $_FILES['document'] ?? [], (int)$_SESSION['user_id']);
        flashRedirect('student_requirements.php', 'success', $type . ' uploaded. The Registrar will review it.');
    } catch (RuntimeException $e) {
        flashRedirect('student_requirements.php', 'danger', $e->getMessage());
    } catch (PDOException $e) {
        error_log('Student upload: ' . $e->getMessage());
        flashRedirect('student_requirements.php', 'danger', 'Unable to save the document. Please try again or contact the Registrar.');
    }
}

$enrollment = currentEnrollment($pdo, $lrn);
$uploaded = filesByName($files->show_data($lrn));
$required = requiredDocuments($pdo, $enrollment);
$outstanding = outstandingDocuments($required, $uploaded);
=======
        if (in_array(
            $student['student_status'],
            ['Graduated', 'Transferred', 'Dropped'],
            true
        )) {
            throw new Exception('Your records are read-only.');
        }

        $documentName = trim($_POST['document_name'] ?? '');

        $files->save_file(
            $lrn,
            $documentName,
            $_FILES['document'] ?? [],
            $_SESSION['user_id']
        );

        $msg = 'Document uploaded. Waiting for Registrar verification.';

        try {
            $registrars = $pdo->prepare(
                'SELECT user_id FROM users WHERE role = ?'
            );

            $registrars->execute(['School Registrar']);
            $recipientIds = $registrars->fetchAll(PDO::FETCH_COLUMN);

            $notify = $pdo->prepare(
                'INSERT INTO user_notifications
                    (user_id, title, message, notification_type, related_url, is_read, created_at)
                 VALUES
                    (:user_id, :title, :message, :type, :url, 0, NOW())'
            );

            $studentName = trim(
                $student['first_name'] . ' ' . $student['last_name']
            );

            foreach ($recipientIds as $recipientId) {
                $notify->execute([
                    ':user_id' => (int) $recipientId,
                    ':title' => 'Student Document Submitted',
                    ':message' => $studentName .
                        ' (LRN: ' . $lrn . ') uploaded or replaced: ' .
                        $documentName .
                        '. Please review the submitted document.',
                    ':type' => 'Document Submission',
                    ':url' => 'registration_review.php',
                ]);
            }
        } catch (Throwable $notificationError) {
            error_log(
                'Document notification failed: ' .
                $notificationError->getMessage()
            );
        }
    } catch (Throwable $e) {
        $err = $e instanceof PDOException
            ? 'Unable to save document information in the database. Please check that the student_files table exists and its columns match database/migration_student_files.sql.'
            : $e->getMessage();
    }
}

$rows = $files->show_data($lrn);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
<<<<<<< HEAD
        <h1>My Requirements</h1>
        <p>Upload your enrollment documents and check their verification status.</p>
    </div>
</div>

<?php if ($readOnly): ?>
    <div class="alert alert-secondary">Your record is read-only. Please contact the Registrar to update documents.</div>
<?php elseif ($outstanding): ?>
    <div class="alert alert-warning">
        <strong>Still needed:</strong> <?= e(implode(', ', $outstanding)) ?>.
        You may upload a clear photo or scan below, or hand the original to the Registrar.
    </div>
<?php else: ?>
    <div class="alert alert-success">All required documents have been verified.</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <?php foreach ($files->types() as $type): ?>
        <?php
        $file = $uploaded[$type] ?? null;
        $status = $file['verification_status'] ?? 'Not Submitted';
        $accepted = $status === 'Accepted';
        ?>
        <div class="col-md-6">
            <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2 flex-wrap">
                    <div>
                        <strong><?= e($type) ?></strong>
                        <div class="small text-muted"><?= in_array($type, $required, true) ? 'Required' : 'Optional or submit later' ?></div>
                    </div>
                    <span class="badge <?= DOCUMENT_BADGES[$status] ?? 'text-bg-secondary' ?>"><?= e($status) ?></span>
                </div>

                <?php if ($file): ?>
                    <p class="small mb-2">
                        <span class="text-muted">Registrar remarks:</span>
                        <?= e(trim((string)$file['remarks']) ?: 'None yet') ?>
                    </p>
                    <a class="btn btn-outline-primary btn-sm align-self-start mb-3" target="_blank" rel="noopener"
                       href="student_file.php?id=<?= (int)$file['file_id'] ?>">View file</a>
                <?php endif; ?>

                <div class="mt-auto">
                    <?php if ($accepted): ?>
                        <p class="small text-success mb-0">Verified. Contact the Registrar if a replacement is needed.</p>
                    <?php elseif (!$readOnly): ?>
                        <form method="post" enctype="multipart/form-data" class="d-flex gap-2 flex-wrap">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="document_name" value="<?= e($type) ?>">
                            <input class="form-control form-control-sm flex-grow-1 w-auto" type="file" name="document"
                                   accept=".jpg,.jpeg,.png,.pdf" required aria-label="Choose file for <?= e($type) ?>">
                            <button class="btn btn-primary btn-sm"><?= $file ? 'Re-upload' : 'Upload' ?></button>
                        </form>
                        <p class="small text-muted mt-2 mb-0">JPG, PNG or PDF up to 5 MB. Make sure all text is readable.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
=======
        <h1>My Enrollment Documents</h1>
        <p class="text-muted mb-0">
            View your submitted files and verification status.
        </p>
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

<?php if (!$rows): ?>
    <div class="card p-4 mb-3">
        <p class="text-muted mb-0">No documents uploaded yet.</p>
    </div>
<?php else: ?>
    <div class="row g-3 mb-3">
        <?php foreach ($rows as $row):
            $status = (string) ($row['verification_status'] ?? 'Pending');

            $statusClass = in_array(
                strtolower($status),
                ['verified', 'approved', 'accepted'],
                true
            )
                ? 'text-bg-success'
                : (in_array(
                    strtolower($status),
                    ['rejected', 'declined'],
                    true
                )
                    ? 'text-bg-danger'
                    : 'text-bg-warning');

            $documentType = (string) ($row['document_name'] ?? 'Document');
        ?>
            <div class="col-md-6">
                <div class="card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3 flex-wrap">
                        <div>
                            <div class="text-muted small mb-1">
                                Document type
                            </div>

                            <span
                                class="badge text-bg-primary fs-6"
                                style="white-space:normal;text-align:left;"
                            >
                                <?= e($documentType) ?>
                            </span>
                        </div>

                        <span class="badge <?= $statusClass ?>">
                            <?= e($status) ?>
                        </span>
                    </div>

                    <div class="small text-muted mb-1">
                        Registrar remarks
                    </div>

                    <p class="mb-3">
                        <?= e(
                            trim((string) ($row['remarks'] ?? '')) ?: 'No remarks yet.'
                        ) ?>
                    </p>

                    <div class="mt-auto">
                        <a
                            class="btn btn-outline-primary btn-sm"
                            target="_blank"
                            rel="noopener"
                            href="../students/student_file.php?id=<?= (int) $row['file_id'] ?>"
                        >
                            View file
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!in_array(
    $student['student_status'],
    ['Graduated', 'Transferred', 'Dropped'],
    true
)): ?>
    <div class="card p-3">
        <h5>Upload or Replace Document</h5>

        <form method="post" enctype="multipart/form-data">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>"
            >

            <div class="row g-2">
                <div class="col-md-5">
                    <label class="form-label">Document Type</label>

                    <select
                        class="form-select"
                        name="document_name"
                        required
                    >
                        <?php foreach ($files->types() as $type): ?>
                            <option value="<?= e($type) ?>">
                                <?= e($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-5">
                    <label class="form-label">
                        Choose JPG, PNG or PDF (max 5 MB)
                    </label>

                    <input
                        class="form-control"
                        type="file"
                        name="document"
                        accept=".jpg,.jpeg,.png,.pdf"
                        required
                    >
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button
                        class="btn btn-primary w-100"
                        type="submit"
                    >
                        Upload
                    </button>
                </div>
            </div>
        </form>
    </div>
<?php endif; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

<?php require 'includes/footer.php'; ?>
