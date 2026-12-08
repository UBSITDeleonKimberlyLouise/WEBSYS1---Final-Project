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

requireRole(['Guidance Counselor']);

const INTERVIEW_RESULTS = ['Pending', 'Passed', 'Failed'];
const RESULT_LABELS = ['Passed' => 'Completed', 'Failed' => 'For Follow-up', 'Pending' => 'Pending', 'Not Required' => 'Not required'];
const RESULT_BADGES = ['Passed' => 'text-bg-success', 'Failed' => 'text-bg-danger', 'Pending' => 'text-bg-warning', 'Not Required' => 'text-bg-light'];
const ACTIVE_ENROLLMENT = ['Temporarily Enrolled', 'Officially Enrolled'];

$view = ($_GET['view'] ?? 'queue') === 'search' ? 'search' : 'queue';
$search = trim((string)($_GET['search'] ?? ''));
$returnUrl = currentPageUrl(['view', 'search']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $interview = $_POST['interview'] ?? '';
    $notes = trim((string)($_POST['notes'] ?? ''));

    try {
        if (!$id || !in_array($interview, INTERVIEW_RESULTS, true) || mb_strlen($notes) > 500) {
            throw new RuntimeException('Choose an interview result. Remarks are limited to 500 characters.');
        }
        if ($interview === 'Failed' && $notes === '') {
            throw new RuntimeException('Add remarks describing the follow-up needed.');
        }

        $pdo->beginTransaction();

        $check = $pdo->prepare(
            "SELECT e.enrollment_status FROM enrollments e
             JOIN school_years sy ON sy.school_year_id = e.school_year_id
             WHERE e.enrollment_id = ? AND sy.year_status = 'Current'
             FOR UPDATE"
        );
        $check->execute([$id]);
        $status = $check->fetchColumn();

        if ($status === false) {
            throw new RuntimeException('Enrollment not found in the current school year.');
        }
        if (!in_array($status, ACTIVE_ENROLLMENT, true)) {
            throw new RuntimeException('This enrollment is no longer active.');
        }

        $pdo->prepare('INSERT INTO guidance_records (enrollment_id, interview_status, notes, assessed_by) VALUES (?, ?, ?, ?)')
            ->execute([$id, $interview, $notes, $_SESSION['user_id']]);

        $approval = ['Passed' => 'Approved', 'Failed' => 'Not Approved'][$interview] ?? 'Pending';

        $pdo->prepare(
            'UPDATE enrollments
             SET guidance_assessment_status = ?, guidance_approval_status = ?, guidance_assessment_remarks = ?,
                 guidance_assessed_by = ?, guidance_assessment_date = CURDATE(),
                 guidance_approved_by = ?, guidance_approved_at = ?
             WHERE enrollment_id = ?'
        )->execute([
            $interview,
            $approval,
            $notes !== '' ? $notes : null,
            $_SESSION['user_id'],
            $approval === 'Approved' ? $_SESSION['user_id'] : null,
            $approval === 'Approved' ? date('Y-m-d H:i:s') : null,
            $id,
        ]);

        $pdo->prepare(
            "INSERT INTO user_notifications (user_id, title, message, notification_type)
             SELECT user_id, 'Guidance Interview Updated', ?, 'System'
             FROM users WHERE role IN ('School Registrar', 'System Administrator') AND account_status = 'Active'"
        )->execute(['Guidance interview for enrollment #' . $id . ': ' . RESULT_LABELS[$interview] . '. Enrollment status is unchanged.']);

        $pdo->commit();
        flashRedirect($returnUrl, 'success', 'Interview result saved. The Registrar and Admin have been notified.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Guidance save failed: ' . $e->getMessage());
        flashRedirect($returnUrl, 'danger', $e instanceof PDOException ? 'Unable to save the interview. Please try again.' : $e->getMessage());
    }
}

$select = "
    SELECT e.enrollment_id, e.enrollment_status, e.enrollment_category, e.guidance_assessment_status,
           e.guidance_assessment_remarks, e.guidance_assessment_date,
           s.student_lrn, s.first_name, s.middle_name, s.last_name, s.sex, s.birth_date, s.previous_school,
           s.current_barangay, s.current_municipality, s.current_province, s.student_contact_number,
           s.parent_guardian_name, s.parent_guardian_contact, s.is_4ps_beneficiary,
           cs.grade_level, cs.section_name
    FROM enrollments e
    JOIN students s ON s.student_lrn = e.student_lrn
    JOIN school_years sy ON sy.school_year_id = e.school_year_id
    LEFT JOIN class_sections cs ON cs.section_id = e.section_id
    WHERE sy.year_status = 'Current' AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')";
$order = " ORDER BY cs.grade_level, cs.section_name, CASE WHEN s.sex = 'Male' THEN 0 ELSE 1 END, s.last_name, s.first_name";

$rows = [];
if ($view === 'queue') {
    $rows = $pdo->query($select . " AND e.guidance_assessment_status IN ('Pending', 'Failed')" . $order . ' LIMIT 200')->fetchAll(PDO::FETCH_ASSOC);
} elseif ($search !== '' && mb_strlen($search) <= 100) {
    $term = '%' . $search . '%';
    $q = $pdo->prepare(
        $select . " AND (s.student_lrn LIKE ? OR CONCAT_WS(' ', s.first_name, s.last_name) LIKE ? OR CONCAT_WS(' ', s.last_name, s.first_name) LIKE ?)"
        . $order . ' LIMIT 25'
    );
    $q->execute([$term, $term, $term]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
}

$queueCount = (int)$pdo->query(
    "SELECT COUNT(*) FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
     WHERE sy.year_status = 'Current' AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')
       AND e.guidance_assessment_status IN ('Pending', 'Failed')"
)->fetchColumn();

$groups = [];
foreach ($rows as $row) {
    $groups[($row['grade_level'] ?: 'Unassigned') . ' · ' . ($row['section_name'] ?: 'No section')][] = $row;
=======

requireRole(['Guidance Counselor']);

$msg = '';

if (isset($_POST['save'])) {
    verifyCsrf();

    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $interview = $_POST['interview'] ?? '';
    $notes = trim($_POST['notes'] ?? '');
    $allowed = ['Passed', 'Failed'];

    if (
        $id &&
        in_array($interview, $allowed, true) &&
        $notes !== '' &&
        mb_strlen($notes) <= 500
    ) {
        $pdo->beginTransaction();

        try {
            $check = $pdo->prepare("
                SELECT
                    e.enrollment_id,
                    e.enrollment_status
                FROM enrollments e
                JOIN school_years sy
                    ON sy.school_year_id = e.school_year_id
                WHERE e.enrollment_id = ?
                    AND sy.year_status = 'Current'
                FOR UPDATE
            ");

            $check->execute([$id]);

            if (!($locked = $check->fetch(PDO::FETCH_ASSOC))) {
                throw new RuntimeException(
                    'Enrollment not found in current school year.'
                );
            }

            if (in_array(
                $locked['enrollment_status'],
                ['Officially Enrolled', 'Withdrawn', 'Rejected', 'Completed'],
                true
            )) {
                throw new RuntimeException(
                    'This enrollment is not open for guidance reassessment.'
                );
            }

            $last = $pdo->prepare("
                SELECT reading_status
                FROM guidance_records
                WHERE enrollment_id = ?
                ORDER BY guide_id DESC
                LIMIT 1
            ");

            $last->execute([$id]);

            $previousReading = $last->fetchColumn();

            if (!in_array($previousReading, ['Pending', 'Passed', 'Failed'], true)) {
                $previousReading = 'Pending';
            }

            $save = $pdo->prepare("
                INSERT INTO guidance_records (
                    enrollment_id,
                    reading_status,
                    interview_status,
                    notes,
                    assessed_by
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            $save->execute([
                $id,
                $previousReading,
                $interview,
                $notes,
                $_SESSION['user_id']
            ]);

            $approval = $interview === 'Passed'
                ? 'Approved'
                : ($interview === 'Failed' ? 'Not Approved' : 'Pending');

            $update = $pdo->prepare("
                UPDATE enrollments
                SET
                    guidance_assessment_status = ?,
                    guidance_approval_status = ?,
                    guidance_assessment_remarks = ?,
                    guidance_assessed_by = ?,
                    guidance_assessment_date = CURDATE(),
                    guidance_approved_by = ?,
                    guidance_approved_at = ?
                WHERE enrollment_id = ?
            ");

            $update->execute([
                $interview,
                $approval,
                $notes,
                $_SESSION['user_id'],
                $approval === 'Approved' ? $_SESSION['user_id'] : null,
                $approval === 'Approved' ? date('Y-m-d H:i:s') : null,
                $id
            ]);

            $notice = $pdo->prepare("
                INSERT INTO user_notifications (
                    user_id,
                    title,
                    message,
                    notification_type
                )
                SELECT
                    user_id,
                    'Guidance Interview Updated',
                    ?,
                    'System'
                FROM users
                WHERE role IN ('School Registrar', 'System Administrator')
                    AND account_status = 'Active'
            ");

            $notice->execute([
                'Guidance interview for enrollment #' . $id .
                ': ' . $approval .
                '. Verify requirements before finalizing enrollment.'
            ]);

            $pdo->commit();

            $msg = 'Interview saved. Registrar/Admin notified.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($e->getMessage());

            $msg = 'Unable to save the interview. Please check the enrollment status.';
        }
    } else {
        $msg = 'Please enter valid assessment results.';
    }
}

$sql = "
    SELECT
        e.enrollment_id,
        s.*,
        cs.grade_level,
        cs.section_name,
        e.enrollment_status,
        e.guidance_approval_status,
        e.guidance_assessment_status,
        gr.notes AS guide_notes
    FROM enrollments e
    JOIN students s
        ON s.student_lrn = e.student_lrn
    LEFT JOIN class_sections cs
        ON cs.section_id = e.section_id
    JOIN school_years sy
        ON sy.school_year_id = e.school_year_id
    LEFT JOIN guidance_records gr
        ON gr.guide_id = (
            SELECT MAX(g2.guide_id)
            FROM guidance_records g2
            WHERE g2.enrollment_id = e.enrollment_id
        )
    WHERE sy.year_status = 'Current'
    ORDER BY
        cs.grade_level,
        cs.section_name,
        CASE WHEN s.sex = 'Male' THEN 0 ELSE 1 END,
        s.last_name,
        s.first_name
";

$prep = $pdo->prepare($sql);
$prep->execute();

$rows = $prep->fetchAll(PDO::FETCH_ASSOC);

$groups = [];

foreach ($rows as $row) {
    $group = ($row['grade_level'] ?: 'Unassigned') .
        ' / ' .
        ($row['section_name'] ?: 'Unassigned');

    $groups[$group][] = $row;
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
<<<<<<< HEAD
        <h1>Guidance Interviews</h1>
        <p>New students and transferees are interviewed after enrollment. Results are recorded for monitoring and do not change enrollment status.</p>
    </div>
</div>

<?php renderFlash(); ?>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link <?= $view === 'queue' ? 'active' : '' ?>" href="?view=queue">
            Interview Queue <span class="badge text-bg-warning ms-1"><?= $queueCount ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $view === 'search' ? 'active' : '' ?>" href="?view=search">Find a Learner</a>
    </li>
</ul>

<?php if ($view === 'search'): ?>
    <div class="card p-3 mb-3">
        <form method="get" class="d-flex gap-2">
            <input type="hidden" name="view" value="search">
            <input class="form-control" name="search" maxlength="100" placeholder="Search enrolled learner by name or LRN" value="<?= e($search) ?>" autofocus>
            <button class="btn btn-primary">Search</button>
        </form>
=======
        <h1>Guidance Assessments</h1>
        <p>Interview, comments, and approval only</p>
    </div>
</div>

<?php if ($msg): ?>
    <div class="alert alert-info">
        <?= e($msg) ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    </div>
<?php endif; ?>

<?php if (!$rows): ?>
    <div class="alert alert-info">
<<<<<<< HEAD
        <?php if ($view === 'queue'): ?>
            No pending interviews. Learners appear here when new students or transferees are enrolled.
        <?php elseif ($search === ''): ?>
            Search by learner name or LRN.
        <?php else: ?>
            No enrolled learners match your search.
        <?php endif; ?>
=======
        No learners with enrollment records in the current school year are available for guidance interviews. Ask the Registrar to create or assign the learner's pending enrollment first. Guidance approval does not by itself finalize enrollment; the Registrar must also verify the requirements.
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    </div>
<?php endif; ?>

<?php foreach ($groups as $section => $students): ?>
    <div class="card p-3 mb-3">
<<<<<<< HEAD
        <h5><?= e($section) ?></h5>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr><th>LRN</th><th>Learner</th><th>Category</th><th>Enrollment</th><th>Interview</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $row): $result = $row['guidance_assessment_status']; ?>
                        <tr>
                            <td><?= e($row['student_lrn']) ?></td>
                            <td><?= e($row['last_name'] . ', ' . $row['first_name']) ?></td>
                            <td><?= e($row['enrollment_category'] ?? '') ?></td>
                            <td><?= e($row['enrollment_status']) ?></td>
                            <td><span class="badge <?= RESULT_BADGES[$result] ?? 'text-bg-light' ?>"><?= e(RESULT_LABELS[$result] ?? $result) ?></span></td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#guide<?= (int)$row['enrollment_id'] ?>">
                                    <?= in_array($result, ['Passed', 'Failed'], true) ? 'Update' : 'Record Interview' ?>
                                </button>
=======
        <h5>
            <?= e($section) ?>
        </h5>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>LRN</th>
                        <th>Student</th>
                        <th>Interview Result</th>
                        <th>Enrollment</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($students as $row): ?>
                        <tr>
                            <td>
                                <?= e($row['student_lrn']) ?>
                            </td>

                            <td>
                                <?= e($row['last_name'] . ', ' . $row['first_name']) ?>
                            </td>

                            <td>
                                <?= e($row['enrollment_status']) ?>
                            </td>

                            <td>
                                <?= e($row['guidance_assessment_status']) ?>
                            </td>

                            <td>
                                <?php if (in_array(
                                    $row['enrollment_status'],
                                    ['Officially Enrolled', 'Withdrawn', 'Rejected', 'Completed'],
                                    true
                                )): ?>
                                    <span class="text-muted small">
                                        Read-only
                                    </span>
                                <?php else: ?>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#guide<?= (int) $row['enrollment_id'] ?>"
                                    >
                                        <?= in_array(
                                            $row['guidance_assessment_status'],
                                            ['Passed', 'Failed'],
                                            true
                                        ) ? 'Edit Result' : 'Assess' ?>
                                    </button>
                                <?php endif; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endforeach; ?>

<<<<<<< HEAD
<?php foreach ($rows as $row):
    $modalId = 'guide' . (int)$row['enrollment_id'];
    $details = [
        'LRN' => $row['student_lrn'],
        'Sex' => $row['sex'],
        'Birthdate' => $row['birth_date'],
        'Category' => $row['enrollment_category'],
        'Previous School' => $row['previous_school'],
        'Address' => implode(', ', array_filter([$row['current_barangay'], $row['current_municipality'], $row['current_province']])),
        'Contact Number' => $row['student_contact_number'],
        'Parent / Guardian' => $row['parent_guardian_name'],
        'Guardian Contact' => $row['parent_guardian_contact'],
        '4Ps Beneficiary' => (int)$row['is_4ps_beneficiary'] ? 'Yes' : 'No',
    ];
?>
    <div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-labelledby="<?= $modalId ?>Title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="<?= $modalId ?>Title"><?= e($row['last_name'] . ', ' . $row['first_name'] . ' ' . ($row['middle_name'] ?? '')) ?></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-4">
                        <?php foreach ($details as $label => $value): ?>
                            <div class="col-md-4">
                                <small class="text-muted d-block"><?= e($label) ?></small>
                                <strong><?= e(($value ?? '') !== '' ? $value : '—') ?></strong>
=======
<?php foreach ($rows as $row): ?>
    <div
        class="modal fade"
        id="guide<?= (int) $row['enrollment_id'] ?>"
        tabindex="-1"
        aria-hidden="true"
    >
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        Student Profile and Assessment
                    </h5>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>
                </div>

                <div class="modal-body">
                    <h6>
                        <?= e(
                            $row['last_name'] . ', ' .
                            $row['first_name'] . ' ' .
                            ($row['middle_name'] ?? '')
                        ) ?>
                    </h6>

                    <div class="row g-3 mb-4">
                        <?php foreach ([
                            'student_lrn' => 'LRN',
                            'sex' => 'Sex',
                            'birth_date' => 'Birthdate',
                            'student_status' => 'Student Status',
                            'previous_school' => 'Previous School',
                            'current_house_no' => 'House No.',
                            'current_street_sitio' => 'Street',
                            'current_barangay' => 'Barangay',
                            'current_municipality' => 'Municipality',
                            'current_province' => 'Province',
                            'student_contact_number' => 'Contact Number',
                            'parent_guardian_name' => 'Parent / Guardian',
                            'parent_guardian_contact' => 'Guardian Contact',
                            'emergency_contact_name' => 'Emergency Contact',
                            'emergency_contact_number' => 'Emergency Phone'
                        ] as $field => $label): ?>
                            <div class="col-md-4">
                                <small class="text-muted d-block">
                                    <?= e($label) ?>
                                </small>

                                <strong>
                                    <?= e($row[$field] ?? '') ?>
                                </strong>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <form method="post">
<<<<<<< HEAD
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="id" value="<?= (int)$row['enrollment_id'] ?>">

                        <label class="form-label" for="<?= $modalId ?>Result">Interview result</label>
                        <select class="form-select mb-3" id="<?= $modalId ?>Result" name="interview" required>
                            <?php foreach (INTERVIEW_RESULTS as $value): ?>
                                <option value="<?= e($value) ?>" <?= $value === $row['guidance_assessment_status'] ? 'selected' : '' ?>><?= e(RESULT_LABELS[$value]) ?></option>
                            <?php endforeach; ?>
                        </select>

                        <label class="form-label" for="<?= $modalId ?>Notes">Remarks <span class="small text-muted">(required for follow-up)</span></label>
                        <textarea class="form-control" id="<?= $modalId ?>Notes" name="notes" maxlength="500" rows="3"
                                  placeholder="Interview findings or follow-up plan"><?= e($row['guidance_assessment_remarks'] ?? '') ?></textarea>

                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save</button>
=======
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e(csrfToken()) ?>"
                        >

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int) $row['enrollment_id'] ?>"
                        >

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">
                                    Interview
                                </label>

                                <select
                                    name="interview"
                                    class="form-select"
                                    required
                                >
                                    <option
                                        value=""
                                        <?= !in_array(
                                            $row['guidance_assessment_status'],
                                            ['Passed', 'Failed'],
                                            true
                                        ) ? 'selected' : '' ?>
                                        disabled
                                    >
                                        Select result
                                    </option>

                                    <?php foreach (['Pending', 'Passed', 'Failed'] as $v): ?>
                                        <option
                                            value="<?= e($v) ?>"
                                            <?= $v === $row['guidance_assessment_status'] ? 'selected' : '' ?>
                                        >
                                            <?= e($v) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-12">
                                <label class="form-label">
                                    Remarks
                                </label>

                                <textarea
                                    name="notes"
                                    class="form-control"
                                    maxlength="500"
                                    rows="3"
                                    placeholder="Enter interview findings or reassessment remarks"
                                ><?= e($row['guide_notes'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button
                                type="button"
                                class="btn btn-outline-secondary"
                                data-bs-dismiss="modal"
                            >
                                Cancel
                            </button>

                            <button
                                type="submit"
                                name="save"
                                class="btn btn-primary"
                            >
                                Save
                            </button>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<?php require 'includes/footer.php'; ?>
