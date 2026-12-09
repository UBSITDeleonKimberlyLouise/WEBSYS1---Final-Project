<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'classes/Auth.php';
require_once 'includes/functions.php';
require_once 'includes/passwords.php';
require_once 'includes/flash.php';

requireLogin();

$forced = !empty($_SESSION['must_change_password']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $current = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
    $new = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
    $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

    $q = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ?');
    $q->execute([$_SESSION['user_id']]);
    $hash = (string)$q->fetchColumn();

    if (!password_verify($current, $hash)) {
        $error = $forced ? 'The temporary password is incorrect.' : 'Your current password is incorrect.';
    } elseif ($problem = passwordProblem($new, $confirm)) {
        $error = $problem;
    } elseif (password_verify($new, $hash)) {
        $error = 'Choose a password different from the current one.';
    } else {
        (new Auth($pdo))->changePassword($_SESSION['user_id'], $new);
        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        $_SESSION['must_change_password'] = 0;
        flashRedirect('../shared/dashboard.php', 'success', 'Your password was changed.');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Change Password | ELTNHS School Portal</title>
    <link href="../assets/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/style.css" rel="stylesheet">
    <link href="../assets/portal.css" rel="stylesheet">
</head>
<body class="login-page">
    <main class="container login-container">
        <section class="card login-panel login-card p-4 p-md-5 w-100 auth-narrow" aria-labelledby="title">
            <img src="../assets/school_logo.png" class="school-logo mx-auto mb-3" alt="ELTNHS logo">
            <h1 class="login-school-name text-center" id="title">Change your password</h1>
            <p class="text-muted text-center mb-4">
                <?= $forced
                    ? 'You are using a temporary password. Create your own before continuing.'
                    : 'Use at least 8 characters with letters and numbers.' ?>
            </p>

            <?php if ($error): ?>
                <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="username" value="<?= e($_SESSION['username'] ?? '') ?>" autocomplete="username">

                <label class="form-label" for="current_password"><?= $forced ? 'Temporary password' : 'Current password' ?></label>
                <input class="form-control mb-3" id="current_password" type="password" name="current_password"
                       autocomplete="current-password" required autofocus>

                <label class="form-label" for="new_password">New password</label>
                <input class="form-control mb-1" id="new_password" type="password" name="new_password"
                       minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="password-help" required>
                <div class="form-text mb-3" id="password-help">At least 8 characters, with at least one letter and one number.</div>

                <label class="form-label" for="confirm_password">Confirm new password</label>
                <input class="form-control mb-3" id="confirm_password" type="password" name="confirm_password"
                       minlength="8" maxlength="72" autocomplete="new-password" required>

                <button class="btn btn-primary w-100" type="submit">Update password</button>
            </form>

            <div class="mt-3 text-center">
                <?php if ($forced): ?>
                    <form method="post" action="logout.php" class="m-0">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <button class="btn btn-link p-0" type="submit">Log out</button>
                    </form>
                <?php else: ?>
                    <a href="../shared/dashboard.php">Cancel</a>
                <?php endif; ?>
            </div>
        </section>
    </main>
<script src="../assets/portal.js"></script>
</body>
</html>
