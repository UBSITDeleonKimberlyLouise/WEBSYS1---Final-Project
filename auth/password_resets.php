<<<<<<< HEAD
<?php
=======

<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('display_startup_errors', '0');
error_reporting(E_ALL);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/flash.php';
require_once 'includes/passwords.php';

requireRole(['School Registrar', 'System Administrator']);

const REQUEST_STATUSES = ['Pending', 'Completed', 'Rejected'];

$isAdmin = $_SESSION['role'] === 'System Administrator';
$search = trim((string)($_GET['q'] ?? ''));
$status = $_GET['status'] ?? 'Pending';
if ($status !== 'All' && !in_array($status, REQUEST_STATUSES, true)) {
    $status = 'Pending';
}
$page = max(1, (int)($_GET['page'] ?? 1));
$returnUrl = currentPageUrl(['q', 'status', 'page']);
=======
require_once __DIR__ . '/../includes/name_password.php';
requireRole(['School Registrar', 'System Administrator']);

$msg = '';
$err = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

<<<<<<< HEAD
    $id = (int)($_POST['request_id'] ?? 0);
    $action = $_POST['action'] ?? 'reset';
    $note = trim((string)($_POST['note'] ?? ''));

    try {
        $pdo->beginTransaction();

        $q = $pdo->prepare(
            "SELECT r.request_id, u.user_id, u.username, u.role
             FROM password_reset_requests r
             JOIN users u ON u.user_id = r.user_id
             WHERE r.request_id = ? AND r.request_status = 'Pending' AND u.account_status = 'Active'
             FOR UPDATE"
        );
        $q->execute([$id]);
        $request = $q->fetch(PDO::FETCH_ASSOC);

        if (!$request) {
            throw new RuntimeException('This request is no longer pending.');
        }
        if ($request['role'] === 'System Administrator') {
            throw new RuntimeException('Administrator passwords cannot be reset here.');
        }
        if (!$isAdmin && $request['role'] !== 'Student') {
            throw new RuntimeException('Only the Administrator can reset employee passwords.');
        }

        $notify = $pdo->prepare(
            "INSERT INTO user_notifications (user_id, title, message, notification_type, related_url)
             VALUES (?, ?, ?, 'Password Reset', ?)"
        );

        if ($action === 'reject') {
            if ($note === '' || mb_strlen($note) > 255) {
                throw new RuntimeException('Give a reason for rejecting the request (up to 255 characters).');
            }

            $pdo->prepare(
                "UPDATE password_reset_requests
                 SET request_status = 'Rejected', reviewed_by = ?, reviewed_at = NOW(), registrar_note = ?
                 WHERE request_id = ?"
            )->execute([$_SESSION['user_id'], $note, $id]);

            $notify->execute([$request['user_id'], 'Password reset request rejected', $note, '../auth/login.php']);
            $pdo->commit();
            flashRedirect($returnUrl, 'success', 'Request rejected.');
        }

        $temporary = temporaryPassword();

        $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE user_id = ?')
            ->execute([password_hash($temporary, PASSWORD_DEFAULT), $request['user_id']]);

        $pdo->prepare(
            "UPDATE password_reset_requests
             SET request_status = 'Completed', reviewed_by = ?, reviewed_at = NOW(), registrar_note = ?
             WHERE request_id = ?"
        )->execute([$_SESSION['user_id'], $note !== '' ? mb_substr($note, 0, 255) : null, $id]);

        $notify->execute([
            $request['user_id'],
            'Password reset completed',
            'Your password was reset. Get your temporary password from the school office; you will be asked to change it when you log in.',
            '../auth/login.php',
=======
    try {
        $pdo->beginTransaction();
        $id = (int) ($_POST['request_id'] ?? 0);

        $q = $pdo->prepare("
            SELECT
                r.request_id,
                u.user_id,
                u.role, u.account_status
            FROM password_reset_requests r
            JOIN users u ON u.user_id = r.user_id
            WHERE r.request_id = ?
            AND r.request_status = 'Pending'
            AND u.account_status = 'Active'
            FOR UPDATE
        ");

        $q->execute([$id]);
        $r = $q->fetch();

        if (!$r) {
            throw new Exception('Request is no longer pending.');
        }

        if ($r['role'] === 'System Administrator') {
            throw new Exception('Administrator password cannot be reset here.');
        }

        $temporaryPassword = registeredNamePassword($pdo, (int)$r['user_id']);

        $pdo->prepare("
            UPDATE users
            SET
                password_hash = ?,
                must_change_password = 1
            WHERE user_id = ?
        ")->execute([
            password_hash($temporaryPassword, PASSWORD_DEFAULT),
            $r['user_id']
        ]);

        $pdo->prepare("
            UPDATE password_reset_requests
            SET
                request_status = 'Completed',
                reviewed_by = ?,
                reviewed_at = NOW()
            WHERE request_id = ?
        ")->execute([
            $_SESSION['user_id'],
            $id
        ]);

        $pdo->prepare("
            INSERT INTO user_notifications (
                user_id,
                title,
                message,
                notification_type,
                related_url
            )
            VALUES (?, ?, ?, ?, ?)
        ")->execute([
            $r['user_id'],
            'Password reset completed',
            'Your password has been reset. Contact the authorized staff member for your temporary password.',
            'Password Reset',
            'login.php'
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        ]);

        $pdo->commit();

<<<<<<< HEAD
        flashRedirect($returnUrl, 'success', 'Temporary password for ' . $request['username'] . ': ' . $temporary
            . ' — shown only once. Give it privately after verifying identity; a new password is required at next login.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Password reset failed: ' . $e->getMessage());
        flashRedirect($returnUrl, 'danger', $e instanceof PDOException ? 'Unable to process the request. Please try again.' : $e->getMessage());
    }
}

$where = [];
$params = [];

if ($status !== 'All') {
    $where[] = 'r.request_status = ?';
    $params[] = $status;
}
if (!$isAdmin) {
    $where[] = "u.role = 'Student'";
}
if ($search !== '') {
    $where[] = "(u.username LIKE ? OR CONCAT_WS(' ', s.first_name, s.last_name) LIKE ? OR CONCAT_WS(' ', sp.first_name, sp.last_name) LIKE ?)";
    array_push($params, ...array_fill(0, 3, '%' . $search . '%'));
}

$offset = ($page - 1) * 25;
$q = $pdo->prepare(
    "SELECT r.*, u.username, u.role, s.student_lrn,
            COALESCE(NULLIF(CONCAT_WS(' ', s.first_name, s.last_name), ''), NULLIF(CONCAT_WS(' ', sp.first_name, sp.last_name), ''), '—') AS full_name,
            rv.username AS reviewer
     FROM password_reset_requests r
     JOIN users u ON u.user_id = r.user_id
     LEFT JOIN students s ON s.user_id = u.user_id
     LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
     LEFT JOIN users rv ON rv.user_id = r.reviewed_by"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') .
    " ORDER BY FIELD(r.request_status, 'Pending', 'Completed', 'Rejected'), r.requested_at DESC, r.request_id DESC
      LIMIT 26 OFFSET $offset"
);
$q->execute($params);
$rows = $q->fetchAll(PDO::FETCH_ASSOC);
$hasNext = count($rows) > 25;
$rows = array_slice($rows, 0, 25);

$badge = ['Pending' => 'text-bg-warning', 'Completed' => 'text-bg-success', 'Rejected' => 'text-bg-secondary'];

require 'includes/header.php';
=======
        $msg = 'Password reset to the registered first and last name (lowercase, no spaces or punctuation). Verify identity before sharing. Password change is required.';

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($e instanceof PDOException) error_log('Password resets: ' . $e->getMessage());
        $err = $e instanceof PDOException ? 'Unable to process the password reset.' : $e->getMessage();
    }
}

$rows = $pdo->query("
    SELECT
        r.*,
        u.username,
        u.role,
        COALESCE(
            CONCAT_WS(' ', s.first_name, s.last_name),
            CONCAT_WS(' ', sp.first_name, sp.last_name)
        ) AS full_name,
        s.student_lrn
    FROM password_reset_requests r
    JOIN users u ON u.user_id = r.user_id
    LEFT JOIN students s ON s.user_id = u.user_id
    LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
    ORDER BY
        FIELD(r.request_status, 'Pending', 'Completed', 'Rejected'),
        r.requested_at DESC
")->fetchAll();

require 'includes/header.php';

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
?>

<div class="page-heading">
    <div>
<<<<<<< HEAD
        <h1>Password Reset Requests</h1>
        <p>Verify the person's identity first, then generate a temporary password and give it to them privately.
            <?= $isAdmin ? '' : 'Employee requests are handled by the Administrator.' ?></p>
    </div>
</div>

<div class="card p-3 mb-3">
    <form method="get" class="row g-2">
        <div class="col-md-6">
            <input class="form-control" name="q" maxlength="100" placeholder="Search name, username or LRN" value="<?= e($search) ?>">
        </div>
        <div class="col-md-3">
            <select class="form-select" name="status" aria-label="Status">
                <?php foreach (array_merge(REQUEST_STATUSES, ['All']) as $option): ?>
                    <option <?= $status === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-grid">
            <button class="btn btn-primary">Search</button>
        </div>
    </form>
</div>

<div class="card p-3">
    <?php if (!$rows): ?>
        <p class="text-muted mb-0">No <?= $status === 'All' ? '' : strtolower($status) . ' ' ?>requests.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr><th>Name</th><th>Username / LRN</th><th>Role</th><th>Requested</th><th>Status</th><th class="text-end">Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                        <tr>
                            <td><?= e($r['full_name']) ?></td>
                            <td><?= e($r['student_lrn'] ?? $r['username']) ?></td>
                            <td><?= e($r['role']) ?></td>
                            <td><?= e(date('M j, Y g:i A', strtotime($r['requested_at']))) ?></td>
                            <td>
                                <span class="badge <?= $badge[$r['request_status']] ?? 'text-bg-light' ?>"><?= e($r['request_status']) ?></span>
                                <?php if ($r['reviewer']): ?>
                                    <div class="small text-muted">by <?= e($r['reviewer']) ?><?= $r['registrar_note'] ? ' · ' . e($r['registrar_note']) : '' ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if ($r['request_status'] === 'Pending' && ($isAdmin || $r['role'] === 'Student')): ?>
                                    <div class="d-flex gap-2 justify-content-end flex-wrap">
                                        <form method="post" onsubmit="return confirm('Generate a temporary password? Verify identity first.');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
                                            <input type="hidden" name="action" value="reset">
                                            <button class="btn btn-sm btn-primary">Reset Password</button>
                                        </form>
                                        <details>
                                            <summary class="btn btn-sm btn-outline-secondary">Reject</summary>
                                            <form method="post" class="mt-2 text-start" style="min-width:220px">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <input class="form-control form-control-sm mb-2" name="note" maxlength="255" required placeholder="Reason">
                                                <button class="btn btn-sm btn-outline-danger">Reject request</button>
                                            </form>
                                        </details>
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<nav class="d-flex gap-2 my-3">
    <?php if ($page > 1): ?>
        <a class="btn btn-outline-primary" href="?<?= e(http_build_query(['q' => $search, 'status' => $status, 'page' => $page - 1])) ?>">Previous</a>
    <?php endif; ?>
    <?php if ($hasNext): ?>
        <a class="btn btn-outline-primary" href="?<?= e(http_build_query(['q' => $search, 'status' => $status, 'page' => $page + 1])) ?>">Next</a>
    <?php endif; ?>
</nav>

=======
        <p>Reset the password using the registered first and last name after verifying identity.</p>
    </div>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success">
        <?= e($msg) ?>
    </div>
<?php endif; ?>

<?php if ($err): ?>
    <div class="alert alert-danger">
        <?= e($err) ?>
    </div>
<?php endif; ?>

<div class="card p-3">
    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Name</th>
                    <th>Username / LRN</th>
                    <th>Role</th>
                    <th>Requested</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>

                        <td>
                            <?= e($r['full_name'] ?? '—') ?>
                        </td>

                        <td>
                            <?= e($r['student_lrn'] ?? $r['username']) ?>
                        </td>

                        <td>
                            <?= e($r['role']) ?>
                        </td>

                        <td>
                            <?= e($r['requested_at']) ?>
                        </td>

                        <td>
                            <?= e($r['request_status']) ?>
                        </td>

                        <td>
                            <?php if ($r['request_status'] === 'Pending'): ?>
                                <form
                                    method="post"
                                    onsubmit="return confirm('Reset to the registered first and last name? Verify identity first.')"
                                >
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrfToken()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="request_id"
                                        value="<?= $r['request_id'] ?>"
                                    >

                                    <button class="btn btn-sm btn-primary">
                                        Reset Password
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php require 'includes/footer.php'; ?>
