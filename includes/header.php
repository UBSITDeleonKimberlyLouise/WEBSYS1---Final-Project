<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/flash.php';

$role = $_SESSION['role'] ?? '';

$menus = [
    'Student' => [
        ['Dashboard',       '../shared/dashboard.php',              'Home'],
        ['My Profile',      '../students/student_profile.php',      'Profile'],
        ['My Requirements', '../students/student_requirements.php', 'Requirements'],
        ['My Schedule',     '../students/student_schedule.php',     'Schedule'],
        ['My Grades',       '../students/student_grades.php',       'Grades'],
        ['My Attendance',   '../students/student_attendance.php',   'Attendance'],
        ['Past Records',    '../students/student_past_records.php', 'History'],
    ],

    'School Registrar' => [
        ['Dashboard',                   '../shared/dashboard.php',                    'Home'],
        ['Review Parent Registrations', '../registrar/registration_review.php',       'Review'],
        ['Enrollment Management',       '../shared/modules.php?module=enrollments',   'Enrollment'],
        ['Requirements & Accounts',     '../registrar/registrar_requirements.php',    'Requirements'],
        ['Re-enrollment',               '../shared/reenroll.php',                     'Enrollment'],
        ['Student Records',             '../registrar/student_records.php',           'Records'],
        ['Student Search',              '../registrar/student_masterlist.php',        'Students'],
        ['Teacher Assignments',         '../admin/teacher_assignments.php',           'Setup'],
        ['Password Reset Requests',     '../auth/password_resets.php',                'Reset'],
        ['Grading Management',          '../shared/grade_corrections.php',            'Grades'],
        ['Announcements',               '../shared/modules.php?module=announcements', 'Announcements'],
        ['School Reports',              '../admin/principal_reports.php',             'Reports'],
    ],

    'Teacher Adviser' => [
        ['Dashboard',            '../shared/dashboard.php',                   'Home'],
        ['My Profile',           '../shared/staff_profile.php',           'Profile'],
        ['My Advisory Class',    '../advisers/advisory_class.php',            'Advisory'],
        ['Enroll Students',      '../shared/modules.php?module=enrollments',  'Enrollment'],
        ['My Teaching Subjects', '../teachers/teacher_grade_entry.php',       'Grades'],
        ['Daily Attendance',     '../advisers/adviser_attendance.php',        'Attendance'],
        ['SF 2 Monthly Report',  '../admin/principal_reports.php?form=SF2',   'Reports'],
        ['Class Setup',          '../advisers/adviser_subjects.php',          'Setup'],
        ['My Schedule',          '../teachers/teacher_schedule.php',          'Schedule'],
        ['Past Records',         '../advisers/adviser_past_records.php',      'History'],
    ],

    'Subject Teacher' => [
        ['Dashboard',            '../shared/dashboard.php',             'Home'],
        ['My Profile',           '../shared/staff_profile.php',     'Profile'],
        ['My Assigned Subjects', '../teachers/teacher_grade_entry.php', 'Grades'],
        ['My Schedule',          '../teachers/teacher_schedule.php',    'Schedule'],
        ['Past Records',         '../teachers/teacher_past_records.php', 'History'],
    ],

    'Guidance Counselor' => [
        ['Dashboard',          '../guidance/guidance_dashboard.php', 'Home'],
        ['Guidance Interview', '../guidance/guidance.php',           'Assessments'],
        ['Student Masterlist', '../guidance/guidance_students.php',  'Students'],
        ['Announcements',      '../shared/modules.php?module=announcements', 'Announcements'],
        ['My Profile',         '../shared/staff_profile.php',        'Profile'],
    ],

    'Clinic Personnel' => [
        ['Dashboard',          '../shared/dashboard.php',        'Home'],
        ['Student Masterlist', '../clinic/clinic_students.php',  'Students'],
        ['Announcements',      '../shared/modules.php?module=announcements', 'Announcements'],
        ['My Profile',         '../shared/staff_profile.php',    'Profile'],
    ],

    'School Head' => [
        ['Dashboard',           '../shared/dashboard.php',                    'Home'],
        ['Student Records',     '../registrar/student_records.php',           'Records'],
        ['Student Search',      '../registrar/student_masterlist.php',        'Students'],
        ['Enrollment Monitoring', '../shared/modules.php?module=enrollments', 'Enrollment'],
        ['Teacher Assignments', '../admin/teacher_assignments.php',           'Setup'],
        ['Grading Management',  '../shared/grade_corrections.php',            'Grades'],
        ['School Reports',      '../admin/principal_reports.php',             'Reports'],
        ['Past Records',        '../shared/past_records.php',                 'History'],
        ['Announcements',       '../shared/modules.php?module=announcements', 'Announcements'],
    ],

    'Administrative Officer' => [
        ['Dashboard',     '../shared/dashboard.php',                    'Home'],
        ['Announcements', '../shared/modules.php?module=announcements', 'Announcements'],
    ],

    'Administrative Assistant' => [
        ['Dashboard',     '../shared/dashboard.php',                    'Home'],
        ['Announcements', '../shared/modules.php?module=announcements', 'Announcements'],
    ],

    'System Administrator' => [
        ['Dashboard',                   '../shared/dashboard.php',                    'Home'],
        ['Manage Accounts',             '../admin/manage_accounts.php',               'Accounts'],
        ['School Year Management',      '../admin/school_years.php',                  'Years'],
        ['Teacher Assignments',         '../admin/teacher_assignments.php',           'Setup'],
        ['Review Parent Registrations', '../registrar/registration_review.php',       'Review'],
        ['Enrollment & Sections',       '../shared/modules.php?module=enrollments',   'Enrollment'],
        ['Requirements & Accounts',     '../registrar/registrar_requirements.php',    'Requirements'],
        ['Student Records',             '../registrar/student_records.php',           'Records'],
        ['Student Search',              '../registrar/student_masterlist.php',        'Students'],
        ['Password Reset Requests',     '../auth/password_resets.php',                'Reset'],
        ['Grading Management',          '../shared/grade_corrections.php',            'Grades'],
        ['Announcements',               '../shared/modules.php?module=announcements', 'Announcements'],
        ['School Reports',              '../admin/principal_reports.php',             'Reports'],
    ],
];

foreach (['School Registrar', 'System Administrator'] as $curriculumRole) {
    $menus[$curriculumRole][] = ['TLE Rotation (G7–8)', '../registrar/tle_rotation.php', 'Setup'];
    $menus[$curriculumRole][] = ['Subjects', '../admin/subjects.php', 'Setup'];
}

foreach (['System Administrator', 'School Head', 'School Registrar', 'Administrative Officer', 'Administrative Assistant'] as $staffRole) {
    $menus[$staffRole][] = ['My Profile', '../shared/staff_profile.php', 'Profile'];
}

foreach (['Student', 'System Administrator'] as $reenrollRole) {
    $menus[$reenrollRole][] = ['Re-enrollment', '../shared/reenroll.php', 'Enrollment'];
}

$menus['System Administrator'][] = ['Subject Teachers & Time Slots', '../admin/subject_teachers.php', 'Setup'];

if ($role === 'Teacher Adviser' && isset($pdo)) {
    $shsAdvisory = $pdo->prepare(
        "SELECT 1 FROM class_sections cs
         JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE t.user_id = ? AND sy.year_status = 'Current' AND cs.grade_level IN ('Grade 11', 'Grade 12') LIMIT 1"
    );
    $shsAdvisory->execute([$_SESSION['user_id'] ?? 0]);
    if ($shsAdvisory->fetchColumn()) {
        array_splice($menus['Teacher Adviser'], 4, 0, [['SHS Electives', '../advisers/adviser_electives.php', 'Electives']]);
    }
}

$current       = basename($_SERVER['PHP_SELF']);
$currentModule = $_GET['module'] ?? '';
$currentPage   = $_GET['page'] ?? '';

function menuActive($url, $current, $currentModule, $currentPage)
{
    $path = basename((string)parse_url($url, PHP_URL_PATH));
    parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

    if ($path !== $current) {
        return false;
    }
    if (isset($query['module'])) {
        return $currentModule === $query['module'];
    }
    if (isset($query['page'])) {
        return $currentPage === $query['page'];
    }

    return true;
}

$ncount = 0;
if (isset($_SESSION['user_id'])) {
    $nq = $GLOBALS['pdo']->prepare('SELECT COUNT(*) FROM user_notifications WHERE user_id = ? AND is_read = 0');
    $nq->execute([$_SESSION['user_id']]);
    $ncount = (int)$nq->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ELTNHS Student Information System</title>
    <link href="../assets/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>

<header class="topbar">
    <a class="brand" href="../shared/dashboard.php">
        <img src="../assets/school_logo.png" alt="" class="brand-logo">
        <span>
            <strong>ELTNHS</strong>
            <small>Student Information System</small>
        </span>
    </a>

    <div class="topbar-right">
        <?php if (isset($_SESSION['user_id'])): ?>
            <a class="btn btn-sm btn-outline-primary me-2" href="../shared/notifications.php">
                Notifications (<?= $ncount ?>)
            </a>
        <?php endif; ?>

        <span class="account-label">
            <?= e($_SESSION['username'] ?? '') ?> <b><?= e($role) ?></b>
        </span>
        <a class="logout-link" href="../auth/change_password.php">Change password</a>
        <form method="post" action="../auth/logout.php" class="m-0">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <button class="logout-link bg-white" type="submit">Log out</button>
        </form>
    </div>
</header>

<div class="app-layout">
    <aside class="sidebar">
        <div class="sidebar-heading">MAIN MENU</div>

        <nav class="side-nav">
            <?php foreach (($menus[$role] ?? []) as $item): ?>
                <?php $active = menuActive($item[1], $current, $currentModule, $currentPage); ?>
                <a class="side-link <?= $active ? 'active' : '' ?>" href="<?= e($item[1]) ?>">
                    <span class="side-icon"><?= e(substr($item[2], 0, 1)) ?></span>
                    <span><?= e($item[0]) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <main class="main-content">
        <?php renderFlash(); ?>
        <?php showMessage(); ?>
