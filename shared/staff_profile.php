<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/ph_address.php';
require_once 'includes/employee_helpers.php';

requireRole([
    'System Administrator',
    'School Head',
    'School Registrar',
    'Administrative Officer',
    'Administrative Assistant',
    'Guidance Counselor',
    'Clinic Personnel',
    'Scholarship Coordinator',
    'Teacher Adviser',
    'Subject Teacher',
]);

$userId = (int)$_SESSION['user_id'];
$editing = isset($_GET['edit']);

function loadStaff(PDO $pdo, int $userId, bool $lock = false): array
{
    $q = $pdo->prepare(
        'SELECT u.username, u.role, sp.*, t.employment_status AS teacher_status
         FROM users u
         LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
         LEFT JOIN teachers t ON t.user_id = u.user_id
         WHERE u.user_id = ?' . ($lock ? ' FOR UPDATE' : '')
    );
    $q->execute([$userId]);

    return $q->fetch(PDO::FETCH_ASSOC) ?: [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        $pdo->beginTransaction();
        $stored = loadStaff($pdo, $userId, true);
        if (empty($stored['user_id'])) {
            throw new RuntimeException('No employee profile is linked to this account yet. Contact the Administrator.');
        }

        $input = array_merge($_POST, [
            'first_name'  => $stored['first_name'],
            'middle_name' => $stored['middle_name'],
            'last_name'   => $stored['last_name'],
        ]);
        try {
            $profile = employeeProfileFromInput($input, $stored);
        } catch (InvalidArgumentException $e) {
            throw new RuntimeException($e->getMessage());
        }
        unset($profile['first_name'], $profile['middle_name'], $profile['last_name']);

        $sets = implode(', ', array_map(static fn($c) => "`$c` = ?", array_keys($profile)));
        $pdo->prepare("UPDATE staff_profiles SET $sets WHERE user_id = ?")->execute([...array_values($profile), $userId]);
        $pdo->prepare('UPDATE teachers SET contact_number = ?, email = ? WHERE user_id = ?')
            ->execute([$profile['contact_number'], $profile['email'], $userId]);
        $pdo->commit();

        flashRedirect('staff_profile.php', 'success', 'Your information was updated.');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flashRedirect('staff_profile.php?edit=1', 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Staff profile: ' . $e->getMessage());
        flashRedirect('staff_profile.php?edit=1', 'danger', 'Unable to save your information. Please try again.');
    }
}

$staff = loadStaff($pdo, $userId);
$hasProfile = !empty($staff['user_id']);
$roleName = roleLabel($staff['role'] ?? $_SESSION['role']);
$fullName = trim(implode(' ', array_filter([$staff['first_name'] ?? '', $staff['middle_name'] ?? '', $staff['last_name'] ?? ''])));
$initial = strtoupper(substr($staff['first_name'] ?? $staff['username'] ?? '?', 0, 1));
$isTeacher = in_array($_SESSION['role'], ['Teacher Adviser', 'Subject Teacher'], true);

$fields = [
    ['Employee Number', $staff['employee_number'] ?? null, 'col-md-4'],
    ['Role',            $roleName, 'col-md-4'],
    ['Username',        $staff['username'] ?? null, 'col-md-4'],
    ['Email',           $staff['email'] ?? null, 'col-md-6'],
    ['Contact Number',  $staff['contact_number'] ?? null, 'col-md-6'],
    ['Address',         $staff['address'] ?? null, 'col-12'],
];
if ($isTeacher) {
    array_splice($fields, 3, 0, [['Employment Status', $staff['teacher_status'] ?? $staff['employment_status'] ?? null, 'col-md-4']]);
}

$emergency = [
    ['Contact Person', $staff['emergency_contact_name'] ?? null, 'col-md-5'],
    ['Relationship',   $staff['emergency_contact_relationship'] ?? null, 'col-md-3'],
    ['Contact Number', $staff['emergency_contact_number'] ?? null, 'col-md-4'],
];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Profile</h1>
        <p>Keep your contact details, address and emergency contact up to date. Ask the Administrator to correct your name or employee number.</p>
    </div>
    <?php if ($hasProfile && !$editing): ?>
        <a class="btn btn-primary" href="staff_profile.php?edit=1">Edit My Information</a>
    <?php endif; ?>
</div>

<?php if (!$hasProfile): ?>
    <div class="alert alert-warning">No employee profile is linked to this account yet. Contact the Administrator.</div>
<?php endif; ?>

<?php if ($hasProfile && empty($staff['emergency_contact_name']) && !$editing): ?>
    <div class="alert alert-warning">Your emergency contact is not on file yet. <a href="staff_profile.php?edit=1">Add it now</a>.</div>
<?php endif; ?>

<div class="card p-4 mb-3">
    <div class="d-flex align-items-center gap-3 mb-4">
        <div class="brand-mark rounded-circle" style="width:58px;height:58px;font-size:25px" aria-hidden="true"><?= e($initial) ?></div>
        <div>
            <h4 class="mb-1"><?= e($fullName !== '' ? $fullName : ($staff['username'] ?? 'Staff Profile')) ?></h4>
            <div class="small-note"><?= e($roleName) ?></div>
        </div>
    </div>

    <?php if ($editing && $hasProfile): ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <?php renderEmployeeProfileFields($staff, 'me_', false); ?>
            <div class="d-flex gap-2 mt-4">
                <button class="btn btn-primary" type="submit">Save Changes</button>
                <a class="btn btn-outline-secondary" href="staff_profile.php">Cancel</a>
            </div>
        </form>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($fields as [$label, $value, $width]): ?>
                <div class="<?= $width ?>">
                    <span class="small-note"><?= e($label) ?></span>
                    <div><?= e(trim((string)$value) !== '' ? $value : '—') ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <h6 class="text-muted mt-4">Emergency Contact</h6>
        <div class="row g-3">
            <?php foreach ($emergency as [$label, $value, $width]): ?>
                <div class="<?= $width ?>">
                    <span class="small-note"><?= e($label) ?></span>
                    <div><?= e(trim((string)$value) !== '' ? $value : '—') ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($editing): ?>
    <script src="../assets/ph-address.js"></script>
<?php endif; ?>
<?php require 'includes/footer.php'; ?>
