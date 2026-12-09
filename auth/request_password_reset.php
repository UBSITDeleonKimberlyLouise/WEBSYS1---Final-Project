<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

const MAX_REQUESTS_PER_SESSION = 3;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $identifier = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $recent = array_filter($_SESSION['reset_requests'] ?? [], static fn($t) => $t > time() - 900);

    if ($identifier === '' || strlen($identifier) > 100) {
        $_SESSION['reset_flash'] = ['danger', 'Enter your username or LRN.'];
    } elseif (count($recent) >= MAX_REQUESTS_PER_SESSION) {
        $_SESSION['reset_flash'] = ['danger', 'Too many requests. Please wait 15 minutes or visit the school office.'];
    } else {
        $recent[] = time();
        $_SESSION['reset_requests'] = array_values($recent);

        try {
            $q = $pdo->prepare(
                "SELECT user_id, role FROM users
                 WHERE username = ? AND role <> 'System Administrator' AND account_status = 'Active'"
            );
            $q->execute([$identifier]);
            $user = $q->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                $pending = $pdo->prepare("SELECT COUNT(*) FROM password_reset_requests WHERE user_id = ? AND request_status = 'Pending'");
                $pending->execute([$user['user_id']]);

                if (!$pending->fetchColumn()) {
                    $pdo->beginTransaction();

                    $pdo->prepare('INSERT INTO password_reset_requests (user_id) VALUES (?)')->execute([$user['user_id']]);

                    $handlerRole = $user['role'] === 'Student' ? 'School Registrar' : 'System Administrator';
                    $pdo->prepare(
                        "INSERT INTO user_notifications (user_id, title, message, notification_type, related_url)
                         SELECT user_id, 'Password reset request', 'A user asked for a password reset. Verify their identity before resetting.',
                                'Password Reset', '../auth/password_resets.php'
                         FROM users WHERE role = ? AND account_status = 'Active'"
                    )->execute([$handlerRole]);

                    $pdo->commit();
                }
            }

            $_SESSION['reset_flash'] = ['success', 'If that account exists, your request was sent. Visit the school office with a valid ID to get your temporary password.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset request failed: ' . $e->getMessage());
            $_SESSION['reset_flash'] = ['danger', 'Unable to send the request. Please contact the school office.'];
        }
    }

    header('Location: request_password_reset.php', true, 303);
    exit;
}

$flash = $_SESSION['reset_flash'] ?? null;
unset($_SESSION['reset_flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot Password | ELTNHS School Portal</title>
    <link href="../assets/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/style.css" rel="stylesheet">
    <link href="../assets/portal.css" rel="stylesheet">
</head>
<body class="login-page">
    <main class="container login-container">
        <section class="card login-panel login-card p-4 p-md-5 w-100 auth-narrow" aria-labelledby="title">
            <img src="../assets/school_logo.png" class="school-logo mx-auto mb-3" alt="ELTNHS logo">
            <h1 class="login-school-name text-center" id="title">Forgot your password?</h1>
            <p class="text-muted text-center mb-4">
                Enter your username or LRN. The school will verify your identity and give you a temporary password.
            </p>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash[0]) ?>" role="alert"><?= e($flash[1]) ?></div>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <label class="form-label" for="username">Username or LRN</label>
                <input class="form-control mb-3" id="username" name="username" maxlength="100"
                       autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
                <button class="btn btn-primary w-100" type="submit">Send request</button>
            </form>

            <div class="mt-3 text-center"><a href="login.php">Back to login</a></div>
        </section>
    </main>
<script src="../assets/portal.js"></script>
</body>
</html>
