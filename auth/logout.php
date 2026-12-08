<?php
chdir(dirname(__DIR__));

session_start();

<<<<<<< HEAD
require_once 'includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . (empty($_SESSION['user_id']) ? 'login.php' : '../shared/dashboard.php'), true, 303);
    exit;
}

verifyCsrf();

=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}

session_destroy();
<<<<<<< HEAD

header('Location: login.php', true, 303);
exit;
=======
header('Location: ../auth/login.php');
exit;
?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
