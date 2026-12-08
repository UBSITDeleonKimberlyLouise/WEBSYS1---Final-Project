<<<<<<< HEAD
<?php
=======

<?php

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

<<<<<<< HEAD
const MAX_REQUESTS_PER_SESSION = 3;
=======
$msg = '';
$err = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

<<<<<<< HEAD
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
=======
    $identifier = trim($_POST['username'] ?? '');

    if ($identifier === '') {
        $err = 'Enter your username or LRN.';
    } else {
        try {
            $q = $pdo->prepare("
                SELECT user_id
                FROM users
                WHERE username = ?
                AND role = 'Student'
                AND account_status = 'Active'
            ");

            $q->execute([$identifier]);
            $uid = $q->fetchColumn();

            if (!$uid) {
                $q = $pdo->prepare("
                    SELECT user_id
                    FROM users
                    WHERE username = ?
                    AND role <> 'System Administrator'
                    AND account_status = 'Active'
                ");

                $q->execute([$identifier]);
                $uid = $q->fetchColumn();
            }

            if ($uid) {
                $q = $pdo->prepare("
                    SELECT request_id
                    FROM password_reset_requests
                    WHERE user_id = ?
                    AND request_status = 'Pending'
                ");

                $q->execute([$uid]);

                if (!$q->fetchColumn()) {
                    $pdo->prepare("
                        INSERT INTO password_reset_requests (user_id)
                        VALUES (?)
                    ")->execute([$uid]);

                    $registrars = $pdo->query("
                        SELECT user_id
                        FROM users
                        WHERE role = 'School Registrar'
                        AND account_status = 'Active'
                    ")->fetchAll(PDO::FETCH_COLUMN);

                    $n = $pdo->prepare("
                        INSERT INTO user_notifications (
                            user_id,
                            title,
                            message,
                            notification_type,
                            related_url
                        )
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    foreach ($registrars as $rid) {
                        $n->execute([
                            $rid,
                            'Password reset request',
                            'A user requested a password reset. Please review the request.',
                            'Password Reset',
                            'password_resets.php'
                        ]);
                    }
                }
            }

            $msg = 'If the account exists, the Registrar has been notified. Please wait for the school to process your request.';

        } catch (Throwable $e) {
            $err = 'Unable to submit the request. Please contact the school office.';
        }
    }
}

?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Request Password Reset</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="../assets/style.css">
</head>

<body class="login-page">

    <main class="container py-5">
        <div class="card p-4 mx-auto" style="max-width: 520px">

            <h3>Request Password Reset</h3>

            <p>
                Enter your account username or LRN.
                The Registrar will review your request.
            </p>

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

            <form method="post">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrfToken()) ?>"
                >

                <label class="form-label">
                    Username / LRN
                </label>

                <input
                    class="form-control mb-3"
                    name="username"
                    required
                >

                <button class="btn btn-primary w-100">
                    Send Request
                </button>

            </form>

            <p class="mt-3 mb-0">
                <a href="../auth/login.php">Back to login</a>
            </p>

        </div>
    </main>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
</body>
</html>
