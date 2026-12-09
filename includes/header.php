<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/print_view.php';

$role = $_SESSION['role'] ?? '';

$menus = [
    'Student' => [
        ['Dashboard',       '../shared/dashboard.php',              'Home'],
        ['My Profile',      '../students/student_profile.php',      'Profile'],
        ['Enrollment Requirements', '../students/student_requirements.php', 'Requirements'],
        ['Class Schedule',  '../students/student_schedule.php',     'Schedule'],
        ['My Grades',       '../students/student_grades.php',       'Grades'],
        ['My Attendance',   '../students/student_attendance.php',   'Attendance'],
        ['Scholarships',    '../students/student_scholarships.php', 'Scholarships'],
        ['Academic History', '../students/student_past_records.php', 'History'],
    ],

    'School Registrar' => [
        ['Dashboard',                   '../shared/dashboard.php',                    'Home'],
        ['Online Registrations',        '../registrar/registration_review.php',       'Review'],
        ['Grade Level Assignment',      '../shared/modules.php?module=enrollments',   'Enrollment'],
        ['Requirements & Student Accounts', '../registrar/registrar_requirements.php',    'Requirements'],
        ['Returning Learners',          '../shared/reenroll.php',                     'Enrollment'],
        ['Student Records',             '../registrar/student_records.php',           'Records'],
        ['Archived Records',                '../shared/past_records.php',                 'History'],
        ['Subjects per Grade Level',                    '../admin/subjects.php',                      'Setup'],
        ['Password Reset Requests',     '../auth/password_resets.php',                'Reset'],
        ['Announcements',               '../shared/modules.php?module=announcements', 'Announcements'],
        ['Enrollment Reports',          '../admin/principal_reports.php',             'Reports'],
        ['My Profile',                  '../shared/staff_profile.php',                'Profile'],
    ],

    'Teacher Adviser' => [
        ['Dashboard',            '../shared/dashboard.php',                   'Home'],
        ['Advisory Class',       '../advisers/advisory_class.php',            'Advisory'],
        ['Add Learners to My Section', '../shared/modules.php?module=enrollments',  'Enrollment'],
        ['Grade Encoding',       '../teachers/teacher_grade_entry.php',       'Grades'],
        ['Daily Attendance',     '../advisers/adviser_attendance.php',        'Attendance'],
        ['SF 2 Attendance Report', '../admin/principal_reports.php?form=SF2',   'Reports'],
        ['Subjects & Class Schedule', '../advisers/adviser_subjects.php',          'Setup'],
        ['My Teaching Schedule', '../teachers/teacher_schedule.php',          'Schedule'],
        ['Past Advisory Classes', '../advisers/adviser_past_records.php',      'History'],
        ['My Profile',           '../shared/staff_profile.php',               'Profile'],
    ],

    'Subject Teacher' => [
        ['Dashboard',            '../shared/dashboard.php',             'Home'],
        ['Grade Encoding',       '../teachers/teacher_grade_entry.php', 'Grades'],
        ['My Teaching Schedule', '../teachers/teacher_schedule.php',    'Schedule'],
        ['Past Class Records',   '../teachers/teacher_past_records.php', 'History'],
        ['My Profile',           '../shared/staff_profile.php',         'Profile'],
    ],

    'Guidance Counselor' => [
        ['Dashboard',          '../guidance/guidance_dashboard.php', 'Home'],
        ['Guidance Interviews', '../guidance/guidance.php',           'Assessments'],
        ['Learner Guidance Records', '../guidance/guidance_students.php',  'Students'],
        ['Announcements',      '../shared/modules.php?module=announcements', 'Announcements'],
        ['My Profile',         '../shared/staff_profile.php',        'Profile'],
    ],

    'Clinic Personnel' => [
        ['Dashboard',          '../shared/dashboard.php',        'Home'],
        ['Learner Health & Emergency Info', '../clinic/clinic_students.php',  'Students'],
        ['Announcements',      '../shared/modules.php?module=announcements', 'Announcements'],
        ['My Profile',         '../shared/staff_profile.php',    'Profile'],
    ],

    'School Head' => [
        ['Dashboard',             '../shared/dashboard.php',                    'Home'],
        ['Student Records',       '../registrar/student_records.php',           'Records'],
        ['Archived Records',          '../shared/past_records.php',                 'History'],
        ['Enrollment Monitoring', '../shared/modules.php?module=enrollments',   'Enrollment'],
        ['Sections & Teachers',   '../admin/teacher_assignments.php',           'Setup'],
        ['Employee Records',      '../admin/employee_records.php',              'Staff'],
        ['School Reports',        '../admin/principal_reports.php',             'Reports'],
        ['Announcements',         '../shared/modules.php?module=announcements', 'Announcements'],
        ['My Profile',            '../shared/staff_profile.php',                'Profile'],
    ],

    'Scholarship Coordinator' => [
        ['Dashboard',                '../shared/dashboard.php',                        'Home'],
        ['Scholarship Programs',     '../scholarship/scholarship.php?view=programs',     'Programs'],
        ['Scholarship Applications', '../scholarship/scholarship.php?view=applications', 'Applications'],
        ['Scholarship Monitoring',   '../scholarship/scholarship.php?view=monitoring',   'Monitoring'],
        ['Scholarship Reports',      '../scholarship/scholarship.php?view=reports',      'Reports'],
        ['Announcements',            '../shared/modules.php?module=announcements',     'Announcements'],
        ['My Profile',               '../shared/staff_profile.php',                    'Profile'],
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
        ['Dashboard',              '../shared/dashboard.php',                    'Home'],
        ['User Accounts',          '../admin/manage_accounts.php',               'Accounts'],
        ['Employee Records',       '../admin/employee_records.php',              'Staff'],
        ['School Years',           '../admin/school_years.php',                  'Years'],
        ['Sections & Teachers',    '../admin/teacher_assignments.php',           'Setup'],
        ['Subjects per Grade Level',               '../admin/subjects.php',                      'Setup'],
        ['Grading & Class Time Slots', '../shared/grade_corrections.php',         'Grades'],
        ['Student Records',        '../registrar/student_records.php',           'Records'],
        ['Archived Records',           '../shared/past_records.php',                 'History'],
        ['Announcements',          '../shared/modules.php?module=announcements', 'Announcements'],
        ['School Reports',         '../admin/principal_reports.php',             'Reports'],
        ['My Profile',             '../shared/staff_profile.php',                'Profile'],
    ],
];

foreach (['Administrative Officer', 'Administrative Assistant'] as $staffRole) {
    $menus[$staffRole][] = ['My Profile', '../shared/staff_profile.php', 'Profile'];
}

$menus['Student'][] = ['Re-enrollment Request', '../shared/reenroll.php', 'Enrollment'];

if ($role === 'Teacher Adviser' && isset($pdo)) {
    $advisoryGrade = $pdo->prepare(
        "SELECT cs.grade_level FROM class_sections cs
         JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE t.user_id = ? AND sy.year_status = 'Current' LIMIT 1"
    );
    $advisoryGrade->execute([$_SESSION['user_id'] ?? 0]);
    $advisoryLevel = (string)$advisoryGrade->fetchColumn();

    if (in_array($advisoryLevel, ['Grade 11', 'Grade 12'], true)) {
        array_splice($menus['Teacher Adviser'], 3, 0, [['SHS Elective Enrollment', '../advisers/adviser_electives.php', 'Electives']]);
    } elseif (in_array($advisoryLevel, ['Grade 7', 'Grade 8'], true)) {
        array_splice($menus['Teacher Adviser'], 3, 0, [['TLE Groups & Rotation', '../registrar/tle_rotation.php', 'TLE']]);
    }
}

$menuBadges = [];
if ($role === 'School Registrar' && isset($pdo)) {
    $menuBadges['../registrar/registration_review.php'] = (int)$pdo->query(
        "SELECT COUNT(*) FROM student_registration_applications WHERE application_status = 'For Verification'"
    )->fetchColumn();
}

$current       = basename($_SERVER['PHP_SELF']);
if ($current === 'enrollment_reports.php') {
    $current = 'principal_reports.php';
}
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
    if (isset($query['view'])) {
        return ($_GET['view'] ?? 'programs') === $query['view'];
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
    <link rel="stylesheet" href="../assets/portal.css">
    <?php if (isPrintView()): ?>
    <style>
        body.print-view { background: #fff; }
        .print-view .main-content { max-width: 1100px; margin: 0 auto; padding: 24px; }
        .print-view .main-content .btn,
        .print-view .main-content .print-action,
        .print-view .main-content .no-print,
        .print-view .main-content form,
        .print-view .main-content .nav-tabs,
        .print-view .main-content .page-heading p,
        .print-view .main-content details > summary { display: none !important; }
        .print-view .main-content .card { border: 0; box-shadow: none; }
        .print-toolbar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 24px; background: #1c478b; color: #fff; font-weight: 600; }
        @media print { .print-toolbar { display: none !important; } }
    </style>
    <?php endif; ?>
</head>
<body class="<?= isPrintView() ? 'print-view' : '' ?>">

<?php if (isPrintView()): ?>
<?php if (!isPrintFrame()): ?>
<div class="print-toolbar">
    <span>Print preview</span>
    <div class="d-flex gap-2">
        <button class="btn btn-primary btn-sm" type="button" onclick="window.print()">Print</button>
        <button class="btn btn-outline-secondary btn-sm" type="button" onclick="window.close()">Close</button>
    </div>
</div>
<?php endif; ?>

<div class="app-layout">
    <main class="main-content">
<?php else: ?>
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
            <div class="notify-wrap me-2" data-notify data-url="../shared/notifications.php" data-csrf="<?= e(csrfToken()) ?>">
                <a class="btn btn-sm btn-outline-primary notify-toggle" href="../shared/notifications.php" aria-haspopup="true" aria-expanded="false">
                    Notifications <span class="badge rounded-pill <?= $ncount ? 'text-bg-danger' : 'text-bg-light' ?>" data-notify-count><?= $ncount ?></span>
                </a>
                <div class="notify-panel" data-notify-panel hidden>
                    <div class="notify-head">
                        <strong>Notifications</strong>
                        <button type="button" class="notify-link" data-notify-mark-all>Mark all read</button>
                    </div>
                    <div class="notify-list" data-notify-list>
                        <div class="notify-empty">Loading…</div>
                    </div>
                    <a class="notify-foot" href="../shared/notifications.php">View all notifications and announcements</a>
                </div>
            </div>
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
                    <?php if (!empty($menuBadges[$item[1]])): ?>
                        <span class="badge rounded-pill text-bg-warning ms-auto"><?= (int)$menuBadges[$item[1]] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <main class="main-content">
<?php endif; ?>
        <?php if (!isPrintView()): ?>
            <?php renderFlash(); ?>
            <?php showMessage(); ?>
        <?php endif; ?>
