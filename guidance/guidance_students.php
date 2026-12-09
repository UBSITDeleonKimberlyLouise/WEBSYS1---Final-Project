<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['Guidance Counselor']);

const RESULT_LABELS = ['Passed' => 'Approved', 'Failed' => 'Rejected', 'Pending' => 'Pending', 'Not Required' => 'Not required'];

$search = trim((string)($_GET['q'] ?? ''));
$students = [];
$error = '';

if ($search !== '') {
    if (mb_strlen($search) < 2) {
        $error = 'Enter at least 2 characters.';
    } else {
        $like = '%' . $search . '%';
        $q = $pdo->prepare(
            "SELECT student_lrn, last_name, first_name, middle_name, sex, birth_date, student_contact_number,
                    current_barangay, current_municipality, current_province,
                    parent_guardian_name, parent_guardian_contact, is_4ps_beneficiary, previous_school
             FROM students
             WHERE student_lrn LIKE ?
                OR CONCAT_WS(' ', first_name, middle_name, last_name) LIKE ?
                OR CONCAT_WS(' ', last_name, first_name, middle_name) LIKE ?
             ORDER BY last_name, first_name
             LIMIT 30"
        );
        $q->execute([$like, $like, $like]);
        $students = $q->fetchAll(PDO::FETCH_ASSOC);
    }
}

$historyStmt = $pdo->prepare(
    'SELECT e.enrollment_status, e.enrollment_category, e.guidance_assessment_status, e.guidance_assessment_remarks,
            sy.school_year_name, cs.grade_level, cs.section_name
     FROM enrollments e
     JOIN school_years sy ON sy.school_year_id = e.school_year_id
     LEFT JOIN class_sections cs ON cs.section_id = e.section_id
     WHERE e.student_lrn = ?
     ORDER BY sy.school_year_id DESC, e.enrollment_id DESC'
);

$info = [
    'sex'                    => 'Sex',
    'birth_date'             => 'Birthdate',
    'student_contact_number' => 'Contact Number',
    'address'                => 'Address',
    'parent_guardian_name'   => 'Parent / Guardian',
    'parent_guardian_contact'=> 'Guardian Contact',
    'previous_school'        => 'Previous School',
    'is_4ps_beneficiary'     => '4Ps Beneficiary',
];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Learner Guidance Records</h1>
        <p>Search a learner to see their profile, enrollment history and past interview results.</p>
    </div>
</div>

<div class="card p-3 mb-3">
    <form method="get" class="d-flex gap-2">
        <input name="q" class="form-control" value="<?= e($search) ?>" placeholder="Enter learner LRN or name"
               maxlength="100" required autofocus aria-label="Search learner">
        <button class="btn btn-primary" type="submit">Search</button>
    </form>
</div>

<?php if ($error): ?>
    <div class="alert alert-warning"><?= e($error) ?></div>
<?php elseif ($search !== '' && !$students): ?>
    <div class="alert alert-info">No matching learners found.</div>
<?php elseif ($students): ?>
    <p class="text-muted small"><?= count($students) ?> matching learner<?= count($students) === 1 ? '' : 's' ?>.</p>
<?php endif; ?>

<?php foreach ($students as $student):
    $student['address'] = implode(', ', array_filter([$student['current_barangay'], $student['current_municipality'], $student['current_province']]));
    $student['is_4ps_beneficiary'] = (int)$student['is_4ps_beneficiary'] ? 'Yes' : 'No';
    $historyStmt->execute([$student['student_lrn']]);
    $history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
?>
    <div class="card p-3 mb-3">
        <h5 class="mb-1"><?= e($student['last_name'] . ', ' . $student['first_name'] . ' ' . ($student['middle_name'] ?? '')) ?></h5>
        <p class="text-muted small">LRN <?= e($student['student_lrn']) ?></p>

        <div class="row g-3 mb-3">
            <?php foreach ($info as $field => $label): ?>
                <div class="col-md-3">
                    <div class="small text-muted"><?= e($label) ?></div>
                    <strong><?= e(($student[$field] ?? '') !== '' ? $student[$field] : '—') ?></strong>
                </div>
            <?php endforeach; ?>
        </div>

        <h6>Enrollment and Interview History</h6>
        <?php if (!$history): ?>
            <p class="text-muted small mb-0">No enrollment records yet.</p>
        <?php endif; ?>
        <?php foreach ($history as $rec): ?>
            <div class="border rounded p-2 mb-2">
                <strong><?= e($rec['school_year_name']) ?></strong>
                · <?= e(($rec['grade_level'] ?? 'Unassigned') . ' / ' . ($rec['section_name'] ?? 'Unassigned')) ?>
                <div class="small text-muted">
                    <?= e($rec['enrollment_category'] ?? '') ?> · <?= e($rec['enrollment_status']) ?>
                    · Interview: <?= e(RESULT_LABELS[$rec['guidance_assessment_status']] ?? $rec['guidance_assessment_status']) ?>
                </div>
                <?php if (trim((string)($rec['guidance_assessment_remarks'] ?? '')) !== ''): ?>
                    <div class="small">Remarks: <?= e($rec['guidance_assessment_remarks']) ?></div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

<?php require 'includes/footer.php'; ?>
