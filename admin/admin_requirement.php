<?php
chdir(dirname(__DIR__));

session_start();
<<<<<<< HEAD

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['System Administrator']);

$query = isset($_GET['enrollment_id']) ? '?enrollment_id=' . (int)$_GET['enrollment_id'] : '';
header('Location: ../registrar/registrar_requirements.php' . $query, true, 303);
=======
require_once 'includes/functions.php';
requireRole(['System Administrator']);
$query = isset($_GET['enrollment_id']) ? '?enrollment_id=' . (int)$_GET['enrollment_id'] : '';
header('Location: ../registrar/registrar_requirements.php' . $query);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
exit;
