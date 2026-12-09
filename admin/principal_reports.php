<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/school_info.php';

requireRole(['System Administrator', 'School Head', 'Teacher Adviser']);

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
    'STATS' => [
        'title'       => 'Enrollment Statistics',
        'description' => 'Enrollment counts per grade level by status, sex and enrollment category (incoming, returning, transferee, Balik-Aral).',
        'lis'         => false,
    ],
    'POP' => [
        'title'       => 'Student Population',
        'description' => 'Enrolled learners per grade level and section, by sex, with IP and 4Ps counts.',
        'lis'         => false,
    ],
    'SCHOLAR' => [
        'title'       => 'Scholarship Beneficiaries',
        'description' => 'List of enrolled learners tagged as 4Ps beneficiaries for the school year.',
        'lis'         => false,
    ],
    'RENEW' => [
        'title'       => 'Scholarship Renewal Monitoring',
        'description' => 'Beneficiaries from the previous school year and whether they have enrolled again this school year.',
        'lis'         => false,
    ],
];

const IN_PROCESS_STATUSES = ['Pending', 'Incomplete Requirements', 'For Verification', 'For Guidance Approval'];
const ENROLLED_STATUSES = ['Officially Enrolled', 'Temporarily Enrolled', 'Completed'];

function sqlList(array $values): string
{
    return implode(', ', array_map(static fn($v) => "'" . $v . "'", $values));
}

function totalRow(array $rows, array $sumKeys, array $labels): array
{
    $total = $labels + ['_total' => true];
    foreach ($sumKeys as $key) {
        $total[$key] = array_sum(array_map(static fn($r) => (int)($r[$key] ?? 0), $rows));
    }
    return $total;
}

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
    $yearId = 0;
    foreach ($years as $year) {
        if ($year['year_status'] === 'Current') {
            $yearId = (int)$year['school_year_id'];
        }
    }
    if (!$yearId && $years) {
        $yearId = (int)$years[0]['school_year_id'];
    }
}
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
    } elseif ($form === 'STATS') {
        $inProcess = sqlList(IN_PROCESS_STATUSES);
        $enrolled  = sqlList(['Officially Enrolled', 'Temporarily Enrolled', 'Completed']);
        $stmt = $pdo->prepare(
            "SELECT e.grade_level,
                    SUM(e.enrollment_status IN ({$inProcess})) AS in_process,
                    SUM(e.enrollment_status = 'Temporarily Enrolled') AS temporary,
                    SUM(e.enrollment_status IN ('Officially Enrolled', 'Completed')) AS official,
                    SUM(e.enrollment_status IN ({$enrolled}) AND s.sex = 'Male') AS male,
                    SUM(e.enrollment_status IN ({$enrolled}) AND s.sex = 'Female') AS female,
                    SUM(e.enrollment_status IN ({$enrolled})) AS enrolled_total,
                    SUM(e.enrollment_status IN ({$enrolled}) AND e.enrollment_category = 'Incoming') AS incoming,
                    SUM(e.enrollment_status IN ({$enrolled}) AND e.enrollment_category = 'Returning') AS returning_learners,
                    SUM(e.enrollment_status IN ({$enrolled}) AND e.enrollment_category = 'Transferee') AS transferee,
                    SUM(e.enrollment_status IN ({$enrolled}) AND e.enrollment_category = 'Balik-Aral') AS balik_aral,
                    SUM(e.enrollment_status = 'Withdrawn') AS withdrawn,
                    SUM(e.enrollment_status = 'Rejected') AS rejected
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             {$condition}
             GROUP BY e.grade_level
             ORDER BY e.grade_level + 0"
        );
        $stmt->execute($params);
    } elseif ($form === 'POP') {
        $enrolled = sqlList(ENROLLED_STATUSES);
        $stmt = $pdo->prepare(
            "SELECT e.grade_level, COALESCE(cs.section_name, 'Not yet sectioned') AS section_name,
                    SUM(s.sex = 'Male') AS male, SUM(s.sex = 'Female') AS female, COUNT(*) AS total,
                    SUM(s.is_ip_member = 1) AS ip_members, SUM(s.is_4ps_beneficiary = 1) AS beneficiaries
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             {$condition} AND e.enrollment_status IN ({$enrolled})
             GROUP BY e.grade_level, cs.section_name
             ORDER BY e.grade_level + 0, cs.section_name IS NULL, cs.section_name"
        );
        $stmt->execute($params);
    } elseif ($form === 'SCHOLAR') {
        $enrolled = sqlList(array_merge(ENROLLED_STATUSES, IN_PROCESS_STATUSES));
        $stmt = $pdo->prepare(
            "SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name, IF(s.middle_name IS NULL OR s.middle_name = '', '', CONCAT(' ', LEFT(s.middle_name, 1), '.'))) AS learner,
                    s.sex, e.grade_level, COALESCE(cs.section_name, 'Not yet sectioned') AS section_name,
                    e.enrollment_status, s.parent_guardian_name, s.parent_guardian_contact
             FROM enrollments e
             JOIN students s ON s.student_lrn = e.student_lrn
             LEFT JOIN class_sections cs ON cs.section_id = e.section_id
             {$condition} AND s.is_4ps_beneficiary = 1 AND e.enrollment_status IN ({$enrolled})
             ORDER BY e.grade_level + 0, cs.section_name, s.last_name, s.first_name"
        );
        $stmt->execute($params);
    } elseif ($form === 'RENEW') {
        $q = $pdo->prepare(
            'SELECT school_year_id, school_year_name FROM school_years
             WHERE school_year_name < ? ORDER BY school_year_name DESC LIMIT 1'
        );
        $q->execute([$selectedYear['school_year_name']]);
        $previousYear = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$previousYear) {
            $notice = 'There is no earlier school year to compare with ' . $selectedYear['school_year_name'] . '.';
            $stmt = null;
        } else {
            $gradeFilter = $grade !== '' ? ' AND p.grade_level = ?' : '';
            $stmt = $pdo->prepare(
                "SELECT s.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS learner, s.sex,
                        p.grade_level AS previous_grade, COALESCE(p.final_result, p.enrollment_status) AS previous_result,
                        c.grade_level AS current_grade, c.enrollment_status AS current_status, s.student_status,
                        CASE
                            WHEN c.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled', 'Completed') THEN 'Renewed — enrolled'
                            WHEN c.enrollment_status IN (" . sqlList(IN_PROCESS_STATUSES) . ") THEN 'Enrollment in process'
                            WHEN s.student_status = 'Graduated' OR (p.grade_level = 'Grade 12' AND p.final_result = 'Passed') THEN 'Graduated'
                            WHEN s.student_status = 'Transferred' THEN 'Transferred out'
                            WHEN s.student_status = 'Dropped' THEN 'Dropped out'
                            ELSE 'Not yet enrolled'
                        END AS monitoring
                 FROM enrollments p
                 JOIN students s ON s.student_lrn = p.student_lrn
                 LEFT JOIN enrollments c ON c.student_lrn = p.student_lrn AND c.school_year_id = ?
                      AND c.enrollment_status NOT IN ('Rejected', 'Withdrawn')
                 WHERE p.school_year_id = ? AND s.is_4ps_beneficiary = 1
                   AND p.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled', 'Completed', 'Withdrawn'){$gradeFilter}
                 ORDER BY FIELD(monitoring, 'Not yet enrolled', 'Enrollment in process', 'Renewed — enrolled', 'Transferred out', 'Dropped out', 'Graduated'),
                          p.grade_level + 0, s.last_name, s.first_name"
            );
            $stmt->execute(array_merge([$yearId, (int)$previousYear['school_year_id']], $grade !== '' ? [$grade] : []));
        }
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
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    if ($form === 'STATS' && $rows) {
        $rows[] = totalRow($rows, ['in_process', 'temporary', 'official', 'male', 'female', 'enrolled_total', 'incoming', 'returning_learners', 'transferee', 'balik_aral', 'withdrawn', 'rejected'], ['grade_level' => 'TOTAL']);
    } elseif ($form === 'POP' && $rows) {
        $withSubtotals = [];
        foreach (array_unique(array_column($rows, 'grade_level')) as $g) {
            $inGrade = array_values(array_filter($rows, static fn($r) => $r['grade_level'] === $g));
            array_push($withSubtotals, ...$inGrade);
            $withSubtotals[] = totalRow($inGrade, ['male', 'female', 'total', 'ip_members', 'beneficiaries'], ['grade_level' => $g, 'section_name' => 'Subtotal']);
        }
        $withSubtotals[] = totalRow($rows, ['male', 'female', 'total', 'ip_members', 'beneficiaries'], ['grade_level' => 'TOTAL', 'section_name' => '']);
        $rows = $withSubtotals;
    }

    if ($form === 'RENEW' && $rows) {
        $renewalSummary = array_count_values(array_column($rows, 'monitoring'));
    }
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
    'STATS' => [
        'grade_level' => 'Grade', 'in_process' => 'In Process', 'temporary' => 'Temporarily Enrolled',
        'official' => 'Officially Enrolled', 'male' => 'Male', 'female' => 'Female', 'enrolled_total' => 'Total Enrolled',
        'incoming' => 'Incoming', 'returning_learners' => 'Returning', 'transferee' => 'Transferee', 'balik_aral' => 'Balik-Aral',
        'withdrawn' => 'Withdrawn', 'rejected' => 'Rejected',
    ],
    'POP' => [
        'grade_level' => 'Grade', 'section_name' => 'Section', 'male' => 'Male', 'female' => 'Female',
        'total' => 'Total', 'ip_members' => 'IP Members', 'beneficiaries' => '4Ps Beneficiaries',
    ],
    'SCHOLAR' => [
        'student_lrn' => 'LRN', 'learner' => 'Learner', 'sex' => 'Sex', 'grade_level' => 'Grade',
        'section_name' => 'Section', 'enrollment_status' => 'Enrollment Status',
        'parent_guardian_name' => 'Parent/Guardian', 'parent_guardian_contact' => 'Contact',
    ],
    'RENEW' => [
        'student_lrn' => 'LRN', 'learner' => 'Learner', 'sex' => 'Sex', 'previous_grade' => 'Last Year Grade',
        'previous_result' => 'Last Year Result', 'current_grade' => 'This Year Grade',
        'current_status' => 'This Year Status', 'monitoring' => 'Renewal Status',
    ],
];

$renewalSummary = $renewalSummary ?? [];
$previousYear = $previousYear ?? null;
$monitoringBadges = [
    'Renewed — enrolled'    => 'success',
    'Enrollment in process' => 'info',
    'Not yet enrolled'      => 'warning',
    'Transferred out'       => 'secondary',
    'Dropped out'           => 'danger',
    'Graduated'             => 'primary',
];

$dayLetters = [1 => 'M', 2 => 'T', 3 => 'W', 4 => 'TH', 5 => 'F', 6 => 'SA', 7 => 'SU'];

function fmt($value, int $decimals = 0): string
{
    return $value === null ? '—' : number_format((float)$value, $decimals);
}

$reportUrl = static function (array $params): string {
    return 'principal_reports.php?' . http_build_query($params);
};

require 'includes/header.php';
?>

<style>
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
                : 'Generate school forms, enrollment and scholarship reports from the records encoded in the portal. SF 1, SF 5 and SF 6 are submitted through LIS.' ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($form && !$isAdviser): ?>
            <a class="btn btn-outline-secondary" href="principal_reports.php">All reports</a>
        <?php endif; ?>
        <?php if ($generated && ($rows || $sf2)): ?>
            <?php printButton('Print', 'btn btn-primary'); ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($form === ''): ?>
    <?php foreach (['School Forms' => ['SF2', 'SF4', 'SF1', 'SF5'], 'Enrollment and Scholarship Reports' => ['STATS', 'POP', 'SCHOLAR', 'RENEW']] as $groupLabel => $groupKeys): ?>
    <h2 class="h5 mt-3 mb-2"><?= e($groupLabel) ?></h2>
    <div class="row g-3">
        <?php foreach (array_intersect_key($reports, array_flip($groupKeys)) as $key => $report): ?>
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
                            Open <?= e(str_starts_with($key, 'SF') ? $key : 'report') ?>
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if ($groupKeys[0] === 'STATS'): ?>
            <div class="col-md-6">
                <div class="card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <h5 class="mb-1">Registration Applications</h5>
                        <span class="badge text-bg-success">Generated here</span>
                    </div>
                    <p class="text-muted small flex-grow-1">Total applicants, pending reviews, approved and rejected applications, for all grades and per grade level.</p>
                    <div><a class="btn btn-sm btn-primary" href="../registrar/enrollment_reports.php">Open report</a></div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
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

    <?php if (in_array($form, ['SCHOLAR', 'RENEW'], true)): ?>
        <div class="alert alert-info no-print">
            Beneficiaries are learners tagged as 4Ps in their student record. Renewal requirements and other scholarship
            programs will be added once the scholarship instructions are released.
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
                <?= $form === 'RENEW' && $previousYear ? ' · compared with ' . e($previousYear['school_year_name']) : '' ?>
                <?php if (!in_array($form, ['STATS', 'POP'], true)): ?>· <?= count($rows) ?> record(s)<?php endif; ?>
            </p>

            <?php if ($renewalSummary): ?>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <?php foreach ($monitoringBadges as $label => $color): ?>
                        <?php if (!empty($renewalSummary[$label])): ?>
                            <span class="badge text-bg-<?= $color ?> fs-6 fw-normal"><?= e($label) ?>: <?= (int)$renewalSummary[$label] ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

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
                            <tr class="<?= !empty($r['_total']) ? 'table-light fw-bold' : '' ?>">
                                <?php foreach (array_keys($columns[$form]) as $k): ?>
                                    <?php if ($k === 'monitoring'): ?>
                                        <td><span class="badge text-bg-<?= $monitoringBadges[$r[$k]] ?? 'secondary' ?>"><?= e($r[$k]) ?></span></td>
                                    <?php else: ?>
                                        <td><?= e((string)($r[$k] ?? '—')) ?></td>
                                    <?php endif; ?>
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
