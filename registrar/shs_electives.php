<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['System Administrator', 'School Registrar']);

header('Location: ../admin/subjects.php?grade=' . urlencode('Grade 11'), true, 303);
exit;
