<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/scholarship_helpers.php';
require_once 'scholarship/scholarship_files.php';

requireRole(['Student']);

$q = $pdo->prepare('SELECT student_lrn, student_status, first_name, last_name FROM students WHERE user_id = ?');
$q->execute([$_SESSION['user_id']]);
$student = $q->fetch(PDO::FETCH_ASSOC);
if (!$student) {
    http_response_code(404);
    exit('Student profile not found.');
}
$lrn = $student['student_lrn'];

function fetchOne(PDO $pdo, string $sql, array $params = []): ?array
{
    $q = $pdo->prepare($sql);
    $q->execute($params);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function fetchAllRows(PDO $pdo, string $sql, array $params = []): array
{
    $q = $pdo->prepare($sql);
    $q->execute($params);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $saved = [];

    try {
        if ($student['student_status'] !== 'Active') {
            throw new RuntimeException('Your account is read-only.');
        }
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'apply') {
            $program = fetchOne($pdo, "SELECT * FROM scholarship_programs WHERE program_id = ? AND application_method = 'School Managed'", [(int)($_POST['program_id'] ?? 0)]);
            if (!$program) {
                throw new RuntimeException('This scholarship is not open for application.');
            }
            if (hasApplied($pdo, $lrn, (int)$program['program_id'])) {
                throw new RuntimeException('You already applied for this scholarship.');
            }
            $eligibility = applicationEligibility($pdo, $lrn, $program);
            if (!$eligibility['eligible']) {
                throw new RuntimeException('You cannot apply yet: ' . implode(' ', $eligibility['reasons']));
            }

            $docNames = scholarshipDocNames($program['required_documents']);
            $uploads = $docNames ? scholarshipMatchUploads($docNames, $_FILES['docs'] ?? []) : [];
            try {
                foreach ($uploads as $i => $file) {
                    $saved[$i] = scholarshipUpload($lrn, $file);
                }
                $pdo->beginTransaction();
                $pdo->prepare('SELECT program_id FROM scholarship_programs WHERE program_id = ? FOR UPDATE')->execute([$program['program_id']]);
                if (hasApplied($pdo, $lrn, (int)$program['program_id'])) {
                    throw new RuntimeException('You already applied for this scholarship.');
                }
                $pdo->prepare("INSERT INTO scholarship_applications (program_id, student_lrn, application_date, application_status) VALUES (?, ?, CURDATE(), 'Pending')")
                    ->execute([$program['program_id'], $lrn]);
                $appId = (int)$pdo->lastInsertId();
                $insert = $pdo->prepare("INSERT INTO scholarship_application_documents (application_id, document_name, file_path, verification_status) VALUES (?, ?, ?, 'Pending')");
                foreach ($uploads as $i => $file) {
                    $insert->execute([$appId, mb_substr(pathinfo(basename(str_replace(chr(92), '/', (string)$file['name'])), PATHINFO_FILENAME), 0, 120) ?: 'Document ' . ($i + 1), $saved[$i]]);
                }
                notifyRole($pdo, 'Scholarship Coordinator', 'New scholarship application',
                    trim($student['first_name'] . ' ' . $student['last_name']) . ' (LRN ' . $lrn . ') applied for ' . $program['program_name'] . '.',
                    '../scholarship/scholarship.php?view=applications&open=' . $appId);
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($saved as $path) {
                    scholarshipDeleteFile($path);
                }
                throw $ex;
            }
            flashRedirect('student_scholarships.php', 'success', 'Application submitted. The Scholarship Coordinator will verify your documents, and you will be notified of the result.');
        }

        if ($action === 'replace_document') {
            $doc = fetchOne($pdo,
                'SELECT d.*, a.application_status FROM scholarship_application_documents d
                 JOIN scholarship_applications a ON a.application_id = d.application_id
                 WHERE d.application_document_id = ? AND a.student_lrn = ?',
                [(int)($_POST['application_document_id'] ?? 0), $lrn]);
            if (!$doc || scholarshipFinalStatus($doc['application_status']) || $doc['verification_status'] === 'Accepted'
                || ($doc['file_path'] && $doc['verification_status'] !== 'Rejected')) {
                throw new RuntimeException('This document can no longer be replaced.');
            }
            $path = scholarshipUpload($lrn, $_FILES['document'] ?? []);
            $update = $pdo->prepare("UPDATE scholarship_application_documents SET file_path = ?, verification_status = 'Pending', remarks = NULL, verified_by = NULL, verified_at = NULL WHERE application_document_id = ?");
            $update->execute([$path, $doc['application_document_id']]);
            scholarshipDeleteFile($doc['file_path']);
            notifyRole($pdo, 'Scholarship Coordinator', 'Scholarship document re-uploaded',
                trim($student['first_name'] . ' ' . $student['last_name']) . ' uploaded a new ' . $doc['document_name'] . '.',
                '../scholarship/scholarship.php?view=applications&open=' . (int)$doc['application_id']);
            flashRedirect('student_scholarships.php', 'success', 'Document uploaded. Waiting for verification.');
        }

        if ($action === 'withdraw') {
            $q = $pdo->prepare("UPDATE scholarship_applications SET application_status = 'Withdrawn' WHERE application_id = ? AND student_lrn = ? AND application_status IN ('Pending', 'For Verification', 'Verified', 'Submitted to Provider')");
            $q->execute([(int)($_POST['application_id'] ?? 0), $lrn]);
            if (!$q->rowCount()) {
                throw new RuntimeException('This application can no longer be withdrawn.');
            }
            flashRedirect('student_scholarships.php', 'success', 'Application withdrawn.');
        }

        throw new RuntimeException('Unknown action.');
    } catch (Throwable $e) {
        if ($e instanceof PDOException) {
            error_log('Student scholarship action failed: ' . $e->getMessage());
        }
        flashRedirect('student_scholarships.php', 'danger', $e instanceof PDOException ? 'Unable to save your scholarship application. Please try again.' : $e->getMessage());
    }
}

$awards = awardRows($pdo, null, $lrn);
$myApps = fetchAllRows($pdo, 'SELECT a.*, p.program_name FROM scholarship_applications a JOIN scholarship_programs p ON p.program_id = a.program_id WHERE a.student_lrn = ? ORDER BY a.application_id DESC', [$lrn]);
$applied = array_column($myApps, 'application_status', 'program_id');
$programs = fetchAllRows($pdo,
    "SELECT p.*, pr.provider_name FROM scholarship_programs p JOIN scholarship_providers pr ON pr.provider_id = p.provider_id
     WHERE p.program_status = 'Published' ORDER BY p.application_deadline IS NULL, p.application_deadline, p.program_name");
$programs = array_values(array_filter($programs, static fn($p) => !isset($applied[$p['program_id']])));
$badge = static fn(string $s): string => ['Approved' => 'success', 'Accepted' => 'success', 'Verified' => 'info', 'Rejected' => 'danger', 'Withdrawn' => 'dark', 'Submitted to Provider' => 'primary', 'Eligible' => 'success', 'Not Eligible' => 'danger', 'Not Applicable' => 'secondary'][$s] ?? 'warning';

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Scholarships</h1>
        <p>See which scholarships you can apply for, track your applications, and check whether you can renew.</p>
    </div>
</div>

<div class="card p-3 mb-3">
    <h5>My Scholarships</h5>
    <?php if (!$awards): ?>
        <p class="text-muted mb-0">You have no approved scholarship yet.</p>
    <?php endif; ?>
    <?php foreach ($awards as $aw):
        $dist = fetchAllRows($pdo, 'SELECT * FROM assistance_distributions WHERE award_id = ? ORDER BY distribution_date DESC', [$aw['award_id']]);
    ?>
        <div class="border rounded p-3 mb-2">
            <div class="d-flex justify-content-between flex-wrap gap-2">
                <div>
                    <strong><?= e($aw['program_name']) ?></strong>
                    <div class="small text-muted">Since <?= e($aw['award_start_date'] ? date('F j, Y', strtotime($aw['award_start_date'])) : '—') ?></div>
                </div>
                <div>
                    <span class="badge text-bg-primary"><?= e($aw['award_status']) ?></span>
                    <span class="badge text-bg-<?= $badge($aw['renewal_eligibility']) ?>">Renewal: <?= e($aw['renewal_eligibility']) ?></span>
                </div>
            </div>
            <p class="small mt-2 mb-1">
                <?= match ($aw['renewal_eligibility']) {
                    'Eligible'       => 'You are eligible to renew this scholarship. ',
                    'Not Eligible'   => 'You are not eligible to renew this scholarship. ',
                    'Not Applicable' => '',
                    default          => 'Renewal eligibility is checked after the school year\'s final results. ',
                } ?><?= e((string)$aw['renewal_note']) ?>
            </p>
            <?php if ($aw['academic_performance_remarks']): ?><p class="small mb-1"><span class="text-muted">Coordinator notes:</span> <?= e($aw['academic_performance_remarks']) ?></p><?php endif; ?>
            <?php if ($dist): ?>
                <div class="small mt-2"><strong>Assistance received</strong></div>
                <ul class="small mb-0 ps-3">
                    <?php foreach ($dist as $d): ?>
                        <li><?= e(date('M j, Y', strtotime($d['distribution_date'])) . ' · ' . $d['assistance_description'] . ($d['quantity_or_coverage'] ? ' (' . $d['quantity_or_coverage'] . ')' : '')) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="card p-3 mb-3">
    <h5>My Applications <span class="badge text-bg-secondary"><?= count($myApps) ?></span></h5>
    <?php if (!$myApps): ?><p class="text-muted mb-0">You have not applied for any scholarship yet.</p><?php endif; ?>
    <?php foreach ($myApps as $a):
        $docs = fetchAllRows($pdo, 'SELECT * FROM scholarship_application_documents WHERE application_id = ? ORDER BY application_document_id', [$a['application_id']]);
        $closed = scholarshipFinalStatus($a['application_status']);
        $uploaded = array_filter($docs, static fn($d) => !empty($d['file_path']));
    ?>
        <div class="border-bottom pb-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                    <strong><?= e($a['program_name']) ?></strong>
                    <div class="small text-muted">Applied <?= e(date('M j, Y', strtotime($a['application_date']))) ?><?= $a['decision_date'] ? ' · Decision ' . e(date('M j, Y', strtotime($a['decision_date']))) : '' ?></div>
                </div>
                <div><span class="badge text-bg-<?= $badge($a['application_status']) ?>"><?= e($a['application_status']) ?></span></div>
            </div>
            <?php if ($a['remarks']): ?><p class="small mb-2 mt-2"><span class="text-muted">Remarks:</span> <?= e($a['remarks']) ?></p><?php endif; ?>

            <?php foreach ($docs as $d): ?>
                <?php if ($d['file_path'] && $d['verification_status'] !== 'Rejected') continue; ?>
                <div class="d-flex align-items-center gap-3 flex-wrap py-2">
                    <div>
                        <?= e($d['document_name']) ?> <span class="badge text-bg-<?= $badge($d['verification_status']) ?>"><?= e($d['verification_status']) ?></span>
                        <?php if ($d['remarks']): ?><div class="small text-muted"><?= e($d['remarks']) ?></div><?php endif; ?>
                    </div>
                    <?php if (!$closed && $student['student_status'] === 'Active'): ?>
                        <form method="post" enctype="multipart/form-data" class="d-flex gap-2">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="action" value="replace_document">
                            <input type="hidden" name="application_document_id" value="<?= (int)$d['application_document_id'] ?>">
                            <input class="form-control form-control-sm" type="file" name="document" accept=".jpg,.jpeg,.png,.pdf" required>
                            <button class="btn btn-sm btn-outline-primary text-nowrap">Upload document</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>

            <div class="d-flex align-items-center flex-wrap gap-2 mt-2">
                <?php if ($uploaded): ?>
                    <a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="../scholarship/scholarship_document.php?application_id=<?= (int)$a['application_id'] ?>">View Documents</a>
                    <span class="small text-muted"><?= count($uploaded) ?> uploaded</span>
                <?php endif; ?>
                <?php if (in_array($a['application_status'], SCHOLARSHIP_OPEN_APPLICATION, true)): ?>
                    <form method="post" class="m-0 ms-auto" onsubmit="return confirm('Withdraw this application?');">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="withdraw">
                        <input type="hidden" name="application_id" value="<?= (int)$a['application_id'] ?>">
                        <button class="btn btn-sm btn-outline-danger">Withdraw</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<h5 class="mb-2">Available Scholarships</h5>
<?php if (!$programs): ?><div class="card p-3 mb-3"><p class="text-muted mb-0">No scholarships are open right now.</p></div><?php endif; ?>
<?php foreach ($programs as $p):
    $left = programSlotsLeft($pdo, $p);
    $docNames = scholarshipDocNames($p['required_documents']);
    $external = $p['application_method'] === 'External Provider';
    $eligibility = applicationEligibility($pdo, $lrn, $p);
?>
    <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
            <div>
                <h5 class="mb-0"><?= e($p['program_name']) ?></h5>
                <div class="small text-muted"><?= e($p['provider_name']) ?></div>
            </div>
            <div class="text-end small">
                <span class="badge text-bg-<?= $eligibility['eligible'] ? 'success' : 'secondary' ?> fs-6 fw-normal mb-1"><?= $eligibility['eligible'] ? 'You are eligible' : 'Not eligible yet' ?></span>
                <div class="text-muted">Slots: <?= $left === null ? 'No limit' : e($left . ' left of ' . $p['available_slots']) ?></div>
                <div class="text-muted">Apply: <?= e(($p['application_start'] ? date('M j', strtotime($p['application_start'])) : 'Now') . ' – ' . ($p['application_deadline'] ? date('M j, Y', strtotime($p['application_deadline'])) : 'No deadline')) ?></div>
            </div>
        </div>

        <?php if (!$eligibility['eligible']): ?>
            <ul class="small text-danger mt-2 mb-0 ps-3">
                <?php foreach ($eligibility['reasons'] as $reason): ?><li><?= e($reason) ?></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <details class="mt-2">
            <summary style="cursor:pointer;color:#194581">View details<?= $eligibility['eligible'] ? ' &amp; apply' : '' ?></summary>
            <?php if ($p['description']): ?><p class="mt-2 mb-2"><?= nl2br(e($p['description'])) ?></p><?php endif; ?>
            <div class="row g-3 mt-1">
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6 class="small fw-bold">Who can apply</h6>
                        <ul class="small mb-0 ps-3">
                            <?php foreach (programCriteriaSummary($p) as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
                        </ul>
                        <?php if ($p['eligibility_criteria']): ?><div class="small mt-2"><?= nl2br(e($p['eligibility_criteria'])) ?></div><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4"><div class="border rounded p-3 h-100 bg-light"><h6 class="small fw-bold">Benefits</h6><div class="small"><?= nl2br(e($p['benefits'] ?: 'Not specified')) ?></div></div></div>
                <div class="col-md-4"><div class="border rounded p-3 h-100 bg-light"><h6 class="small fw-bold">Supporting documents</h6><div class="small"><?= $docNames ? nl2br(e(implode("\n", $docNames))) : 'None required' ?></div></div></div>
            </div>

            <div class="mt-3">
                <?php if ($external): ?>
                    <a class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer" href="<?= e((string)$p['external_application_url']) ?>">Apply on the provider's website</a>
                <?php elseif ($eligibility['eligible'] && $student['student_status'] === 'Active'): ?>
                    <form method="post" enctype="multipart/form-data" class="row g-3 border-top pt-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="apply">
                        <input type="hidden" name="program_id" value="<?= (int)$p['program_id'] ?>">
                        <?php if ($docNames): ?>
                            <div class="col-12">
                                <label class="form-label fw-bold" for="docs-<?= (int)$p['program_id'] ?>">Upload the <?= count($docNames) ?> required document(s)</label>
                                <input class="form-control" id="docs-<?= (int)$p['program_id'] ?>" type="file" name="docs[]" accept=".jpg,.jpeg,.png,.pdf" multiple required>
                                <div class="form-text">Select all files together. Name each file after the document (for example "Report Card.pdf"). JPG, PNG or PDF, up to 5 MB each.</div>
                            </div>
                        <?php endif; ?>
                        <div class="col-12"><button class="btn btn-primary" onclick="return confirm('Submit your application?');">Submit Application</button></div>
                    </form>
                <?php else: ?>
                    <span class="small text-muted">You can apply once you meet every requirement above.</span>
                <?php endif; ?>
            </div>
        </details>
    </div>
<?php endforeach; ?>

<?php require 'includes/footer.php'; ?>
