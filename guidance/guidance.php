<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/notify.php';

requireRole(['Guidance Counselor']);

const RESULT_LABELS = ['Passed' => 'Approved', 'Failed' => 'Rejected', 'Pending' => 'Pending', 'Not Required' => 'Not required'];
const RESULT_BADGES = ['Passed' => 'text-bg-success', 'Failed' => 'text-bg-danger', 'Pending' => 'text-bg-warning', 'Not Required' => 'text-bg-light'];
const ACTIVE_ENROLLMENT = ['Temporarily Enrolled', 'Officially Enrolled'];
const QUEUE_VIEWS = ['queue' => 'Interview Queue', 'rejected' => 'Rejected', 'search' => 'Find a Learner'];

$view = array_key_exists($_GET['view'] ?? '', QUEUE_VIEWS) ? $_GET['view'] : 'queue';
$search = trim((string)($_GET['search'] ?? ''));
$interviewId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;

$select = "
    SELECT e.enrollment_id, e.enrollment_status, e.enrollment_category, e.grade_level AS enrolled_grade,
           e.guidance_assessment_status, e.guidance_assessment_remarks, e.guidance_assessment_date,
           s.student_lrn, s.first_name, s.middle_name, s.last_name, s.sex, s.birth_date, s.previous_school,
           s.current_barangay, s.current_municipality, s.current_province, s.student_contact_number,
           s.parent_guardian_name, s.parent_guardian_contact, s.is_4ps_beneficiary,
           cs.grade_level, cs.section_name
    FROM enrollments e
    JOIN students s ON s.student_lrn = e.student_lrn
    JOIN school_years sy ON sy.school_year_id = e.school_year_id
    LEFT JOIN class_sections cs ON cs.section_id = e.section_id
    WHERE sy.year_status = 'Current' AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')
      AND e.guidance_assessment_status <> 'Not Required'";
$order = " ORDER BY cs.grade_level + 0, cs.section_name, CASE WHEN s.sex = 'Male' THEN 0 ELSE 1 END, s.last_name, s.first_name";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $decision = (string)($_POST['decision'] ?? '');
    $notes = trim((string)($_POST['notes'] ?? ''));
    $back = 'guidance.php?id=' . (int)$id;

    try {
        if (!$id || !in_array($decision, ['approve', 'reject'], true)) {
            throw new RuntimeException('Choose Approve or Reject.');
        }
        if (mb_strlen($notes) > 500) {
            throw new RuntimeException('Keep the remarks within 500 characters.');
        }
        if ($decision === 'reject' && mb_strlen($notes) < 5) {
            throw new RuntimeException('Enter the reason for rejecting this learner.');
        }

        $pdo->beginTransaction();

        $check = $pdo->prepare($select . ' AND e.enrollment_id = ? FOR UPDATE');
        $check->execute([$id]);
        $learner = $check->fetch(PDO::FETCH_ASSOC);
        if (!$learner) {
            throw new RuntimeException('This learner is not enrolled in the current school year or does not need an interview.');
        }

        $result = $decision === 'approve' ? 'Passed' : 'Failed';
        $approval = $decision === 'approve' ? 'Approved' : 'Not Approved';
        $userId = (int)$_SESSION['user_id'];

        $pdo->prepare('INSERT INTO guidance_records (enrollment_id, interview_status, notes, assessed_by) VALUES (?, ?, ?, ?)')
            ->execute([$id, $result, $notes !== '' ? $notes : null, $userId]);

        $pdo->prepare(
            'UPDATE enrollments
             SET guidance_assessment_status = ?, guidance_approval_status = ?, guidance_assessment_remarks = ?,
                 guidance_assessed_by = ?, guidance_assessment_date = CURDATE(),
                 guidance_approved_by = ?, guidance_approved_at = NOW()
             WHERE enrollment_id = ?'
        )->execute([$result, $approval, $notes !== '' ? $notes : null, $userId, $userId, $id]);

        $newStatus = syncGuidanceEnrollment($pdo, $id, $userId);
        $name = $learner['last_name'] . ', ' . $learner['first_name'];

        if ($decision === 'approve') {
            $summary = 'Guidance approved ' . $name . ' after the interview.'
                . ($newStatus ? ' The learner is now ' . $newStatus . '.' : '');
            if (!$newStatus) {
                notifyStudent($pdo, $learner['student_lrn'], 'Guidance interview completed',
                    'Your guidance interview is complete. No further action is needed.', '../shared/dashboard.php');
            }
        } else {
            $summary = 'Guidance rejected ' . $name . '. Reason: ' . rtrim($notes, '.') . '.'
                . ($newStatus ? ' The learner is back to ' . $newStatus . '.' : ' The learner stays ' . $learner['enrollment_status'] . '.');
            notifyStudent($pdo, $learner['student_lrn'], 'Guidance interview needs follow-up',
                'Your guidance interview was not approved yet. Please visit the Guidance Office with your parent or guardian.',
                '../shared/dashboard.php');
        }
        notifyRole($pdo, 'School Registrar', $decision === 'approve' ? 'Guidance interview approved' : 'Guidance interview rejected',
            $summary, '../registrar/registrar_requirements.php?enrollment_id=' . $id);

        $pdo->commit();
        flashRedirect('guidance.php?view=' . ($decision === 'reject' ? 'rejected' : 'queue'), $decision === 'approve' ? 'success' : 'warning',
            $name . ($decision === 'approve' ? ' was approved.' : ' was rejected.')
            . ($newStatus ? ' Enrollment is now ' . $newStatus . '.' : '') . ' The Registrar has been notified.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException) {
            error_log('Guidance save failed: ' . $e->getMessage());
        }
        flashRedirect($back, 'danger', $e instanceof PDOException ? 'Unable to save the interview. Please try again.' : $e->getMessage());
    }
}

$learner = null;
$history = [];
if ($interviewId) {
    $q = $pdo->prepare($select . ' AND e.enrollment_id = ?');
    $q->execute([$interviewId]);
    $learner = $q->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($learner) {
        $q = $pdo->prepare(
            "SELECT g.interview_status, g.notes, g.assessed_at,
                    COALESCE(CONCAT_WS(' ', sp.first_name, sp.last_name), u.username) AS counselor
             FROM guidance_records g
             JOIN users u ON u.user_id = g.assessed_by
             LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
             WHERE g.enrollment_id = ?
             ORDER BY g.assessed_at DESC, g.guide_id DESC"
        );
        $q->execute([$interviewId]);
        $history = $q->fetchAll(PDO::FETCH_ASSOC);
    }
}

$rows = [];
if (!$learner) {
    if ($view === 'queue') {
        $rows = $pdo->query($select . " AND e.guidance_assessment_status = 'Pending'" . $order . ' LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($view === 'rejected') {
        $rows = $pdo->query($select . " AND e.guidance_assessment_status = 'Failed'" . $order . ' LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($search !== '' && mb_strlen($search) <= 100) {
        $term = '%' . $search . '%';
        $q = $pdo->prepare(
            $select . " AND (s.student_lrn LIKE ? OR CONCAT_WS(' ', s.first_name, s.last_name) LIKE ? OR CONCAT_WS(' ', s.last_name, s.first_name) LIKE ?)"
            . $order . ' LIMIT 25'
        );
        $q->execute([$term, $term, $term]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    }
}

$counts = $pdo->query(
    "SELECT SUM(e.guidance_assessment_status = 'Pending') AS queue, SUM(e.guidance_assessment_status = 'Failed') AS rejected
     FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
     WHERE sy.year_status = 'Current' AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')"
)->fetch(PDO::FETCH_ASSOC);

$groups = [];
foreach ($rows as $row) {
    $groups[($row['grade_level'] ?: $row['enrolled_grade']) . ' · ' . ($row['section_name'] ?: 'No section')][] = $row;
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Guidance Interviews</h1>
        <p>New students and transferees are interviewed after enrollment. Approving an incoming learner makes them officially enrolled; rejected learners need follow-up and are reported to the Registrar.</p>
    </div>
</div>

<?php if ($learner): ?>
    <?php
    $result = $learner['guidance_assessment_status'];
    $byGuidance = guidanceDecidesEnrollment($learner['enrollment_category']);
    $details = [
        'LRN'               => $learner['student_lrn'],
        'Grade & Section'   => ($learner['grade_level'] ?: $learner['enrolled_grade']) . ' · ' . ($learner['section_name'] ?: 'No section'),
        'Category'          => $learner['enrollment_category'],
        'Enrollment'        => $learner['enrollment_status'],
        'Sex'               => $learner['sex'],
        'Birthdate'         => $learner['birth_date'] ? date('F j, Y', strtotime($learner['birth_date'])) : '',
        'Previous School'   => $learner['previous_school'],
        'Address'           => implode(', ', array_filter([$learner['current_barangay'], $learner['current_municipality'], $learner['current_province']])),
        'Contact Number'    => $learner['student_contact_number'],
        'Parent / Guardian' => $learner['parent_guardian_name'],
        'Guardian Contact'  => $learner['parent_guardian_contact'],
        '4Ps Beneficiary'   => (int)$learner['is_4ps_beneficiary'] ? 'Yes' : 'No',
    ];
    ?>
    <a class="btn btn-sm btn-outline-secondary mb-3" href="guidance.php?view=<?= $result === 'Failed' ? 'rejected' : 'queue' ?>">Back to list</a>

    <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
            <div>
                <h4 class="mb-1"><?= e(trim($learner['last_name'] . ', ' . $learner['first_name'] . ' ' . ($learner['middle_name'] ?? ''))) ?></h4>
                <div class="small text-muted">Interview record</div>
            </div>
            <span class="badge <?= RESULT_BADGES[$result] ?? 'text-bg-light' ?> fs-6"><?= e(RESULT_LABELS[$result] ?? $result) ?></span>
        </div>
        <div class="row g-3">
            <?php foreach ($details as $label => $value): ?>
                <div class="col-md-4">
                    <small class="text-muted d-block"><?= e($label) ?></small>
                    <strong><?= e(($value ?? '') !== '' ? $value : '—') ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <form method="post" class="card p-3 h-100 border-success">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int)$learner['enrollment_id'] ?>">
                <input type="hidden" name="decision" value="approve">
                <h5 class="text-success mb-1">Approve</h5>
                <p class="small text-muted">
                    The learner completed the interview.
                    <?= $byGuidance ? 'As an incoming learner, they become Officially Enrolled.' : 'Their enrollment status does not change.' ?>
                </p>
                <label class="form-label" for="approve-notes">Interview notes <span class="text-muted fw-normal">(optional)</span></label>
                <textarea class="form-control mb-3" id="approve-notes" name="notes" maxlength="500" rows="4"
                          placeholder="Findings or observations from the interview"></textarea>
                <div class="mt-auto">
                    <button class="btn btn-success" type="submit" onclick="return confirm('Approve this learner?');">Approve</button>
                </div>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="post" class="card p-3 h-100 border-danger">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="id" value="<?= (int)$learner['enrollment_id'] ?>">
                <input type="hidden" name="decision" value="reject">
                <h5 class="text-danger mb-1">Reject</h5>
                <p class="small text-muted">
                    The learner needs follow-up before approval.
                    <?= $byGuidance ? 'They stay Temporarily Enrolled.' : '' ?>
                    The Registrar receives the reason, and it appears in the Enrollment Reports.
                </p>
                <label class="form-label" for="reject-notes">Reason for rejecting *</label>
                <textarea class="form-control mb-3" id="reject-notes" name="notes" maxlength="500" rows="4" minlength="5" required
                          placeholder="Explain why the learner is not approved and what follow-up is needed"></textarea>
                <div class="mt-auto">
                    <button class="btn btn-danger" type="submit" onclick="return confirm('Reject this learner? The Registrar will be notified with your reason.');">Reject</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card p-3">
        <h5 class="mb-2">Interview History</h5>
        <?php if (!$history): ?>
            <p class="text-muted mb-0">No interview recorded yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Date</th><th>Result</th><th>Notes / Reason</th><th>Recorded by</th></tr></thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td class="text-nowrap"><?= e(date('M j, Y g:i A', strtotime($h['assessed_at']))) ?></td>
                                <td><span class="badge <?= RESULT_BADGES[$h['interview_status']] ?? 'text-bg-light' ?>"><?= e(RESULT_LABELS[$h['interview_status']] ?? $h['interview_status']) ?></span></td>
                                <td><?= e($h['notes'] ?: '—') ?></td>
                                <td><?= e($h['counselor']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php else: ?>

    <ul class="nav nav-tabs mb-3">
        <?php foreach (QUEUE_VIEWS as $key => $label): ?>
            <li class="nav-item">
                <a class="nav-link <?= $view === $key ? 'active' : '' ?>" href="?view=<?= $key ?>">
                    <?= e($label) ?>
                    <?php if ($key === 'queue'): ?><span class="badge text-bg-warning ms-1"><?= (int)($counts['queue'] ?? 0) ?></span><?php endif; ?>
                    <?php if ($key === 'rejected'): ?><span class="badge text-bg-danger ms-1"><?= (int)($counts['rejected'] ?? 0) ?></span><?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($view === 'search'): ?>
        <div class="card p-3 mb-3">
            <form method="get" class="d-flex gap-2">
                <input type="hidden" name="view" value="search">
                <input class="form-control" name="search" maxlength="100" placeholder="Search enrolled learner by name or LRN" value="<?= e($search) ?>" autofocus>
                <button class="btn btn-primary">Search</button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (!$rows): ?>
        <div class="alert alert-info">
            <?= match (true) {
                $view === 'queue'    => 'No pending interviews. Learners appear here when new students or transferees are enrolled.',
                $view === 'rejected' => 'No rejected learners.',
                $search === ''       => 'Search by learner name or LRN.',
                default              => 'No learners needing an interview match your search.',
            } ?>
        </div>
    <?php endif; ?>

    <?php foreach ($groups as $section => $students): ?>
        <div class="card p-3 mb-3">
            <h5><?= e($section) ?></h5>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>LRN</th><th>Learner</th><th>Category</th><th>Enrollment</th><th>Interview</th>
                            <?php if ($view === 'rejected'): ?><th>Reason</th><?php endif; ?>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $row): $result = $row['guidance_assessment_status']; ?>
                            <tr>
                                <td><?= e($row['student_lrn']) ?></td>
                                <td><?= e($row['last_name'] . ', ' . $row['first_name']) ?></td>
                                <td><?= e($row['enrollment_category'] ?? '') ?></td>
                                <td><?= e($row['enrollment_status']) ?></td>
                                <td><span class="badge <?= RESULT_BADGES[$result] ?? 'text-bg-light' ?>"><?= e(RESULT_LABELS[$result] ?? $result) ?></span></td>
                                <?php if ($view === 'rejected'): ?><td class="small"><?= e($row['guidance_assessment_remarks'] ?: '—') ?></td><?php endif; ?>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-primary" href="guidance.php?id=<?= (int)$row['enrollment_id'] ?>">
                                        <?= $result === 'Pending' ? 'Record Interview' : 'Review' ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endforeach; ?>

<?php endif; ?>

<?php require 'includes/footer.php'; ?>
