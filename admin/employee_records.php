<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/employee_helpers.php';

requireRole(['System Administrator', 'School Head']);

$canEdit = $_SESSION['role'] === 'System Administrator';
$search = trim((string)($_GET['q'] ?? ''));
$status = ($_GET['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
$back = 'employee_records.php?' . http_build_query(array_filter(['q' => $search, 'status' => $status === 'Inactive' ? 'Inactive' : null]));

$editId = (int)($_GET['edit'] ?? 0);
$editLink = static fn(int $uid): string => $back . ($back === 'employee_records.php?' ? '' : '&') . 'edit=' . $uid . '#employee-' . $uid;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        if (!$canEdit) {
            throw new RuntimeException('Only the System Administrator can edit employee records.');
        }

        $uid = (int)($_POST['user_id'] ?? 0);
        $pdo->beginTransaction();

        $q = $pdo->prepare(
            "SELECT sp.* FROM staff_profiles sp JOIN users u ON u.user_id = sp.user_id
             WHERE sp.user_id = ? AND u.role NOT IN ('Student', 'System Administrator') FOR UPDATE"
        );
        $q->execute([$uid]);
        $stored = $q->fetch(PDO::FETCH_ASSOC);
        if (!$stored) {
            throw new RuntimeException('Employee record not found.');
        }

        try {
            $profile = employeeProfileFromInput($_POST, $stored);
        } catch (InvalidArgumentException $e) {
            throw new RuntimeException($e->getMessage());
        }

        $sets = implode(', ', array_map(static fn($c) => "`$c` = ?", array_keys($profile)));
        $pdo->prepare("UPDATE staff_profiles SET $sets WHERE user_id = ?")->execute([...array_values($profile), $uid]);
        $pdo->prepare('UPDATE teachers SET first_name = ?, middle_name = ?, last_name = ?, contact_number = ?, email = ? WHERE user_id = ?')
            ->execute([$profile['first_name'], $profile['middle_name'], $profile['last_name'], $profile['contact_number'], $profile['email'], $uid]);
        $pdo->commit();

        flashRedirect($back, 'success', 'Employee record updated.');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flashRedirect(isset($stored) && $stored ? $editLink($uid) : $back, 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Employee records: ' . $e->getMessage());
        flashRedirect($back, 'danger', 'Unable to save the employee record. Check that the database update (alter_tables.sql) was applied.');
    }
}

$where = "u.role NOT IN ('Student', 'System Administrator') AND u.account_status = ?";
$args = [$status];
if ($search !== '') {
    $where .= " AND (CONCAT_WS(' ', sp.first_name, sp.last_name) LIKE ? OR CONCAT_WS(' ', sp.last_name, sp.first_name) LIKE ? OR sp.employee_number LIKE ?)";
    array_push($args, '%' . $search . '%', '%' . $search . '%', '%' . $search . '%');
}

$q = $pdo->prepare(
    "SELECT u.user_id, u.role, sp.*
     FROM staff_profiles sp
     JOIN users u ON u.user_id = sp.user_id
     WHERE $where
     ORDER BY sp.last_name, sp.first_name"
);
$q->execute($args);
$employees = $q->fetchAll(PDO::FETCH_ASSOC);

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Employee Records</h1>
        <p>Contact details, addresses and emergency contacts of school personnel<?= $canEdit ? '' : ' (view only)' ?>.</p>
    </div>
    <?php printButton(); ?>
</div>

<form method="get" class="card p-3 mb-3 row g-2 flex-row mx-0 no-print">
    <div class="col-md-7">
        <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search name or employee number" aria-label="Search employees">
    </div>
    <div class="col-md-3">
        <select class="form-select" name="status" aria-label="Status" onchange="this.form.submit()">
            <option value="Active">Active employees</option>
            <option value="Inactive" <?= $status === 'Inactive' ? 'selected' : '' ?>>Archived employees</option>
        </select>
    </div>
    <div class="col-md-2 d-grid"><button class="btn btn-primary">Search</button></div>
</form>

<div class="card p-3">
    <?php if (!$employees): ?>
        <p class="text-muted mb-0">No matching employee records.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr><th>Employee</th><th>Contact</th><th>Address</th><th>Emergency Contact</th><?php if ($canEdit): ?><th class="no-print"></th><?php endif; ?></tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $emp): ?>
                        <?php $uid = (int)$emp['user_id']; ?>
                        <tr>
                            <td>
                                <strong><?= e($emp['last_name'] . ', ' . $emp['first_name'] . ' ' . ($emp['middle_name'] ?? '')) ?></strong>
                                <div class="small text-muted"><?= e(roleLabel($emp['role']) . ' · ' . $emp['employee_number']) ?></div>
                            </td>
                            <td>
                                <div><?= e($emp['contact_number'] ?: '—') ?></div>
                                <div class="small text-muted"><?= e($emp['email'] ?? '') ?></div>
                            </td>
                            <td class="small"><?= e($emp['address'] ?: '—') ?></td>
                            <td class="small">
                                <?php if ($emp['emergency_contact_name']): ?>
                                    <?= e($emp['emergency_contact_name']) ?>
                                    <div class="text-muted"><?= e(($emp['emergency_contact_relationship'] ?? '') . ' · ' . ($emp['emergency_contact_number'] ?? '')) ?></div>
                                <?php else: ?>
                                    <span class="badge text-bg-warning">Not on file</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canEdit): ?>
                                <td class="text-end no-print">
                                    <?php if ($editId !== $uid): ?>
                                        <a class="btn btn-sm btn-outline-primary" href="<?= e($editLink($uid)) ?>">Edit</a>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                        <?php if ($canEdit && $editId === $uid): ?>
                            <tr class="no-print" id="employee-<?= $uid ?>">
                                <td colspan="5" class="bg-light">
                                    <form method="post" class="p-2">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                                        <?php renderEmployeeProfileFields($emp, 'emp' . $uid . '_'); ?>
                                        <button class="btn btn-primary btn-sm mt-3">Save Changes</button>
                                        <a class="btn btn-outline-secondary btn-sm mt-3" href="<?= e($back) ?>">Cancel</a>
                                    </form>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script src="../assets/ph-address.js"></script>
<?php require 'includes/footer.php'; ?>
