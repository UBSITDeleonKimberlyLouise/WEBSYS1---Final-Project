<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/student_context.php';
require_once 'classes/StudentFiles.php';

requireRole(['Student']);

const DOCUMENT_BADGES = [
    'Accepted' => 'text-bg-success',
    'Rejected' => 'text-bg-danger',
    'Pending'  => 'text-bg-warning',
];

$student = currentStudent($pdo);
$lrn = (string)$student['student_lrn'];
$files = new StudentFiles($pdo);
$readOnly = ($student['student_status'] ?? 'Active') !== 'Active';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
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

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Enrollment Requirements</h1>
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

<?php require 'includes/footer.php'; ?>
