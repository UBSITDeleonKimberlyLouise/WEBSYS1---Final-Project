<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'classes/ELTNHS.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/print_view.php';
require_once 'includes/scholarship_helpers.php';
require_once 'scholarship/scholarship_files.php';

requireRole(['Scholarship Coordinator']);

const SCHOLARSHIP_VIEWS = [
    'programs'     => 'Scholarship Programs',
    'applications' => 'Scholarship Applications',
    'monitoring'   => 'Scholarship Monitoring',
    'reports'      => 'Scholarship Reports',
];
const APPLICATION_STATUSES = ['Pending', 'For Verification', 'Verified', 'Submitted to Provider', 'Approved', 'Rejected'];
const AWARD_STATUSES = ['Active', 'For Renewal', 'Renewed', 'Completed', 'Discontinued'];
const RENEWAL_STATUSES = ['Pending', 'Eligible', 'Not Eligible', 'Not Applicable'];

$system = new ELTNHS($pdo);
$view = array_key_exists($_GET['view'] ?? '', SCHOLARSHIP_VIEWS) ? $_GET['view'] : 'programs';
$userId = (int)$_SESSION['user_id'];

function postedDate(string $key): ?string
{
    $value = trim((string)($_POST[$key] ?? ''));
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if (!$date || $date->format('Y-m-d') !== $value) {
        throw new RuntimeException('Enter valid dates.');
    }
    return $value;
}

function postedAverage(string $key): ?string
{
    $value = trim((string)($_POST[$key] ?? ''));
    if ($value === '') {
        return null;
    }
    if (!is_numeric($value) || (float)$value < 60 || (float)$value > 100) {
        throw new RuntimeException('Enter a general average between 60 and 100.');
    }
    return number_format((float)$value, 2, '.', '');
}

function postedUrl(string $key): ?string
{
    $value = trim((string)($_POST[$key] ?? ''));
    if ($value === '') {
        return null;
    }
    if (!filter_var($value, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $value) || strlen($value) > 255) {
        throw new RuntimeException('Enter a valid web address that starts with http:// or https://.');
    }
    return $value;
}

function applicationRow(PDO $pdo, int $applicationId): array
{
    $q = $pdo->prepare(
        'SELECT a.*, p.program_name, p.required_documents, p.available_slots, p.program_id
         FROM scholarship_applications a JOIN scholarship_programs p ON p.program_id = a.program_id
         WHERE a.application_id = ? FOR UPDATE'
    );
    $q->execute([$applicationId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException('Application not found.');
    }
    return $row;
}

function documentsAllAccepted(PDO $pdo, int $applicationId, string $required): bool
{
    $q = $pdo->prepare('SELECT document_name, file_path, verification_status FROM scholarship_application_documents WHERE application_id = ?');
    $q->execute([$applicationId]);
    $docs = $q->fetchAll(PDO::FETCH_ASSOC);

    $accepted = [];
    foreach ($docs as $doc) {
        if ($doc['verification_status'] === 'Accepted' && $doc['file_path'] && is_file(dirname(__DIR__) . '/' . $doc['file_path'])) {
            $accepted[] = scholarshipFileKey($doc['document_name']);
        }
    }
    foreach (scholarshipDocNames($required) as $name) {
        if (!in_array(scholarshipFileKey($name), $accepted, true)) {
            return false;
        }
    }
    return true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['action'] ?? '');
    $back = 'scholarship.php?view=' . $view;

    try {
        $pdo->beginTransaction();

        switch ($action) {
            case 'save_provider':
                $id = (int)($_POST['provider_id'] ?? 0);
                $name = trim((string)($_POST['provider_name'] ?? ''));
                $status = in_array($_POST['provider_status'] ?? '', ['Active', 'Inactive'], true) ? $_POST['provider_status'] : 'Active';
                if ($name === '' || mb_strlen($name) > 180) {
                    throw new RuntimeException('Enter the provider name.');
                }
                $email = trim((string)($_POST['email'] ?? ''));
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Enter a valid provider email.');
                }
                $values = [
                    $name,
                    mb_substr(trim((string)($_POST['provider_type'] ?? '')), 0, 80) ?: null,
                    mb_substr(trim((string)($_POST['contact_person'] ?? '')), 0, 120) ?: null,
                    mb_substr(trim((string)($_POST['contact_number'] ?? '')), 0, 30) ?: null,
                    $email ?: null,
                    postedUrl('website_url'),
                    $status,
                ];
                if ($id) {
                    $pdo->prepare('UPDATE scholarship_providers SET provider_name = ?, provider_type = ?, contact_person = ?, contact_number = ?, email = ?, website_url = ?, provider_status = ? WHERE provider_id = ?')
                        ->execute([...$values, $id]);
                    $message = 'Provider updated.';
                } else {
                    $pdo->prepare('INSERT INTO scholarship_providers (provider_name, provider_type, contact_person, contact_number, email, website_url, provider_status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([...$values, $userId]);
                    $message = 'Provider added.';
                }
                break;

            case 'save_program':
                $id = (int)($_POST['program_id'] ?? 0);
                $old = null;
                if ($id) {
                    $q = $pdo->prepare('SELECT * FROM scholarship_programs WHERE program_id = ? FOR UPDATE');
                    $q->execute([$id]);
                    $old = $q->fetch(PDO::FETCH_ASSOC);
                    if (!$old) {
                        throw new RuntimeException('Program not found.');
                    }
                }
                $providerId = (int)($_POST['provider_id'] ?? 0);
                $q = $pdo->prepare("SELECT 1 FROM scholarship_providers WHERE provider_id = ? AND provider_status = 'Active'");
                $q->execute([$providerId]);
                if (!$q->fetchColumn()) {
                    throw new RuntimeException('Choose an active provider.');
                }
                $name = trim((string)($_POST['program_name'] ?? ''));
                if ($name === '' || mb_strlen($name) > 160) {
                    throw new RuntimeException('Enter the scholarship name.');
                }
                $slots = trim((string)($_POST['available_slots'] ?? ''));
                if ($slots !== '' && (filter_var($slots, FILTER_VALIDATE_INT) === false || (int)$slots < 0 || (int)$slots > 65535)) {
                    throw new RuntimeException('Enter a valid number of slots, or leave it blank for no limit.');
                }
                $start = postedDate('application_start');
                $deadline = postedDate('application_deadline');
                if ($start && $deadline && $deadline < $start) {
                    throw new RuntimeException('The deadline cannot be earlier than the start of applications.');
                }
                $method = ($_POST['application_method'] ?? '') === 'External Provider' ? 'External Provider' : 'School Managed';
                $externalUrl = postedUrl('external_application_url');
                if ($method === 'External Provider' && !$externalUrl) {
                    throw new RuntimeException('Enter the provider\'s application link.');
                }
                $status = in_array($_POST['program_status'] ?? '', ['Draft', 'Published', 'Closed', 'Archived'], true) ? $_POST['program_status'] : 'Draft';
                $docNames = scholarshipDocNames($_POST['required_documents'] ?? '');
                $keys = array_map('scholarshipFileKey', $docNames);
                if (in_array('', $keys, true) || count(array_unique($keys)) !== count($keys)) {
                    throw new RuntimeException('Use distinct names for the required documents.');
                }
                $grades = array_values(array_intersect(SCHOLARSHIP_GRADES, (array)($_POST['eligible_grades'] ?? [])));

                $columns = [
                    'provider_id'              => $providerId,
                    'program_name'             => $name,
                    'description'              => trim((string)($_POST['description'] ?? '')) ?: null,
                    'eligibility_criteria'     => trim((string)($_POST['eligibility_criteria'] ?? '')) ?: null,
                    'eligible_grades'          => $grades ? implode(',', $grades) : null,
                    'min_general_average'      => postedAverage('min_general_average'),
                    'requires_4ps'             => isset($_POST['requires_4ps']) ? 1 : 0,
                    'renewal_min_average'      => postedAverage('renewal_min_average'),
                    'required_documents'       => $docNames ? implode("\n", $docNames) : null,
                    'benefits'                 => trim((string)($_POST['benefits'] ?? '')) ?: null,
                    'available_slots'          => $slots === '' ? null : (int)$slots,
                    'application_start'        => $start,
                    'application_deadline'     => $deadline,
                    'application_method'       => $method,
                    'external_application_url' => $method === 'External Provider' ? $externalUrl : null,
                    'program_status'           => $status,
                ];
                $sets = implode(', ', array_map(static fn($c) => "`$c` = ?", array_keys($columns)));
                if ($id) {
                    $pdo->prepare("UPDATE scholarship_programs SET $sets WHERE program_id = ?")->execute([...array_values($columns), $id]);
                } else {
                    $pdo->prepare("INSERT INTO scholarship_programs SET $sets, created_by = ?")->execute([...array_values($columns), $userId]);
                    $id = (int)$pdo->lastInsertId();
                }
                $message = 'Scholarship program saved.';

                $q = $pdo->prepare('SELECT * FROM scholarship_programs WHERE program_id = ?');
                $q->execute([$id]);
                $program = $q->fetch(PDO::FETCH_ASSOC);
                $newlyPublished = $status === 'Published' && (!$old || $old['program_status'] !== 'Published');

                if ($newlyPublished) {
                    $sent = notifyEligibleApplicants($pdo, $program);
                    $message .= ' ' . $sent . ' eligible student(s) were notified.';
                }
                if ($status === 'Published' && isset($_POST['post_announcement'])) {
                    $content = 'The ' . $name . ' scholarship is now accepting applications'
                        . ($start ? ' from ' . date('F j, Y', strtotime($start)) : '')
                        . ($deadline ? ' until ' . date('F j, Y', strtotime($deadline)) : '') . ".\n\n"
                        . "Who can apply:\n- " . implode("\n- ", programCriteriaSummary($program))
                        . ($columns['eligibility_criteria'] ? "\n- " . $columns['eligibility_criteria'] : '')
                        . ($columns['benefits'] ? "\n\nBenefits: " . $columns['benefits'] : '')
                        . "\n\nOpen Scholarships in the student portal to check your eligibility and apply.";
                    $pdo->prepare(
                        "INSERT INTO announcements (title, content, announcement_category, target_audience, visibility, publish_date, expiry_date, announcement_status, posted_by)
                         VALUES (?, ?, 'Scholarship', 'Students', 'Internal', NOW(), ?, 'Published', ?)"
                    )->execute([
                        mb_substr('Scholarship: ' . $name . ($deadline ? ' (deadline ' . date('M j', strtotime($deadline)) . ')' : ''), 0, 160),
                        $content,
                        $deadline ? $deadline . ' 23:59:59' : null,
                        $userId,
                    ]);
                    $message .= ' A deadline announcement was posted for students.';
                }
                break;

            case 'notify_eligible':
                $q = $pdo->prepare('SELECT * FROM scholarship_programs WHERE program_id = ?');
                $q->execute([(int)($_POST['program_id'] ?? 0)]);
                $program = $q->fetch(PDO::FETCH_ASSOC);
                if (!$program || !programIsOpen($program)) {
                    throw new RuntimeException('Only published programs that are open for applications can be announced.');
                }
                $message = notifyEligibleApplicants($pdo, $program) . ' eligible student(s) were notified about ' . $program['program_name'] . '.';
                break;

            case 'verify_document':
                $docId = (int)($_POST['application_document_id'] ?? 0);
                $status = (string)($_POST['verification_status'] ?? '');
                $remarks = trim((string)($_POST['remarks'] ?? ''));
                if (!in_array($status, ['Pending', 'Accepted', 'Rejected'], true)) {
                    throw new RuntimeException('Choose a verification result.');
                }
                if ($status === 'Rejected' && $remarks === '') {
                    throw new RuntimeException('Enter why the document was rejected so the student can fix it.');
                }
                $q = $pdo->prepare(
                    'SELECT d.*, a.application_status, a.student_lrn, a.application_id, p.program_name, p.required_documents
                     FROM scholarship_application_documents d
                     JOIN scholarship_applications a ON a.application_id = d.application_id
                     JOIN scholarship_programs p ON p.program_id = a.program_id
                     WHERE d.application_document_id = ? FOR UPDATE'
                );
                $q->execute([$docId]);
                $doc = $q->fetch(PDO::FETCH_ASSOC);
                if (!$doc || !$doc['file_path'] || scholarshipFinalStatus($doc['application_status'])) {
                    throw new RuntimeException('This document has no file yet or the application is already closed.');
                }
                $requirement = trim((string)($_POST['requirement_name'] ?? ''));
                if ($status === 'Accepted' && $requirement !== '' && !in_array($requirement, scholarshipDocNames($doc['required_documents']), true)) {
                    throw new RuntimeException('Choose the requirement this file satisfies.');
                }
                $pdo->prepare('UPDATE scholarship_application_documents SET document_name = ?, verification_status = ?, remarks = ?, verified_by = ?, verified_at = NOW() WHERE application_document_id = ?')
                    ->execute([$requirement !== '' ? $requirement : $doc['document_name'], $status, $remarks !== '' ? mb_substr($remarks, 0, 255) : null, $userId, $docId]);

                if (in_array($doc['application_status'], ['Pending', 'For Verification', 'Verified'], true)) {
                    $next = documentsAllAccepted($pdo, (int)$doc['application_id'], (string)$doc['required_documents']) ? 'Verified' : 'For Verification';
                    $pdo->prepare('UPDATE scholarship_applications SET application_status = ?, processed_by = ? WHERE application_id = ?')
                        ->execute([$next, $userId, $doc['application_id']]);
                }
                if ($status === 'Rejected') {
                    notifyStudent($pdo, $doc['student_lrn'], 'Scholarship document needs to be replaced',
                        'Your ' . $doc['document_name'] . ' for ' . $doc['program_name'] . ' was not accepted: ' . $remarks . ' Please upload a new file.',
                        '../students/student_scholarships.php');
                }
                $message = 'Document review saved.';
                break;

            case 'update_application':
                $application = applicationRow($pdo, (int)($_POST['application_id'] ?? 0));
                $status = (string)($_POST['application_status'] ?? '');
                $remarks = trim((string)($_POST['remarks'] ?? ''));
                if (!in_array($status, APPLICATION_STATUSES, true)) {
                    throw new RuntimeException('Choose a valid application status.');
                }
                if (in_array($application['application_status'], ['Approved', 'Rejected', 'Withdrawn'], true)) {
                    throw new RuntimeException('This application is already closed.');
                }
                if ($status === 'Rejected' && mb_strlen($remarks) < 5) {
                    throw new RuntimeException('Enter the reason for rejecting this application.');
                }
                if (in_array($status, ['Verified', 'Submitted to Provider', 'Approved'], true)
                    && !documentsAllAccepted($pdo, (int)$application['application_id'], (string)$application['required_documents'])) {
                    throw new RuntimeException('Accept every required document first.');
                }
                if ($status === 'Approved') {
                    $q = $pdo->prepare('SELECT * FROM scholarship_programs WHERE program_id = ? FOR UPDATE');
                    $q->execute([$application['program_id']]);
                    if (programSlotsLeft($pdo, $q->fetch(PDO::FETCH_ASSOC)) === 0) {
                        throw new RuntimeException('All slots of this scholarship are filled.');
                    }
                    $pdo->prepare("INSERT INTO scholarship_awards (application_id, award_start_date, award_status, renewal_eligibility, recorded_by) VALUES (?, CURDATE(), 'Active', 'Pending', ?)")
                        ->execute([$application['application_id'], $userId]);
                }
                $pdo->prepare('UPDATE scholarship_applications SET application_status = ?, decision_reference = ?, remarks = ?, decision_date = ?, processed_by = ? WHERE application_id = ?')
                    ->execute([
                        $status,
                        mb_substr(trim((string)($_POST['decision_reference'] ?? '')), 0, 100) ?: null,
                        $remarks !== '' ? mb_substr($remarks, 0, 500) : null,
                        in_array($status, ['Approved', 'Rejected'], true) ? date('Y-m-d') : null,
                        $userId,
                        $application['application_id'],
                    ]);

                $studentMessages = [
                    'Approved'              => ['Scholarship approved', 'Congratulations! Your application for ' . $application['program_name'] . ' was approved.'],
                    'Rejected'              => ['Scholarship application not approved', 'Your application for ' . $application['program_name'] . ' was not approved. Reason: ' . $remarks],
                    'Submitted to Provider' => ['Scholarship application forwarded', 'Your application for ' . $application['program_name'] . ' was verified and submitted to the provider.'],
                    'Verified'              => ['Scholarship documents verified', 'All documents for ' . $application['program_name'] . ' were verified.'],
                ];
                if (isset($studentMessages[$status]) && $status !== $application['application_status']) {
                    notifyStudent($pdo, $application['student_lrn'], $studentMessages[$status][0], $studentMessages[$status][1], '../students/student_scholarships.php');
                }
                $message = 'Application updated to ' . $status . '.' . ($status === 'Approved' ? ' The learner now appears in Scholarship Monitoring.' : '');
                break;

            case 'update_award':
                $awardId = (int)($_POST['award_id'] ?? 0);
                $award = awardRows($pdo, $awardId)[0] ?? null;
                if (!$award) {
                    throw new RuntimeException('Scholarship record not found.');
                }
                $status = in_array($_POST['award_status'] ?? '', AWARD_STATUSES, true) ? $_POST['award_status'] : $award['award_status'];
                $renewal = in_array($_POST['renewal_eligibility'] ?? '', RENEWAL_STATUSES, true) ? $_POST['renewal_eligibility'] : $award['renewal_eligibility'];
                $startDate = postedDate('award_start_date');
                $endDate = postedDate('award_end_date');
                if ($startDate && $endDate && $endDate < $startDate) {
                    throw new RuntimeException('The end date cannot be earlier than the start date.');
                }
                $note = $renewal !== $award['renewal_eligibility'] ? 'Set by the Scholarship Coordinator.' : $award['renewal_note'];
                $pdo->prepare('UPDATE scholarship_awards SET award_status = ?, renewal_eligibility = ?, renewal_note = ?, award_start_date = ?, award_end_date = ?, academic_performance_remarks = ? WHERE award_id = ?')
                    ->execute([$status, $renewal, $note, $startDate, $endDate, mb_substr(trim((string)($_POST['academic_performance_remarks'] ?? '')), 0, 500) ?: null, $awardId]);

                if ($renewal !== $award['renewal_eligibility'] && in_array($renewal, ['Eligible', 'Not Eligible'], true)) {
                    notifyStudent($pdo, $award['student_lrn'],
                        $renewal === 'Eligible' ? 'Eligible for scholarship renewal' : 'Not eligible for scholarship renewal',
                        $renewal === 'Eligible'
                            ? 'You are eligible to renew your ' . $award['program_name'] . ' scholarship. The Scholarship Coordinator will contact you about the renewal steps.'
                            : 'Your ' . $award['program_name'] . ' scholarship cannot be renewed. Visit the Scholarship Coordinator if you have questions.',
                        '../students/student_scholarships.php');
                }
                if ($status !== $award['award_status']) {
                    notifyStudent($pdo, $award['student_lrn'], 'Scholarship status updated',
                        'Your ' . $award['program_name'] . ' scholarship is now ' . $status . '.', '../students/student_scholarships.php');
                }
                $message = 'Monitoring record saved.';
                break;

            case 'check_renewals':
                $changed = refreshRenewals($pdo);
                $message = 'Renewal eligibility checked. Newly eligible: ' . $changed['Eligible'] . ', newly not eligible: ' . $changed['Not Eligible']
                    . ', waiting for results or enrollment: ' . $changed['Pending'] . '. Students with a change were notified.';
                break;

            case 'add_distribution':
                $awardId = (int)($_POST['award_id'] ?? 0);
                $award = awardRows($pdo, $awardId)[0] ?? null;
                if (!$award || !in_array($award['award_status'], ['Active', 'For Renewal', 'Renewed'], true)) {
                    throw new RuntimeException('Assistance can only be recorded for an active scholarship.');
                }
                $date = postedDate('distribution_date');
                $description = trim((string)($_POST['assistance_description'] ?? ''));
                if (!$date || $description === '' || mb_strlen($description) > 180) {
                    throw new RuntimeException('Enter the date and the assistance given.');
                }
                $pdo->prepare('INSERT INTO assistance_distributions (award_id, distribution_date, assistance_description, quantity_or_coverage, remarks, recorded_by) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$awardId, $date, $description,
                        mb_substr(trim((string)($_POST['quantity_or_coverage'] ?? '')), 0, 120) ?: null,
                        mb_substr(trim((string)($_POST['remarks'] ?? '')), 0, 255) ?: null, $userId]);
                notifyStudent($pdo, $award['student_lrn'], 'Scholarship assistance recorded',
                    $description . ' under ' . $award['program_name'] . ' was recorded on ' . date('F j, Y', strtotime($date)) . '.',
                    '../students/student_scholarships.php');
                $message = 'Distribution recorded.';
                break;

            default:
                throw new RuntimeException('Unknown action.');
        }

        $pdo->commit();
        flashRedirect($back, 'success', $message);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException) {
            error_log('Scholarship action failed: ' . $e->getMessage());
        }
        $redirect = $back;
        if ($action === 'save_program') {
            $redirect .= !empty($_POST['program_id']) ? '&edit_program=' . (int)$_POST['program_id'] : '&new_program=1';
            $redirect .= '#program-form';
        } elseif ($action === 'save_provider') {
            $redirect .= !empty($_POST['provider_id']) ? '&edit_provider=' . (int)$_POST['provider_id'] : '&new_provider=1';
            $redirect .= '#provider-form';
        } elseif (in_array($action, ['verify_document', 'update_application'], true)) {
            $openId = (int)($_POST['application_id'] ?? 0);
            if (!$openId && !empty($_POST['application_document_id'])) {
                $q = $pdo->prepare('SELECT application_id FROM scholarship_application_documents WHERE application_document_id = ?');
                $q->execute([(int)$_POST['application_document_id']]);
                $openId = (int)$q->fetchColumn();
            }
            $redirect .= $openId ? '&open=' . $openId : '';
        }
        flashRedirect($redirect, 'danger', $e instanceof PDOException ? 'Unable to save. Check that the database update (alter_tables.sql) was applied.' : $e->getMessage());
    }
}

if ($view === 'reports' && ($_GET['download'] ?? '') === 'csv') {
    require 'scholarship/scholarship_reports_view.php';
    exit;
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1><?= e(SCHOLARSHIP_VIEWS[$view]) ?></h1>
        <p><?= e([
            'programs'     => 'Providers, programs, eligibility rules and application deadlines.',
            'applications' => 'Verify supporting documents, then approve or reject each application.',
            'monitoring'   => 'Scholarship status, academic performance, renewal eligibility and assistance given.',
            'reports'      => 'Scholarship beneficiaries and renewal monitoring.',
        ][$view]) ?></p>
    </div>
    <?php if ($view === 'reports'): ?>
        <div class="d-flex gap-2 no-print">
            <a class="btn btn-outline-primary" href="scholarship.php?<?= e(http_build_query(array_merge($_GET, ['view' => 'reports', 'download' => 'csv']))) ?>">Download (Excel CSV)</a>
            <?php printButton('Print', 'btn btn-primary'); ?>
        </div>
    <?php endif; ?>
</div>

<?php require 'scholarship/scholarship_' . $view . '_view.php'; ?>

<?php require 'includes/footer.php'; ?>
