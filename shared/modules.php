<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'classes/ELTNHS.php';
require_once __DIR__ . '/../classes/StudentAccount.php';
require_once 'includes/functions.php';
require_once 'includes/announcement_audience.php';
require_once 'includes/enrollment_helpers.php';
require_once 'includes/ph_address.php';

requireLogin();

$system = new ELTNHS($pdo);
$module = $_GET['module'] ?? 'enrollments';
$role = $_SESSION['role'];
$permissions = [
    'enrollments' => ['System Administrator', 'School Registrar', 'School Head', 'Teacher Adviser'],
    'students' => ['System Administrator', 'School Registrar'],
    'records' => ['School Registrar', 'Teacher Adviser', 'Subject Teacher'],
    'announcements' => [
        'System Administrator',
        'School Registrar',
        'Guidance Counselor',
        'Student',
        'Subject Teacher',
        'Teacher Adviser',
        'Clinic Personnel',
        'School Head',
        'Administrative Officer',
        'Administrative Assistant'
    ],
    'reports' => [
        'System Administrator',
        'School Registrar',
        'School Head',
        'Subject Teacher',
        'Teacher Adviser'
    ]
];

if (!isset($permissions[$module]) || !in_array($role, $permissions[$module], true)) {
    http_response_code(403);
    exit('You do not have permission to access this module.');
}

verifyCsrf();

$canManageEnrollment = in_array($role, ['System Administrator', 'School Registrar'], true);
$announcementAudiences = ['All', 'Students', 'Teachers', 'Registrar', 'Subject Teachers', 'Teacher Advisers', 'Office Staff', 'School Head'];

$isAdviserRole = $role === 'Teacher Adviser';

$adviserSection = null;
if ($module === 'enrollments' && $isAdviserRole) {
    $adviserSection = $system->getOne(
        "SELECT cs.*, sy.school_year_name
         FROM class_sections cs
         JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE t.user_id = ? AND sy.year_status = 'Current'
         LIMIT 1",
        [$_SESSION['user_id']]
    );
}

if ($module === 'enrollments' && ($_GET['print'] ?? '') === 'sectioning') {
    $printYear = enrollmentCurrentYear($pdo);
    $printGrade = null;
    $printTrack = null;

    if ($isAdviserRole) {
        if (!$adviserSection) {
            http_response_code(403);
            exit('You have no advisory section this school year.');
        }
        $printGrade = $adviserSection['grade_level'];
        $printTrack = in_array($printGrade, SHS_GRADES, true) ? $adviserSection['shs_track'] : null;
    } elseif (!in_array($role, ['System Administrator', 'School Registrar', 'School Head'], true)) {
        http_response_code(403);
        exit('You do not have permission to print this list.');
    }

    $printGroups = [];
    foreach (awaitingSectioning($pdo, (int)($printYear['school_year_id'] ?? 0), $printGrade, $printTrack) as $row) {
        $printGroups[$row['grade_level'] . ($row['shs_track'] ? ' — ' . $row['shs_track'] : '')][] = $row;
    }
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Learners for Sectioning</title>
    <link href="../assets/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-size: 12px; padding: 16px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
        th, td { border: 1px solid #555; padding: 3px 6px; }
        .assign-col { width: 160px; }
        h2 { page-break-before: always; font-size: 16px; }
        h2:first-of-type { page-break-before: auto; }
        @media print { .no-print { display: none; } @page { size: A4 portrait; margin: 10mm; } }
    </style>
</head>
<body>
    <div class="no-print mb-3">
        <button class="btn btn-primary btn-sm" onclick="window.print()">Print</button>
        <a class="btn btn-outline-secondary btn-sm" href="modules.php?module=enrollments">Back</a>
    </div>
    <div class="text-center mb-3">
        <strong>Eastern La Trinidad National High School</strong><br>
        Learners for Sectioning · School Year <?= e($printYear['school_year_name'] ?? '—') ?><br>
        <small>Printed <?= e(date('F j, Y g:i A')) ?></small>
    </div>
    <?php if (!$printGroups): ?>
        <p>No learners are waiting for a section.</p>
    <?php endif; ?>
    <?php foreach ($printGroups as $groupName => $rows): ?>
        <h2><?= e($groupName) ?> — <?= count($rows) ?> learner(s)</h2>
        <table>
            <thead>
                <tr><th>No.</th><th>LRN</th><th>Learner's Name</th><th>Sex</th><th>Category</th><th>Guidance Interview</th><th class="assign-col">Assigned Section</th></tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $i => $row): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($row['student_lrn']) ?></td>
                        <td><?= e($row['name']) ?></td>
                        <td><?= e($row['sex'] === 'Female' ? 'F' : 'M') ?></td>
                        <td><?= e($row['enrollment_category']) ?></td>
                        <td><?= $row['guidance_assessment_status'] === 'Not Required' ? '—' : e($row['guidance_assessment_status']) ?></td>
                        <td></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
</body>
</html>
    <?php
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lookup_student_lrn'])) {
    $lookup = trim($_POST['lookup_student_lrn']);

    if (preg_match('/^[0-9]{12}$/', $lookup)) {
        $_SESSION['registrar_lookup_lrn'] = $lookup;
    } else {
        $error = 'Enter a valid 12-digit LRN.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['lookup_student_lrn'])) {
    try {
        if (
            $module === 'students' &&
            in_array($role, ['School Registrar', 'System Administrator'], true)
        ) {
            $lrn = trim($_POST['student_lrn'] ?? '');

            if (!preg_match('/^[0-9]{12}$/', $lrn)) {
                throw new Exception('LRN must contain exactly 12 numbers.');
            }

            if (
                trim($_POST['last_name'] ?? '') === '' ||
                trim($_POST['first_name'] ?? '') === '' ||
                empty($_POST['birth_date']) ||
                !in_array($_POST['sex'] ?? '', ['Male', 'Female'], true)
            ) {
                throw new Exception('Please complete the required student name, birth date, and sex fields.');
            }

            $storedStudent = $system->getOne('SELECT * FROM students WHERE student_lrn = ?', [$lrn]);

            try {
                $addressColumns = studentAddressColumns($_POST, false, $storedStudent ?: null);
            } catch (InvalidArgumentException $addressError) {
                throw new Exception($addressError->getMessage());
            }

            $textColumns = [
                'psa_birth_certificate_no', 'middle_name', 'extension_name', 'place_of_birth', 'religion', 'mother_tongue',
                'father_last_name', 'father_first_name', 'father_middle_name', 'father_contact_number',
                'mother_maiden_last_name', 'mother_maiden_first_name', 'mother_maiden_middle_name', 'mother_contact_number',
                'guardian_last_name', 'guardian_first_name', 'guardian_middle_name', 'guardian_contact_number',
            ];

            $columns = [
                'student_lrn' => $lrn,
                'last_name' => trim($_POST['last_name']),
                'first_name' => trim($_POST['first_name']),
                'birth_date' => $_POST['birth_date'],
                'sex' => $_POST['sex'],
                'is_ip_member' => isset($_POST['is_ip_member']) ? 1 : 0,
                'is_4ps_beneficiary' => isset($_POST['is_4ps_beneficiary']) ? 1 : 0,
                'current_country' => 'Philippines',
            ];
            foreach ($textColumns as $column) {
                $value = trim((string)($_POST[$column] ?? ''));
                if (mb_strlen($value) > 60) {
                    throw new Exception('One of the entries is too long.');
                }
                $columns[$column] = $value !== '' ? $value : null;
            }
            $columns += $addressColumns;

            $names = array_keys($columns);
            $updates = implode(', ', array_map(static fn($c) => "`$c` = VALUES(`$c`)", array_diff($names, ['student_lrn'])));
            $system->save(
                'INSERT INTO students (`' . implode('`, `', $names) . '`) VALUES (' . implode(', ', array_fill(0, count($names), '?')) . ')
                 ON DUPLICATE KEY UPDATE ' . $updates,
                array_values($columns)
            );

            $_SESSION['message'] = 'Student profile saved. Assign the grade level the learner is enrolling in.';
            $_SESSION['next_lrn'] = trim($_POST['student_lrn']);
        } elseif (
            $module === 'enrollments' &&
            in_array($role, ['School Registrar', 'System Administrator'], true) &&
            in_array($_POST['setup_action'] ?? '', ['section', 'edit_section'], true)
        ) {
            $pdo->beginTransaction();
            $currentYear = $system->getOne("SELECT school_year_id FROM school_years WHERE year_status = 'Current' LIMIT 1 FOR UPDATE");
            if (!$currentYear) throw new Exception('No Current school year.');
            $yearId = (int)$currentYear['school_year_id'];
            $id = ($_POST['setup_action'] === 'edit_section') ? (int)($_POST['edit_section_id'] ?? 0) : 0;
            $old = $id ? $system->getOne('SELECT * FROM class_sections WHERE section_id=? AND school_year_id=? FOR UPDATE', [$id,$yearId]) : null;
            if ($_POST['setup_action'] === 'edit_section' && !$old) throw new Exception('Current section not found.');
            $grade = $old ? $old['grade_level'] : ($_POST['section_grade'] ?? '');
            $name = trim($_POST['section_name'] ?? '');
            $capacity = filter_var($_POST['section_capacity'] ?? '', FILTER_VALIDATE_INT);
            if (!in_array($grade, ['Grade 7','Grade 8','Grade 9','Grade 10','Grade 11','Grade 12'], true) || $name === '' || mb_strlen($name)>50 || $capacity === false || $capacity<1 || $capacity>65535) throw new Exception('Invalid section name, grade or capacity.');
            $shsTrack = $old ? $old['shs_track'] : (in_array($grade,['Grade 11','Grade 12'],true) ? ($_POST['section_shs_track'] ?? '') : null);
            if ($shsTrack !== null && !in_array($shsTrack,['Academic','TechPro'],true)) throw new Exception('Choose a valid SHS track.');
            if ($system->getOne('SELECT section_id FROM class_sections WHERE school_year_id=? AND grade_level=? AND section_name=? AND section_id<>?',[$yearId,$grade,$name,$id])) throw new Exception('Section name already exists for this grade and school year.');
            $adviser = (int)($_POST['adviser_teacher_id'] ?? 0) ?: null;
            if ($adviser) {
                if (!$system->getOne("SELECT t.teacher_id FROM teachers t JOIN users u ON u.user_id=t.user_id WHERE t.teacher_id=? AND t.employment_status='Active' AND u.account_status='Active' AND u.role = 'Teacher Adviser'",[$adviser])) throw new Exception('Only accounts with the Teacher Adviser role can advise a section.');
                if ($system->getOne('SELECT section_id FROM class_sections WHERE school_year_id=? AND adviser_teacher_id=? AND section_id<>?',[$yearId,$adviser,$id])) throw new Exception('This adviser already has a section this school year.');
            }
            if ($old) {
                $occupied = (int)$system->getOne("SELECT COUNT(*) AS total FROM enrollments WHERE section_id=? AND enrollment_status IN ('Officially Enrolled','Pending','Temporarily Enrolled')",[$id])['total'];
                if ($capacity<$occupied) throw new Exception('Capacity cannot be lower than occupied slots.');
                $status = ($_POST['section_status'] ?? '') === 'Closed' ? 'Closed' : ($occupied >= $capacity ? 'Full' : 'Open');
                $system->save('UPDATE class_sections SET section_name=?, capacity=?, adviser_teacher_id=?, section_status=? WHERE section_id=?',[$name,$capacity,$adviser,$status,$id]);
            } else {
                $system->save('INSERT INTO class_sections (school_year_id,grade_level,shs_track,section_name,capacity,adviser_teacher_id) VALUES (?,?,?,?,?,?)',[$yearId,$grade,$shsTrack,$name,$capacity,$adviser]);
            }
            $pdo->commit();
            $_SESSION['message'] = $old ? 'Section updated.' : 'Section created.';
        } elseif (
            $module === 'enrollments' &&
            $isAdviserRole &&
            in_array($_POST['setup_action'] ?? '', ['adviser_enroll', 'adviser_unassign'], true)
        ) {
            $pdo->beginTransaction();

            $mySection = $system->getOne(
                "SELECT cs.* FROM class_sections cs
                 JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
                 JOIN school_years sy ON sy.school_year_id = cs.school_year_id
                 WHERE t.user_id = ? AND sy.year_status = 'Current' LIMIT 1 FOR UPDATE",
                [$_SESSION['user_id']]
            );
            if (!$mySection) {
                throw new Exception('You have no advisory section this school year.');
            }

            $enrollmentId = (int)($_POST['enrollment_id'] ?? 0);

            if ($_POST['setup_action'] === 'adviser_enroll') {
                if ($mySection['section_status'] === 'Closed') {
                    throw new Exception('Your section is closed. Ask the Registrar to reopen it.');
                }

                $learner = $system->getOne(
                    "SELECT e.*, s.last_name, s.first_name FROM enrollments e JOIN students s ON s.student_lrn = e.student_lrn
                     WHERE e.enrollment_id = ? AND e.school_year_id = ? FOR UPDATE",
                    [$enrollmentId, $mySection['school_year_id']]
                );
                if (!$learner || $learner['section_id'] !== null || $learner['enrollment_status'] !== 'Pending') {
                    throw new Exception('That learner was already placed in a section by another adviser. Choose another learner.');
                }
                if ($learner['grade_level'] !== $mySection['grade_level']
                    || (in_array($mySection['grade_level'], SHS_GRADES, true) && $learner['shs_track'] !== $mySection['shs_track'])) {
                    throw new Exception('That learner is enrolling in a different grade level or track.');
                }
                if (sectionSeatsTaken($pdo, (int)$mySection['section_id']) >= (int)$mySection['capacity']) {
                    throw new Exception($mySection['section_name'] . ' is already full.');
                }

                $pdo->prepare("UPDATE enrollments SET section_id = ?, enrollment_status = 'Temporarily Enrolled', processed_by = ? WHERE enrollment_id = ?")
                    ->execute([$mySection['section_id'], $_SESSION['user_id'], $enrollmentId]);
                $accountNotice = StudentAccount::forEnrollment($pdo, $enrollmentId, (int)$_SESSION['user_id']);

                $seats = sectionSeatsTaken($pdo, (int)$mySection['section_id']);
                if ($seats >= (int)$mySection['capacity'] && $mySection['section_status'] === 'Open') {
                    $pdo->prepare("UPDATE class_sections SET section_status = 'Full' WHERE section_id = ?")->execute([$mySection['section_id']]);
                }

                $pdo->commit();
                $_SESSION['message'] = $learner['last_name'] . ', ' . $learner['first_name'] . ' was added to ' . $mySection['section_name']
                    . ' as Temporarily Enrolled.' . ($accountNotice !== '' ? ' A student login was created; the learner gets the password from the Registrar.' : '');
            } else {
                $learner = $system->getOne(
                    'SELECT e.*, s.last_name, s.first_name FROM enrollments e JOIN students s ON s.student_lrn = e.student_lrn
                     WHERE e.enrollment_id = ? AND e.section_id = ? FOR UPDATE',
                    [$enrollmentId, $mySection['section_id']]
                );
                if (!$learner || $learner['enrollment_status'] !== 'Temporarily Enrolled') {
                    throw new Exception('Only temporarily enrolled learners in your section can be removed.');
                }
                foreach ([
                    'SELECT 1 FROM grades WHERE enrollment_id = ? LIMIT 1',
                    'SELECT 1 FROM official_daily_attendance WHERE enrollment_id = ? LIMIT 1',
                    'SELECT 1 FROM student_electives WHERE enrollment_id = ? LIMIT 1',
                    'SELECT 1 FROM tle_group_members WHERE enrollment_id = ? LIMIT 1',
                ] as $check) {
                    if ($system->getOne($check, [$enrollmentId])) {
                        throw new Exception('This learner already has grades, attendance, electives or a TLE group in your section, so they cannot be removed here. Ask the Registrar for a section transfer.');
                    }
                }

                $pdo->prepare("UPDATE enrollments SET section_id = NULL, enrollment_status = 'Pending', processed_by = ? WHERE enrollment_id = ?")
                    ->execute([$_SESSION['user_id'], $enrollmentId]);
                if ($mySection['section_status'] === 'Full') {
                    $pdo->prepare("UPDATE class_sections SET section_status = 'Open' WHERE section_id = ?")->execute([$mySection['section_id']]);
                }

                $pdo->commit();
                $_SESSION['message'] = $learner['last_name'] . ', ' . $learner['first_name'] . ' was returned to the list of learners waiting for a section.';
            }
        } elseif (
            $module === 'enrollments' &&
            $canManageEnrollment &&
            in_array($_POST['setup_action'] ?? '', ['assign_grade', 'change_grade'], true)
        ) {
            $pdo->beginTransaction();

            $currentYear = $system->getOne("SELECT school_year_id FROM school_years WHERE year_status = 'Current' LIMIT 1 FOR UPDATE");
            if (!$currentYear) {
                throw new Exception('No Current school year. Ask the System Administrator to set one first.');
            }
            $yearId = (int)$currentYear['school_year_id'];
            $grade = (string)($_POST['grade_level'] ?? '');
            $track = (string)($_POST['shs_track'] ?? '') ?: null;
            $category = (string)($_POST['enrollment_category'] ?? '');

            try {
                if ($_POST['setup_action'] === 'assign_grade') {
                    $studentLrn = trim((string)($_POST['student_lrn'] ?? ''));
                    if (!preg_match('/^[0-9]{12}$/', $studentLrn)) {
                        throw new InvalidArgumentException('LRN must contain exactly 12 numbers.');
                    }
                    assignGradeLevel($pdo, $studentLrn, $yearId, $grade, $track, $category, (int)$_SESSION['user_id']);
                    $_SESSION['message'] = 'Grade level assigned. The learner now appears in the ' . $grade . ' advisers\' list for sectioning.';
                } else {
                    $track = validateGradePlacement($grade, $track, $category);
                    $learner = $system->getOne(
                        "SELECT enrollment_id FROM enrollments WHERE enrollment_id = ? AND school_year_id = ? AND section_id IS NULL AND enrollment_status = 'Pending' FOR UPDATE",
                        [(int)($_POST['enrollment_id'] ?? 0), $yearId]
                    );
                    if (!$learner) {
                        throw new InvalidArgumentException('This learner is already in a section. Ask the adviser to remove them first.');
                    }
                    $guidance = guidanceStatusFor($category);
                    $pdo->prepare(
                        "UPDATE enrollments SET grade_level = ?, shs_track = ?, enrollment_category = ?,
                                guidance_assessment_status = IF(guidance_assessment_status IN ('Passed', 'Failed'), guidance_assessment_status, ?),
                                guidance_approval_status = IF(guidance_approval_status = 'Approved', guidance_approval_status, ?),
                                processed_by = ?
                         WHERE enrollment_id = ?"
                    )->execute([$grade, $track, $category, $guidance, $guidance, $_SESSION['user_id'], $learner['enrollment_id']]);
                    $_SESSION['message'] = 'Grade level updated.';
                }
            } catch (InvalidArgumentException $placementError) {
                throw new Exception($placementError->getMessage());
            }

            $pdo->commit();
        } elseif ($module === 'records' && $role === 'School Registrar') {
            throw new Exception('Subjects, teachers and schedules are set by advisers in Class Setup; teacher subjects are set by the Administrator.');
        } elseif (
            $module === 'announcements' &&
            in_array($role, ['School Registrar', 'System Administrator'], true)
        ) {
            foreach (['announcement_category'=>['Enrollment','School','General'],'target_audience'=>$announcementAudiences,'announcement_status'=>['Draft','Published','Archived']] as $field=>$allowed) { if (!in_array($_POST[$field]??'', $allowed,true)) throw new Exception('Invalid announcement option.'); }
            if (trim($_POST['title']??'')==='' || strlen($_POST['title'])>160 || trim($_POST['content']??'')==='') throw new Exception('Enter a title and content.');
            $visibility = $_POST['visibility'] ?? '';
            if (!in_array($visibility, ['Public', 'Internal'], true)) throw new Exception('Choose a valid visibility.');
            if ($visibility === 'Public' && $_POST['target_audience'] !== 'All') throw new Exception('Public announcements must target All.');
            if (!empty($_POST['expiry_date']) && $_POST['expiry_date'] < $_POST['publish_date']) throw new Exception('Expiry must not precede publication.');
            if (!empty($_POST['announcement_id'])) {
                $id = (int)$_POST['announcement_id'];
                $q = $pdo->prepare('UPDATE announcements SET title=?, content=?, announcement_category=?, target_audience=?, publish_date=?, expiry_date=?, announcement_status=?, visibility=? WHERE announcement_id=?');
                $q->execute([$_POST['title'],$_POST['content'],$_POST['announcement_category'],$_POST['target_audience'],str_replace('T',' ',$_POST['publish_date']),empty($_POST['expiry_date'])?null:str_replace('T',' ',$_POST['expiry_date']),$_POST['announcement_status'],$visibility,$id]);
            } else {
            $system->save(
                'INSERT INTO announcements (title, content, announcement_category, target_audience, publish_date, expiry_date, announcement_status, visibility, posted_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $_POST['title'],
                    $_POST['content'],
                    $_POST['announcement_category'],
                    $_POST['target_audience'],
                    str_replace('T', ' ', $_POST['publish_date']),
                    ($_POST['expiry_date'] ?? '') ? str_replace('T', ' ', $_POST['expiry_date']) : null,
                    $_POST['announcement_status'],
                    $visibility,
                    $_SESSION['user_id']
                ]
            );

            }
            $_SESSION['message'] = 'Announcement saved.';
        }

        if (empty($_SESSION['message'])) {
            throw new Exception('The requested action is not available for this account.');
        }

        if ($module === 'students' && !empty($_SESSION['next_lrn'])) {
            $_SESSION['enrollment_lrn'] = $_SESSION['next_lrn'];
            unset($_SESSION['next_lrn']);
            redirectModule('enrollments');
        }

        if ($module === 'enrollments' && !empty($_SESSION['next_lrn'])) {
            $_SESSION['enrollment_lrn'] = $_SESSION['next_lrn'];
            unset($_SESSION['next_lrn']);
            header('Location: ../registrar/registrar_requirements.php');
            exit;
        }

        redirectModule($module);
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Database error: ' . ($ex->errorInfo[2] ?? $ex->getMessage());
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $ex->getMessage();
    }
}

require 'includes/header.php';

$schoolYears = $system->getAll("
    SELECT *
    FROM school_years
    WHERE year_status = 'Current'
    ORDER BY school_year_id DESC
");

$currentSchoolYear = $schoolYears[0] ?? null;

$students = $module === 'students'
    ? $system->getAll('SELECT student_lrn, last_name, first_name, birth_date FROM students ORDER BY last_name, first_name LIMIT 500')
    : [];

$sections = $module === 'enrollments'
    ? $system->getAll('SELECT cs.*, sy.school_year_name, (SELECT COUNT(*) FROM enrollments en WHERE en.section_id=cs.section_id AND en.enrollment_status IN (\'Officially Enrolled\',\'Pending\',\'Temporarily Enrolled\')) AS occupied FROM class_sections cs JOIN school_years sy ON sy.school_year_id = cs.school_year_id WHERE sy.year_status = \'Current\' ORDER BY cs.grade_level, cs.section_name')
    : [];

$teachers = $system->getAll("
    SELECT t.teacher_id, t.first_name, t.last_name
    FROM teachers t
    JOIN users u ON u.user_id = t.user_id
    WHERE t.employment_status = 'Active'
      AND u.role IN ('Subject Teacher', 'Teacher Adviser')
    ORDER BY t.last_name
");

$advisers = $system->getAll("
    SELECT t.teacher_id, t.first_name, t.last_name
    FROM teachers t
    JOIN users u ON u.user_id = t.user_id
    WHERE t.employment_status = 'Active'
      AND u.role = 'Teacher Adviser' AND u.account_status = 'Active'
    ORDER BY t.last_name
");

if (in_array($role, ['Subject Teacher', 'Teacher Adviser'], true)) {
    $enrollments = $system->getAll(
        'SELECT DISTINCT e.*, s.first_name, s.last_name, sy.school_year_name
         FROM enrollments e
         JOIN students s ON e.student_lrn = s.student_lrn
         JOIN school_years sy ON e.school_year_id = sy.school_year_id
         JOIN class_sections cs ON cs.section_id = e.section_id
         LEFT JOIN section_subjects ss ON ss.section_id = cs.section_id
         LEFT JOIN teachers t ON (ss.teacher_id = t.teacher_id OR (? = 1 AND cs.adviser_teacher_id = t.teacher_id))
         WHERE t.user_id = ?
         ORDER BY e.enrollment_id DESC
         LIMIT 100',
        [$role === 'Teacher Adviser' ? 1 : 0, $_SESSION['user_id']]
    );

    $sectionSubjects = $system->getAll(
        'SELECT ss.section_subject_id, s.subject_name, cs.section_name
         FROM section_subjects ss
         JOIN subjects s ON ss.subject_id = s.subject_id
         JOIN class_sections cs ON ss.section_id = cs.section_id
         JOIN teachers t ON ss.teacher_id = t.teacher_id
         WHERE t.user_id = ?',
        [$_SESSION['user_id']]
    );
} else {
    $enrollments = $system->getAll("
        SELECT e.*, s.first_name, s.last_name, sy.school_year_name, cs.section_name
        FROM enrollments e
        JOIN students s ON e.student_lrn = s.student_lrn
        JOIN school_years sy ON e.school_year_id = sy.school_year_id
        LEFT JOIN class_sections cs ON cs.section_id = e.section_id
        WHERE sy.year_status = 'Current'
        ORDER BY e.grade_level, cs.section_name, s.last_name, s.first_name
        LIMIT 500
    ");

    $sectionSubjects = $system->getAll("
        SELECT ss.section_subject_id, s.subject_name, cs.section_name
        FROM section_subjects ss
        JOIN subjects s ON ss.subject_id = s.subject_id
        JOIN class_sections cs ON ss.section_id = cs.section_id
    ");
}

$lookupLrn = trim($_SESSION['registrar_lookup_lrn'] ?? '');

$editStudent = ($module === 'students' && $lookupLrn !== '')
    ? $system->getOne('SELECT * FROM students WHERE student_lrn = ?', [$lookupLrn])
    : null;


?>

<div class="page-heading">
    <div>
        <h1>
            <?= e([
                "students" => "Student Registration",
                "enrollments" => "Enrollment Management",
                "records" => "Student Records",
                "announcements" => "Announcements",
                "reports" => "Reports"
            ][$module] ?? "Module") ?>
        </h1>
        <p><?= e($role) ?> workspace</p>
    </div>

    <?php if ($module === 'reports'): ?>
        <button
            type="button"
            class="btn btn-outline-primary print-action"
            onclick="if (typeof printSelectedRegistrarReport === 'function' && printSelectedRegistrarReport()) return; window.print()"
            aria-label="Print this page"
            title="Print this page"
        >
            🖨️ Print
        </button>
    <?php endif; ?>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($module === 'students'): ?>

    <div class="card p-3 mb-3">
        <form method="POST" class="row g-2 align-items-end">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

            <div class="col-md-6">
                <label class="form-label">Search existing student by LRN</label>
                <input
                    class="form-control"
                    name="lookup_student_lrn"
                    maxlength="12"
                    minlength="12"
                    pattern="[0-9]{12}"
                    inputmode="numeric"
                    value="<?= e($lookupLrn) ?>"
                    placeholder="Enter student LRN"
                    required
                >
            </div>

            <div class="col-md-auto">
                <button class="btn btn-outline-primary">Search Profile</button>
            </div>

            <?php if ($editStudent): ?>
                <div class="col-md-auto small text-success">
                    Existing profile found. Details are loaded below.
                </div>
            <?php elseif ($lookupLrn !== ''): ?>
                <div class="col-md-auto small text-muted">
                    No profile found. You can create a new one below.
                </div>
            <?php endif; ?>
        </form>
    </div>

    <div class="workflow-steps">
        <div class="workflow-step">
            <span class="workflow-number">1</span>
            <span>
                <strong>Student Profile</strong>
                <small>Search or create the student's permanent record</small>
            </span>
        </div>

        <div class="workflow-step">
            <span class="workflow-number">2</span>
            <span>
                <strong>Enrollment</strong>
                <small>Next, process this school year's enrollment</small>
            </span>
        </div>

        <div class="workflow-step">
            <span class="workflow-number">3</span>
            <span>
                <strong>Requirements & Account</strong>
                <small>Registrar checks paper documents and creates the student login</small>
            </span>
        </div>
    </div>

    <div class="alert alert-info">
        Enter the student’s 12-digit numeric LRN. For returning students, search the existing LRN and update that profile instead of creating another student.
        New students and transferees normally register online through the Student Registration page; use this form only for walk-in registrations.
    </div>

    <div class="card p-3 mb-4">
        <h5>Step 1 — Student Profile</h5>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

            <div class="row g-2">
                <?php
                foreach ([
                    'student_lrn' => '12-Digit LRN',
                    'psa_birth_certificate_no' => 'PSA Birth Certificate No.',
                    'last_name' => 'Last Name',
                    'first_name' => 'First Name',
                    'middle_name' => 'Middle Name',
                    'extension_name' => 'Extension Name',
                    'birth_date' => 'Birth Date',
                    'place_of_birth' => 'Place of Birth',
                    'religion' => 'Religion',
                    'mother_tongue' => 'Mother Tongue',
                    'father_last_name' => 'Father Last Name',
                    'father_first_name' => 'Father First Name',
                    'father_middle_name' => 'Father Middle Name',
                    'father_contact_number' => 'Father Contact',
                    'mother_maiden_last_name' => 'Mother Maiden Last Name',
                    'mother_maiden_first_name' => 'Mother First Name',
                    'mother_maiden_middle_name' => 'Mother Middle Name',
                    'mother_contact_number' => 'Mother Contact',
                    'guardian_last_name' => 'Guardian Last Name',
                    'guardian_first_name' => 'Guardian First Name',
                    'guardian_middle_name' => 'Guardian Middle Name',
                    'guardian_contact_number' => 'Guardian Contact'
                ] as $name => $label):
                ?>
                    <div class="col-md-3">
                        <label class="form-label"><?= e($label) ?></label>
                        <input
                            class="form-control"
                            name="<?= e($name) ?>"
                            value="<?= $name === 'student_lrn' ? e($lookupLrn) : e($editStudent[$name] ?? '') ?>"
                            <?= in_array($name, ['student_lrn', 'last_name', 'first_name', 'birth_date']) ? 'required' : '' ?>
                            type="<?= $name === 'birth_date' ? 'date' : 'text' ?>"
                            <?= $name === 'student_lrn' ? 'maxlength="12" minlength="12" pattern="[0-9]{12}" inputmode="numeric"' : '' ?>
                        >
                    </div>
                <?php endforeach; ?>

                <div class="col-md-3">
                    <label class="form-label">Sex</label>
                    <select class="form-select" name="sex" required>
                        <option value="Male" <?= (($editStudent['sex'] ?? 'Male') === 'Male') ? 'selected' : '' ?>>
                            Male
                        </option>
                        <option value="Female" <?= (($editStudent['sex'] ?? '') === 'Female') ? 'selected' : '' ?>>
                            Female
                        </option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">IP Member</label>
                    <div>
                        <input
                            type="checkbox"
                            name="is_ip_member"
                            value="1"
                            <?= !empty($editStudent['is_ip_member']) ? 'checked' : '' ?>
                        >
                        Yes
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="form-label">4Ps Beneficiary</label>
                    <div>
                        <input
                            type="checkbox"
                            name="is_4ps_beneficiary"
                            value="1"
                            <?= !empty($editStudent['is_4ps_beneficiary']) ? 'checked' : '' ?>
                        >
                        Yes
                    </div>
                </div>
            </div>

            <?php renderStudentAddresses($editStudent ?? [], false); ?>

            <button class="btn btn-primary mt-3">Save Student</button>
        </form>
    </div>

    <div class="card p-3">
        <h5>Registered Students</h5>

        <div class="table-responsive">
            <table class="table table-sm">
                <tr>
                    <th>LRN</th>
                    <th>Name</th>
                    <th>Birth Date</th>
                    <th>Status</th>
                </tr>

                <?php foreach ($students as $s): ?>
                    <tr>
                        <td><?= e($s['student_lrn']) ?></td>
                        <td><?= e($s['last_name'] . ', ' . $s['first_name']) ?></td>
                        <td><?= e($s['birth_date'] ?? '') ?></td>
                        <td>Registered</td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>

<?php elseif ($module === 'enrollments'): ?>

<?php if ($isAdviserRole): ?>

    <?php if (!$adviserSection): ?>
        <div class="alert alert-info">
            You have no advisory section for the current school year. Once the school assigns you a section,
            the registered students for your grade level will appear here for enrollment.
        </div>
    <?php else: ?>
        <?php
        $adviserTrack = in_array($adviserSection['grade_level'], SHS_GRADES, true) ? $adviserSection['shs_track'] : null;
        $waitingLearners = awaitingSectioning($pdo, (int)$adviserSection['school_year_id'], $adviserSection['grade_level'], $adviserTrack);
        $sectionLearners = $system->getAll(
            "SELECT e.enrollment_id, e.student_lrn, e.enrollment_status, e.enrollment_category, e.guidance_assessment_status,
                    s.last_name, s.first_name, s.middle_name, s.sex,
                    (EXISTS (SELECT 1 FROM grades g WHERE g.enrollment_id = e.enrollment_id)
                     OR EXISTS (SELECT 1 FROM official_daily_attendance a WHERE a.enrollment_id = e.enrollment_id)
                     OR EXISTS (SELECT 1 FROM student_electives se WHERE se.enrollment_id = e.enrollment_id)
                     OR EXISTS (SELECT 1 FROM tle_group_members m WHERE m.enrollment_id = e.enrollment_id)) AS has_records
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             WHERE e.section_id = ?
             ORDER BY s.sex = 'Female', s.last_name, s.first_name",
            [$adviserSection['section_id']]
        );
        $occupiedNow = count(array_filter($sectionLearners, static fn($l) => in_array($l['enrollment_status'], SECTION_SEAT_STATUSES, true)));
        $slotsLeft = max(0, (int)$adviserSection['capacity'] - $occupiedNow);
        ?>

        <div class="card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <div>
                    <div class="text-muted small">My advisory section · <?= e($adviserSection['school_year_name']) ?></div>
                    <h4 class="mb-0">
                        <?= e($adviserSection['grade_level'] . ' · ' . $adviserSection['section_name']) ?>
                        <?php if ($adviserTrack): ?><span class="badge text-bg-secondary fs-6"><?= e($adviserTrack) ?></span><?php endif; ?>
                    </h4>
                </div>
                <div class="text-end">
                    <div class="h4 mb-0"><?= (int)$occupiedNow ?> / <?= (int)$adviserSection['capacity'] ?></div>
                    <div class="small text-muted"><?= (int)$slotsLeft ?> slot(s) left</div>
                </div>
            </div>
        </div>

        <div class="card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
                <div>
                    <h5 class="mb-1">Add a Learner to My Section</h5>
                    <p class="text-muted small mb-0">
                        Learners the Registrar placed in <?= e($adviserSection['grade_level'] . ($adviserTrack ? ' ' . $adviserTrack : '')) ?>
                        who do not have a section yet. Once you add a learner, they disappear from the other advisers' lists.
                    </p>
                </div>
                <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener"
                   href="modules.php?module=enrollments&amp;print=sectioning">Print list</a>
            </div>

            <?php if (!$waitingLearners): ?>
                <p class="text-muted mb-0">No learners are waiting for a section in <?= e($adviserSection['grade_level']) ?>.</p>
            <?php elseif (!$slotsLeft || $adviserSection['section_status'] === 'Closed'): ?>
                <p class="text-muted mb-0"><?= e($adviserSection['section_name']) ?> is <?= $slotsLeft ? 'closed' : 'full' ?>. <?= count($waitingLearners) ?> learner(s) are still waiting for other sections.</p>
            <?php else: ?>
                <form method="post" class="row g-2 align-items-end">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="setup_action" value="adviser_enroll">
                    <div class="col-md-9">
                        <label class="form-label" for="enroll-learner">Learner (<?= count($waitingLearners) ?> waiting)</label>
                        <select class="form-select" id="enroll-learner" name="enrollment_id" required>
                            <option value="">Select a learner</option>
                            <?php foreach ($waitingLearners as $w): ?>
                                <option value="<?= (int)$w['enrollment_id'] ?>">
                                    <?= e($w['name'] . ' — ' . $w['student_lrn'] . ' · ' . $w['sex'] . ' · ' . $w['enrollment_category']
                                        . ($w['guidance_assessment_status'] === 'Pending' ? ' · Guidance interview needed' : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button class="btn btn-primary w-100" type="submit">Add to <?= e($adviserSection['section_name']) ?></button>
                    </div>
                    <p class="small text-muted mb-0">Added learners start as Temporarily Enrolled until the Registrar verifies their requirements.</p>
                </form>
            <?php endif; ?>
        </div>

        <div class="card p-3">
            <h5 class="mb-3">Learners in <?= e($adviserSection['section_name']) ?></h5>
            <?php if (!$sectionLearners): ?>
                <p class="text-muted mb-0">No learners enrolled yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>#</th><th>LRN</th><th>Learner</th><th>Sex</th><th>Enrollment Status</th><th>Guidance Interview</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sectionLearners as $i => $l): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td><?= e($l['student_lrn']) ?></td>
                                    <td><?= e($l['last_name'] . ', ' . $l['first_name'] . ' ' . ($l['middle_name'] ?? '')) ?></td>
                                    <td><?= e($l['sex']) ?></td>
                                    <td><?= e($l['enrollment_status']) ?></td>
                                    <td><?= e($l['guidance_assessment_status']) ?></td>
                                    <td class="text-end">
                                        <?php if ($l['enrollment_status'] === 'Temporarily Enrolled' && !$l['has_records']): ?>
                                            <form method="post" onsubmit="return confirm('Remove this learner from your section? They go back to the waiting list.');">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="setup_action" value="adviser_unassign">
                                                <input type="hidden" name="enrollment_id" value="<?= (int)$l['enrollment_id'] ?>">
                                                <button class="btn btn-sm btn-outline-danger">Remove</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php else: ?>

    <div class="workflow-steps">
        <?php
        $workflow = [
            ['Online Registration', 'New students and transferees register; continuing students are already on record'],
            ['Registrar Review', 'Registrar reviews the registration and documents'],
            ['Grade Level', 'Registrar assigns the grade level (and SHS track) each learner is enrolling in'],
            ['Sectioning', 'The school decides sections using the printed list'],
            ['Adviser Enrollment', 'Advisers pick their learners from the grade-level list'],
        ];
        ?>
        <?php foreach ($workflow as $number => [$stepTitle, $stepText]): ?>
            <div class="workflow-step">
                <span class="workflow-number"><?= $number + 1 ?></span>
                <span>
                    <strong><?= e($stepTitle) ?></strong>
                    <small><?= e($stepText) ?></small>
                </span>
            </div>
        <?php endforeach; ?>
    </div>

    <?php
    $peYearId = (int)($currentSchoolYear['school_year_id'] ?? 0);
    $peSearch = trim((string)($_GET['pe_q'] ?? ($_SESSION['enrollment_lrn'] ?? '')));
    unset($_SESSION['enrollment_lrn']);
    $allProspects = prospectiveEnrollees($pdo, $peYearId);
    $peCounts = [];
    foreach ($allProspects as $p) {
        $key = $p['expected_grade'] ?? 'Not determined';
        $peCounts[$key] = ($peCounts[$key] ?? 0) + 1;
    }
    $peGrade = (string)($_GET['pe_grade'] ?? '');
    if (!in_array($peGrade, array_merge(ENROLLMENT_GRADES, ['Not determined']), true)) {
        $peGrade = '';
    }
    $peShown = array_values(array_filter($allProspects, static function ($p) use ($peGrade, $peSearch) {
        $gradeMatch = $peGrade === '' || ($p['expected_grade'] ?? 'Not determined') === $peGrade;
        $searchMatch = $peSearch === '' || stripos($p['name'] . ' ' . $p['student_lrn'], $peSearch) !== false;
        return $gradeMatch && $searchMatch;
    }));
    $waitingAll = awaitingSectioning($pdo, $peYearId);
    $waitingGroups = [];
    foreach ($waitingAll as $w) {
        $waitingGroups[$w['grade_level'] . ($w['shs_track'] ? ' · ' . $w['shs_track'] : '')][] = $w;
    }
    ?>

    <div class="card p-3 mb-3" id="prospective">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div>
                <h5 class="mb-1">Step 1 · Assign Grade Level <span class="badge text-bg-primary"><?= count($allProspects) ?></span></h5>
                <p class="text-muted small mb-0">
                    Approved registrations and continuing learners with no grade level yet this school year. The suggested grade comes from
                    the last grade completed. Advisers of that grade level then add the learners to their sections.
                </p>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-2">
            <a class="btn btn-sm <?= $peGrade === '' ? 'btn-primary' : 'btn-outline-primary' ?>" href="modules.php?module=enrollments#prospective">All</a>
            <?php foreach (array_merge(ENROLLMENT_GRADES, ['Not determined']) as $g): ?>
                <?php if (!empty($peCounts[$g]) || $g !== 'Not determined'): ?>
                    <a class="btn btn-sm <?= $peGrade === $g ? 'btn-primary' : 'btn-outline-primary' ?>"
                       href="modules.php?<?= e(http_build_query(['module' => 'enrollments', 'pe_grade' => $g])) ?>#prospective">
                        <?= e($g) ?> <span class="badge text-bg-light"><?= (int)($peCounts[$g] ?? 0) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <form method="get" class="d-flex gap-2 mb-3" action="modules.php#prospective">
            <input type="hidden" name="module" value="enrollments">
            <input type="hidden" name="pe_grade" value="<?= e($peGrade) ?>">
            <input class="form-control form-control-sm" name="pe_q" value="<?= e($peSearch) ?>" placeholder="Search name or LRN">
            <button class="btn btn-sm btn-outline-primary">Search</button>
        </form>

        <?php if (!$peShown): ?>
            <p class="text-muted mb-0">No learners are waiting for a grade level<?= $peGrade ? ' in ' . e($peGrade) : '' ?>.</p>
        <?php else: ?>
            <div class="table-responsive" style="max-height: 480px; overflow-y: auto;">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>Learner</th><th>Basis</th><th><?= $canManageEnrollment ? 'Grade Level to Enroll' : 'Suggested Grade' ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($peShown as $p): ?>
                            <tr>
                                <td>
                                    <strong><?= e($p['name']) ?></strong>
                                    <div class="small text-muted"><?= e($p['student_lrn'] . ' · ' . $p['sex'] . ' · ' . $p['category']) ?></div>
                                </td>
                                <td class="small text-muted"><?= e($p['basis']) ?></td>
                                <td>
                                    <?php if ($canManageEnrollment): ?>
                                        <form method="post" class="d-flex flex-wrap gap-1 grade-form">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="setup_action" value="assign_grade">
                                            <input type="hidden" name="student_lrn" value="<?= e($p['student_lrn']) ?>">
                                            <select class="form-select form-select-sm w-auto" name="grade_level" required aria-label="Grade level">
                                                <option value="">Grade</option>
                                                <?php foreach (ENROLLMENT_GRADES as $g): ?>
                                                    <option <?= ($p['expected_grade'] ?? '') === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <select class="form-select form-select-sm w-auto" name="shs_track" aria-label="SHS track" data-shs-track>
                                                <option value="">Track</option>
                                                <?php foreach (SHS_TRACKS as $t): ?>
                                                    <option><?= e($t) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <select class="form-select form-select-sm w-auto" name="enrollment_category" aria-label="Category">
                                                <?php foreach (['Incoming', 'Returning', 'Transferee', 'Balik-Aral'] as $c): ?>
                                                    <option <?= $p['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button class="btn btn-sm btn-primary">Assign</button>
                                        </form>
                                    <?php else: ?>
                                        <?= e($p['expected_grade'] ?? 'Not determined') ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card p-3 mb-3" id="sectioning">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
            <div>
                <h5 class="mb-1">Step 2 · Waiting for a Section <span class="badge text-bg-warning"><?= count($waitingAll) ?></span></h5>
                <p class="text-muted small mb-0">Learners with a grade level but no section yet. Advisers of each grade level add them to their sections.</p>
            </div>
            <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="modules.php?module=enrollments&amp;print=sectioning">
                Print list for sectioning
            </a>
        </div>

        <?php if (!$waitingGroups): ?>
            <p class="text-muted mb-0">No learners are waiting for a section.</p>
        <?php endif; ?>
        <?php foreach ($waitingGroups as $groupName => $rows): ?>
            <details class="border rounded p-2 mb-2">
                <summary class="fw-semibold"><?= e($groupName) ?> <span class="badge text-bg-light"><?= count($rows) ?></span></summary>
                <div class="table-responsive mt-2">
                    <table class="table table-sm align-middle mb-0">
                        <tbody>
                            <?php foreach ($rows as $w): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($w['name']) ?></strong>
                                        <div class="small text-muted"><?= e($w['student_lrn'] . ' · ' . $w['sex'] . ' · ' . $w['enrollment_category']) ?></div>
                                    </td>
                                    <td>
                                        <?php if ($canManageEnrollment): ?>
                                            <form method="post" class="d-flex flex-wrap gap-1 justify-content-end grade-form">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                <input type="hidden" name="setup_action" value="change_grade">
                                                <input type="hidden" name="enrollment_id" value="<?= (int)$w['enrollment_id'] ?>">
                                                <select class="form-select form-select-sm w-auto" name="grade_level" aria-label="Grade level">
                                                    <?php foreach (ENROLLMENT_GRADES as $g): ?>
                                                        <option <?= $w['grade_level'] === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <select class="form-select form-select-sm w-auto" name="shs_track" aria-label="SHS track" data-shs-track>
                                                    <option value="">Track</option>
                                                    <?php foreach (SHS_TRACKS as $t): ?>
                                                        <option <?= $w['shs_track'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <select class="form-select form-select-sm w-auto" name="enrollment_category" aria-label="Category">
                                                    <?php foreach (['Incoming', 'Returning', 'Transferee', 'Balik-Aral'] as $c): ?>
                                                        <option <?= $w['enrollment_category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button class="btn btn-sm btn-outline-primary">Update</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        <?php endforeach; ?>
    </div>

    <script>
        document.querySelectorAll('.grade-form').forEach((form) => {
            const grade = form.querySelector('[name="grade_level"]');
            const track = form.querySelector('[data-shs-track]');
            const sync = () => {
                const shs = grade.value === 'Grade 11' || grade.value === 'Grade 12';
                track.hidden = !shs;
                track.disabled = !shs;
                track.required = shs;
            };
            grade.addEventListener('change', sync);
            sync();
        });
    </script>

    <?php if ($canManageEnrollment): ?>
    <details class="card p-3 mb-3">
        <summary class="fw-bold">Manage Grade &amp; Sections</summary>

        <div class="mt-3">
            <?php if (!$currentSchoolYear): ?>
                <div class="alert alert-warning">
                    No Current school year. Please ask the System Administrator to create or activate one.
                </div>
            <?php else: ?>
                <p class="text-muted">
                    Current School Year:
                    <strong><?= e($currentSchoolYear['school_year_name']) ?></strong>
                    (automatically assigned)
                </p>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="setup_action" value="section">

                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Grade Level</label>
                            <select class="form-select" name="section_grade" required>
                                <?php foreach (['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'] as $grade): ?>
                                    <option><?= e($grade) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Section Name</label>
                            <input class="form-control" name="section_name" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Capacity</label>
                            <input class="form-control" type="number" name="section_capacity" min="1" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">SHS Track (Grades 11–12)</label>
                            <select class="form-select" name="section_shs_track">
                                <option value="">Not applicable (JHS)</option>
                                <option value="Academic">Academic</option>
                                <option value="TechPro">Technical-Professional (TechPro)</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Adviser (optional)</label>
                            <select class="form-select" name="adviser_teacher_id">
                                <option value="">Not assigned</option>
                                <?php foreach ($advisers as $teacher): ?>
                                    <option value="<?= e($teacher['teacher_id']) ?>">
                                        <?= e($teacher['last_name'] . ', ' . $teacher['first_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <button class="btn btn-primary mt-3">Create Section</button>
                </form>
                <hr><h6>Current sections</h6>
<?php foreach (array_unique(array_column($sections, 'grade_level')) as $groupGrade): ?>
<details class="border rounded p-3 mb-2"><summary class="fw-bold"><?= e($groupGrade) ?></summary>
                <?php foreach ($sections as $sec): if ((int)$sec['school_year_id'] !== (int)$currentSchoolYear['school_year_id'] || $sec['grade_level'] !== $groupGrade) continue; ?>
                <details class="border rounded p-2 mb-2">
                    <summary><?= e($sec['grade_level'].' / '.$sec['section_name']) ?> — <?= e($sec['occupied'].'/'.$sec['capacity']) ?> — <?= e($sec['section_status']==='Closed'?'Closed':($sec['occupied'] >= $sec['capacity']?'Full':'Open')) ?></summary>
                    <form method="POST" class="row g-2 mt-2">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="setup_action" value="edit_section">
                        <input type="hidden" name="edit_section_id" value="<?= e($sec['section_id']) ?>">
                        <div class="col-md-3"><label>Section name</label><input class="form-control" name="section_name" maxlength="50" required value="<?= e($sec['section_name']) ?>"></div>
                        <div class="col-md-2"><label>Capacity</label><input class="form-control" type="number" name="section_capacity" min="1" max="65535" required value="<?= e($sec['capacity']) ?>"></div>
                        <div class="col-md-3"><label>Adviser</label><select class="form-select" name="adviser_teacher_id"><option value="">Not assigned</option><?php foreach ($advisers as $t): ?><option value="<?= e($t['teacher_id']) ?>" <?= $t['teacher_id']==$sec['adviser_teacher_id']?'selected':'' ?>><?= e($t['last_name'].', '.$t['first_name']) ?></option><?php endforeach; ?></select></div>
                        <div class="col-md-2"><label>Status</label><select class="form-select" name="section_status"><option value="Open" <?= $sec['section_status']!=='Closed'?'selected':'' ?>>Open</option><option value="Closed" <?= $sec['section_status']==='Closed'?'selected':'' ?>>Closed</option></select></div>
                        <div class="col-md-2 align-self-end"><button class="btn btn-primary">Save</button></div>
                    </form>
                </details>
                <?php endforeach; ?>
</details>
<?php endforeach; ?>

            <?php endif; ?>
        </div>
    </details>

    <?php endif; ?>

    <?php
    $enrollmentGroups = [];

    foreach ($enrollments as $en) {
        $enrollmentGroups[$en['grade_level']][$en['section_name'] ?? 'Unassigned'][] = $en;
    }
    ?>

    <?php if ($role === 'System Administrator'): ?>
        <div class="mb-3">
            <a class="btn btn-outline-primary" href="../registrar/registrar_requirements.php">
                Open Enrollment Verification
            </a>
        </div>
    <?php endif; ?>

    <div class="card p-3">
        <h5>Enrollment Records</h5>

        <?php if (!$enrollmentGroups): ?>
            <p class="text-muted mb-0">No enrollment records yet.</p>
        <?php else: ?>
            <?php foreach ($enrollmentGroups as $grade => $sectionGroups): ?>
                <details class="border rounded p-3 mt-3">
                    <summary class="fw-bold">
                        <?= e($grade) ?>
                        (<?= array_sum(array_map('count', $sectionGroups)) ?> learners)
                    </summary>

                    <?php foreach ($sectionGroups as $sectionName => $learners): ?>
                        <details class="card border p-3 mb-3 mt-2">
                            <summary class="fw-semibold">
                                Section: <?= e($sectionName) ?>
                                (<?= count($learners) ?> learners)
                            </summary>

                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>LRN</th>
                                            <th>Student</th>
                                            <th>School Year</th>
                                            <th>Enrollment Status</th>
                                            <th>Documents</th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php foreach ($learners as $i => $en): ?>
                                            <tr>
                                                <td><?= $i + 1 ?></td>
                                                <td><?= e($en['student_lrn']) ?></td>
                                                <td><?= e($en['last_name'] . ', ' . $en['first_name']) ?></td>
                                                <td><?= e($en['school_year_name']) ?></td>
                                                <td><?= e($en['enrollment_status']) ?></td>
                                                <td>
                                                    <?php if ($canManageEnrollment): ?>
                                                        <a class="btn btn-sm btn-outline-primary" href="../registrar/registrar_requirements.php?enrollment_id=<?= (int)$en['enrollment_id'] ?>">Open enrollment</a>
                                                    <?php else: ?>
                                                        <span class="text-muted small">View only</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    <?php endforeach; ?>
                </details>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php elseif ($module === 'records'): ?>

    <?php if ($role === 'School Registrar'): ?>
        <?php
        $studentDocumentRecords = $system->getAll("
            SELECT
                s.student_lrn,
                s.last_name,
                s.first_name,
                COUNT(sf.file_id) AS document_count
            FROM students s
            LEFT JOIN student_files sf ON sf.student_lrn = s.student_lrn
            GROUP BY s.student_lrn, s.last_name, s.first_name
            ORDER BY s.last_name, s.first_name, s.student_lrn
        ");

        $documentRows = $system->getAll("
            SELECT
                sf.file_id,
                sf.student_lrn,
                sf.document_name,
                sf.verification_status,
                sf.remarks,
                sf.uploaded_at
            FROM student_files sf
            JOIN students s ON s.student_lrn = sf.student_lrn
            ORDER BY sf.student_lrn, sf.document_name
        ");

        $documentsByLrn = [];

        foreach ($documentRows as $documentRow) {
            $documentsByLrn[$documentRow['student_lrn']][] = $documentRow;
        }
        ?>

        <div class="card p-3 mb-3">
            <h5>Student Records — Submitted Documents</h5>

            <p class="text-muted small">
                Click View Documents to see the uploaded files and open a preview. Only students with uploaded files have document links.
            </p>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>LRN</th>
                            <th>Student Name</th>
                            <th>Documents</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($studentDocumentRecords as $record): ?>
                            <tr>
                                <td><?= e($record['student_lrn']) ?></td>
                                <td><?= e($record['last_name'] . ', ' . $record['first_name']) ?></td>
                                <td>
                                    <?php $recordDocs = $documentsByLrn[$record['student_lrn']] ?? []; ?>

                                    <?php if ($recordDocs): ?>
                                        <details>
                                            <summary class="btn btn-sm btn-outline-primary">
                                                View Documents (<?= count($recordDocs) ?>)
                                            </summary>

                                            <div class="mt-2">
                                                <table class="table table-bordered table-sm mb-0">
                                                    <thead>
                                                        <tr>
                                                            <th>Document</th>
                                                            <th>Status</th>
                                                            <th>Remarks</th>
                                                            <th>Preview</th>
                                                        </tr>
                                                    </thead>

                                                    <tbody>
                                                        <?php foreach ($recordDocs as $document): ?>
                                                            <tr>
                                                                <td><?= e($document['document_name']) ?></td>
                                                                <td><?= e($document['verification_status']) ?></td>
                                                                <td><?= e($document['remarks'] ?? '') ?></td>
                                                                <td>
                                                                    <a
                                                                        class="btn btn-sm btn-outline-secondary"
                                                                        href="../students/student_file.php?id=<?= (int)$document['file_id'] ?>"
                                                                        target="_blank"
                                                                        rel="noopener"
                                                                    >
                                                                        View / Preview
                                                                    </a>
                                                                </td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </details>
                                    <?php else: ?>
                                        <span class="text-muted">No documents uploaded</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (!$studentDocumentRecords): ?>
                            <tr>
                                <td colspan="3">No student records found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php
    if ($role === 'Student'):
        $my = $system->getOne(
            'SELECT student_lrn FROM students WHERE user_id = ?',
            [$_SESSION['user_id']]
        );

        $myLrn = $my['student_lrn'] ?? '';

        $myGrades = $system->getAll(
            'SELECT sy.school_year_name, e.grade_level, s.subject_name, g.grading_period, g.grade_value
             FROM grades g
             JOIN enrollments e ON g.enrollment_id = e.enrollment_id
             JOIN school_years sy ON e.school_year_id = sy.school_year_id
             JOIN section_subjects ss ON g.section_subject_id = ss.section_subject_id
             JOIN subjects s ON ss.subject_id = s.subject_id
             WHERE e.student_lrn = ?
             ORDER BY sy.school_year_name DESC, s.subject_name',
            [$myLrn]
        );

    ?>

        <div class="card p-3 mb-3">
            <h5>My Grades</h5>

            <table class="table table-sm">
                <tr>
                    <th>School Year</th>
                    <th>Grade</th>
                    <th>Subject</th>
                    <th>Period</th>
                    <th>Grade</th>
                </tr>

                <?php foreach ($myGrades as $g): ?>
                    <tr>
                        <?php foreach (['school_year_name', 'grade_level', 'subject_name', 'grading_period', 'grade_value'] as $c): ?>
                            <td><?= e($g[$c]) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

    <?php else: ?>

        <div class="alert alert-info">
            Subject setup is managed by the assigned Adviser. Open <strong>My Advisory Setup</strong> to add subjects, edit a subject marked TBA, assign an active teacher, and maintain the class schedule. The Registrar only creates the school year and advisory sections.
        </div>

    <?php endif; ?>

<?php elseif ($module === 'announcements'): ?>

    <?php if (in_array($role, ['School Registrar', 'System Administrator'], true)): ?>
        <details class="card p-3 mb-3">
            <summary class="fw-bold">+ Create Announcement</summary>

            <div class="mt-3">
                <h5>Create Announcement</h5>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

                    <label class="form-label">Title</label>
                    <input class="form-control mb-2" name="title" required>

                    <label class="form-label">Content</label>
                    <textarea class="form-control mb-2" name="content" rows="4" required></textarea>

                    <div class="row">
                        <div class="col">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="announcement_category">
                                <?php foreach (['Enrollment', 'School', 'General'] as $v): ?>
                                    <option><?= e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col">
                            <label class="form-label">Audience</label>
                            <select class="form-select" name="target_audience">
                                <?php foreach ($announcementAudiences as $v): ?>
                                    <option><?= e($v) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row mt-2">
                        <div class="col">
                            <label class="form-label">Publish Date</label>
                            <input
                                class="form-control"
                                type="datetime-local"
                                name="publish_date"
                                value="<?= date('Y-m-d\TH:i') ?>"
                                required
                            >
                        </div>

                        <div class="col">
                            <label class="form-label">Expiry Date</label>
                            <input class="form-control" type="datetime-local" name="expiry_date">
                        </div>
                    </div>

                    <label class="form-label mt-2">Visibility</label>
                    <select class="form-select mb-2" name="visibility" required><option value="Internal">Internal (signed-in users)</option><option value="Public">Public (login page, All audience)</option></select>
                    <label class="form-label mt-2">Status</label>
                    <select class="form-select mb-3" name="announcement_status">
                        <option>Draft</option>
                        <option>Published</option>
                        <option>Archived</option>
                    </select>

                    <button class="btn btn-primary">Save Announcement</button>
                </form>
            </div>
        </details>
    <?php endif; ?>

    <div class="card p-3">
        <h5>Announcements</h5>

        <?php
        $manageAnnouncements = in_array($role, ['School Registrar', 'System Administrator'], true);
        $annSearch = trim($_GET['ann_q'] ?? '');
        $annStatus = $_GET['ann_status'] ?? 'Published';
        if (!in_array($annStatus,['All','Draft','Published','Archived'],true)) $annStatus='Published';
        $annPage = max(1,(int)($_GET['ann_page'] ?? 1));
        $annOffset = ($annPage-1)*25;
        $annNext = false;
        if ($manageAnnouncements) {
            $stmt=$pdo->prepare("SELECT a.*, CASE WHEN a.expiry_date < NOW() AND a.announcement_status = 'Published' THEN 'Expired' WHEN a.publish_date > NOW() AND a.announcement_status = 'Published' THEN 'Scheduled' ELSE a.announcement_status END AS display_status FROM announcements a WHERE (?='All' OR a.announcement_status=?) AND (?='' OR a.title LIKE ?) ORDER BY a.publish_date DESC,a.announcement_id DESC LIMIT 26 OFFSET $annOffset");
            $stmt->execute([$annStatus,$annStatus,$annSearch,'%'.$annSearch.'%']);
            $ann=$stmt->fetchAll(); $annNext=count($ann)>25; $ann=array_slice($ann,0,25);
        } else { $ann=visibleAnnouncements($pdo,$role); }
        ?>
        <?php if($manageAnnouncements): ?>
        <form method="get" class="d-flex gap-2 flex-wrap mb-3"><input type="hidden" name="module" value="announcements"><input class="form-control" name="ann_q" placeholder="Search announcement title" value="<?=e($annSearch)?>"><select class="form-select" name="ann_status"><?php foreach(['All','Draft','Published','Archived'] as $option):?><option <?= $annStatus===$option?'selected':'' ?>><?=e($option)?></option><?php endforeach;?></select><button class="btn btn-primary">Search</button></form>
        <?php endif; ?>
        <?php


        foreach ($ann as $a):
        ?>
            <div class="border-bottom py-3">
                <h5><?= e($a['title']) ?></h5>
                <details><summary>View announcement</summary><p><?= nl2br(e($a['content'])) ?></p></details>
                <span class="small-note">
                    <?= e($a['announcement_category'] . ' | ' . $a['publish_date']) ?>
                    <?php if ($manageAnnouncements): ?> | <?= e($a['display_status'] . ' | ' . $a['visibility'] . ' | ' . $a['target_audience']) ?><?php endif; ?>
                </span>
                <?php if ($manageAnnouncements): ?>
                <details class="mt-2"><summary>Edit announcement</summary><form method="post" class="mt-2">
                <input type="hidden" name="csrf_token" value="<?=e(csrfToken())?>"><input type="hidden" name="announcement_id" value="<?=e($a['announcement_id'])?>">
                <label>Title</label><input class="form-control" name="title" maxlength="160" required value="<?=e($a['title'])?>">
                <label>Content</label><textarea class="form-control" name="content" required><?=e($a['content'])?></textarea>
                <?php foreach (['announcement_category'=>['Enrollment','School','General'],'target_audience'=>$announcementAudiences,'visibility'=>['Internal','Public'],'announcement_status'=>['Draft','Published','Archived']] as $field=>$options): ?>
                <label><?=e(ucwords(str_replace('_',' ',$field)))?></label><select class="form-select" name="<?=e($field)?>"><?php foreach($options as $option):?><option <?= $a[$field]===$option?'selected':'' ?>><?=e($option)?></option><?php endforeach;?></select><?php endforeach;?>
                <label>Publish date</label><input type="datetime-local" class="form-control" name="publish_date" required value="<?=e(str_replace(' ','T',substr($a['publish_date'],0,16)))?>">
                <label>Expiry date</label><input type="datetime-local" class="form-control" name="expiry_date" value="<?=e(str_replace(' ','T',substr($a['expiry_date']??'',0,16)))?>">
                <button class="btn btn-primary mt-2">Save changes</button></form></details><?php endif;?>
            </div>
        <?php endforeach; ?>
        <?php if($manageAnnouncements): ?><div class="d-flex gap-2 mt-3">
        <?php if($annPage>1): ?><a class="btn btn-outline-primary" href="?<?=e(http_build_query(['module'=>'announcements','ann_q'=>$annSearch,'ann_status'=>$annStatus,'ann_page'=>$annPage-1]))?>">Previous</a><?php endif;?>
        <?php if($annNext): ?><a class="btn btn-outline-primary" href="?<?=e(http_build_query(['module'=>'announcements','ann_q'=>$annSearch,'ann_status'=>$annStatus,'ann_page'=>$annPage+1]))?>">Next</a><?php endif;?>
        </div><?php endif;?>
    </div>

<?php elseif ($module === 'reports'): ?>

    <?php if (in_array($role, ['System Administrator', 'School Registrar'], true)): ?>
        <div class="card p-3 mb-3 registrar-report-picker">
            <h5>
                <?= $role === 'System Administrator' ? 'Principal Reports' : 'Registrar Reports' ?>
            </h5>

            <p class="text-muted mb-3">
                School forms for learner registration, attendance, and promotion. Select a form to display it below.
            </p>

            <div class="d-flex flex-wrap gap-2">
                <button
                    type="button"
                    class="btn btn-outline-primary registrar-form-btn"
                    data-form="SF1"
                    onclick="showRegistrarForm('SF1', this)"
                >
                    SF1 — School Register
                </button>

                <button
                    type="button"
                    class="btn btn-outline-primary registrar-form-btn"
                    data-form="SF2"
                    onclick="showRegistrarForm('SF2', this)"
                >
                    SF2 — Attendance
                </button>

                <button type="button" class="btn btn-outline-primary registrar-form-btn" data-form="SF4" onclick="showRegistrarForm('SF4', this)">SF4 — Monthly Movement and Attendance</button>
                <button
                    type="button"
                    class="btn btn-outline-primary registrar-form-btn"
                    data-form="SF5"
                    onclick="showRegistrarForm('SF5', this)"
                >
                    SF5 — Promotion
                </button>
            </div>
        </div>

        <div
            id="registrar-report-container"
            class="card p-2 mb-3"
            style="display:none"
        >
            <iframe
                id="registrar-report-frame"
                title="Selected Registrar School Form"
                style="width:100%;min-height:750px;border:0;display:block"
                onload="prepareRegistrarReportFrame()"
            ></iframe>
        </div>

        <style>
            @media print {
                .registrar-report-picker {
                    display: none !important;
                }

                #registrar-report-container {
                    border: 0 !important;
                    box-shadow: none !important;
                    padding: 0 !important;
                }
            }
        </style>

        <script>
            function printSelectedRegistrarReport() {
                var frame = document.getElementById('registrar-report-frame');
                var container = document.getElementById('registrar-report-container');

                if (!frame || !container || container.style.display === 'none' || !frame.contentWindow) {
                    return false;
                }

                frame.contentWindow.focus();
                frame.contentWindow.print();

                return true;
            }

            function showRegistrarForm(form, button) {
                if (!['SF1', 'SF2', 'SF4', 'SF5'].includes(form)) {
                    return;
                }

                document.querySelectorAll('.registrar-form-btn').forEach(function(btn) {
                    btn.classList.toggle('btn-primary', btn === button);
                    btn.classList.toggle('btn-outline-primary', btn !== button);
                });

                var container = document.getElementById('registrar-report-container');
                var frame = document.getElementById('registrar-report-frame');

                container.style.display = 'block';
                frame.src = '../admin/principal_reports.php?form=' + encodeURIComponent(form);
            }

            function prepareRegistrarReportFrame() {
                var frame = document.getElementById('registrar-report-frame');

                try {
                    var doc = frame.contentDocument;

                    if (!doc || !doc.body) {
                        return;
                    }

                    var style = doc.createElement('style');

                    style.textContent = '.topbar,.sidebar,.page-heading,.report-nav,.print-control{display:none!important}.main-content{margin:0!important;width:100%!important;max-width:none!important;padding:12px!important}.app-layout{display:block!important}body{background:white!important}';

                    doc.head.appendChild(style);

                    function resize() {
                        frame.style.height = Math.max(
                            750,
                            doc.documentElement.scrollHeight + 30,
                            doc.body.scrollHeight + 30
                        ) + 'px';
                    }

                    resize();

                    if (typeof ResizeObserver !== 'undefined') {
                        if (frame._registrarResizeObserver) {
                            frame._registrarResizeObserver.disconnect();
                        }

                        frame._registrarResizeObserver = new ResizeObserver(resize);
                        frame._registrarResizeObserver.observe(doc.body);
                    }
                } catch (err) {
                }
            }
        </script>
    <?php endif; ?>

    <?php if ($role === 'Teacher Adviser'): ?>
        <div class="card p-3">
            <h5>My Assigned Classes</h5>

            <table class="table">
                <tr>
                    <th>Section</th>
                    <th>Subject</th>
                </tr>

                <?php
                foreach (
                    $system->getAll(
                        "SELECT cs.section_name, s.subject_name
                         FROM section_subjects ss
                         JOIN class_sections cs ON cs.section_id = ss.section_id
                         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
                         JOIN subjects s ON ss.subject_id = s.subject_id
                         JOIN teachers t ON ss.teacher_id = t.teacher_id
                         WHERE t.user_id = ? AND sy.year_status = 'Current'
                         ORDER BY cs.section_name, s.subject_name",
                        [$_SESSION['user_id']]
                    ) as $r
                ):
                ?>
                    <tr>
                        <td><?= e($r['section_name']) ?></td>
                        <td><?= e($r['subject_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>

<?php endif; ?>

<script src="../assets/ph-address.js"></script>
<?php require 'includes/footer.php'; ?>
