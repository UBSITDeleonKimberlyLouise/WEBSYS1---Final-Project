<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'classes/ELTNHS.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/enrollment_helpers.php';
require_once 'includes/student_context.php';
require_once 'classes/StudentFiles.php';
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

requireLogin();

$system = new ELTNHS($pdo);

$role = $_SESSION['role'];
$name = $_SESSION['username'];

<<<<<<< HEAD
$subtitle    = 'Here is a quick view of your school portal.';
$stats       = [];
$actions     = [];
$recentTitle = 'Quick guide';
$recentRows  = [];
$attention   = [];
$setupSteps  = [];

if ($role === 'Student') {
    $student = currentStudent($pdo);
    $enrollment = currentEnrollment($pdo, $student['student_lrn']);
    $studentFiles = new StudentFiles($pdo);
    $outstanding = outstandingDocuments(
        requiredDocuments($pdo, $enrollment),
        filesByName($studentFiles->show_data($student['student_lrn']))
    );

    $stats = [
        ['Grade & Section', $enrollment ? $enrollment['grade_level'] . ' · ' . ($enrollment['section_name'] ?: 'No section yet') : 'Not enrolled', $enrollment['school_year_name'] ?? 'Current school year', $enrollment ? '../students/student_schedule.php' : ''],
        ['Enrollment Status', $enrollment['enrollment_status'] ?? 'No enrollment', 'Current school year', ''],
        ['Requirements', $outstanding ? count($outstanding) . ' to submit' : 'Complete', $outstanding ? implode(', ', $outstanding) : 'All required documents verified', '../students/student_requirements.php'],
    ];

    $guidanceStatus = $enrollment['guidance_assessment_status'] ?? 'Not Required';
    if ($guidanceStatus !== 'Not Required') {
        $stats[] = [
            'Guidance Interview',
            $guidanceStatus === 'Passed' ? 'Completed' : 'Pending',
            $guidanceStatus === 'Passed' ? 'No action needed' : 'Visit the Guidance Office',
            '',
        ];
    }

    $canRequestReenrollment = false;
    if (!$enrollment && ($student['student_status'] ?? '') === 'Active') {
        $hasPrevious = $system->getOne('SELECT COUNT(*) total FROM enrollments WHERE student_lrn = ?', [$student['student_lrn']]);
        $canRequestReenrollment = (int)($hasPrevious['total'] ?? 0) > 0;
    }

    $recentTitle = 'Latest Announcements';
    $recentRows  = $system->getAll(
        "SELECT title, announcement_category, content, publish_date
         FROM announcements
         WHERE announcement_status = 'Published'
           AND publish_date <= NOW()
           AND (expiry_date IS NULL OR expiry_date >= NOW())
           AND target_audience IN ('All', 'Students')
         ORDER BY publish_date DESC
         LIMIT 5"
    );

    $subtitle = 'Welcome, ' . $student['first_name'] . '. Your schedule, grades, attendance and records are in the menu.';
} elseif ($role === 'School Registrar') {
    $year = $system->getOne(
        "SELECT school_year_id, school_year_name
         FROM school_years
         WHERE year_status = 'Current'
         ORDER BY school_year_id DESC
         LIMIT 1"
    );
    $yearId = (int)($year['school_year_id'] ?? 0);

    $counts = $system->getOne(
        "SELECT SUM(enrollment_status = 'Officially Enrolled') official,
                SUM(enrollment_status = 'Temporarily Enrolled') temporary,
                SUM(enrollment_status IN ('Pending', 'Incomplete Requirements', 'For Verification', 'For Guidance Approval')) pending
         FROM enrollments
         WHERE school_year_id = ?",
        [$yearId]
    );

    $applications = $system->getOne(
        "SELECT COUNT(*) total
         FROM student_registration_applications
         WHERE application_status = 'For Verification'"
    );

    $stats = [
        ['Officially Enrolled',    (int)($counts['official'] ?? 0),  'Current school year',                 '../registrar/student_records.php'],
        ['Temporarily Enrolled',   (int)($counts['temporary'] ?? 0), 'Monitoring: incomplete requirements', '../registrar/registrar_requirements.php'],
        ['Pending Enrollment',     (int)($counts['pending'] ?? 0),   'Awaiting requirements or approval',   '../shared/modules.php?module=enrollments'],
        ['Applications to Review', (int)$applications['total'],      'Online registrations',                '../registrar/registration_review.php'],
    ];

    $attention = [
        [
            'Needs Grade Level',
            count(prospectiveEnrollees($pdo, $yearId)),
            'Registered learners with no grade level yet',
            '../shared/modules.php?module=enrollments#prospective',
        ],
        [
            'Waiting for a Section',
            count(awaitingSectioning($pdo, $yearId)),
            'Advisers add these learners to their sections',
            '../shared/modules.php?module=enrollments#sectioning',
        ],
        [
            'Documents to Verify',
            (int)$system->getOne("SELECT COUNT(*) total FROM student_files WHERE verification_status = 'Pending'")['total'],
            'New uploads and re-uploads',
            '../registrar/registrar_requirements.php',
        ],
        [
            'Guidance Interviews Pending',
            (int)$system->getOne(
                "SELECT COUNT(*) total
                 FROM enrollments
                 WHERE school_year_id = ?
                   AND guidance_assessment_status = 'Pending'
                   AND enrollment_status NOT IN ('Rejected', 'Withdrawn')",
                [$yearId]
            )['total'],
            'New students and transferees',
            '../shared/modules.php?module=enrollments',
        ],
    ];

    $actions = [
        ['Review Parent Registrations', '../registrar/registration_review.php',     'Review incoming applications'],
        ['Process Enrollment',          '../shared/modules.php?module=enrollments', 'Manage enrollment and sections'],
        ['Requirements & Accounts',     '../registrar/registrar_requirements.php',  'Verify requirements and confirm enrollment'],
        ['Re-enrollment',               '../shared/reenroll.php',                   'Process returning students'],
        ['Student Records',             '../registrar/student_records.php',         'Browse grade and section'],
        ['Student Search',              '../registrar/student_masterlist.php',      'Search by LRN or name and view history'],
        ['Teacher Assignments',         '../admin/teacher_assignments.php',         'Manage advisers'],
        ['School Reports',              '../admin/principal_reports.php',           'Generate school reports'],
    ];

    $recentTitle = 'Recent Enrollment Records';
    $recentRows  = $system->getAll(
        'SELECT s.student_lrn, CONCAT(s.last_name, ", ", s.first_name) student_name,
                e.grade_level, e.enrollment_status, sy.school_year_name
         FROM enrollments e
         JOIN students s ON e.student_lrn = s.student_lrn
         JOIN school_years sy ON e.school_year_id = sy.school_year_id
         WHERE e.school_year_id = ?
         ORDER BY e.enrollment_id DESC
         LIMIT 6',
        [$yearId]
    );

    $subtitle = $year
        ? 'School Year ' . $year['school_year_name']
        : 'No current school year. Contact the Administrator.';
} elseif ($role === 'System Administrator') {
    $year = $system->getOne(
        "SELECT school_year_id, school_year_name
         FROM school_years
         WHERE year_status = 'Current'
         ORDER BY school_year_id DESC
         LIMIT 1"
    );
    $yearId = (int)($year['school_year_id'] ?? 0);

    $counts = $system->getOne(
        "SELECT SUM(enrollment_status = 'Officially Enrolled') AS official,
                SUM(enrollment_status = 'Temporarily Enrolled') AS temporary,
                SUM(enrollment_status IN ('Pending', 'Incomplete Requirements', 'For Verification', 'For Guidance Approval')) AS pending
         FROM enrollments
         WHERE school_year_id = ?",
        [$yearId]
    );

    $applications = $system->getOne(
        "SELECT COUNT(*) total
         FROM student_registration_applications
         WHERE application_status = 'For Verification'"
    );

    $stats = [
        ['Officially Enrolled',     (int)($counts['official'] ?? 0),  'Current school year',                 '../registrar/student_records.php'],
        ['Temporarily Enrolled',    (int)($counts['temporary'] ?? 0), 'Monitoring: incomplete requirements', '../registrar/registrar_requirements.php'],
        ['Pending Enrollment',      (int)($counts['pending'] ?? 0),   'Awaiting requirements or approval',   '../shared/modules.php?module=enrollments'],
        ['Registrations to Review', (int)$applications['total'],      'Online registrations',                '../registrar/registration_review.php'],
    ];

    $attention = [
        [
            'Needs Grade Level',
            count(prospectiveEnrollees($pdo, $yearId)),
            'Registered learners with no grade level yet',
            '../shared/modules.php?module=enrollments#prospective',
        ],
        [
            'Waiting for a Section',
            count(awaitingSectioning($pdo, $yearId)),
            'Advisers add these learners to their sections',
            '../shared/modules.php?module=enrollments#sectioning',
        ],
        [
            'Documents to Verify',
            (int)$system->getOne("SELECT COUNT(*) total FROM student_files WHERE verification_status = 'Pending'")['total'],
            'New uploads and re-uploads',
            '../registrar/registrar_requirements.php',
        ],
        [
            'Guidance Interviews Pending',
            (int)$system->getOne(
                "SELECT COUNT(*) total
                 FROM enrollments
                 WHERE school_year_id = ?
                   AND guidance_assessment_status = 'Pending'
                   AND enrollment_status NOT IN ('Rejected', 'Withdrawn')",
                [$yearId]
            )['total'],
            'New students and transferees',
            '../shared/modules.php?module=enrollments',
        ],
        [
            'Password Reset Requests',
            (int)$system->getOne("SELECT COUNT(*) total FROM password_reset_requests WHERE request_status = 'Pending'")['total'],
            'Waiting for action',
            '../auth/password_resets.php',
        ],
    ];

    $sectionCount = (int)$system->getOne(
        'SELECT COUNT(*) total FROM class_sections WHERE school_year_id = ?',
        [$yearId]
    )['total'];

    $advisedSections = (int)$system->getOne(
        'SELECT COUNT(*) total FROM class_sections WHERE school_year_id = ? AND adviser_teacher_id IS NOT NULL',
        [$yearId]
    )['total'];

    $staffAccounts = (int)$system->getOne(
        "SELECT COUNT(*) total FROM users WHERE role NOT IN ('System Administrator', 'Student')"
    )['total'];

    $setupSteps = [
        ['Set the current school year',          (bool)$year,          '../admin/school_years.php'],
        ['Create staff accounts',                $staffAccounts > 0,   '../admin/manage_accounts.php'],
        ['Create sections for the school year',  $sectionCount > 0,    '../shared/modules.php?module=enrollments'],
        ['Assign advisers to sections',          $advisedSections > 0, '../admin/teacher_assignments.php'],
    ];

    if (!in_array(false, array_column($setupSteps, 1), true)) {
        $setupSteps = [];
    }

    $actions = [
        ['Manage Accounts',     '../admin/manage_accounts.php',               'Create and manage employee and student accounts'],
        ['School Years',        '../admin/school_years.php',                  'Manage academic years'],
        ['Student Records',     '../registrar/student_records.php',           'Browse records by grade and section'],
        ['Student Search',      '../registrar/student_masterlist.php',        'Search by name or LRN'],
        ['Teacher Assignments', '../admin/teacher_assignments.php',           'Assign advisers'],
        ['Enrollment',          '../shared/modules.php?module=enrollments',   'Manage enrollment and sections'],
        ['Announcements',       '../shared/modules.php?module=announcements', 'Manage announcements'],
        ['School Reports',      '../admin/principal_reports.php',             'SF1, SF2, SF4 and SF5'],
    ];

    $recentTitle = 'Account Summary';
    $recentRows  = $system->getAll('SELECT role, COUNT(*) total FROM users GROUP BY role ORDER BY role');

    $subtitle = $year
        ? 'School Year ' . $year['school_year_name']
        : 'No current school year. Set one in School Year Management.';
} elseif ($role === 'School Head') {
    $year = $system->getOne(
        "SELECT school_year_id, school_year_name
         FROM school_years
         WHERE year_status = 'Current'
         ORDER BY school_year_id DESC
         LIMIT 1"
    );
    $yearId = (int)($year['school_year_id'] ?? 0);

    $counts = $system->getOne(
        "SELECT SUM(enrollment_status = 'Officially Enrolled') AS official,
                SUM(enrollment_status = 'Temporarily Enrolled') AS temporary,
                SUM(enrollment_status IN ('Pending', 'Incomplete Requirements', 'For Verification', 'For Guidance Approval')) AS pending
         FROM enrollments
         WHERE school_year_id = ?",
        [$yearId]
    );

    $sectionCounts = $system->getOne(
        'SELECT COUNT(*) AS total, SUM(adviser_teacher_id IS NULL) AS unassigned
         FROM class_sections WHERE school_year_id = ?',
        [$yearId]
    );

    $stats = [
        ['Officially Enrolled',  (int)($counts['official'] ?? 0),  'Current school year',                 '../registrar/student_records.php'],
        ['Temporarily Enrolled', (int)($counts['temporary'] ?? 0), 'Monitoring: incomplete requirements', '../registrar/student_records.php'],
        ['Pending Enrollment',   (int)($counts['pending'] ?? 0),   'Awaiting requirements or approval',   '../shared/modules.php?module=enrollments'],
        ['Sections',             (int)($sectionCounts['total'] ?? 0), 'Current school year',               '../admin/teacher_assignments.php'],
    ];

    $attention = [
        [
            'Needs Grade Level',
            count(prospectiveEnrollees($pdo, $yearId)),
            'Registered learners with no grade level yet',
            '../shared/modules.php?module=enrollments#prospective',
        ],
        [
            'Waiting for a Section',
            count(awaitingSectioning($pdo, $yearId)),
            'Advisers add these learners to their sections',
            '../shared/modules.php?module=enrollments#sectioning',
        ],
        [
            'Sections Without Adviser',
            (int)($sectionCounts['unassigned'] ?? 0),
            'Current school year',
            '../admin/teacher_assignments.php',
        ],
        [
            'Registrations Awaiting Review',
            (int)$system->getOne("SELECT COUNT(*) total FROM student_registration_applications WHERE application_status = 'For Verification'")['total'],
            'Handled by the Registrar',
            '',
        ],
        [
            'Guidance Interviews Pending',
            (int)$system->getOne(
                "SELECT COUNT(*) total
                 FROM enrollments
                 WHERE school_year_id = ?
                   AND guidance_assessment_status = 'Pending'
                   AND enrollment_status NOT IN ('Rejected', 'Withdrawn')",
                [$yearId]
            )['total'],
            'Handled by the Guidance Counselor',
            '',
        ],
    ];

    $recentTitle = 'Recent Enrollment Records';
    $recentRows  = $system->getAll(
        'SELECT s.student_lrn, CONCAT(s.last_name, ", ", s.first_name) student_name,
                e.grade_level, e.enrollment_status, sy.school_year_name
         FROM enrollments e
         JOIN students s ON e.student_lrn = s.student_lrn
         JOIN school_years sy ON e.school_year_id = sy.school_year_id
         WHERE e.school_year_id = ?
         ORDER BY e.enrollment_id DESC
         LIMIT 6',
        [$yearId]
    );

    $subtitle = $year
        ? 'School Year ' . $year['school_year_name'] . ' · Monitoring view'
        : 'No current school year has been set yet.';
} elseif (in_array($role, ['Administrative Officer', 'Administrative Assistant'], true)) {
    $year = $system->getOne(
        "SELECT school_year_id, school_year_name
         FROM school_years
         WHERE year_status = 'Current'
         ORDER BY school_year_id DESC
         LIMIT 1"
    );
    $yearId = (int)($year['school_year_id'] ?? 0);

    $counts = $system->getOne(
        "SELECT SUM(enrollment_status = 'Officially Enrolled') AS official,
                SUM(enrollment_status = 'Temporarily Enrolled') AS temporary
         FROM enrollments
         WHERE school_year_id = ?",
        [$yearId]
    );

    $stats = [
        ['Officially Enrolled',  (int)($counts['official'] ?? 0),  'Current school year'],
        ['Temporarily Enrolled', (int)($counts['temporary'] ?? 0), 'Current school year'],
        ['Sections', (int)$system->getOne('SELECT COUNT(*) total FROM class_sections WHERE school_year_id = ?', [$yearId])['total'], 'Current school year'],
    ];

    $recentTitle = 'Latest Announcements';
    $recentRows  = $system->getAll(
        "SELECT title, announcement_category, content, publish_date
         FROM announcements
         WHERE announcement_status = 'Published'
           AND publish_date <= NOW()
           AND (expiry_date IS NULL OR expiry_date >= NOW())
           AND target_audience IN ('All', 'Office Staff')
         ORDER BY publish_date DESC
         LIMIT 5"
    );

    $subtitle = $year ? 'School Year ' . $year['school_year_name'] : 'No current school year has been set yet.';
} elseif ($role === 'Teacher Adviser') {
    $teacher = $system->getOne(
        'SELECT teacher_id, first_name, last_name FROM teachers WHERE user_id = ?',
        [$_SESSION['user_id']]
    );
    $teacherId = $teacher['teacher_id'] ?? 0;

    $advisorySection = $system->getOne(
        "SELECT grade_level, shs_track, section_name, capacity, school_year_id
         FROM class_sections
         WHERE adviser_teacher_id = ?
           AND school_year_id IN (SELECT school_year_id FROM school_years WHERE year_status = 'Current')
         LIMIT 1",
        [$teacherId]
    );

    $advisoryStudents = $system->getOne(
        "SELECT COUNT(DISTINCT e.student_lrn) total
         FROM enrollments e
         JOIN class_sections cs ON cs.section_id = e.section_id
         WHERE cs.adviser_teacher_id = ?
           AND cs.school_year_id IN (SELECT school_year_id FROM school_years WHERE year_status = 'Current')
           AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')",
        [$teacherId]
    )['total'];

    $stats = [
        [
            'Advisory Section',
            $advisorySection ? $advisorySection['grade_level'] . ' · ' . $advisorySection['section_name'] : 'Not assigned',
            'Your advisory class this school year',
        ],
        [
            'Advisory Students',
            $advisoryStudents . ($advisorySection && (int)$advisorySection['capacity'] ? ' / ' . (int)$advisorySection['capacity'] : ''),
            'Official and temporary learners',
        ],
    ];

    foreach (['Male', 'Female'] as $sex) {
        $count = $system->getOne(
            "SELECT COUNT(DISTINCT e.student_lrn) total
             FROM enrollments e
             JOIN students st ON st.student_lrn = e.student_lrn
             JOIN class_sections cs ON cs.section_id = e.section_id
             JOIN school_years sy ON sy.school_year_id = cs.school_year_id
             WHERE cs.adviser_teacher_id = ?
               AND sy.year_status = 'Current'
               AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')
               AND st.sex = ?",
            [$teacherId, $sex]
        )['total'];

        $stats[] = [$sex . ' Students', $count, 'Current advisory learners'];
    }

    if ($advisorySection) {
        $stats[] = [
            'Waiting for a Section',
            count(awaitingSectioning(
                $pdo,
                (int)$advisorySection['school_year_id'],
                $advisorySection['grade_level'],
                in_array($advisorySection['grade_level'], SHS_GRADES, true) ? $advisorySection['shs_track'] : null
            )),
            $advisorySection['grade_level'] . ' learners you can add to your section',
            '../shared/modules.php?module=enrollments',
        ];
    }

    $actions = [
        ['Enroll Students',    '../shared/modules.php?module=enrollments',   'Add waiting learners to your section'],
        ['Daily Attendance',   '../advisers/adviser_attendance.php',         'Record overall attendance'],
        ['SF 2 Monthly Report', '../admin/principal_reports.php?form=SF2',   'Print the monthly attendance report'],
        ['Past Records',       '../advisers/adviser_past_records.php',       'View academic history'],
        ['My Profile',         '../shared/staff_profile.php',            'View your staff information'],
        ['My Advisory Class',  '../advisers/advisory_class.php',             'Students, consolidated grades and general averages'],
        ['My Advisory Setup',  '../advisers/adviser_subjects.php',           'Manage subjects, subject teachers, and schedules'],
        ['Notifications',      'notifications.php',                          'View school announcements and updates'],
    ];

    $recentTitle = '';
    $recentRows  = [];
    $subtitle    = 'Manage your advisory section and review your students’ academic progress.';
} elseif ($role === 'Subject Teacher') {
    $teacher = $system->getOne(
        'SELECT teacher_id, first_name, last_name FROM teachers WHERE user_id = ?',
        [$_SESSION['user_id']]
    );
    $teacherId = $teacher['teacher_id'] ?? 0;

    $assignedSubjects = $system->getOne(
        "SELECT COUNT(*) total
         FROM section_subjects ss
         JOIN class_sections cs ON cs.section_id = ss.section_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE ss.teacher_id = ? AND sy.year_status = 'Current'",
        [$teacherId]
    )['total'];

    $assignedSections = $system->getOne(
        "SELECT COUNT(DISTINCT cs.section_id) total
         FROM class_sections cs
         LEFT JOIN section_subjects ss ON ss.section_id = cs.section_id
         WHERE ss.teacher_id = ?
           AND cs.school_year_id IN (SELECT school_year_id FROM school_years WHERE year_status = 'Current')",
        [$teacherId]
    )['total'];

    $studentsInClasses = $system->getOne(
        "SELECT COUNT(DISTINCT e.student_lrn) total
         FROM enrollments e
         JOIN class_sections cs ON cs.section_id = e.section_id
         LEFT JOIN section_subjects ss ON ss.section_id = cs.section_id
         WHERE ss.teacher_id = ?
           AND cs.school_year_id IN (SELECT school_year_id FROM school_years WHERE year_status = 'Current')
           AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')",
        [$teacherId]
    )['total'];

    $stats = [
        ['Assigned Subjects',   $assignedSubjects,  'Your subject assignments'],
        ['Assigned Sections',   $assignedSections,  'Sections you teach'],
        ['Students in Classes', $studentsInClasses, 'Based on your assigned classes'],
    ];

    $actions = [
        ['Past Records',                '../teachers/teacher_past_records.php', 'View previous teaching records'],
        ['My Profile',                  '../shared/staff_profile.php',      'View your staff information'],
        ['My Classes & Grade Encoding', '../teachers/teacher_grade_entry.php',  'Choose your assigned grade, section, subject, and grading period'],
        ['My Schedule',                 '../teachers/teacher_schedule.php',     'View your subject schedule'],
        ['Announcements',               'modules.php?module=announcements',     'Read school announcements'],
        ['Notifications',               'notifications.php',                    'View updates and requests'],
    ];

    $recentTitle = 'My Assigned Subjects';
    $recentRows  = $system->getAll(
        "SELECT cs.section_name, s.subject_name, ss.schedule_days, ss.start_time, ss.end_time
         FROM section_subjects ss
         JOIN class_sections cs ON ss.section_id = cs.section_id
         JOIN subjects s ON ss.subject_id = s.subject_id
         WHERE ss.teacher_id = ?
           AND cs.school_year_id IN (SELECT school_year_id FROM school_years WHERE year_status = 'Current')
         ORDER BY cs.section_name, s.subject_name
         LIMIT 8",
        [$teacherId]
    );

    $subtitle = 'View your classes, schedule, grades, and attendance tasks.';
} elseif ($role === 'Guidance Counselor') {
    $assessments = $system->getOne('SELECT COUNT(*) total FROM guidance_records')['total'];

    $stats = [
        ['Current Assessments', $assessments, 'Recorded evaluations'],
    ];

    $actions = [
        ['Guidance Interviews', '../guidance/guidance.php', 'Review students and record assessments'],
    ];

    $recentRows = [];
    $subtitle   = 'Review interview results.';
} elseif ($role === 'Clinic Personnel') {
    $stats   = [];
    $actions = [
        ['Student Masterlist', '../clinic/clinic_students.php', 'Search students and emergency contacts'],
    ];

    $recentRows = [];
    $subtitle   = 'Review student emergency contacts.';
=======
$stats = [];
$actions = [];
$recentTitle = 'Quick guide';
$recentRows = [];

if ($role === 'Student') {
    $student = $system->getOne(
        'SELECT * FROM students WHERE user_id = ?',
        [$_SESSION['user_id']]
    );

    if ($student && (!empty($student['first_name']) || !empty($student['last_name']))) {
        $name = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));
    }

    $enrollment = $student
        ? $system->getOne(
            "SELECT
                e.*,
                sy.school_year_name,
                cs.section_name
            FROM enrollments e
            JOIN school_years sy ON e.school_year_id = sy.school_year_id
            LEFT JOIN class_sections cs ON e.section_id = cs.section_id
            WHERE e.student_lrn = ?
            ORDER BY e.enrollment_id DESC
            LIMIT 1",
            [$student['student_lrn']]
        )
        : null;

    $stats = [
        [
            'Current Grade',
            $enrollment['grade_level'] ?? 'Not available',
            ''
        ],
        [
            'Section',
            $enrollment['section_name'] ?? 'Not assigned',
            ''
        ],
        [
            'Enrollment Status',
            $enrollment['enrollment_status'] ?? 'No enrollment',
            ''
        ]
    ];

    $actions = [
        [
            'My Profile',
            'portal.php?page=profile',
            'View your personal information'
        ],
        [
            'My Schedule',
            'portal.php?page=schedule',
            'Check your subjects and class times'
        ],
        [
            'Grades',
            'portal.php?page=grades',
            'View grades by school year and term'
        ]
    ];

    $recentTitle = 'Latest Announcements';

    $recentRows = $system->getAll(
        "SELECT
            title,
            announcement_category,
            publish_date
        FROM announcements
        WHERE announcement_status = 'Published'
            AND publish_date <= NOW()
            AND (expiry_date IS NULL OR expiry_date >= NOW())
            AND target_audience IN ('All', 'Students')
        ORDER BY publish_date DESC
        LIMIT 5"
    );

    $history = [];

    if ($student) {
        $history = $system->getAll(
            'SELECT
                sy.school_year_name,
                sy.year_status,
                e.grade_level,
                cs.section_name,
                e.enrollment_status,
                e.final_result
            FROM enrollments e
            JOIN school_years sy ON sy.school_year_id = e.school_year_id
            LEFT JOIN class_sections cs ON cs.section_id = e.section_id
            WHERE e.student_lrn = ?
            ORDER BY sy.school_year_id DESC, e.enrollment_id DESC',
            [$student['student_lrn']]
        );
    }

    $actions = [
        [
            'My Profile',
            'student_profile.php',
            'View your profile and documents'
        ],
        [
            'My Schedule',
            'student_schedule.php',
            'View current schedule'
        ],
        [
            'My Grades',
            'student_grades.php',
            'View current grades'
        ]
    ];
} else {
    $teacher = $system->getOne(
        'SELECT teacher_id, first_name, last_name
        FROM teachers
        WHERE user_id = ?',
        [$_SESSION['user_id']]
    );

    if ($teacher && (!empty($teacher['first_name']) || !empty($teacher['last_name']))) {
        $name = trim(($teacher['first_name'] ?? '') . ' ' . ($teacher['last_name'] ?? ''));
    }

    if ($role === 'School Registrar') {
        $stats = [
            [
                'Student Profiles',
                $system->getOne(
                    'SELECT COUNT(*) total FROM students'
                )['total'],
                'All registered students'
            ],
            [
                'Enrollment Records',
                $system->getOne(
                    'SELECT COUNT(*) total FROM enrollments'
                )['total'],
                'All school-year records'
            ],
            [
                'Pending Processing',
                $system->getOne(
                    "SELECT COUNT(*) total
                    FROM enrollments
                    WHERE enrollment_status IN (
                        'Pending',
                        'Incomplete Requirements',
                        'For Verification'
                    )"
                )['total'],
                'Needs follow-up'
            ]
        ];

        $actions = [
            [
                'Process Enrollment',
                'modules.php?module=enrollments',
                'Create the enrollment record and submission code'
            ],
            [
                'Review Requirements',
                'registrar_requirements.php',
                'Check submitted files and verify each requirement'
            ],
            [
                'View Reports',
                'modules.php?module=reports',
                'Review enrollment summaries'
            ]
        ];

        $recentTitle = 'Recent Enrollment Records';

        $recentRows = $system->getAll(
            'SELECT
                s.student_lrn,
                CONCAT(s.last_name, ", ", s.first_name) student_name,
                e.grade_level,
                e.enrollment_status,
                sy.school_year_name
            FROM enrollments e
            JOIN students s ON e.student_lrn = s.student_lrn
            JOIN school_years sy ON e.school_year_id = sy.school_year_id
            ORDER BY e.enrollment_id DESC
            LIMIT 6'
        );
    } elseif ($role === 'System Administrator') {
        $stats = [
            [
                'Total Students Enrolled',
                $system->getOne(
                    "SELECT COUNT(DISTINCT student_lrn) total
                    FROM enrollments
                    WHERE enrollment_status = 'Officially Enrolled'"
                )['total'],
                'Students officially enrolled across school years'
            ],
            [
                'Total Accounts',
                $system->getOne(
                    'SELECT COUNT(*) total FROM users'
                )['total'],
                'All system users'
            ],
            [
                'Inactive Accounts',
                $system->getOne(
                    "SELECT COUNT(*) total
                    FROM users
                    WHERE account_status <> 'Active'"
                )['total'],
                'Accounts not active'
            ]
        ];

        $actions = [
            [
                'Manage Accounts',
                'manage_accounts.php',
                'Manage staff and student accounts'
            ],
            [
                'Student Masterlist',
                'student_masterlist.php',
                'Search student profiles and enrollment records'
            ],
            [
                'Announcements',
                'modules.php?module=announcements',
                'Create and review announcements'
            ],
            [
                'All Reports',
                'modules.php?module=reports',
                'SF1, SF2, and SF5 principal reports'
            ]
        ];

        $recentTitle = 'System and Account Information';

        $recentRows = $system->getAll(
            'SELECT role, COUNT(*) total
            FROM users
            GROUP BY role
            ORDER BY role'
        );
    } elseif ($role === 'Teacher Adviser') {
        $teacherId = $teacher['teacher_id'] ?? 0;

        $stats = [
            [
                'Advisory Sections',
                $system->getOne(
                    "SELECT COUNT(*) total
                    FROM class_sections cs
                    JOIN school_years sy ON sy.school_year_id = cs.school_year_id
                    WHERE cs.adviser_teacher_id = ?
                        AND sy.year_status = 'Current'",
                    [$teacherId]
                )['total'],
                'Sections assigned to you'
            ],
            [
                'Advisory Students',
                $system->getOne(
                    "SELECT COUNT(DISTINCT e.student_lrn) total
                    FROM enrollments e
                    JOIN class_sections cs ON cs.section_id = e.section_id
                    JOIN school_years sy ON sy.school_year_id = cs.school_year_id
                    WHERE cs.adviser_teacher_id = ?
                        AND sy.year_status = 'Current'
                        AND e.enrollment_status = 'Officially Enrolled'",
                    [$teacherId]
                )['total'],
                'Officially enrolled learners'
            ]
        ];

        $actions = [
            [
                'My Profile',
                'teacher_profile.php',
                'View your staff information'
            ],
            [
                'My Advisory Class',
                'advisory_class.php',
                'View students, grades, and result statuses'
            ],
            [
                'My Advisory Setup',
                'adviser_subjects.php',
                'Manage subjects, subject teachers, and schedules'
            ],
            [
                'Notifications',
                'notifications.php',
                'View school announcements and updates'
            ]
        ];

        $recentTitle = '';
        $recentRows = [];
    } elseif ($role === 'Subject Teacher') {
        $teacherId = $teacher['teacher_id'] ?? 0;

        $stats = [
            [
                'Assigned Subjects',
                $system->getOne(
                    'SELECT COUNT(*) total
                    FROM section_subjects
                    WHERE teacher_id = ?',
                    [$teacherId]
                )['total'],
                'Your subject assignments'
            ],
            [
                'Assigned Sections',
                $system->getOne(
                    'SELECT COUNT(DISTINCT cs.section_id) total
                    FROM class_sections cs
                    LEFT JOIN section_subjects ss ON ss.section_id = cs.section_id
                    WHERE cs.adviser_teacher_id = ?
                        OR ss.teacher_id = ?',
                    [$teacherId, $teacherId]
                )['total'],
                'Sections you teach or advise'
            ],
            [
                'Students in Classes',
                $system->getOne(
                    "SELECT COUNT(DISTINCT e.student_lrn) total
                    FROM enrollments e
                    JOIN class_sections cs ON cs.section_id = e.section_id
                    LEFT JOIN section_subjects ss ON ss.section_id = cs.section_id
                    WHERE (
                        ss.teacher_id = ?
                        OR cs.adviser_teacher_id = ?
                    )
                        AND e.enrollment_status = 'Officially Enrolled'",
                    [$teacherId, $teacherId]
                )['total'],
                'Based on your assigned classes'
            ]
        ];

        $actions = [
            [
                'My Profile',
                'teacher_profile.php',
                'View your staff information'
            ],
            [
                'My Classes & Grade Encoding',
                'classroom.php',
                'Choose your assigned grade, section, subject, and grading period'
            ],
            [
                'My Schedule',
                'portal.php?page=schedule',
                'View your subject schedule'
            ],
            [
                'Announcements',
                'modules.php?module=announcements',
                'Read school announcements'
            ],
            [
                'Notifications',
                'notifications.php',
                'View updates and requests'
            ]
        ];

        $recentTitle = 'My Assigned Subjects';

        $recentRows = $system->getAll(
            'SELECT
                cs.section_name,
                s.subject_name,
                ss.schedule_days,
                ss.start_time,
                ss.end_time
            FROM section_subjects ss
            JOIN class_sections cs ON ss.section_id = cs.section_id
            JOIN subjects s ON ss.subject_id = s.subject_id
            WHERE ss.teacher_id = ?
                OR cs.adviser_teacher_id = ?
            ORDER BY cs.section_name, s.subject_name
            LIMIT 8',
            [$teacherId, $teacherId]
        );
    } elseif ($role === 'Guidance Counselor') {
        $stats = [
            [
                'Current Assessments',
                $system->getOne(
                    'SELECT COUNT(*) total FROM guidance_records'
                )['total'],
                'Recorded evaluations'
            ]
        ];

        $actions = [
            [
                'Guidance Assessments',
                'guidance.php',
                'Review students and record assessments'
            ]
        ];

        $recentRows = [];
    } elseif ($role === 'Clinic Personnel') {
        $stats = [
            [
                'Clinic Visits',
                $system->getOne(
                    'SELECT COUNT(*) total FROM clinic_visits'
                )['total'],
                'Recorded visits'
            ]
        ];

        $actions = [
            [
                'Student Masterlist',
                'clinic_students.php',
                'Search students and emergency contacts'
            ],
            [
                'Clinic Visits',
                'clinic.php',
                'Record student clinic visits'
            ]
        ];

        $recentRows = [];
    } elseif ($role === 'Scholarship Coordinator') {
        $stats = [
            [
                'Published Programs',
                $system->getOne(
                    "SELECT COUNT(*) total
                    FROM scholarship_programs
                    WHERE program_status = 'Published'"
                )['total'],
                'Available scholarship listings'
            ],
            [
                'Applications',
                $system->getOne(
                    'SELECT COUNT(*) total FROM scholarship_applications'
                )['total'],
                'Recorded applications'
            ],
            [
                'Beneficiaries',
                $system->getOne(
                    'SELECT COUNT(*) total FROM scholarship_awards'
                )['total'],
                'Recorded scholarship awards'
            ]
        ];

        $actions = [
            [
                'Scholarship Programs',
                '../scholarship/scholarship.php?view=programs',
                'Add providers and publish opportunities'
            ],
            [
                'Applications',
                '../scholarship/scholarship.php?view=applications',
                'Review student applications'
            ],
            [
                'Scholarship Monitoring',
                '../scholarship/scholarship.php?view=monitoring',
                'Track beneficiaries and assistance'
            ],
            [
                'Reports',
                '../scholarship/scholarship.php?view=reports',
                'View scholarship summaries'
            ]
        ];

        $recentTitle = 'Recent Applications';

        $recentRows = $system->getAll(
            'SELECT
                a.student_lrn,
                p.program_name,
                a.application_status,
                a.application_date
            FROM scholarship_applications a
            JOIN scholarship_programs p ON a.program_id = p.program_id
            ORDER BY a.application_id DESC
            LIMIT 6'
        );
    }
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
<<<<<<< HEAD
        <h1>Dashboard</h1>
        <?php if ($subtitle !== ''): ?>
            <p><?= e($subtitle) ?></p>
        <?php endif; ?>
    </div>
</div>

<?php if ($setupSteps): ?>
    <div class="card p-3 mb-4 border-warning">
        <h5 class="mb-1">Finish setting up the portal</h5>
        <p class="text-muted small mb-3">
            Enrollment, grades and attendance need these steps done for the current school year.
        </p>

        <div class="list-group">
            <?php foreach ($setupSteps as $number => $step): ?>
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                   href="<?= e($step[2]) ?>">
                    <span><?= $number + 1 ?>. <?= e($step[0]) ?></span>
                    <span class="badge <?= $step[1] ? 'text-bg-success' : 'text-bg-warning' ?>">
                        <?= $step[1] ? 'Done' : 'To do' ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php $statColumn = count($stats) === 4 ? 'col-md-6 col-xl-3' : 'col-md-4'; ?>
<div class="row g-3 mb-4">
    <?php foreach ($stats as $stat): ?>
        <div class="<?= $statColumn ?>">
            <?php if (!empty($stat[3])): ?>
                <a class="card stat-card h-100 text-decoration-none" style="color: inherit;" href="<?= e($stat[3]) ?>">
            <?php else: ?>
                <div class="card stat-card h-100">
            <?php endif; ?>
                <div class="stat-label"><?= e($stat[0]) ?></div>
                <div class="stat-value"><?= e($stat[1]) ?></div>
                <div class="stat-note"><?= e($stat[2]) ?></div>
            <?php if (!empty($stat[3])): ?>
                </a>
            <?php else: ?>
                </div>
            <?php endif; ?>
=======
        <h1>Welcome, <?= e($name) ?>!</h1>
    </div>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($stats as $stat): ?>
        <div class="col-md-4">
            <div class="card stat-card">
                <div class="stat-label">
                    <?= e($stat[0]) ?>
                </div>

                <div class="stat-value">
                    <?= e($stat[1]) ?>
                </div>

                <div class="stat-note">
                    <?= e($stat[2]) ?>
                </div>
            </div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        </div>
    <?php endforeach; ?>
</div>

<<<<<<< HEAD
<?php if ($attention): ?>
    <h5 class="mb-3">Needs Attention</h5>
    <div class="row g-3 mb-4">
        <?php foreach ($attention as $item): ?>
            <div class="col-md-4">
                <?php $tag = $item[3] !== '' ? 'a' : 'div'; ?>
                <<?= $tag ?> style="color: inherit;" class="card p-3 h-100 text-decoration-none <?= $item[1] > 0 ? 'border-warning' : '' ?>"
                   <?= $item[3] !== '' ? 'href="' . e($item[3]) . '"' : '' ?>>
                    <div class="d-flex justify-content-between align-items-center">
                        <strong><?= e($item[0]) ?></strong>
                        <span class="badge rounded-pill <?= $item[1] > 0 ? 'text-bg-warning' : 'text-bg-light' ?> fs-6">
                            <?= (int)$item[1] ?>
                        </span>
                    </div>
                    <small class="text-muted"><?= e($item[2]) ?></small>
                </<?= $tag ?>>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (in_array($role, ['School Registrar', 'System Administrator', 'School Head'], true)): ?>
    <p class="small text-muted mb-4">
        Temporarily Enrolled is a school monitoring classification for learners with incomplete requirements.
        Official enrollment classification follows DepEd policy.
    </p>
<?php endif; ?>

<?php if ($role === 'System Administrator'): ?>
    <h5 class="mb-3">Quick Actions</h5>
    <div class="row g-3 mb-4">
        <?php foreach ($actions as $action): ?>
            <div class="col-md-4">
                <a class="card p-3 h-100 text-decoration-none" href="<?= e($action[1]) ?>">
                    <strong><?= e($action[0]) ?></strong>
                    <small class="text-muted"><?= e($action[2]) ?></small>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($role === 'Student' && ($enrollment['enrollment_status'] ?? '') === 'Temporarily Enrolled'): ?>
    <div class="alert alert-warning mb-4">
        <strong>Temporarily Enrolled</strong> is a school monitoring status for learners with incomplete
        requirements. Your official enrollment classification follows DepEd policy.
        <a href="../students/student_requirements.php">Submit your remaining requirements</a>.
    </div>
<?php endif; ?>

<?php if ($role === 'Student' && $canRequestReenrollment): ?>
    <div class="alert alert-info mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>You are not yet enrolled for the current school year.</span>
        <a class="btn btn-sm btn-primary" href="reenroll.php">Request Re-enrollment</a>
=======
<?php if ($role === 'Student'): ?>
    <div class="card p-3 mb-4">
        <h5>Enrollment History</h5>

        <?php if (!$history): ?>
            <p class="text-muted mb-0">No enrollment records found.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>School Year</th>
                            <th>Grade</th>
                            <th>Section</th>
                            <th>Enrollment Status</th>
                            <th>Final Result</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td>
                                    <?= e($h['school_year_name']) ?>
                                    <?= $h['year_status'] === 'Current' ? '(Current)' : '' ?>
                                </td>

                                <td><?= e($h['grade_level']) ?></td>

                                <td>
                                    <?= e($h['section_name'] ?: 'Unassigned') ?>
                                </td>

                                <td><?= e($h['enrollment_status']) ?></td>

                                <td><?= e($h['final_result'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    </div>
<?php endif; ?>

<?php if ($role === 'School Registrar'): ?>
    <div class="card p-3 mb-4">
        <h5 class="mb-3">Student Registration to Enrollment</h5>

        <div class="workflow-steps">
            <div class="workflow-step">
                <span class="workflow-number">1</span>
<<<<<<< HEAD
                <span>
                    <strong>Parent Registration</strong>
                    <small>Parent submits the student registration form; Registrar reviews it</small>
=======

                <span>
                    <strong>Parent Registration</strong>
                    <small>
                        Parent submits the student registration form; Registrar reviews it
                    </small>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                </span>
            </div>

            <div class="workflow-step">
                <span class="workflow-number">2</span>
<<<<<<< HEAD
                <span>
                    <strong>Enrollment</strong>
                    <small>Select school year, grade, requirements, and section</small>
=======

                <span>
                    <strong>Enrollment</strong>
                    <small>
                        Select school year, grade, requirements, and section
                    </small>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                </span>
            </div>

            <div class="workflow-step">
                <span class="workflow-number">3</span>
<<<<<<< HEAD
                <span>
                    <strong>Requirements Verification</strong>
                    <small>Registrar verifies physical documents and confirms enrollment</small>
=======

                <span>
                    <strong>Requirements Verification</strong>
                    <small>
                        Registrar verifies physical documents and confirms enrollment
                    </small>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                </span>
            </div>
        </div>

        <p class="small-note mb-0">
            Returning student? Search the existing LRN and reuse the profile.
            Do not create a second profile or a second student account.
        </p>
    </div>
<?php endif; ?>

<<<<<<< HEAD
<?php if ($role !== 'Teacher Adviser'): ?>
=======
<?php if ($role === 'Teacher Adviser'): ?>
<?php else: ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    <div class="card p-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0"><?= e($recentTitle) ?></h5>

            <?php if ($role === 'School Registrar'): ?>
<<<<<<< HEAD
                <a href="../shared/modules.php?module=enrollments" class="small text-decoration-none">
=======
                <a
                    href="../shared/modules.php?module=enrollments"
                    class="small text-decoration-none"
                >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    Open Enrollment Management
                </a>
            <?php endif; ?>
        </div>

        <?php if (!$recentRows): ?>
            <p class="text-muted mb-0">No records to display yet.</p>

<<<<<<< HEAD
        <?php elseif (in_array($role, ['Student', 'Administrative Officer', 'Administrative Assistant'], true)): ?>
=======
        <?php elseif ($role === 'Student'): ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            <div class="list-group list-group-flush">
                <?php foreach ($recentRows as $r): ?>
                    <div class="list-group-item px-0">
                        <strong><?= e($r['title']) ?></strong>
<<<<<<< HEAD
                        <p><?= nl2br(e($r['content'])) ?></p>
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        <div class="small-note">
                            <?= e($r['announcement_category'] . ' · ' . $r['publish_date']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php elseif ($role === 'System Administrator'): ?>
            <p class="mb-2">
                Total user accounts:
<<<<<<< HEAD
                <strong><?= (int)$system->getOne('SELECT COUNT(*) AS total FROM users')['total'] ?></strong>
=======
                <strong>
                    <?= (int) $system->getOne(
                        'SELECT COUNT(*) AS total FROM users'
                    )['total'] ?>
                </strong>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            </p>

            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Role</th>
                            <th>Accounts</th>
                        </tr>
                    </thead>
<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    <tbody>
                        <?php foreach ($recentRows as $r): ?>
                            <tr>
                                <td><?= e($r['role']) ?></td>
<<<<<<< HEAD
                                <td><?= (int)$r['total'] ?></td>
=======
                                <td><?= (int) $r['total'] ?></td>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

<<<<<<< HEAD
        <?php elseif ($role === 'Subject Teacher'): ?>
=======
        <?php elseif (in_array($role, ['Teacher Adviser', 'Subject Teacher'], true)): ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Section</th>
                            <th>Subject</th>
                            <th>School Year</th>
                            <th>Days</th>
                            <th>Time</th>
                        </tr>
                    </thead>
<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    <tbody>
                        <?php foreach ($recentRows as $r): ?>
                            <tr>
                                <td><?= e($r['section_name']) ?></td>
                                <td><?= e($r['subject_name']) ?></td>
                                <td>Full Year</td>
                                <td><?= e($r['schedule_days']) ?></td>
<<<<<<< HEAD
                                <td><?= e(($r['start_time'] ?? '') . ' - ' . ($r['end_time'] ?? '')) ?></td>
=======
                                <td>
                                    <?= e(($r['start_time'] ?? '') . ' - ' . ($r['end_time'] ?? '')) ?>
                                </td>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

<<<<<<< HEAD
=======
        <?php elseif ($role === 'Scholarship Coordinator'): ?>
            <div class="table-responsive"><table class="table mb-0"><thead><tr><th>LRN</th><th>Program</th><th>Status</th><th>Date</th></tr></thead><tbody>
            <?php foreach ($recentRows as $r): ?><tr><td><?= e($r['student_lrn']) ?></td><td><?= e($r['program_name']) ?></td><td><?= e($r['application_status']) ?></td><td><?= e($r['application_date']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        <?php else: ?>
            <div class="table-responsive">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>LRN</th>
                            <th>School Year</th>
                            <th>Grade</th>
                            <th>Status</th>
                        </tr>
                    </thead>
<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    <tbody>
                        <?php foreach ($recentRows as $r): ?>
                            <tr>
                                <td><?= e($r['student_name']) ?></td>
                                <td><?= e($r['student_lrn']) ?></td>
                                <td><?= e($r['school_year_name']) ?></td>
                                <td><?= e($r['grade_level']) ?></td>
                                <td><?= e($r['enrollment_status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<<<<<<< HEAD
<?php require 'includes/footer.php'; ?>
=======
<?php require 'includes/footer.php'; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
