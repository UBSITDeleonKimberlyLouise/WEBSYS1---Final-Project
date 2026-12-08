<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['Clinic Personnel']);

header('Location: ../shared/modules.php?module=announcements', true, 303);
exit;
