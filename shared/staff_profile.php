<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

<<<<<<< HEAD
requireRole([
    'System Administrator',
    'School Head',
    'School Registrar',
    'Administrative Officer',
    'Administrative Assistant',
    'Guidance Counselor',
    'Clinic Personnel',
    'Teacher Adviser',
    'Subject Teacher',
]);

$q = $pdo->prepare(
    'SELECT u.username, u.role, u.created_at,
            COALESCE(t.employee_number, sp.employee_number) AS employee_number,
            COALESCE(t.first_name, sp.first_name) AS first_name,
            COALESCE(t.middle_name, sp.middle_name) AS middle_name,
            COALESCE(t.last_name, sp.last_name) AS last_name,
            COALESCE(t.email, sp.email) AS email,
            COALESCE(t.contact_number, sp.contact_number) AS contact_number,
            sp.address,
            t.employment_status
     FROM users u
     LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
     LEFT JOIN teachers t ON t.user_id = u.user_id
     WHERE u.user_id = ?'
);
$q->execute([$_SESSION['user_id']]);
$staff = $q->fetch(PDO::FETCH_ASSOC) ?: [];
$isTeacher = in_array($_SESSION['role'], ['Teacher Adviser', 'Subject Teacher'], true);

$fullName = trim(implode(' ', array_filter([$staff['first_name'] ?? '', $staff['middle_name'] ?? '', $staff['last_name'] ?? ''])));
$initial = strtoupper(substr($staff['first_name'] ?? $staff['username'] ?? '?', 0, 1));

$fields = [
    ['Employee Number', $staff['employee_number'] ?? null, 'col-md-4'],
    ['Role',            $staff['role'] ?? $_SESSION['role'], 'col-md-4'],
    ['Username',        $staff['username'] ?? null, 'col-md-4'],
    ['Email',           $staff['email'] ?? null, 'col-md-6'],
    ['Contact Number',  $staff['contact_number'] ?? null, 'col-md-6'],
    ['Address',         $staff['address'] ?? null, 'col-12'],
];

if ($isTeacher) {
    array_splice($fields, 3, 0, [['Employment Status', $staff['employment_status'] ?? null, 'col-md-4']]);
}
=======
requireRole(['Scholarship Coordinator']);

$q = $pdo->prepare('
    SELECT u.username, u.role, s.*
    FROM users u
    LEFT JOIN staff_profiles s ON s.user_id=u.user_id
    WHERE u.user_id=?
');

$q->execute([$_SESSION['user_id']]);
$row = $q->fetch();
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

require 'includes/header.php';
?>

<<<<<<< HEAD
<div class="page-heading">
    <div>
        <h1>My Profile</h1>
        <p>Your employee information. Ask the Administrator to correct any details.</p>
    </div>
</div>

<div class="card p-4">
    <div class="d-flex align-items-center gap-3 mb-4">
        <div class="brand-mark rounded-circle" style="width:58px;height:58px;font-size:25px" aria-hidden="true"><?= e($initial) ?></div>
        <div>
            <h4 class="mb-1"><?= e($fullName !== '' ? $fullName : ($staff['username'] ?? 'Staff Profile')) ?></h4>
            <div class="small-note"><?= e($staff['role'] ?? $_SESSION['role']) ?></div>
        </div>
    </div>

    <?php if (empty($staff['employee_number'])): ?>
        <div class="alert alert-warning">No employee profile is linked to this account yet. Contact the Administrator.</div>
    <?php endif; ?>

    <div class="row g-3">
        <?php foreach ($fields as [$label, $value, $width]): ?>
            <div class="<?= $width ?>">
                <span class="small-note"><?= e($label) ?></span>
                <div><?= e(trim((string)$value) !== '' ? $value : '—') ?></div>
            </div>
        <?php endforeach; ?>
    </div>
=======
<h2>My Profile</h2>

<div class="card p-4">
    <h4>
        <?= e(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) ?>
    </h4>

    <p>Username: <?= e($row['username']) ?></p>
    <p>Role: <?= e($row['role']) ?></p>
    <p>Email: <?= e($row['email'] ?? '—') ?></p>
    <p>Contact: <?= e($row['contact_number'] ?? '—') ?></p>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
</div>

<?php require 'includes/footer.php'; ?>
