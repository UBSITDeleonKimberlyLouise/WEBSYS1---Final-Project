<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'classes/Auth.php';
require_once 'includes/functions.php';

const MAX_USER_FAILURES = 5;
const MAX_IP_FAILURES = 20;
const LOCKOUT_MINUTES = 15;

if (!empty($_SESSION['user_id'])) {
    header('Location: ../shared/dashboard.php');
    exit;
}

function recentFailures(PDO $pdo, string $column, string $value): int
{
    $q = $pdo->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE $column = ? AND attempted_at > NOW() - INTERVAL " . LOCKOUT_MINUTES . ' MINUTE'
    );
    $q->execute([$value]);

    return (int)$q->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);

    if ($username === '' || $password === '' || strlen($username) > 100) {
        $_SESSION['login_error'] = 'Enter your username and password.';
    } elseif (recentFailures($pdo, 'username', $username) >= MAX_USER_FAILURES
        || recentFailures($pdo, 'ip_address', $ip) >= MAX_IP_FAILURES) {
        $_SESSION['login_error'] = 'Too many failed attempts. Try again in ' . LOCKOUT_MINUTES . ' minutes.';
    } elseif ((new Auth($pdo))->login($username, $password)) {
        $pdo->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$username]);
        unset($_SESSION['csrf_token']);
        header('Location: ../shared/dashboard.php', true, 303);
        exit;
    } else {
        $pdo->prepare('INSERT INTO login_attempts (username, ip_address) VALUES (?, ?)')->execute([$username, $ip]);
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
        $_SESSION['login_error'] = 'Incorrect username or password, or the account is inactive.';
        $_SESSION['login_username'] = $username;
    }

    header('Location: login.php', true, 303);
    exit;
}

$error = $_SESSION['login_error'] ?? '';
$lastUsername = $_SESSION['login_username'] ?? '';
unset($_SESSION['login_error'], $_SESSION['login_username']);

$news = $pdo->query(
    "SELECT title, content, publish_date
     FROM announcements
     WHERE announcement_status = 'Published'
       AND visibility = 'Public'
       AND target_audience = 'All'
       AND publish_date <= NOW()
       AND (expiry_date IS NULL OR expiry_date >= NOW())
     ORDER BY publish_date DESC
     LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in | ELTNHS School Portal</title>
    <link href="../assets/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/style.css" rel="stylesheet">
</head>
<body class="login-page">
    <main class="container login-container">
        <div class="row g-4 align-items-stretch justify-content-center login-columns">

            <div class="col-lg-7 d-flex">
                <section class="card login-panel login-announcements p-4 p-md-5 w-100" aria-labelledby="news-title">
                    <h2 class="login-section-title" id="news-title">School Announcements</h2>
                    <p class="text-muted mb-4">Public school updates and enrollment notices</p>

                    <div class="announcement-list">
                        <?php if (!$news): ?>
                            <p class="text-muted">No public announcements yet.</p>
                        <?php endif; ?>
                        <?php foreach ($news as $item): ?>
                            <article class="announcement-item py-3 border-bottom">
                                <div class="small text-muted mb-1"><?= e(date('M j, Y', strtotime($item['publish_date']))) ?></div>
                                <h5><?= e($item['title']) ?></h5>
                                <p class="mb-0"><?= nl2br(e($item['content'])) ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>

            <div class="col-lg-5 d-flex">
                <section class="card login-panel login-card p-4 p-md-5 w-100 text-center" aria-labelledby="login-title">
                    <img src="../assets/school_logo.png" class="school-logo mx-auto mb-3" alt="Eastern La Trinidad National High School logo">
                    <h1 class="login-school-name" id="login-title">Eastern La Trinidad National High School</h1>
                    <p class="text-muted mb-4">Enrollment and Student Records Management</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger text-start" role="alert"><?= e($error) ?></div>
                    <?php endif; ?>

                    <form method="post" class="text-start">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                        <label class="form-label" for="username">Username or LRN</label>
                        <input class="form-control mb-3" id="username" name="username" maxlength="100"
                               value="<?= e($lastUsername) ?>" autocomplete="username" autocapitalize="none"
                               spellcheck="false" required <?= $lastUsername === '' ? 'autofocus' : '' ?>>

                        <label class="form-label" for="password">Password</label>
                        <input class="form-control mb-3" id="password" type="password" name="password"
                               autocomplete="current-password" required <?= $lastUsername !== '' ? 'autofocus' : '' ?>>

                        <button class="btn btn-primary w-100" type="submit">Log in</button>
                    </form>

                    <div class="mt-4"><a href="../public/parent_register.php">New student registration</a></div>
                    <div class="mt-2"><a href="request_password_reset.php">Forgot password?</a></div>
                </section>
            </div>

        </div>
    </main>
</body>
</html>
