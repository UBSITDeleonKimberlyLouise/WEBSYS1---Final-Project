<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/ph_address.php';
require_once 'includes/passwords.php';

requireRole(['System Administrator']);

$staffRoles = [
    'School Head'              => 'Views and monitors enrollment, records, teachers and reports. Does not encode enrollment.',
    'School Registrar'         => 'Reviews registrations, verifies requirements and manages student records.',
    'Administrative Officer'   => 'Administrative staff. Dashboard totals and announcements only; no access to sensitive student records.',
    'Administrative Assistant' => 'Administrative staff. Dashboard totals and announcements only; no access to sensitive student records.',
    'Guidance Counselor'       => 'Guidance interviews and guidance records.',
    'Clinic Personnel'         => 'Student emergency contacts and health information.',
    'Teacher Adviser'          => 'Advisory section: enrolling students, daily attendance, SF 2 and grades.',
    'Subject Teacher'          => 'Assigned subjects, schedules and grade encoding.',
];

$teacherRoles = ['Teacher Adviser', 'Subject Teacher'];
$officeRoles  = array_values(array_diff(array_keys($staffRoles), $teacherRoles));

function roleFamily(string $role, array $teacherRoles, array $officeRoles): array
{
    if (in_array($role, $teacherRoles, true)) {
        return $teacherRoles;
    }
    if (in_array($role, $officeRoles, true)) {
        return $officeRoles;
    }
    return [];
}

function redirectWithFlash(string $type, string $text): void
{
    $_SESSION['accounts_flash'] = [$type, $text];
    $query = $_SERVER['QUERY_STRING'] ?? '';
    header('Location: manage_accounts.php' . ($query !== '' ? '?' . $query : ''), true, 303);
    exit;
}

function currentAdvisorySection(PDO $pdo, int $userId): ?string
{
    $q = $pdo->prepare(
        "SELECT cs.section_name FROM class_sections cs
         JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE t.user_id = ? AND sy.year_status = 'Current' LIMIT 1"
    );
    $q->execute([$userId]);
    $section = $q->fetchColumn();

    return $section === false ? null : (string)$section;
}

$createError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $action = $_POST['account_action'] ?? '';
    $uid    = (int)($_POST['user_id'] ?? 0);

    try {
        if ($action === 'archive' || $action === 'restore') {
            $q = $pdo->prepare('SELECT user_id, role FROM users WHERE user_id = ?');
            $q->execute([$uid]);
            $target = $q->fetch();

            if (!$target) {
                throw new Exception('Account not found.');
            }
            if ($target['role'] === 'System Administrator') {
                throw new Exception('Administrator accounts cannot be archived here.');
            }
            if ($action === 'archive' && ($section = currentAdvisorySection($pdo, $uid)) !== null) {
                throw new Exception('This teacher still advises ' . $section . '. Assign another adviser in Teacher Assignments before archiving.');
            }

            $status = $action === 'archive' ? 'Inactive' : 'Active';

            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET account_status = ? WHERE user_id = ?')->execute([$status, $uid]);
            $pdo->prepare('UPDATE staff_profiles SET employment_status = ? WHERE user_id = ?')->execute([$status, $uid]);
            $pdo->prepare('UPDATE teachers SET employment_status = ? WHERE user_id = ?')->execute([$status, $uid]);
            $pdo->commit();

            redirectWithFlash('success', $status === 'Inactive'
                ? 'Account archived. Existing school records are preserved.'
                : 'Account restored.');
        }

        if ($action === 'reset_account_password') {
            $temporaryPassword = temporaryPassword();
            $reset = $pdo->prepare(
                "UPDATE users SET password_hash = ?, must_change_password = 1
                 WHERE user_id = ? AND account_status = 'Active' AND role <> 'System Administrator'"
            );
            $reset->execute([password_hash($temporaryPassword, PASSWORD_DEFAULT), $uid]);

            if ($reset->rowCount() !== 1) {
                throw new Exception('Only active, non-administrator accounts can be reset.');
            }

            $username = $pdo->prepare('SELECT username FROM users WHERE user_id = ?');
            $username->execute([$uid]);

            redirectWithFlash('success', 'Temporary password for ' . $username->fetchColumn() . ': ' . $temporaryPassword
                . ' — shown only once. Verify identity before giving it; a new password is required at next login.');
        }

        if ($action === 'change_role') {
            $newRole = $_POST['new_role'] ?? '';

            $q = $pdo->prepare("SELECT user_id, role FROM users WHERE user_id = ? AND role NOT IN ('System Administrator', 'Student')");
            $q->execute([$uid]);
            $target = $q->fetch();

            if (!$target) {
                throw new Exception('Employee account not found.');
            }
            if (!in_array($newRole, roleFamily($target['role'], $teacherRoles, $officeRoles), true)) {
                throw new Exception('Teacher roles can only change to another teacher role, and office roles to another office role.');
            }

            if ($target['role'] === 'Teacher Adviser' && $newRole !== 'Teacher Adviser'
                && ($section = currentAdvisorySection($pdo, $uid)) !== null) {
                throw new Exception('This teacher still advises ' . $section . '. Assign another adviser in Teacher Assignments before changing the role.');
            }

            $pdo->prepare('UPDATE users SET role = ? WHERE user_id = ?')->execute([$newRole, $uid]);

            redirectWithFlash('success', 'Role changed to ' . $newRole . '. Existing assignments and records were preserved.');
        }

        if ($action === 'edit_staff') {
            $first   = trim($_POST['first_name'] ?? '');
            $middle  = trim($_POST['middle_name'] ?? '');
            $last    = trim($_POST['last_name'] ?? '');
            $contact = trim($_POST['contact_number'] ?? '');
            $email   = trim($_POST['email'] ?? '');

            if ($first === '' || $last === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                throw new Exception('Enter a valid name and email.');
            }
            if (mb_strlen($first) > 60 || mb_strlen($middle) > 60 || mb_strlen($last) > 60
                || mb_strlen($contact) > 20 || mb_strlen($email) > 120) {
                throw new Exception('One of the fields is too long.');
            }

            $pdo->beginTransaction();

            $q = $pdo->prepare(
                "SELECT sp.* FROM users u JOIN staff_profiles sp ON sp.user_id = u.user_id
                 WHERE u.user_id = ? AND u.role NOT IN ('Student', 'System Administrator') FOR UPDATE"
            );
            $q->execute([$uid]);
            $profile = $q->fetch(PDO::FETCH_ASSOC);
            if (!$profile) {
                throw new Exception('Employee profile not found.');
            }

            try {
                $address = addressFromInput($_POST, '', 'address', true, addressValues($profile, ''));
            } catch (InvalidArgumentException $addressError) {
                throw new Exception($addressError->getMessage());
            }

            $pdo->prepare(
                'UPDATE staff_profiles SET first_name = ?, middle_name = ?, last_name = ?, house_no = ?, street_sitio = ?, barangay = ?,
                        municipality = ?, province = ?, zip_code = ?, address = ?, contact_number = ?, email = ? WHERE user_id = ?'
            )->execute([
                $first, $middle ?: null, $last, ...array_values(addressColumns($address, '')),
                formatAddress($address) ?: ($profile['address'] ?? null), $contact ?: null, $email ?: null, $uid,
            ]);
            $pdo->prepare('UPDATE teachers SET first_name = ?, middle_name = ?, last_name = ?, contact_number = ?, email = ? WHERE user_id = ?')
                ->execute([$first, $middle ?: null, $last, $contact ?: null, $email ?: null, $uid]);

            $pdo->commit();

            redirectWithFlash('success', 'Employee profile updated.');
        }

        if ($action === 'create_staff') {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $role     = $_POST['role'] ?? '';
            $employee = trim($_POST['employee_number'] ?? '');
            $first    = trim($_POST['first_name'] ?? '');
            $middle   = trim($_POST['middle_name'] ?? '');
            $last     = trim($_POST['last_name'] ?? '');
            $contact  = trim($_POST['contact_number'] ?? '');
            $email    = trim($_POST['email'] ?? '');

            try {
                if (
                    $username === '' || strlen($password) < 8 || !array_key_exists($role, $staffRoles)
                    || $employee === '' || $first === '' || $last === ''
                    || $contact === '' || $email === ''
                ) {
                    throw new Exception('Complete the username, a password of at least 8 characters, role, employee number, name, contact number and email.');
                }

                try {
                    $address = addressFromInput($_POST, '', 'address');
                } catch (InvalidArgumentException $addressError) {
                    throw new Exception($addressError->getMessage());
                }

                if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                    throw new Exception('Usernames are 3–50 characters: letters, numbers, dots, dashes or underscores.');
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Enter a valid email address.');
                }

                $pdo->beginTransaction();

                $pdo->prepare('INSERT INTO users (username, password_hash, role, must_change_password, created_by) VALUES (?, ?, ?, 1, ?)')
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role, $_SESSION['user_id']]);
                $newId = (int)$pdo->lastInsertId();

                $pdo->prepare(
                    "INSERT INTO staff_profiles (user_id, employee_number, first_name, middle_name, last_name, house_no, street_sitio, barangay,
                                                 municipality, province, zip_code, address, contact_number, email, employment_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
                )->execute([
                    $newId, $employee, $first, $middle ?: null, $last, ...array_values(addressColumns($address, '')),
                    formatAddress($address), $contact, $email,
                ]);

                if (in_array($role, $teacherRoles, true)) {
                    $pdo->prepare('INSERT INTO teachers (user_id, employee_number, first_name, middle_name, last_name, contact_number, email) VALUES (?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$newId, $employee, $first, $middle ?: null, $last, $contact, $email]);
                }

                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $createError = $e instanceof PDOException
                    ? 'That username or employee number is already in use.'
                    : $e->getMessage();
            }

            if ($createError === '') {
                redirectWithFlash('success', $role . ' account created for ' . $first . ' ' . $last
                    . '. They must change the temporary password at first login.');
            }
        } elseif (!in_array($action, ['archive', 'restore', 'reset_account_password', 'change_role', 'edit_staff'], true)) {
            throw new Exception('Unknown account action.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        redirectWithFlash('danger', $e instanceof PDOException
            ? 'Unable to complete the action. Please try again.'
            : $e->getMessage());
    }
}

$flash = $_SESSION['accounts_flash'] ?? null;
unset($_SESSION['accounts_flash']);

$group      = ($_GET['group'] ?? 'Employee') === 'Student' ? 'Student' : 'Employee';
$roleFilter = $group === 'Employee' && array_key_exists($_GET['role'] ?? '', $staffRoles) ? $_GET['role'] : '';
$search     = trim((string)($_GET['q'] ?? ''));
$page       = max(1, min(10000, (int)($_GET['page'] ?? 1)));
$offset     = ($page - 1) * 25;

$summary = ['Employee' => ['Active' => 0, 'Inactive' => 0], 'Student' => ['Active' => 0, 'Inactive' => 0]];
$roleCounts = array_fill_keys(array_keys($staffRoles), 0);

$countRows = $pdo->query(
    "SELECT role, account_status, COUNT(*) total FROM users
     WHERE role <> 'System Administrator'
     GROUP BY role, account_status"
)->fetchAll();

foreach ($countRows as $row) {
    $bucket = $row['role'] === 'Student' ? 'Student' : 'Employee';
    $status = $row['account_status'] === 'Active' ? 'Active' : 'Inactive';
    $summary[$bucket][$status] += (int)$row['total'];

    if ($row['account_status'] === 'Active' && isset($roleCounts[$row['role']])) {
        $roleCounts[$row['role']] += (int)$row['total'];
    }
}

$where  = ["u.role <> 'System Administrator'", $group === 'Student' ? "u.role = 'Student'" : "u.role <> 'Student'"];
$params = [];

if ($roleFilter !== '') {
    $where[]  = 'u.role = ?';
    $params[] = $roleFilter;
}

if ($search !== '') {
    $where[] = "(u.username LIKE ?
                 OR CONCAT_WS(' ', sp.first_name, sp.last_name, t.first_name, t.last_name, s.first_name, s.last_name) LIKE ?
                 OR COALESCE(sp.employee_number, t.employee_number, s.student_lrn) LIKE ?)";
    array_push($params, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}

$stmt = $pdo->prepare(
    "SELECT u.user_id, u.username, u.role, u.account_status, u.created_at,
            sp.first_name, sp.middle_name, sp.last_name, sp.address,
            sp.house_no, sp.street_sitio, sp.barangay, sp.municipality, sp.province, sp.zip_code,
            COALESCE(
                NULLIF(CONCAT_WS(' ', sp.first_name, sp.middle_name, sp.last_name), ''),
                NULLIF(CONCAT_WS(' ', t.first_name, t.middle_name, t.last_name), ''),
                NULLIF(CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name), ''),
                '—'
            ) AS full_name,
            COALESCE(sp.employee_number, t.employee_number) AS employee_number,
            COALESCE(sp.contact_number, t.contact_number) AS contact_number,
            COALESCE(sp.email, t.email) AS email,
            s.student_lrn
     FROM users u
     LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
     LEFT JOIN teachers t ON t.user_id = u.user_id
     LEFT JOIN students s ON s.user_id = u.user_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY (u.account_status <> 'Active'), u.created_at DESC, u.user_id DESC
     LIMIT 26 OFFSET $offset"
);
$stmt->execute($params);
$accounts = $stmt->fetchAll();

$hasNext  = count($accounts) > 25;
$accounts = array_slice($accounts, 0, 25);

function pageLink(array $changes): string
{
    $query = array_merge(
        ['group' => $_GET['group'] ?? null, 'role' => $_GET['role'] ?? null, 'q' => $_GET['q'] ?? null],
        $changes
    );
    return 'manage_accounts.php?' . http_build_query(array_filter($query, static function ($v) {
        return $v !== null && $v !== '';
    }));
}

$createOpen = $createError !== '';
$old = static function (string $name) use ($createOpen): string {
    return $createOpen && is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
};

require 'includes/header.php';
?>

<div class="page-heading d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1>Manage Accounts</h1>
        <p>Create employee accounts, assign roles, and archive or restore access.</p>
    </div>
    <a class="btn btn-primary" href="#create-account" onclick="document.getElementById('create-account').open = true;">
        + Create Employee Account
    </a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash[0]) ?>"><?= e($flash[1]) ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card stat-card h-100">
            <div class="stat-label">Active Employees</div>
            <div class="stat-value"><?= (int)$summary['Employee']['Active'] ?></div>
            <div class="stat-note"><?= (int)$summary['Employee']['Inactive'] ?> archived</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat-card h-100">
            <div class="stat-label">Active Students</div>
            <div class="stat-value"><?= (int)$summary['Student']['Active'] ?></div>
            <div class="stat-note"><?= (int)$summary['Student']['Inactive'] ?> archived or alumni</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card stat-card h-100">
            <div class="stat-label">Roles Without Staff</div>
            <div class="stat-value"><?= count(array_filter($roleCounts, static function ($n) { return $n === 0; })) ?></div>
            <div class="stat-note">
                <?= e(implode(', ', array_keys(array_filter($roleCounts, static function ($n) { return $n === 0; }))) ?: 'Every role has at least one account') ?>
            </div>
        </div>
    </div>
</div>

<details class="card p-3 mb-4" id="create-account" <?= $createOpen ? 'open' : '' ?>>
    <summary class="h5 mb-0">Create Employee Account</summary>

    <?php if ($createError): ?>
        <div class="alert alert-danger mt-3 mb-0"><?= e($createError) ?></div>
    <?php endif; ?>

    <form method="post" class="mt-3" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="account_action" value="create_staff">

        <h6 class="text-muted">Login</h6>
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label" for="new_username">Username</label>
                <input class="form-control" id="new_username" name="username" maxlength="50"
                       placeholder="e.g. evelyn.reyes" pattern="[A-Za-z0-9._\-]{3,50}" autocomplete="off" value="<?= e($old('username')) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="new_password">Temporary Password</label>
                <input class="form-control" id="new_password" type="password" name="password" minlength="8"
                       placeholder="At least 8 characters" autocomplete="new-password" required>
                <div class="form-text">The employee must change it at first login.</div>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="new_role">Role</label>
                <select class="form-select" id="new_role" name="role" required
                        onchange="document.getElementById('role-help').textContent = this.selectedOptions[0].dataset.help || '';">
                    <option value="">Choose role</option>
                    <optgroup label="Office">
                        <?php foreach ($officeRoles as $r): ?>
                            <option value="<?= e($r) ?>" data-help="<?= e($staffRoles[$r]) ?>" <?= $old('role') === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="Teaching">
                        <?php foreach ($teacherRoles as $r): ?>
                            <option value="<?= e($r) ?>" data-help="<?= e($staffRoles[$r]) ?>" <?= $old('role') === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
                <div class="form-text" id="role-help"><?= e($staffRoles[$old('role')] ?? '') ?></div>
            </div>
        </div>

        <h6 class="text-muted">Employee Profile</h6>
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label" for="new_employee_number">Employee Number</label>
                <input class="form-control" id="new_employee_number" name="employee_number" placeholder="Employee ID"
                       value="<?= e($old('employee_number')) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="new_first_name">First Name</label>
                <input class="form-control" id="new_first_name" name="first_name" value="<?= e($old('first_name')) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="new_middle_name">Middle Name</label>
                <input class="form-control" id="new_middle_name" name="middle_name" value="<?= e($old('middle_name')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="new_last_name">Last Name</label>
                <input class="form-control" id="new_last_name" name="last_name" value="<?= e($old('last_name')) ?>" required>
            </div>

            <div class="col-md-3">
                <label class="form-label" for="new_contact">Contact Number</label>
                <input class="form-control" id="new_contact" name="contact_number" placeholder="09XXXXXXXXX"
                       value="<?= e($old('contact_number')) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="new_email">Email Address</label>
                <input class="form-control" id="new_email" type="email" name="email" placeholder="name@example.com"
                       value="<?= e($old('email')) ?>" required>
            </div>
        </div>

        <h6 class="text-muted mt-4">Address</h6>
        <?php renderAddressFields('', $createOpen ? $_POST : [], true, 'new_'); ?>

        <button class="btn btn-primary mt-3" type="submit">Create Account</button>
    </form>
</details>

<div class="card p-3">
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link <?= $group === 'Employee' ? 'active' : '' ?>" href="manage_accounts.php?group=Employee">
                Employees <span class="badge text-bg-light"><?= (int)array_sum($summary['Employee']) ?></span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $group === 'Student' ? 'active' : '' ?>" href="manage_accounts.php?group=Student">
                Students <span class="badge text-bg-light"><?= (int)array_sum($summary['Student']) ?></span>
            </a>
        </li>
    </ul>

    <form method="get" class="row g-2 mb-3">
        <input type="hidden" name="group" value="<?= e($group) ?>">
        <div class="<?= $group === 'Employee' ? 'col-md-6' : 'col-md-10' ?>">
            <input type="search" class="form-control" name="q" value="<?= e($search) ?>"
                   placeholder="<?= $group === 'Employee' ? 'Search name, username or employee number' : 'Search name, username or LRN' ?>">
        </div>
        <?php if ($group === 'Employee'): ?>
            <div class="col-md-4">
                <select class="form-select" name="role" aria-label="Filter by role">
                    <option value="">All roles</option>
                    <?php foreach ($staffRoles as $r => $help): ?>
                        <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>>
                            <?= e($r) ?> (<?= (int)$roleCounts[$r] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-2 d-grid">
            <button class="btn btn-outline-primary" type="submit">Search</button>
        </div>
    </form>

    <?php if (!$accounts): ?>
        <p class="text-muted mb-0">
            <?= $search !== '' || $roleFilter !== '' ? 'No matching accounts.' : 'No ' . strtolower($group) . ' accounts yet.' ?>
        </p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>Contact</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($accounts as $a): ?>
                        <?php $family = roleFamily($a['role'], $teacherRoles, $officeRoles); ?>
                        <tr class="<?= $a['account_status'] !== 'Active' ? 'text-muted' : '' ?>">
                            <td>
                                <strong><?= e($a['full_name']) ?></strong>
                                <div class="small text-muted">
                                    <?= e($a['role'] === 'Student' ? 'LRN ' . ($a['student_lrn'] ?? '—') : ($a['employee_number'] ?? '—')) ?>
                                </div>
                            </td>
                            <td><?= e($a['username']) ?></td>
                            <td>
                                <?php if ($family && $a['account_status'] === 'Active'): ?>
                                    <form method="post" class="d-flex gap-1">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="account_action" value="change_role">
                                        <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                        <select class="form-select form-select-sm" name="new_role" aria-label="Role" style="min-width: 190px;">
                                            <?php foreach ($family as $r): ?>
                                                <option <?= $a['role'] === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="btn btn-sm btn-outline-primary" type="submit"
                                                onclick="return confirm('Change this account\'s role?');">Save</button>
                                    </form>
                                <?php else: ?>
                                    <?= e($a['role']) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div><?= e($a['contact_number'] ?? '—') ?></div>
                                <div class="small text-muted"><?= e($a['email'] ?? '') ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $a['account_status'] === 'Active' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= e($a['account_status']) ?>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                    <?php if ($a['role'] !== 'Student' && !empty($a['first_name'])): ?>
                                        <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse"
                                                data-bs-target="#edit-<?= (int)$a['user_id'] ?>" aria-expanded="false">Edit</button>
                                    <?php endif; ?>

                                    <?php if ($a['account_status'] === 'Active'): ?>
                                        <form method="post" onsubmit="return confirm('Generate a new temporary password for this account? Verify identity first.');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="account_action" value="reset_account_password">
                                            <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Reset Password</button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('Archive this account? The person will no longer be able to log in.');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="account_action" value="archive">
                                            <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                            <button class="btn btn-sm btn-outline-danger" type="submit">Archive</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="account_action" value="restore">
                                            <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                            <button class="btn btn-sm btn-outline-success" type="submit">Restore</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php if ($a['role'] !== 'Student' && !empty($a['first_name'])): ?>
                            <tr class="collapse" id="edit-<?= (int)$a['user_id'] ?>">
                                <td colspan="6" class="bg-light">
                                    <form method="post" class="p-2">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="account_action" value="edit_staff">
                                        <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                        <?php $editId = 'edit' . (int)$a['user_id'] . '_'; ?>
                                        <div class="row g-3">
                                            <?php foreach (['first_name' => 'First Name', 'middle_name' => 'Middle Name', 'last_name' => 'Last Name', 'contact_number' => 'Contact Number', 'email' => 'Email'] as $field => $label): ?>
                                                <div class="<?= $field === 'email' ? 'col-md-4' : 'col-md-2' ?>">
                                                    <label class="form-label" for="<?= $editId . $field ?>"><?= e($label) ?></label>
                                                    <input class="form-control" id="<?= $editId . $field ?>" name="<?= $field ?>" value="<?= e($a[$field] ?? '') ?>"
                                                           <?= $field === 'email' ? 'type="email"' : '' ?>
                                                           <?= in_array($field, ['first_name', 'last_name'], true) ? 'required' : '' ?>>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                        <h6 class="text-muted mt-3">Address</h6>
                                        <?php if (empty($a['province']) && !empty($a['address'])): ?>
                                            <p class="small text-muted mb-2">Address on file: <?= e($a['address']) ?>. Choose the province, city and barangay to update it.</p>
                                        <?php endif; ?>
                                        <?php renderAddressFields('', $a, false, $editId); ?>
                                        <button class="btn btn-primary btn-sm mt-3" type="submit">Save Changes</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex gap-2">
            <?php if ($page > 1): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(pageLink(['page' => $page - 1])) ?>">Previous</a>
            <?php endif; ?>
            <?php if ($hasNext): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(pageLink(['page' => $page + 1])) ?>">Next</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script src="../assets/ph-address.js"></script>
<?php require 'includes/footer.php'; ?>
