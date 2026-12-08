<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['Guidance Counselor']);

<<<<<<< HEAD
const RESULT_LABELS = ['Passed' => 'Completed', 'Failed' => 'For Follow-up', 'Pending' => 'Pending', 'Not Required' => 'Not required'];

$search = trim((string)($_GET['q'] ?? ''));
=======
$search = trim((string) ($_GET['q'] ?? ''));

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
$students = [];
$error = '';

if ($search !== '') {
    if (mb_strlen($search) < 2) {
        $error = 'Enter at least 2 characters.';
    } else {
<<<<<<< HEAD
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

=======
        $stmt = $pdo->prepare("
            SELECT *
            FROM students
            WHERE student_lrn LIKE ?
                OR CONCAT_WS(' ', first_name, middle_name, last_name) LIKE ?
                OR CONCAT_WS(' ', last_name, first_name, middle_name) LIKE ?
            ORDER BY last_name, first_name
            LIMIT 30
        ");

        $like = '%' . $search . '%';

        $stmt->execute([$like, $like, $like]);

        $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

$historyStmt = $pdo->prepare("
    SELECT
        e.enrollment_status,
        e.guidance_assessment_status,
        e.guidance_assessment_remarks,
        sy.school_year_name,
        sy.year_status,
        cs.grade_level,
        cs.section_name
    FROM enrollments e
    JOIN school_years sy
        ON sy.school_year_id = e.school_year_id
    LEFT JOIN class_sections cs
        ON cs.section_id = e.section_id
    WHERE e.student_lrn = ?
    ORDER BY sy.school_year_id DESC, e.enrollment_id DESC
");

$info = [
    'student_lrn' => 'LRN',
    'last_name' => 'Last Name',
    'first_name' => 'First Name',
    'middle_name' => 'Middle Name',
    'sex' => 'Sex',
    'birth_date' => 'Birthdate',
    'student_contact_number' => 'Contact Number',
    'current_barangay' => 'Barangay',
    'current_municipality' => 'Municipality',
    'current_province' => 'Province',
    'parent_guardian_name' => 'Parent / Guardian',
    'parent_guardian_contact' => 'Guardian Contact'
];

if ($students) {
    $recent = $_SESSION['guidance_recent_views'] ?? [];

    foreach (array_reverse($students) as $row) {
        $lrn = (string) $row['student_lrn'];

        $recent = array_values(array_filter(
            $recent,
            static fn($r) => ($r['lrn'] ?? '') !== $lrn
        ));

        array_unshift($recent, [
            'lrn' => $lrn,
            'name' => trim($row['last_name'] . ', ' . $row['first_name']),
            'at' => date('Y-m-d H:i')
        ]);
    }

    $_SESSION['guidance_recent_views'] = array_slice($recent, 0, 10);
}

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Student Masterlist</h1>
<<<<<<< HEAD
        <p>Search a learner to see their profile, enrollment history and past interview results.</p>
=======
        <p>Search once to display student profiles and enrollment history below.</p>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    </div>
</div>

<div class="card p-3 mb-3">
<<<<<<< HEAD
    <form method="get" class="d-flex gap-2">
        <input name="q" class="form-control" value="<?= e($search) ?>" placeholder="Enter learner LRN or name"
               maxlength="100" required autofocus aria-label="Search learner">
        <button class="btn btn-primary" type="submit">Search</button>
=======
    <form
        method="get"
        action="../guidance/guidance_students.php"
        class="row g-2"
    >
        <div class="col-md-9">
            <input
                name="q"
                class="form-control"
                value="<?= e($search) ?>"
                placeholder="Enter student LRN or name"
                maxlength="100"
                required
                autofocus
            >
        </div>

        <div class="col-md-3">
            <button class="btn btn-primary w-100" type="submit">
                Search
            </button>
        </div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    </form>
</div>

<?php if ($error): ?>
<<<<<<< HEAD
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
=======
    <div class="alert alert-warning">
        <?= e($error) ?>
    </div>
<?php elseif ($search !== '' && !$students): ?>
    <div class="alert alert-info">
        No matching students found.
    </div>
<?php endif; ?>

<?php if ($students): ?>
    <p class="text-muted small">
        Showing <?= count($students) ?> matching student(s). No additional View button required.
    </p>
<?php endif; ?>

<?php foreach ($students as $student): ?>
    <div class="card p-3 mb-3">
        <h5 class="mb-1">
            <?= e($student['last_name'] . ', ' . $student['first_name'] . ' ' . ($student['middle_name'] ?? '')) ?>
        </h5>

        <p class="text-muted small">
            LRN: <?= e($student['student_lrn']) ?>
        </p>

        <h6>Student Information</h6>

        <div class="row g-3 mb-3">
            <?php foreach ($info as $field => $label): ?>
                <?php if (!array_key_exists($field, $student)) continue; ?>

                <div class="col-md-4">
                    <div class="small text-muted">
                        <?= e($label) ?>
                    </div>

                    <strong>
                        <?= e((string) ($student[$field] ?? '')) ?>
                    </strong>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                </div>
            <?php endforeach; ?>
        </div>

<<<<<<< HEAD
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
=======
        <h6>Enrollment and Guidance History</h6>

        <?php
        $historyStmt->execute([$student['student_lrn']]);
        $history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
        ?>

        <?php if (!$history): ?>
            <p class="text-muted small">
                No enrollment records yet.
            </p>
        <?php endif; ?>

        <?php foreach ($history as $rec): ?>
            <div class="border rounded p-3 mb-2">
                <strong>
                    <?= e($rec['school_year_name']) ?>
                </strong>

                · <?= e(($rec['grade_level'] ?? 'Unassigned') . ' / ' . ($rec['section_name'] ?? 'Unassigned')) ?>

                <div class="small text-muted">
                    Enrollment: <?= e($rec['enrollment_status']) ?>
                    · Interview: <?= e($rec['guidance_assessment_status'] ?? 'Pending') ?>
                </div>

                <?php if (trim((string) ($rec['guidance_assessment_remarks'] ?? '')) !== ''): ?>
                    <div class="small">
                        Remarks: <?= e($rec['guidance_assessment_remarks']) ?>
                    </div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

<?php require 'includes/footer.php'; ?>
