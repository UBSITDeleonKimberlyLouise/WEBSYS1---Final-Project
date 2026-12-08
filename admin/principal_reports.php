<?php
chdir(dirname(__DIR__));

session_start();
<<<<<<< HEAD

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/school_info.php';

requireRole(['System Administrator', 'School Registrar', 'School Head', 'Teacher Adviser']);

$role      = $_SESSION['role'] ?? '';
$isAdviser = $role === 'Teacher Adviser';

$school = schoolInfo();

$reports = [
    'SF2' => [
        'title'       => 'SF 2 — Daily Attendance Report of Learners',
        'description' => 'Monthly attendance sheet per section, built from the daily attendance advisers encode. Printable for submission.',
        'lis'         => false,
    ],
    'SF4' => [
        'title'       => 'SF 4 — Monthly Learner Movement and Attendance',
        'description' => 'Monthly summary per section: attendance totals, transfers in and out, and dropouts.',
        'lis'         => false,
    ],
    'SF1' => [
        'title'       => 'SF 1 — School Register',
        'description' => 'Reference list of officially enrolled learners for checking. The official SF 1 is generated in LIS.',
        'lis'         => true,
    ],
    'SF5' => [
        'title'       => 'SF 5 — Report on Promotion',
        'description' => 'Reference list of final results for checking. The official SF 5 is generated in LIS.',
        'lis'         => true,
    ],
];

$allowedForms = $isAdviser ? ['SF2'] : array_keys($reports);

$form = strtoupper(trim((string)($_GET['form'] ?? '')));
if (!in_array($form, $allowedForms, true)) {
    $form = $isAdviser ? 'SF2' : '';
}

$years = $pdo->query(
    'SELECT school_year_id, school_year_name, year_status, start_date, end_date
     FROM school_years ORDER BY school_year_name DESC'
)->fetchAll(PDO::FETCH_ASSOC);

$yearsById = array_column($years, null, 'school_year_id');

$yearId = (int)($_GET['year_id'] ?? 0);
if (!isset($yearsById[$yearId])) {
=======
require_once 'dbconn.php';
require_once 'includes/functions.php';

requireLogin();
requireRole(['System Administrator', 'School Registrar']);

$form = strtoupper(trim((string)($_GET['form'] ?? 'SF1')));
if (!in_array($form, ['SF1', 'SF2', 'SF5'], true)) {
    $form = 'SF1';
}

$years = $pdo->query('SELECT school_year_id, school_year_name, year_status FROM school_years ORDER BY school_year_id DESC')
    ->fetchAll(PDO::FETCH_ASSOC);

$yearId = (int)($_GET['year_id'] ?? 0);
$validYears = array_map('intval', array_column($years, 'school_year_id'));

if (!in_array($yearId, $validYears, true)) {
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    $yearId = 0;
    foreach ($years as $year) {
        if ($year['year_status'] === 'Current') {
            $yearId = (int)$year['school_year_id'];
<<<<<<< HEAD
=======
            break;
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        }
    }
    if (!$yearId && $years) {
        $yearId = (int)$years[0]['school_year_id'];
    }
}
<<<<<<< HEAD
$selectedYear = $yearsById[$yearId] ?? null;

$teacherId = 0;
if ($isAdviser) {
    $q = $pdo->prepare('SELECT teacher_id FROM teachers WHERE user_id = ?');
    $q->execute([$_SESSION['user_id']]);
    $teacherId = (int)$q->fetchColumn();
}

$sectionSql = "SELECT cs.section_id, cs.grade_level, cs.section_name,
                      CONCAT_WS(' ', t.first_name, t.middle_name, t.last_name) AS adviser_name
               FROM class_sections cs
               LEFT JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
               WHERE cs.school_year_id = ?" . ($isAdviser ? ' AND cs.adviser_teacher_id = ?' : '') . "
               ORDER BY cs.grade_level, cs.section_name";
$q = $pdo->prepare($sectionSql);
$q->execute($isAdviser ? [$yearId, $teacherId] : [$yearId]);
$sections = $q->fetchAll(PDO::FETCH_ASSOC);
$sectionsById = array_column($sections, null, 'section_id');

$sectionId = (int)($_GET['section_id'] ?? 0);
if (!isset($sectionsById[$sectionId])) {
    $sectionId = $isAdviser && $sections ? (int)$sections[0]['section_id'] : 0;
}
$section = $sectionsById[$sectionId] ?? null;

$validGrades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
$grade = in_array($_GET['grade'] ?? '', $validGrades, true) ? $_GET['grade'] : '';

$month = (string)($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}
$start      = $month . '-01';
$end        = date('Y-m-d', strtotime($start . ' +1 month'));
$lastDay    = date('Y-m-d', strtotime($end . ' -1 day'));
$monthLabel = date('F Y', strtotime($start));

$generated = $form !== '' && !empty($_GET['generate']) && $selectedYear;
$notice    = '';
$rows      = [];
$sf2       = null;

if ($generated && $form === 'SF2') {
    if (!$section) {
        $notice = 'Choose a section. SF 2 is prepared per section.';
    } else {
        $q = $pdo->prepare(
            "SELECT e.enrollment_id, e.enrollment_date, e.enrollment_status, s.student_lrn,
                    s.last_name, s.first_name, s.middle_name, s.extension_name, s.sex
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             WHERE e.section_id = ? AND e.school_year_id = ?
               AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled', 'Withdrawn', 'Completed')
             ORDER BY s.last_name, s.first_name, s.middle_name"
        );
        $q->execute([$sectionId, $yearId]);
        $allLearners = $q->fetchAll(PDO::FETCH_ASSOC);

        $q = $pdo->prepare(
            "SELECT m.enrollment_id, m.movement_type, m.movement_date, m.remarks
             FROM learner_movements m
             JOIN enrollments e ON e.enrollment_id = m.enrollment_id
             WHERE e.section_id = ? AND e.school_year_id = ? AND m.movement_date < ?
             ORDER BY m.movement_date"
        );
        $q->execute([$sectionId, $yearId, $end]);
        $movements = $q->fetchAll(PDO::FETCH_ASSOC);

        $leftOn = [];
        $monthMovements = [];
        foreach ($movements as $m) {
            $eid = (int)$m['enrollment_id'];
            if (in_array($m['movement_type'], ['Dropped Out', 'Transferred Out'], true)) {
                $leftOn[$eid] = $m['movement_date'];
            }
            if ($m['movement_date'] >= $start) {
                $monthMovements[$eid][] = $m;
            }
        }

        $learners = array_values(array_filter($allLearners, static function ($l) use ($leftOn, $start, $end) {
            $eid = (int)$l['enrollment_id'];
            return $l['enrollment_date'] < $end && (!isset($leftOn[$eid]) || $leftOn[$eid] >= $start);
        }));

        $q = $pdo->prepare(
            "SELECT a.enrollment_id, a.attendance_date, a.attendance_status
             FROM official_daily_attendance a
             JOIN enrollments e ON e.enrollment_id = a.enrollment_id
             WHERE e.section_id = ? AND e.school_year_id = ?
               AND a.attendance_date >= ? AND a.attendance_date < ?"
        );
        $q->execute([$sectionId, $yearId, $start, $end]);

        $marks = [];
        $days  = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $marks[(int)$a['enrollment_id']][$a['attendance_date']] = $a['attendance_status'];
            $days[$a['attendance_date']] = true;
        }

        $yearStart = $selectedYear['start_date'] ?: null;
        $yearEnd   = $selectedYear['end_date'] ?: null;

        for ($t = strtotime($start); $t < strtotime($end); $t = strtotime('+1 day', $t)) {
            $d = date('Y-m-d', $t);
            if ((int)date('N', $t) <= 5 && (!$yearStart || $d >= $yearStart) && (!$yearEnd || $d <= $yearEnd)) {
                $days[$d] = true;
            }
        }
        ksort($days);
        $days = array_keys($days);

        $recordedDays = [];
        foreach ($marks as $byDate) {
            foreach ($byDate as $d => $status) {
                $recordedDays[$d] = true;
            }
        }

        $groups = ['Male' => [], 'Female' => []];
        $perDay = ['Male' => array_fill_keys($days, 0), 'Female' => array_fill_keys($days, 0)];
        $registeredPresent = ['Male' => 0, 'Female' => 0];

        foreach ($learners as $l) {
            $eid = (int)$l['enrollment_id'];
            $sex = $l['sex'] === 'Female' ? 'Female' : 'Male';

            $absent = 0;
            $tardy = 0;
            $run = 0;
            $longestRun = 0;

            foreach ($days as $d) {
                $status = $marks[$eid][$d] ?? null;

                if ($status === 'Present' || $status === 'Tardy') {
                    $perDay[$sex][$d]++;
                    if (!isset($leftOn[$eid])) {
                        $registeredPresent[$sex]++;
                    }
                }
                if ($status === 'Tardy') {
                    $tardy++;
                }
                if ($status === 'Absent' || $status === 'Excused') {
                    $absent++;
                    $run++;
                    $longestRun = max($longestRun, $run);
                } elseif ($status !== null) {
                    $run = 0;
                }
            }

            $remarks = [];
            foreach ($monthMovements[$eid] ?? [] as $m) {
                $remarks[] = $m['movement_type'] . ' ' . date('m/d', strtotime($m['movement_date']))
                    . ($m['remarks'] ? ': ' . $m['remarks'] : '');
            }
            $hasTransferIn = in_array('Transferred In', array_column($monthMovements[$eid] ?? [], 'movement_type'), true);
            if (!$hasTransferIn && $l['enrollment_date'] >= $start && $l['enrollment_date'] < $end) {
                $remarks[] = 'Late enrollment ' . date('m/d', strtotime($l['enrollment_date']));
            }

            $groups[$sex][] = [
                'name'    => trim($l['last_name'] . ', ' . $l['first_name'] . ' ' . ($l['extension_name'] ?? '') . ' ' . ($l['middle_name'] ?? '')),
                'lrn'     => $l['student_lrn'],
                'marks'   => $marks[$eid] ?? [],
                'from'    => $l['enrollment_date'],
                'until'   => $leftOn[$eid] ?? null,
                'absent'  => $absent,
                'tardy'   => $tardy,
                'longest' => $longestRun,
                'left'    => isset($leftOn[$eid]),
                'remarks' => implode('; ', $remarks),
            ];
        }

        $firstFriday = $yearStart ? date('Y-m-d', strtotime('friday', strtotime($yearStart))) : null;

        $summary = [];
        foreach (['Male', 'Female'] as $sex) {
            $sexAll = array_filter($allLearners, static function ($l) use ($sex) {
                return ($l['sex'] === 'Female' ? 'Female' : 'Male') === $sex;
            });

            $enrolAsOf = $firstFriday === null ? null : count(array_filter($sexAll, static function ($l) use ($firstFriday) {
                return $l['enrollment_date'] <= $firstFriday;
            }));

            $late = count(array_filter($sexAll, static function ($l) use ($start, $end, $firstFriday) {
                return $l['enrollment_date'] >= $start && $l['enrollment_date'] < $end
                    && ($firstFriday === null || $l['enrollment_date'] > $firstFriday);
            }));

            $registered = count(array_filter($groups[$sex], static function ($row) {
                return !$row['left'];
            }));

            $daysWithRecords = count($recordedDays);
            $ada = $daysWithRecords ? $registeredPresent[$sex] / $daysWithRecords : null;

            $countMovement = static function (string $type) use ($groups, $sex, $monthMovements, $learners) {
                $n = 0;
                foreach ($learners as $l) {
                    if (($l['sex'] === 'Female' ? 'Female' : 'Male') !== $sex) {
                        continue;
                    }
                    foreach ($monthMovements[(int)$l['enrollment_id']] ?? [] as $m) {
                        if ($m['movement_type'] === $type) {
                            $n++;
                        }
                    }
                }
                return $n;
            };

            $summary[$sex] = [
                'enrol'       => $enrolAsOf,
                'late'        => $late,
                'registered'  => $registered,
                'ada'         => $ada,
                'consecutive' => count(array_filter($groups[$sex], static function ($row) {
                    return $row['longest'] >= 5;
                })),
                'dropped'     => $countMovement('Dropped Out'),
                'out'         => $countMovement('Transferred Out'),
                'in'          => $countMovement('Transferred In'),
            ];
        }

        $total = [];
        foreach (['enrol', 'late', 'registered', 'consecutive', 'dropped', 'out', 'in'] as $key) {
            $total[$key] = $summary['Male'][$key] === null ? null : $summary['Male'][$key] + $summary['Female'][$key];
        }
        $total['ada'] = $summary['Male']['ada'] === null ? null : $summary['Male']['ada'] + $summary['Female']['ada'];
        $summary['Total'] = $total;

        foreach ($summary as $key => $s) {
            $summary[$key]['pct_enrol'] = $s['enrol'] ? $s['registered'] / $s['enrol'] * 100 : null;
            $summary[$key]['pct_attendance'] = $s['ada'] !== null && $s['registered'] ? $s['ada'] / $s['registered'] * 100 : null;
        }

        $q = $pdo->query(
            "SELECT CONCAT_WS(' ', sp.first_name, sp.middle_name, sp.last_name)
             FROM staff_profiles sp JOIN users u ON u.user_id = sp.user_id
             WHERE u.role = 'School Head' AND u.account_status = 'Active'
             ORDER BY u.user_id LIMIT 1"
        );

        $sf2 = [
            'days'        => $days,
            'recorded'    => $recordedDays,
            'groups'      => $groups,
            'perDay'      => $perDay,
            'summary'     => $summary,
            'firstFriday' => $firstFriday,
            'schoolHead'  => (string)$q->fetchColumn(),
        ];
    }
} elseif ($generated) {
    $condition = ' WHERE e.school_year_id = ?';
    $params = [$yearId];
    if ($grade !== '') {
        $condition .= ' AND e.grade_level = ?';
        $params[] = $grade;
    }

    if ($form === 'SF1') {
        $stmt = $pdo->prepare(
            "SELECT s.student_lrn, s.last_name, s.first_name, s.middle_name, s.sex, s.birth_date,
                    e.grade_level, COALESCE(cs.section_name, 'Unassigned') AS section_name,
                    e.enrollment_category, e.enrollment_date
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             {$condition} AND e.enrollment_status = 'Officially Enrolled'
             ORDER BY e.grade_level, cs.section_name, s.last_name, s.first_name"
        );
        $stmt->execute($params);
    } elseif ($form === 'SF4') {
        $stmt = $pdo->prepare(
            "SELECT e.grade_level, COALESCE(cs.section_name, 'Unassigned') AS section_name, COUNT(*) AS learner_count,
                    SUM((SELECT COUNT(*) FROM official_daily_attendance a WHERE a.enrollment_id = e.enrollment_id
                         AND a.attendance_date >= ? AND a.attendance_date < ? AND a.attendance_status IN ('Present', 'Tardy'))) AS present_days,
                    SUM((SELECT COUNT(*) FROM official_daily_attendance a WHERE a.enrollment_id = e.enrollment_id
                         AND a.attendance_date >= ? AND a.attendance_date < ? AND a.attendance_status IN ('Absent', 'Excused'))) AS absent_days,
                    SUM((SELECT COUNT(*) FROM learner_movements m WHERE m.enrollment_id = e.enrollment_id
                         AND m.movement_date >= ? AND m.movement_date < ? AND m.movement_type = 'Transferred In')) AS transferred_in,
                    SUM((SELECT COUNT(*) FROM learner_movements m WHERE m.enrollment_id = e.enrollment_id
                         AND m.movement_date >= ? AND m.movement_date < ? AND m.movement_type = 'Transferred Out')) AS transferred_out,
                    SUM((SELECT COUNT(*) FROM learner_movements m WHERE m.enrollment_id = e.enrollment_id
                         AND m.movement_date >= ? AND m.movement_date < ? AND m.movement_type = 'Dropped Out')) AS dropped_out
             FROM enrollments e
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             {$condition} AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled', 'Withdrawn', 'Completed')
             GROUP BY e.grade_level, cs.section_name
             ORDER BY e.grade_level, cs.section_name"
        );
        $stmt->execute(array_merge(array_merge(...array_fill(0, 5, [$start, $end])), $params));
    } else {
        $stmt = $pdo->prepare(
            "SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS learner, e.grade_level,
                    COALESCE(cs.section_name, 'Unassigned') AS section_name, e.enrollment_status, e.final_result
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             {$condition} AND e.enrollment_status IN ('Officially Enrolled', 'Completed')
             ORDER BY e.grade_level, cs.section_name, s.last_name, s.first_name"
        );
        $stmt->execute($params);
    }
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$columns = [
    'SF1' => [
        'student_lrn' => 'LRN', 'last_name' => 'Last Name', 'first_name' => 'First Name', 'middle_name' => 'Middle Name',
        'sex' => 'Sex', 'birth_date' => 'Birth Date', 'grade_level' => 'Grade', 'section_name' => 'Section',
        'enrollment_category' => 'Category', 'enrollment_date' => 'Enrollment Date',
    ],
    'SF4' => [
        'grade_level' => 'Grade', 'section_name' => 'Section', 'learner_count' => 'Learners',
        'present_days' => 'Present (learner-days)', 'absent_days' => 'Absent (learner-days)',
        'transferred_in' => 'Transferred In', 'transferred_out' => 'Transferred Out', 'dropped_out' => 'Dropped Out',
    ],
    'SF5' => [
        'student_lrn' => 'LRN', 'learner' => 'Learner', 'grade_level' => 'Grade', 'section_name' => 'Section',
        'enrollment_status' => 'Enrollment Status', 'final_result' => 'Final Result',
    ],
];

$dayLetters = [1 => 'M', 2 => 'T', 3 => 'W', 4 => 'TH', 5 => 'F', 6 => 'SA', 7 => 'SU'];

function fmt($value, int $decimals = 0): string
{
    return $value === null ? '—' : number_format((float)$value, $decimals);
}

$reportUrl = static function (array $params): string {
    return 'principal_reports.php?' . http_build_query($params);
};
=======

$grade = trim((string)($_GET['grade'] ?? ''));
$validGrades = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
if (!in_array($grade, $validGrades, true)) {
    $grade = '';
}

$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
    $month = date('Y-m');
}

$start = $month . '-01';
$end = date('Y-m-d', strtotime($start . ' +1 month'));

$condition = ' WHERE e.school_year_id = ?';
$params = [$yearId];

if ($grade !== '') {
    $condition .= ' AND e.grade_level = ?';
    $params[] = $grade;
}

$rows = [];

if ($form === 'SF1') {
    $sql = "
        SELECT e.enrollment_id, s.student_lrn, s.last_name, s.first_name, s.middle_name,
               s.sex, s.birth_date, e.grade_level, COALESCE(cs.section_name, 'Unassigned') AS section_name,
               e.enrollment_category, e.enrollment_date, e.enrollment_status
        FROM enrollments e
        JOIN students s ON s.student_lrn = e.student_lrn
        LEFT JOIN class_sections cs ON cs.section_id = e.section_id
        {$condition}
          AND e.enrollment_status = 'Officially Enrolled'
        ORDER BY e.grade_level, cs.section_name, s.last_name, s.first_name
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($form === 'SF2') {
    // Source attendance is per subject, so retain subject detail and never label the rows as unique daily attendance.
    $sql = "
        SELECT a.attendance_date, s.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS learner,
               e.grade_level, COALESCE(cs.section_name, 'Unassigned') AS section_name,
               sub.subject_name, a.attendance_status, a.remarks
        FROM attendance a
        JOIN enrollments e ON e.enrollment_id = a.enrollment_id
        JOIN students s ON s.student_lrn = e.student_lrn
        LEFT JOIN class_sections cs ON cs.section_id = e.section_id
        JOIN section_subjects ss ON ss.section_subject_id = a.section_subject_id
        JOIN subjects sub ON sub.subject_id = ss.subject_id
        {$condition}
          AND a.attendance_date >= ?
          AND a.attendance_date < ?
        ORDER BY a.attendance_date, e.grade_level, cs.section_name, s.last_name, sub.subject_name
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($params, [$start, $end]));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $sql = "
        SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS learner,
               e.grade_level, COALESCE(cs.section_name, 'Unassigned') AS section_name,
               e.enrollment_status, e.final_result
        FROM enrollments e
        JOIN students s ON s.student_lrn = e.student_lrn
        LEFT JOIN class_sections cs ON cs.section_id = e.section_id
        {$condition}
          AND e.enrollment_status IN ('Officially Enrolled', 'Completed')
        ORDER BY e.grade_level, cs.section_name, s.last_name, s.first_name
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$titles = [
    'SF1' => 'SF1 — School Register',
    'SF2' => 'SF2 — Daily Attendance Report of Learners',
    'SF5' => 'SF5 — Report on Promotion',
];

$selectedYearName = (string)(current(array_filter(
    $years,
    fn($y) => (int)$y['school_year_id'] === $yearId
))['school_year_name'] ?? 'Not set');

$headersByForm = [
    'SF1' => ['LRN', 'Last Name', 'First Name', 'Middle Name', 'Sex', 'Birth Date', 'Grade', 'Section', 'Category', 'Enrollment Date'],
    'SF2' => ['Date', 'LRN', 'Learner', 'Grade', 'Section', 'Subject', 'Status', 'Remarks'],
    'SF5' => ['LRN', 'Learner', 'Grade', 'Section', 'Enrollment Status', 'Final Result'],
];

$keysByForm = [
    'SF1' => ['student_lrn', 'last_name', 'first_name', 'middle_name', 'sex', 'birth_date', 'grade_level', 'section_name', 'enrollment_category', 'enrollment_date'],
    'SF2' => ['attendance_date', 'student_lrn', 'learner', 'grade_level', 'section_name', 'subject_name', 'attendance_status', 'remarks'],
    'SF5' => ['student_lrn', 'learner', 'grade_level', 'section_name', 'enrollment_status', 'final_result'],
];
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

require 'includes/header.php';
?>

<style>
<<<<<<< HEAD
    .sf2-table {
        font-size: 11px;
        border-collapse: collapse;
        width: 100%;
    }

    .sf2-table th,
    .sf2-table td {
        border: 1px solid #555;
        padding: 2px 3px;
        text-align: center;
        vertical-align: middle;
    }

    .sf2-table .name-col {
        text-align: left;
        white-space: nowrap;
        min-width: 210px;
    }

    .sf2-table .day-col {
        width: 22px;
        min-width: 22px;
    }

    .sf2-table .total-row {
        font-weight: 700;
        background: #eef2f7;
    }

    .sf2-table .sex-row {
        font-weight: 700;
        text-align: left;
        background: #f6f8fb;
    }

    .mark-tardy {
        background: linear-gradient(to bottom, #444 50%, transparent 50%);
    }

    .mark-none {
        color: #aaa;
    }

    .sf2-header td {
        padding: 2px 8px;
        font-size: 12px;
    }

    .sf2-header .value {
        border: 1px solid #555;
        min-width: 140px;
        font-weight: 600;
    }

    .sf2-summary th,
    .sf2-summary td {
        border: 1px solid #555;
        padding: 2px 6px;
        font-size: 11px;
    }

    .signature-line {
        border-top: 1px solid #333;
        margin-top: 36px;
        padding-top: 2px;
        text-align: center;
        font-size: 11px;
    }

    @media print {
        @page {
            size: <?= $form === 'SF2' ? 'legal landscape' : 'A4 landscape' ?>;
            margin: 8mm;
        }

        .sidebar,
        .topbar,
        .no-print {
            display: none !important;
        }

        .main-content {
            padding: 0 !important;
            margin: 0 !important;
        }

        .card {
            box-shadow: none !important;
            border: 0 !important;
            padding: 0 !important;
        }

        .mark-tardy,
        .sf2-table .total-row,
        .sf2-table .sex-row {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    }
</style>

<div class="page-heading d-flex justify-content-between align-items-start flex-wrap gap-2 no-print">
    <div>
        <h1><?= $form ? e($reports[$form]['title']) : 'School Reports' ?></h1>
        <p>
            <?= $form
                ? e($reports[$form]['description'])
                : 'Generate school forms from the records encoded in the portal. SF 1, SF 5 and SF 6 are submitted through LIS.' ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($form && !$isAdviser): ?>
            <a class="btn btn-outline-secondary" href="principal_reports.php">All reports</a>
        <?php endif; ?>
        <?php if ($generated && ($rows || $sf2)): ?>
            <button class="btn btn-primary" type="button" onclick="window.print()">Print</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($form === ''): ?>
    <div class="row g-3">
        <?php foreach ($reports as $key => $report): ?>
            <div class="col-md-6">
                <div class="card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <h5 class="mb-1"><?= e($report['title']) ?></h5>
                        <?php if ($report['lis']): ?>
                            <span class="badge text-bg-secondary">Official copy via LIS</span>
                        <?php else: ?>
                            <span class="badge text-bg-success">Generated here</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted small flex-grow-1"><?= e($report['description']) ?></p>
                    <div>
                        <a class="btn btn-sm <?= $report['lis'] ? 'btn-outline-primary' : 'btn-primary' ?>"
                           href="<?= e($reportUrl(['form' => $key, 'year_id' => $yearId])) ?>">
                            Open <?= e($key) ?>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>

    <?php if (!$years): ?>
        <div class="alert alert-warning">No school years exist yet.</div>
    <?php elseif ($isAdviser && !$sections): ?>
        <div class="alert alert-info">You have no advisory section in <?= e($selectedYear['school_year_name'] ?? 'this school year') ?>.</div>
    <?php else: ?>
        <form class="card p-3 mb-3 no-print" method="get">
            <input type="hidden" name="form" value="<?= e($form) ?>">
            <input type="hidden" name="generate" value="1">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="year_id">School Year</label>
                    <select class="form-select" id="year_id" name="year_id" onchange="this.form.generate.value=''; this.form.submit();">
                        <?php foreach ($years as $y): ?>
                            <option value="<?= (int)$y['school_year_id'] ?>" <?= $yearId === (int)$y['school_year_id'] ? 'selected' : '' ?>>
                                <?= e($y['school_year_name']) ?><?= $y['year_status'] === 'Current' ? ' (Current)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($form === 'SF2'): ?>
                    <div class="col-md-4">
                        <label class="form-label" for="section_id">Section</label>
                        <select class="form-select" id="section_id" name="section_id" required>
                            <option value="">Choose section</option>
                            <?php foreach ($validGrades as $g): ?>
                                <?php $inGrade = array_filter($sections, static function ($s) use ($g) { return $s['grade_level'] === $g; }); ?>
                                <?php if ($inGrade): ?>
                                    <optgroup label="<?= e($g) ?>">
                                        <?php foreach ($inGrade as $s): ?>
                                            <option value="<?= (int)$s['section_id'] ?>" <?= $sectionId === (int)$s['section_id'] ? 'selected' : '' ?>>
                                                <?= e($s['section_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php else: ?>
                    <div class="col-md-3">
                        <label class="form-label" for="grade">Grade Level</label>
                        <select class="form-select" id="grade" name="grade">
                            <option value="">All grades</option>
                            <?php foreach ($validGrades as $g): ?>
                                <option <?= $grade === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <?php if (in_array($form, ['SF2', 'SF4'], true)): ?>
                    <div class="col-md-3">
                        <label class="form-label" for="month">Month</label>
                        <input class="form-control" type="month" id="month" name="month" value="<?= e($month) ?>">
                    </div>
                <?php endif; ?>

                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit">Generate</button>
                </div>
            </div>
            <?php if ($form === 'SF2' && !$sections): ?>
                <p class="small text-muted mt-2 mb-0">No sections exist for this school year yet.</p>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <?php if ($form === 'SF2' && $school['id'] === '' && $role === 'System Administrator'): ?>
        <div class="alert alert-warning no-print">The School ID is blank on printed forms. Set it in <code>includes/school_info.php</code>.</div>
    <?php endif; ?>

    <?php if ($reports[$form]['lis']): ?>
        <div class="alert alert-secondary no-print">
            Reference only. The school submits the official <?= e($form) ?> through LIS; use this list to check records before encoding there.
        </div>
    <?php endif; ?>

    <?php if ($notice): ?>
        <div class="alert alert-warning"><?= e($notice) ?></div>
    <?php elseif (!$generated): ?>
        <div class="card p-3 text-muted no-print">Choose the filters above, then click Generate.</div>
    <?php elseif ($sf2): ?>

        <div class="card p-3">
            <div class="text-center mb-2">
                <div class="fw-bold" style="font-size: 16px;">School Form 2 (SF2) Daily Attendance Report of Learners</div>
            </div>

            <table class="sf2-header mb-2 mx-auto">
                <tr>
                    <td class="text-end">School ID</td>
                    <td class="value"><?= e($school['id'] ?: ' ') ?></td>
                    <td class="text-end">School Year</td>
                    <td class="value"><?= e($selectedYear['school_year_name']) ?></td>
                    <td class="text-end">Report for the Month of</td>
                    <td class="value"><?= e($monthLabel) ?></td>
                </tr>
                <tr>
                    <td class="text-end">Name of School</td>
                    <td class="value" colspan="1"><?= e($school['name']) ?></td>
                    <td class="text-end">Grade Level</td>
                    <td class="value"><?= e($section['grade_level']) ?></td>
                    <td class="text-end">Section</td>
                    <td class="value"><?= e($section['section_name']) ?></td>
                </tr>
            </table>

            <div class="table-responsive">
                <table class="sf2-table">
                    <thead>
                        <tr>
                            <th rowspan="3">No.</th>
                            <th rowspan="3" class="name-col">LEARNER'S NAME<br><small>(Last Name, First Name, Middle Name)</small></th>
                            <th colspan="<?= max(1, count($sf2['days'])) ?>"><small>(1st row for date, 2nd row for day)</small></th>
                            <th colspan="2">Total for the Month</th>
                            <th rowspan="3" style="min-width: 160px;">REMARKS<br><small>(If DROPPED OUT, state reason. If TRANSFERRED IN/OUT, write the name of school.)</small></th>
                        </tr>
                        <tr>
                            <?php foreach ($sf2['days'] as $d): ?>
                                <th class="day-col"><?= (int)date('j', strtotime($d)) ?></th>
                            <?php endforeach; ?>
                            <?php if (!$sf2['days']): ?><th></th><?php endif; ?>
                            <th rowspan="2">ABSENT</th>
                            <th rowspan="2">TARDY</th>
                        </tr>
                        <tr>
                            <?php foreach ($sf2['days'] as $d): ?>
                                <th class="day-col"><?= e($dayLetters[(int)date('N', strtotime($d))]) ?></th>
                            <?php endforeach; ?>
                            <?php if (!$sf2['days']): ?><th></th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $number = 0; ?>
                        <?php foreach (['Male' => 'MALE', 'Female' => 'FEMALE'] as $sex => $label): ?>
                            <?php foreach ($sf2['groups'][$sex] as $row): ?>
                                <tr>
                                    <td><?= ++$number ?></td>
                                    <td class="name-col"><?= e($row['name']) ?></td>
                                    <?php foreach ($sf2['days'] as $d): ?>
                                        <?php $status = $row['marks'][$d] ?? null; ?>
                                        <?php if ($status === 'Absent'): ?>
                                            <td class="day-col">x</td>
                                        <?php elseif ($status === 'Excused'): ?>
                                            <td class="day-col">E</td>
                                        <?php elseif ($status === 'Tardy'): ?>
                                            <td class="day-col mark-tardy" title="Tardy"></td>
                                        <?php elseif ($status === 'Present'): ?>
                                            <td class="day-col"></td>
                                        <?php elseif ($d < $row['from'] || ($row['until'] && $d >= $row['until'])): ?>
                                            <td class="day-col"></td>
                                        <?php else: ?>
                                            <td class="day-col mark-none" title="Not recorded"><?= isset($sf2['recorded'][$d]) ? '·' : '' ?></td>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <?php if (!$sf2['days']): ?><td></td><?php endif; ?>
                                    <td><?= (int)$row['absent'] ?></td>
                                    <td><?= (int)$row['tardy'] ?></td>
                                    <td class="text-start"><?= e($row['remarks']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="total-row">
                                <td colspan="2" class="text-start"><?= $label ?> | TOTAL Per Day</td>
                                <?php foreach ($sf2['days'] as $d): ?>
                                    <td><?= isset($sf2['recorded'][$d]) ? (int)$sf2['perDay'][$sex][$d] : '' ?></td>
                                <?php endforeach; ?>
                                <?php if (!$sf2['days']): ?><td></td><?php endif; ?>
                                <td colspan="3"></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="2" class="text-start">Combined TOTAL PER DAY</td>
                            <?php foreach ($sf2['days'] as $d): ?>
                                <td><?= isset($sf2['recorded'][$d]) ? (int)($sf2['perDay']['Male'][$d] + $sf2['perDay']['Female'][$d]) : '' ?></td>
                            <?php endforeach; ?>
                            <?php if (!$sf2['days']): ?><td></td><?php endif; ?>
                            <td colspan="3"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="row g-3 mt-2">
                <div class="col-lg-5 small">
                    <strong>Guidelines / Codes</strong>
                    <ul class="mb-0 ps-3">
                        <li>Blank: present · <strong>x</strong>: absent · <strong>E</strong>: excused absence (counted as absent)</li>
                        <li>Upper half shaded: tardy (late)</li>
                        <li><span class="text-muted">·</span> : no attendance recorded for that learner on a day with records</li>
                        <li>Total Per Day counts learners present, including tardy.</li>
                        <li>Average Daily Attendance = total daily attendance of registered learners ÷ number of school days
                            with records (<?= count($sf2['recorded']) ?> this month).</li>
                    </ul>
                </div>
                <div class="col-lg-7">
                    <table class="sf2-summary w-100">
                        <thead>
                            <tr>
                                <th>Month: <?= e($monthLabel) ?></th>
                                <th class="text-center">M</th>
                                <th class="text-center">F</th>
                                <th class="text-center">TOTAL</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $summaryRows = [
                                ['Enrolment as of first Friday of classes' . ($sf2['firstFriday'] ? ' (' . date('M j', strtotime($sf2['firstFriday'])) . ')' : ''), 'enrol', 0],
                                ['Late enrollment during the month', 'late', 0],
                                ['Registered learners as of end of the month', 'registered', 0],
                                ['Percentage of enrolment as of end of the month', 'pct_enrol', 1],
                                ['Average daily attendance', 'ada', 2],
                                ['Percentage of attendance for the month', 'pct_attendance', 1],
                                ['Number of students absent for 5 consecutive days', 'consecutive', 0],
                                ['Drop out', 'dropped', 0],
                                ['Transferred out', 'out', 0],
                                ['Transferred in', 'in', 0],
                            ];
                            ?>
                            <?php foreach ($summaryRows as [$label, $key, $decimals]): ?>
                                <tr>
                                    <td><?= e($label) ?></td>
                                    <?php foreach (['Male', 'Female', 'Total'] as $col): ?>
                                        <td class="text-center">
                                            <?= fmt($sf2['summary'][$col][$key], $decimals) ?><?= str_starts_with($key, 'pct') && $sf2['summary'][$col][$key] !== null ? '%' : '' ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php if (!$sf2['firstFriday']): ?>
                        <p class="small text-muted mt-1 mb-0 no-print">
                            Enrolment as of the first Friday needs the school year's start date.
                            <?php if ($role === 'System Administrator'): ?><a href="school_years.php">Add it in School Years</a>.<?php endif; ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-6 small">
                    I certify that this is a true and correct report.
                    <div class="signature-line">
                        <strong><?= e(strtoupper($section['adviser_name'] ?: '')) ?></strong><br>
                        (Signature of Teacher over Printed Name)
                    </div>
                </div>
                <div class="col-6 small">
                    Attested by:
                    <div class="signature-line">
                        <strong><?= e(strtoupper($sf2['schoolHead'])) ?></strong><br>
                        (Signature of School Head over Printed Name)
                    </div>
                </div>
            </div>
        </div>

        <p class="small text-muted mt-2 no-print">
            Layout follows the DepEd SF 2. Compare it with the school's own SF 2 template before the first submission.
        </p>

    <?php else: ?>

        <div class="card p-3">
            <h5 class="mb-1"><?= e($reports[$form]['title']) ?></h5>
            <p class="text-muted small">
                School Year <?= e($selectedYear['school_year_name']) ?>
                <?= $grade ? ' · ' . e($grade) : '' ?>
                <?= $form === 'SF4' ? ' · ' . e($monthLabel) : '' ?>
                · <?= count($rows) ?> record(s)
            </p>

            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <?php foreach ($columns[$form] as $label): ?>
                                <th><?= e($label) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <?php foreach (array_keys($columns[$form]) as $k): ?>
                                    <td><?= e((string)($r[$k] ?? '')) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$rows): ?>
                            <tr>
                                <td colspan="<?= count($columns[$form]) ?>" class="text-muted text-center">No records found for the selected filters.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php endif; ?>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
=======
@media print {
    .sidebar,
    .topbar,
    .page-heading,
    .report-filters,
    .report-nav,
    .print-control {
        display: none !important;
    }

    .app-layout,
    .main-content {
        display: block !important;
        width: 100% !important;
        max-width: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }

    .card {
        box-shadow: none !important;
        border: 0 !important;
    }

    body {
        font-size: 11px;
    }
}
</style>

<div class="page-heading">
    <div>
        <h1><?= e($titles[$form]) ?></h1>
        <p>School-level report preview for Admin and Registrar</p>
    </div>
    <button class="btn btn-outline-primary print-control" onclick="window.print()">Print</button>
</div>

<div class="card p-3 mb-3 report-nav">
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary" href="../shared/modules.php?module=reports">All Reports</a>
        <?php foreach ($titles as $key => $label): ?>
            <a class="btn <?= $form === $key ? 'btn-primary' : 'btn-outline-primary' ?>" href="?form=<?= e($key) ?>&year_id=<?= $yearId ?>">
                <?= e($key) ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>

<form class="card p-3 mb-3 report-filters" method="get">
    <input type="hidden" name="form" value="<?= e($form) ?>">
    <div class="row g-2">
        <div class="col-md-4">
            <label class="form-label">School Year</label>
            <select name="year_id" class="form-select">
                <?php foreach ($years as $y): ?>
                    <option value="<?= (int)$y['school_year_id'] ?>" <?= $yearId === (int)$y['school_year_id'] ? 'selected' : '' ?>>
                        <?= e($y['school_year_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-md-4">
            <label class="form-label">Grade Level</label>
            <select name="grade" class="form-select">
                <option value="">All grades</option>
                <?php foreach ($validGrades as $g): ?>
                    <option value="<?= e($g) ?>" <?= $grade === $g ? 'selected' : '' ?>>
                        <?= e($g) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ($form === 'SF2'): ?>
            <div class="col-md-3">
                <label class="form-label">Month</label>
                <input class="form-control" type="month" name="month" value="<?= e($month) ?>">
            </div>
        <?php endif; ?>

        <div class="col-md-1 d-flex align-items-end">
            <button class="btn btn-primary">View</button>
        </div>
    </div>
</form>

<div class="print-layout">
    <img class="print-letterhead" src="../assets/letterhead.png" alt="ELTNHS letterhead">
    <div class="print-content">
<div class="card p-3">
    <h5><?= e($titles[$form]) ?></h5>
    <p class="text-muted">
        School Year: <?= e($selectedYearName) ?>
        <?= $form === 'SF2' ? ' · Month: ' . e($month) : '' ?>
        · <?= count($rows) ?> record(s)
    </p>

    <?php if ($form === 'SF2'): ?>
        <div class="alert alert-warning">
            This is a <strong>subject-attendance detail preview</strong>, not a certified SF2. One learner may have multiple entries on the same day. The database does not yet contain a verified daily consolidated attendance status or separate dropout-reason field. Do not treat counts of these rows as official daily attendance totals.
        </div>
    <?php elseif ($form === 'SF5'): ?>
        <div class="alert alert-info">
            Promotion results below use the stored final_result only. Blank means no final result has been recorded; no automatic pass/fail decision is made.
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            School Register preview: officially enrolled learners only. Validate against the school's required SF1 template before official submission.
        </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-sm table-bordered">
            <thead>
                <tr>
                    <?php foreach ($headersByForm[$form] as $h): ?>
                        <th><?= e($h) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <?php foreach ($keysByForm[$form] as $k): ?>
                            <td><?= e((string)($r[$k] ?? '')) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="10" class="text-muted text-center">No records found for the selected filters.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
