<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/passwords.php';
require_once 'includes/employee_helpers.php';

requireRole(['System Administrator']);

const NEW_ACCOUNT_ROLES = OFFICE_ROLES + ['Teacher' => TEACHER_ROLE_HELP];

function accountsBack(): string
{
    $query = $_SERVER['QUERY_STRING'] ?? '';

    return 'manage_accounts.php' . ($query !== '' ? '?' . $query : '');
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

function createEmployee(PDO $pdo, array $input, int $creatorId): string
{
    $username = trim((string)($input['username'] ?? ''));
    $choice = (string)($input['role'] ?? '');
    $employeeNumber = trim((string)($input['employee_number'] ?? ''));

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        throw new InvalidArgumentException('Usernames are 3–50 characters: letters, numbers, dots, dashes or underscores.');
    }
    if (!array_key_exists($choice, NEW_ACCOUNT_ROLES)) {
        throw new InvalidArgumentException('Choose a role.');
    }
    if ($employeeNumber === '' || mb_strlen($employeeNumber) > 30) {
        throw new InvalidArgumentException('Enter the employee number.');
    }

    $profile = employeeProfileFromInput($input);
    $role = $choice === 'Teacher' ? 'Subject Teacher' : $choice;
    $password = temporaryPassword();

    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO users (username, password_hash, role, must_change_password, credentials_issued_at, created_by) VALUES (?, ?, ?, 1, NOW(), ?)')
        ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role, $creatorId]);
    $userId = (int)$pdo->lastInsertId();

    $columns = ['user_id' => $userId, 'employee_number' => $employeeNumber, 'employment_status' => 'Active'] + $profile;
    $pdo->prepare('INSERT INTO staff_profiles (`' . implode('`, `', array_keys($columns)) . '`) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')')
        ->execute(array_values($columns));

    if ($role === 'Subject Teacher') {
        $pdo->prepare('INSERT INTO teachers (user_id, employee_number, first_name, middle_name, last_name, contact_number, email) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $employeeNumber, $profile['first_name'], $profile['middle_name'], $profile['last_name'], $profile['contact_number'], $profile['email']]);
    }
    $pdo->commit();

    return $choice . ' account created for ' . $profile['first_name'] . ' ' . $profile['last_name'] . '. Username: ' . $username
        . ' · Temporary password: ' . $password . ' — shown only once. They must change it at first login.';
}

$createError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = (string)($_POST['account_action'] ?? '');
    $uid = (int)($_POST['user_id'] ?? 0);

    try {
        if ($action === 'create_staff') {
            try {
                flashRedirect('manage_accounts.php', 'success', createEmployee($pdo, $_POST, (int)$_SESSION['user_id']));
            } catch (InvalidArgumentException $e) {
                $createError = $e->getMessage();
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $createError = 'That username or employee number is already in use.';
            }
        } elseif ($action === 'archive' || $action === 'restore') {
            $q = $pdo->prepare("SELECT role FROM users WHERE user_id = ? AND role <> 'System Administrator'");
            $q->execute([$uid]);
            if ($q->fetchColumn() === false) {
                throw new RuntimeException('Account not found.');
            }
            if ($action === 'archive' && ($section = currentAdvisorySection($pdo, $uid)) !== null) {
                throw new RuntimeException('This teacher still advises ' . $section . '. Assign another adviser in Sections & Teachers before archiving.');
            }

            $status = $action === 'archive' ? 'Inactive' : 'Active';
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET account_status = ? WHERE user_id = ?')->execute([$status, $uid]);
            $pdo->prepare('UPDATE staff_profiles SET employment_status = ? WHERE user_id = ?')->execute([$status, $uid]);
            $pdo->prepare('UPDATE teachers SET employment_status = ? WHERE user_id = ?')->execute([$status, $uid]);
            $pdo->commit();

            flashRedirect(accountsBack(), 'success', $status === 'Inactive' ? 'Account archived. Existing school records are kept.' : 'Account restored.');
        } elseif ($action === 'reset_account_password') {
            $password = temporaryPassword();
            $reset = $pdo->prepare(
                "UPDATE users SET password_hash = ?, must_change_password = 1, credentials_issued_at = NOW()
                 WHERE user_id = ? AND account_status = 'Active' AND role <> 'System Administrator'"
            );
            $reset->execute([password_hash($password, PASSWORD_DEFAULT), $uid]);
            if ($reset->rowCount() !== 1) {
                throw new RuntimeException('Only active, non-administrator accounts can be reset.');
            }
            $name = $pdo->prepare('SELECT username FROM users WHERE user_id = ?');
            $name->execute([$uid]);

            flashRedirect(accountsBack(), 'success', 'Temporary password for ' . $name->fetchColumn() . ': ' . $password
                . ' — shown only once. Verify identity before giving it; a new password is required at next login.');
        } elseif ($action === 'change_role') {
            $newRole = (string)($_POST['new_role'] ?? '');
            $q = $pdo->prepare('SELECT role FROM users WHERE user_id = ?');
            $q->execute([$uid]);
            $current = $q->fetchColumn();

            if (!array_key_exists((string)$current, OFFICE_ROLES) || !array_key_exists($newRole, OFFICE_ROLES)) {
                throw new RuntimeException('Office roles can only change to another office role. Teachers become advisers through Sections & Teachers.');
            }
            $pdo->prepare('UPDATE users SET role = ? WHERE user_id = ?')->execute([$newRole, $uid]);

            flashRedirect(accountsBack(), 'success', 'Role changed to ' . $newRole . '.');
        } else {
            throw new RuntimeException('Unknown account action.');
        }
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flashRedirect(accountsBack(), 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Manage accounts: ' . $e->getMessage());
        flashRedirect(accountsBack(), 'danger', 'Unable to complete the action. Please try again.');
    }
}

$group = ($_GET['group'] ?? 'Employee') === 'Student' ? 'Student' : 'Employee';
$roleFilters = array_merge(array_keys(OFFICE_ROLES), ['Subject Teacher', 'Teacher Adviser']);
$roleFilter = $group === 'Employee' && in_array($_GET['role'] ?? '', $roleFilters, true) ? $_GET['role'] : '';
$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, min(10000, (int)($_GET['page'] ?? 1)));

$summary = ['Employee' => ['Active' => 0, 'Inactive' => 0], 'Student' => ['Active' => 0, 'Inactive' => 0]];
foreach ($pdo->query("SELECT role, account_status, COUNT(*) total FROM users WHERE role <> 'System Administrator' GROUP BY role, account_status") as $row) {
    $summary[$row['role'] === 'Student' ? 'Student' : 'Employee'][$row['account_status'] === 'Active' ? 'Active' : 'Inactive'] += (int)$row['total'];
}

$pendingResets = (int)$pdo->query("SELECT COUNT(*) FROM password_reset_requests WHERE request_status = 'Pending'")->fetchColumn();

$where = ["u.role <> 'System Administrator'", $group === 'Student' ? "u.role = 'Student'" : "u.role <> 'Student'"];
$params = [];
if ($roleFilter !== '') {
    $where[] = 'u.role = ?';
    $params[] = $roleFilter;
}
if ($search !== '') {
    $where[] = "(u.username LIKE ? OR CONCAT_WS(' ', sp.first_name, sp.last_name, t.first_name, t.last_name, s.first_name, s.last_name) LIKE ?
                 OR COALESCE(sp.employee_number, t.employee_number, s.student_lrn) LIKE ?)";
    array_push($params, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}

$stmt = $pdo->prepare(
    "SELECT u.user_id, u.username, u.role, u.account_status,
            COALESCE(NULLIF(CONCAT_WS(' ', sp.first_name, sp.last_name), ''), NULLIF(CONCAT_WS(' ', t.first_name, t.last_name), ''),
                     NULLIF(CONCAT_WS(' ', s.first_name, s.last_name), ''), '—') AS full_name,
            COALESCE(sp.employee_number, t.employee_number) AS employee_number,
            s.student_lrn
     FROM users u
     LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
     LEFT JOIN teachers t ON t.user_id = u.user_id
     LEFT JOIN students s ON s.user_id = u.user_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY (u.account_status <> 'Active'), u.created_at DESC, u.user_id DESC
     LIMIT 26 OFFSET " . (($page - 1) * 25)
);
$stmt->execute($params);
$accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
$hasNext = count($accounts) > 25;
$accounts = array_slice($accounts, 0, 25);

function pageLink(array $changes): string
{
    $query = array_merge(['group' => $_GET['group'] ?? null, 'role' => $_GET['role'] ?? null, 'q' => $_GET['q'] ?? null], $changes);

    return 'manage_accounts.php?' . http_build_query(array_filter($query, static fn($v) => $v !== null && $v !== ''));
}

$createOpen = $createError !== '' || isset($_GET['create']);

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Manage Accounts</h1>
        <p>Create employee logins, change office roles, reset passwords, and archive or restore access.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-primary" href="../auth/password_resets.php">
            Password Reset Requests <?php if ($pendingResets): ?><span class="badge text-bg-warning"><?= $pendingResets ?></span><?php endif; ?>
        </a>
        <?php if (!$createOpen): ?>
            <a class="btn btn-primary" href="<?= e(pageLink(['create' => 1])) ?>#create-account">Create Employee Account</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($createOpen): ?>
<div id="create-account">
    <div class="card p-3 mb-4">
        <h5 class="mb-3">New Employee Account</h5>
        <?php if ($createError): ?>
            <div class="alert alert-danger"><?= e($createError) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="account_action" value="create_staff">

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="new_username">Username *</label>
                    <input class="form-control" id="new_username" name="username" maxlength="50" pattern="[A-Za-z0-9._\-]{3,50}"
                           placeholder="e.g. evelyn.reyes" value="<?= e($createOpen ? (string)($_POST['username'] ?? '') : '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="new_employee_number">Employee Number *</label>
                    <input class="form-control" id="new_employee_number" name="employee_number" maxlength="30"
                           value="<?= e($createOpen ? (string)($_POST['employee_number'] ?? '') : '') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="new_role">Role *</label>
                    <select class="form-select" id="new_role" name="role" required
                            onchange="document.getElementById('role-help').textContent = this.selectedOptions[0].dataset.help || '';">
                        <option value="">Choose role</option>
                        <?php foreach (NEW_ACCOUNT_ROLES as $r => $help): ?>
                            <option value="<?= e($r) ?>" data-help="<?= e($help) ?>" <?= $createOpen && ($_POST['role'] ?? '') === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text" id="role-help"></div>
                </div>
            </div>

            <h6 class="text-muted mt-4">Personal Information</h6>
            <?php renderEmployeeProfileFields($createOpen ? $_POST : [], 'new_'); ?>

            <p class="small text-muted mt-3 mb-2">A temporary password is generated and shown once after saving.</p>
            <button class="btn btn-primary" type="submit">Save Account</button>
            <a class="btn btn-outline-secondary" href="<?= e(pageLink(['create' => null])) ?>">Cancel</a>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card p-3">
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link <?= $group === 'Employee' ? 'active' : '' ?>" href="manage_accounts.php?group=Employee">
                Employees <span class="badge text-bg-light"><?= (int)$summary['Employee']['Active'] ?> active</span>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $group === 'Student' ? 'active' : '' ?>" href="manage_accounts.php?group=Student">
                Students <span class="badge text-bg-light"><?= (int)$summary['Student']['Active'] ?> active</span>
            </a>
        </li>
    </ul>

    <form method="get" class="row g-2 mb-3">
        <input type="hidden" name="group" value="<?= e($group) ?>">
        <div class="<?= $group === 'Employee' ? 'col-md-7' : 'col-md-10' ?>">
            <input type="search" class="form-control" name="q" value="<?= e($search) ?>"
                   placeholder="<?= $group === 'Employee' ? 'Search name, username or employee number' : 'Search name, username or LRN' ?>" aria-label="Search accounts">
        </div>
        <?php if ($group === 'Employee'): ?>
            <div class="col-md-3">
                <select class="form-select" name="role" aria-label="Filter by role" onchange="this.form.submit()">
                    <option value="">All roles</option>
                    <?php foreach ($roleFilters as $r): ?>
                        <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e(roleLabel($r)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-primary" type="submit">Search</button></div>
    </form>

    <?php if (!$accounts): ?>
        <p class="text-muted mb-0"><?= $search !== '' || $roleFilter !== '' ? 'No matching accounts.' : 'No ' . strtolower($group) . ' accounts yet.' ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th><th class="text-end">Actions</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($accounts as $a): ?>
                        <?php $active = $a['account_status'] === 'Active'; $isOffice = array_key_exists($a['role'], OFFICE_ROLES); ?>
                        <tr class="<?= $active ? '' : 'text-muted' ?>">
                            <td>
                                <strong><?= e($a['full_name']) ?></strong>
                                <div class="small text-muted"><?= e($a['role'] === 'Student' ? 'LRN ' . ($a['student_lrn'] ?? '—') : ($a['employee_number'] ?? '—')) ?></div>
                            </td>
                            <td><?= e($a['username']) ?></td>
                            <td>
                                <?php if ($isOffice && $active): ?>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="account_action" value="change_role">
                                        <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                        <select class="form-select form-select-sm" name="new_role" aria-label="Role of <?= e($a['full_name']) ?>" style="min-width: 190px;"
                                                onchange="if (confirm('Change this account\'s role to ' + this.value + '?')) { this.form.submit(); } else { this.value = '<?= e($a['role']) ?>'; }">
                                            <?php foreach (array_keys(OFFICE_ROLES) as $r): ?>
                                                <option <?= $a['role'] === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                <?php else: ?>
                                    <?= e(roleLabel($a['role'])) ?>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $active ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= e($a['account_status']) ?></span></td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 justify-content-end">
                                    <?php if ($active): ?>
                                        <form method="post" onsubmit="return confirm('Generate a new temporary password for this account? Verify identity first.');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="account_action" value="reset_account_password">
                                            <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                            <button class="btn btn-sm btn-outline-secondary">Reset Password</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" <?= $active ? "onsubmit=\"return confirm('Archive this account? The person can no longer log in.');\"" : '' ?>>
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="account_action" value="<?= $active ? 'archive' : 'restore' ?>">
                                        <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                                        <button class="btn btn-sm <?= $active ? 'btn-outline-danger' : 'btn-outline-success' ?>"><?= $active ? 'Archive' : 'Restore' ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($group === 'Employee'): ?>
            <p class="small text-muted">Addresses, contact numbers and emergency contacts are edited in <a href="employee_records.php">Employee Records</a>.</p>
        <?php endif; ?>

        <div class="d-flex gap-2">
            <?php if ($page > 1): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(pageLink(['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
            <?php if ($hasNext): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(pageLink(['page' => $page + 1])) ?>">Next</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script src="../assets/ph-address.js"></script>
<?php require 'includes/footer.php'; ?>
