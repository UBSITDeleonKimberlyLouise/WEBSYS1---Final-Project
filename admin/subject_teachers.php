<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['System Administrator']);

header('Location: teacher_assignments.php?tab=subjects', true, 303);
exit;
