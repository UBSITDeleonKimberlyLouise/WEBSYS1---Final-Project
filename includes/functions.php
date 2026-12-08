<?php

date_default_timezone_set('Asia/Manila');

const SESSION_IDLE_SECONDS = 1800;

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function endSessionAndRedirect(string $location = '../auth/login.php'): void
{
    $_SESSION = [];
    session_destroy();
    header('Location: ' . $location);
    exit;
}

function studentMayLogIn(PDO $pdo, int $userId): bool
{
    $q = $pdo->prepare(
        "SELECT e.enrollment_status, e.grade_level, e.final_result,
                (SELECT m.movement_type FROM learner_movements m
                 WHERE m.enrollment_id = e.enrollment_id
                 ORDER BY m.movement_date DESC, m.movement_id DESC LIMIT 1) AS movement
         FROM students s
         JOIN enrollments e ON e.student_lrn = s.student_lrn
         WHERE s.user_id = ?
         ORDER BY e.school_year_id DESC, e.enrollment_id DESC
         LIMIT 1"
    );
    $q->execute([$userId]);
    $latest = $q->fetch(PDO::FETCH_ASSOC);

    if (!$latest) {
        return false;
    }
    if (in_array($latest['enrollment_status'], ['Withdrawn', 'Rejected'], true)) {
        return false;
    }
    if (in_array($latest['movement'], ['Transferred Out', 'Dropped Out'], true)) {
        return false;
    }

    $graduated = $latest['grade_level'] === 'Grade 12'
        && $latest['enrollment_status'] === 'Completed'
        && $latest['final_result'] === 'Passed';

    return !$graduated;
}

function requireLogin(): void
{
    header('Cache-Control: private, no-store');

    if (empty($_SESSION['user_id'])) {
        header('Location: ../auth/login.php');
        exit;
    }

    if (isset($_SESSION['last_activity']) && time() - (int)$_SESSION['last_activity'] > SESSION_IDLE_SECONDS) {
        endSessionAndRedirect();
    }
    $_SESSION['last_activity'] = time();

    $pdo = $GLOBALS['pdo'] ?? null;

    if ($pdo instanceof PDO) {
        $q = $pdo->prepare('SELECT account_status, role, must_change_password FROM users WHERE user_id = ?');
        $q->execute([$_SESSION['user_id']]);
        $account = $q->fetch(PDO::FETCH_ASSOC);

        if (!$account || $account['account_status'] !== 'Active') {
            endSessionAndRedirect();
        }

        $_SESSION['role'] = $account['role'];
        $_SESSION['must_change_password'] = (int)$account['must_change_password'];

        if ($account['role'] === 'Student' && !studentMayLogIn($pdo, (int)$_SESSION['user_id'])) {
            endSessionAndRedirect();
        }
    }

    $page = basename($_SERVER['PHP_SELF']);
    if (!empty($_SESSION['must_change_password']) && !in_array($page, ['change_password.php', 'logout.php'], true)) {
        header('Location: ../auth/change_password.php');
        exit;
    }
}

function requireRole(array $allowedRoles): void
{
    requireLogin();

    if (!in_array($_SESSION['role'] ?? '', $allowedRoles, true)) {
        http_response_code(403);
        exit('You do not have permission to open this page.');
    }
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $token = $_POST['csrf_token'] ?? '';

    if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(400);
        exit('This form has expired. Go back, reload the page and try again.');
    }
}

function showMessage(): void
{
    if (!empty($_SESSION['message'])) {
        echo '<div class="alert alert-success">' . e($_SESSION['message']) . '</div>';
        unset($_SESSION['message']);
    }
}

function redirectModule(string $module): void
{
    header('Location: ../shared/modules.php?module=' . urlencode($module), true, 303);
    exit;
}
