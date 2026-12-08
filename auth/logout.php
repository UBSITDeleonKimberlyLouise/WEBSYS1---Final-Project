<?php
chdir(dirname(__DIR__));

session_start();

require_once 'includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . (empty($_SESSION['user_id']) ? 'login.php' : '../shared/dashboard.php'), true, 303);
    exit;
}

verifyCsrf();

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

session_destroy();

header('Location: login.php', true, 303);
exit;
