<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'classes/ELTNHS.php';
require_once 'includes/functions.php';
require_once 'includes/enrollment_helpers.php';
require_once 'includes/student_context.php';
require_once 'classes/StudentFiles.php';
require_once 'includes/notify.php';
require_once 'includes/scholarship_helpers.php';

requireLogin();

$system = new ELTNHS($pdo);

$role = $_SESSION['role'];
$name = $_SESSION['username'];

$subtitle    = 'Here is a quick view of your school portal.';
$stats       = [];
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

    $scholarship = scholarshipSummary($pdo, $student['student_lrn']);
    foreach ($scholarship['awards'] as $award) {
        $stats[] = ['Scholarship', $award['program_name'], $award['award_status'] . ' · Renewal: ' . $award['renewal_eligibility'], '../students/student_scholarships.php'];
    }
    if ($scholarship['eligible_programs']) {
        $stats[] = ['Scholarships You Can Apply For', count($scholarship['eligible_programs']), implode(', ', $scholarship['eligible_programs']), '../students/student_scholarships.php'];
    }

    $guidanceStatus = $enrollment['guidance_assessment_status'] ?? 'Not Required';
    if ($guidanceStatus !== 'Not Required') {
        $stats[] = [
            'Guidance Interview',
            $guidanceStatus === 'Passed' ? 'Completed' : 'Pending',
            $guidanceStatus === 'Passed' ? 'No action needed' : (guidanceDecidesEnrollment($enrollment['enrollment_category'] ?? null) ? 'Needed for official enrollment. Visit the Guidance Office' : 'Visit the Guidance Office'),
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
        ['Temporarily Enrolled',   (int)($counts['temporary'] ?? 0), 'Awaiting documents or guidance interview', '../registrar/registrar_requirements.php'],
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

    $sectionCounts = $system->getOne(
        'SELECT COUNT(*) AS total, SUM(adviser_teacher_id IS NULL) AS unassigned
         FROM class_sections WHERE school_year_id = ?',
        [$yearId]
    );

    $stats = [
        ['Officially Enrolled',  (int)($counts['official'] ?? 0),       'Current school year',                 '../registrar/student_records.php'],
        ['Temporarily Enrolled', (int)($counts['temporary'] ?? 0),      'Awaiting documents or guidance interview', '../registrar/student_records.php'],
        ['Pending Enrollment',   (int)($counts['pending'] ?? 0),        'Handled by the Registrar',            ''],
        ['Sections',             (int)($sectionCounts['total'] ?? 0),   'Current school year',                 '../admin/teacher_assignments.php'],
    ];

    $attention = [
        [
            'Sections Without Adviser',
            (int)($sectionCounts['unassigned'] ?? 0),
            'Assign advisers in Sections & Teachers',
            '../admin/teacher_assignments.php',
        ],
        [
            'Teachers Without Subjects',
            (int)$system->getOne(
                "SELECT COUNT(*) total
                 FROM teachers t
                 JOIN users u ON u.user_id = t.user_id
                 WHERE u.account_status = 'Active'
                   AND NOT EXISTS (SELECT 1 FROM teacher_subjects ts WHERE ts.teacher_id = t.teacher_id)"
            )['total'],
            'Tag the subjects each teacher handles',
            '../admin/teacher_assignments.php?tab=subjects',
        ],
        [
            'Missing Emergency Contact',
            (int)$system->getOne(
                "SELECT COUNT(*) total
                 FROM users u
                 LEFT JOIN staff_profiles sp ON sp.user_id = u.user_id
                 WHERE u.role NOT IN ('System Administrator', 'Student')
                   AND u.account_status = 'Active'
                   AND (sp.emergency_contact_number IS NULL OR sp.emergency_contact_number = '')"
            )['total'],
            'Employee records to complete',
            '../admin/employee_records.php',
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
        ['Create sections for the school year',  $sectionCount > 0,    '../admin/teacher_assignments.php'],
        ['Assign advisers to sections',          $advisedSections > 0, '../admin/teacher_assignments.php'],
    ];

    if (!in_array(false, array_column($setupSteps, 1), true)) {
        $setupSteps = [];
    }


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
        ['Temporarily Enrolled', (int)($counts['temporary'] ?? 0), 'Awaiting documents or guidance interview', '../registrar/student_records.php'],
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
} elseif ($role === 'Scholarship Coordinator') {
    $counts = $system->getOne(
        "SELECT (SELECT COUNT(*) FROM scholarship_programs WHERE program_status = 'Published') AS published,
                (SELECT COUNT(*) FROM scholarship_applications WHERE application_status IN ('Pending', 'For Verification')) AS to_verify,
                (SELECT COUNT(*) FROM scholarship_applications WHERE application_status IN ('Verified', 'Submitted to Provider')) AS for_decision,
                (SELECT COUNT(*) FROM scholarship_awards WHERE award_status IN ('Active', 'For Renewal', 'Renewed')) AS scholars,
                (SELECT COUNT(*) FROM scholarship_awards WHERE renewal_eligibility = 'Eligible' AND award_status IN ('Active', 'For Renewal')) AS renew,
                (SELECT COUNT(*) FROM scholarship_awards WHERE renewal_eligibility = 'Pending' AND award_status IN ('Active', 'For Renewal')) AS renew_pending,
                (SELECT COUNT(*) FROM scholarship_application_documents d JOIN scholarship_applications a ON a.application_id = d.application_id
                  WHERE d.verification_status = 'Pending' AND d.file_path IS NOT NULL AND a.application_status IN ('Pending', 'For Verification')) AS documents"
    );

    $stats = [
        ['Published Programs',    (int)$counts['published'], 'Open to students',                 '../scholarship/scholarship.php?view=programs'],
        ['Applications to Check', (int)$counts['to_verify'], 'Pending or for verification',      '../scholarship/scholarship.php?view=applications&status=Pending'],
        ['Active Scholars',       (int)$counts['scholars'],  'Active, for renewal or renewed',   '../scholarship/scholarship.php?view=monitoring'],
        ['Eligible for Renewal',  (int)$counts['renew'],     'From the latest renewal check',     '../scholarship/scholarship.php?view=monitoring&renewal=Eligible'],
    ];

    $attention = [
        ['Documents to Verify', (int)$counts['documents'], 'Uploaded supporting documents', '../scholarship/scholarship.php?view=applications&status=For+Verification'],
        ['Ready for Decision', (int)$counts['for_decision'], 'Verified or submitted to the provider', '../scholarship/scholarship.php?view=applications&status=Verified'],
        ['Renewal Not Checked', (int)$counts['renew_pending'], 'Run Check Renewal Eligibility in Monitoring', '../scholarship/scholarship.php?view=monitoring&renewal=Pending'],
    ];

    $recentTitle = 'Latest Announcements';
    $recentRows  = $system->getAll(
        "SELECT title, announcement_category, content, publish_date
         FROM announcements
         WHERE announcement_status = 'Published'
           AND publish_date <= NOW()
           AND (expiry_date IS NULL OR expiry_date >= NOW())
           AND target_audience IN ('All', 'Office Staff', 'Students')
         ORDER BY publish_date DESC
         LIMIT 5"
    );

    $subtitle = 'Scholarship programs, applications and scholars';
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


    $recentRows = [];
    $subtitle   = 'Review interview results.';
} elseif ($role === 'Clinic Personnel') {
    $stats   = [];

    $recentRows = [];
    $subtitle   = 'Review student emergency contacts.';
}

$fourPsTally = null;
if (in_array($role, ['School Registrar', 'System Administrator', 'School Head', 'Teacher Adviser'], true)) {
    $tallySql = "SELECT e.grade_level, SUM(s.sex = 'Male') AS male, SUM(s.sex = 'Female') AS female, COUNT(*) AS total
                 FROM enrollments e
                 JOIN students s ON s.student_lrn = e.student_lrn
                 JOIN school_years sy ON sy.school_year_id = e.school_year_id AND sy.year_status = 'Current'
                 WHERE s.is_4ps_beneficiary = 1 AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')";
    $tallyParams = [];
    if ($role === 'Teacher Adviser') {
        $tallySql .= ' AND e.section_id IN (SELECT cs.section_id FROM class_sections cs JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id WHERE t.user_id = ?)';
        $tallyParams[] = $_SESSION['user_id'];
    }
    $fourPsTally = $system->getAll($tallySql . ' GROUP BY e.grade_level ORDER BY e.grade_level + 0', $tallyParams);
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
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
        </div>
    <?php endforeach; ?>
</div>

<?php if ($fourPsTally !== null): ?>
    <div class="card p-3 mb-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h5 class="mb-0">4Ps Beneficiaries <small class="text-muted fw-normal">· <?= $role === 'Teacher Adviser' ? 'your advisory class' : 'enrolled this school year' ?></small></h5>
        </div>
        <?php if (!$fourPsTally): ?>
            <p class="text-muted mb-0">No enrolled 4Ps beneficiaries yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th>Grade</th><th class="text-center">Male</th><th class="text-center">Female</th><th class="text-center">Total</th></tr></thead>
                    <tbody>
                        <?php foreach ($fourPsTally as $t): ?>
                            <tr>
                                <td><?= e($t['grade_level']) ?></td>
                                <td class="text-center"><?= (int)$t['male'] ?></td>
                                <td class="text-center"><?= (int)$t['female'] ?></td>
                                <td class="text-center"><?= (int)$t['total'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="fw-bold table-light">
                            <td>Total</td>
                            <td class="text-center"><?= array_sum(array_column($fourPsTally, 'male')) ?></td>
                            <td class="text-center"><?= array_sum(array_column($fourPsTally, 'female')) ?></td>
                            <td class="text-center"><?= array_sum(array_column($fourPsTally, 'total')) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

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
        Temporarily Enrolled is a school monitoring classification: incoming learners stay temporary until their guidance interview is completed; other learners until their required documents are accepted.
        Official enrollment classification follows DepEd policy.
    </p>
<?php endif; ?>

<?php if ($role === 'Student' && ($enrollment['enrollment_status'] ?? '') === 'Temporarily Enrolled'): ?>
    <div class="alert alert-warning mb-4">
        <?php if (guidanceDecidesEnrollment($enrollment['enrollment_category'] ?? null)): ?>
            <strong>Temporarily Enrolled</strong> until you complete your guidance interview. Please visit the Guidance Office;
            you become officially enrolled once the interview is recorded.
        <?php else: ?>
            <strong>Temporarily Enrolled</strong> is a school monitoring status for learners with incomplete
            requirements. Your official enrollment classification follows DepEd policy.
            <a href="../students/student_requirements.php">Submit your remaining requirements</a>.
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($role === 'Student' && $canRequestReenrollment): ?>
    <div class="alert alert-info mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span>You are not yet enrolled for the current school year.</span>
        <a class="btn btn-sm btn-primary" href="reenroll.php">Request Re-enrollment</a>
    </div>
<?php endif; ?>

<?php if ($role === 'School Registrar'): ?>
    <div class="card p-3 mb-4">
        <h5 class="mb-3">Student Registration to Enrollment</h5>

        <div class="workflow-steps">
            <div class="workflow-step">
                <span class="workflow-number">1</span>
                <span>
                    <strong>Parent Registration</strong>
                    <small>Parent submits the student registration form; Registrar reviews it</small>
                </span>
            </div>

            <div class="workflow-step">
                <span class="workflow-number">2</span>
                <span>
                    <strong>Enrollment</strong>
                    <small>Select school year, grade, requirements, and section</small>
                </span>
            </div>

            <div class="workflow-step">
                <span class="workflow-number">3</span>
                <span>
                    <strong>Requirements Verification</strong>
                    <small>Registrar verifies physical documents and confirms enrollment</small>
                </span>
            </div>
        </div>

        <p class="small-note mb-0">
            Returning student? Search the existing LRN and reuse the profile.
            Do not create a second profile or a second student account.
        </p>
    </div>
<?php endif; ?>

<?php if ($role !== 'Teacher Adviser'): ?>
    <div class="card p-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0"><?= e($recentTitle) ?></h5>

            <?php if ($role === 'School Registrar'): ?>
                <a href="../shared/modules.php?module=enrollments" class="small text-decoration-none">
                    Open Enrollment Management
                </a>
            <?php endif; ?>
        </div>

        <?php if (!$recentRows): ?>
            <p class="text-muted mb-0">No records to display yet.</p>

        <?php elseif (in_array($role, ['Student', 'Administrative Officer', 'Administrative Assistant', 'Scholarship Coordinator'], true)): ?>
            <div class="list-group list-group-flush">
                <?php foreach ($recentRows as $r): ?>
                    <div class="list-group-item px-0">
                        <strong><?= e($r['title']) ?></strong>
                        <p><?= nl2br(e($r['content'])) ?></p>
                        <div class="small-note">
                            <?= e($r['announcement_category'] . ' · ' . $r['publish_date']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        <?php elseif ($role === 'System Administrator'): ?>
            <p class="mb-2">
                Total user accounts:
                <strong><?= (int)$system->getOne('SELECT COUNT(*) AS total FROM users')['total'] ?></strong>
            </p>

            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Role</th>
                            <th>Accounts</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentRows as $r): ?>
                            <tr>
                                <td><?= e($r['role']) ?></td>
                                <td><?= (int)$r['total'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php elseif ($role === 'Subject Teacher'): ?>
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
                    <tbody>
                        <?php foreach ($recentRows as $r): ?>
                            <tr>
                                <td><?= e($r['section_name']) ?></td>
                                <td><?= e($r['subject_name']) ?></td>
                                <td>Full Year</td>
                                <td><?= e($r['schedule_days']) ?></td>
                                <td><?= e(($r['start_time'] ?? '') . ' - ' . ($r['end_time'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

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

<?php require 'includes/footer.php'; ?>
