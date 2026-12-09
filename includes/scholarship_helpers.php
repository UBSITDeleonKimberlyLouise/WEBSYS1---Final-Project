<?php

require_once __DIR__ . '/notify.php';
require_once __DIR__ . '/grade_helpers.php';

const SCHOLARSHIP_GRADES = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];
const SCHOLARSHIP_OPEN_APPLICATION = ['Pending', 'For Verification', 'Verified', 'Submitted to Provider'];

function scholarshipCurrentEnrollment(PDO $pdo, string $lrn): ?array
{
    $q = $pdo->prepare(
        "SELECT e.enrollment_id, e.grade_level, e.enrollment_status, sy.school_year_id, sy.school_year_name
         FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.student_lrn = ? AND sy.year_status = 'Current' AND e.enrollment_status NOT IN ('Rejected', 'Withdrawn')
         ORDER BY e.enrollment_id DESC LIMIT 1"
    );
    $q->execute([$lrn]);

    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function enrollmentGeneralAverage(PDO $pdo, int $enrollmentId): ?float
{
    $q = $pdo->prepare(
        'SELECT ss.subject_id, g.grading_period, g.grade_value
         FROM grades g JOIN section_subjects ss ON ss.section_subject_id = g.section_subject_id
         WHERE g.enrollment_id = ?'
    );
    $q->execute([$enrollmentId]);

    $subjects = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $subjects[$g['subject_id']][normalizePeriod($g['grading_period'])] = is_numeric($g['grade_value']) ? (float)$g['grade_value'] : null;
    }
    $finals = array_map('finalGrade', $subjects);

    return generalAverage(array_values($finals));
}

function latestCompletedResult(PDO $pdo, string $lrn): ?array
{
    $q = $pdo->prepare(
        "SELECT e.enrollment_id, e.grade_level, e.final_result, sy.school_year_name
         FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.student_lrn = ? AND sy.year_status = 'Completed' AND e.enrollment_status IN ('Completed', 'Officially Enrolled', 'Temporarily Enrolled')
         ORDER BY sy.school_year_name DESC, e.enrollment_id DESC LIMIT 1"
    );
    $q->execute([$lrn]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    $row['average'] = enrollmentGeneralAverage($pdo, (int)$row['enrollment_id']);

    return $row;
}

function programEligibleGrades(array $program): array
{
    return array_values(array_intersect(SCHOLARSHIP_GRADES, array_map('trim', explode(',', (string)($program['eligible_grades'] ?? '')))));
}

function programSlotsLeft(PDO $pdo, array $program): ?int
{
    if ($program['available_slots'] === null || $program['available_slots'] === '') {
        return null;
    }
    $q = $pdo->prepare(
        'SELECT COUNT(*) FROM scholarship_awards aw JOIN scholarship_applications ap ON ap.application_id = aw.application_id WHERE ap.program_id = ?'
    );
    $q->execute([(int)$program['program_id']]);

    return max(0, (int)$program['available_slots'] - (int)$q->fetchColumn());
}

function programIsOpen(array $program, ?string $today = null): bool
{
    $today = $today ?? date('Y-m-d');

    return $program['program_status'] === 'Published'
        && (!$program['application_start'] || $program['application_start'] <= $today)
        && (!$program['application_deadline'] || $program['application_deadline'] >= $today);
}

function programCriteriaSummary(array $program): array
{
    $lines = [];
    $grades = programEligibleGrades($program);
    $lines[] = $grades ? 'Grade level: ' . implode(', ', $grades) : 'Grade level: any';
    if ($program['min_general_average'] !== null && $program['min_general_average'] !== '') {
        $lines[] = 'General average of at least ' . number_format((float)$program['min_general_average'], 2) . ' in the last school year';
    }
    if ((int)($program['requires_4ps'] ?? 0)) {
        $lines[] = 'For 4Ps beneficiaries only';
    }
    $lines[] = 'Officially enrolled this school year';

    return $lines;
}

function applicationEligibility(PDO $pdo, string $lrn, array $program): array
{
    $reasons = [];

    $q = $pdo->prepare('SELECT student_status, is_4ps_beneficiary FROM students WHERE student_lrn = ?');
    $q->execute([$lrn]);
    $student = $q->fetch(PDO::FETCH_ASSOC);
    if (!$student || $student['student_status'] !== 'Active') {
        $reasons[] = 'Your student record is not active.';
    }

    $current = scholarshipCurrentEnrollment($pdo, $lrn);
    if (!$current || $current['enrollment_status'] !== 'Officially Enrolled') {
        $reasons[] = 'You must be officially enrolled this school year.';
    }

    $grades = programEligibleGrades($program);
    if ($grades && (!$current || !in_array($current['grade_level'], $grades, true))) {
        $reasons[] = 'Open only to ' . implode(', ', $grades) . '.';
    }

    if ((int)($program['requires_4ps'] ?? 0) && !(int)($student['is_4ps_beneficiary'] ?? 0)) {
        $reasons[] = 'Open only to 4Ps beneficiaries.';
    }

    if ($program['min_general_average'] !== null && $program['min_general_average'] !== '') {
        $previous = latestCompletedResult($pdo, $lrn);
        if (!$previous || $previous['average'] === null) {
            $reasons[] = 'Needs a general average from a completed school year.';
        } elseif ($previous['average'] < (float)$program['min_general_average']) {
            $reasons[] = 'Needs a general average of at least ' . number_format((float)$program['min_general_average'], 2)
                . ' (yours in ' . $previous['school_year_name'] . ': ' . number_format($previous['average'], 2) . ').';
        }
    }

    if (!programIsOpen($program)) {
        $reasons[] = $program['application_deadline'] && $program['application_deadline'] < date('Y-m-d')
            ? 'The application period has ended.'
            : 'Applications are not open yet.';
    }
    if (programSlotsLeft($pdo, $program) === 0) {
        $reasons[] = 'No slots left.';
    }

    return ['eligible' => !$reasons, 'reasons' => $reasons];
}

function renewalCheck(PDO $pdo, array $award): array
{
    if (in_array($award['award_status'], ['Completed', 'Discontinued'], true)) {
        return ['status' => 'Not Applicable', 'note' => 'The scholarship is ' . strtolower($award['award_status']) . '.'];
    }

    $previous = latestCompletedResult($pdo, $award['student_lrn']);
    if (!$previous || $previous['final_result'] === null) {
        return ['status' => 'Pending', 'note' => 'Waiting for the final results of the school year.'];
    }
    if ($previous['final_result'] !== 'Passed') {
        return ['status' => 'Not Eligible', 'note' => 'Did not pass ' . $previous['school_year_name'] . ' (' . $previous['final_result'] . ').'];
    }

    $threshold = $award['renewal_min_average'] ?? $award['min_general_average'] ?? null;
    if ($threshold !== null && $threshold !== '') {
        if ($previous['average'] === null) {
            return ['status' => 'Pending', 'note' => 'The general average for ' . $previous['school_year_name'] . ' is not complete yet.'];
        }
        if ($previous['average'] < (float)$threshold) {
            return ['status' => 'Not Eligible', 'note' => 'General average ' . number_format($previous['average'], 2) . ' is below the required ' . number_format((float)$threshold, 2) . '.'];
        }
    }

    $current = scholarshipCurrentEnrollment($pdo, $award['student_lrn']);
    if (!$current || !in_array($current['enrollment_status'], ['Temporarily Enrolled', 'Officially Enrolled'], true)) {
        return ['status' => 'Pending', 'note' => 'Passed ' . $previous['school_year_name'] . '. Becomes eligible once enrolled for the current school year.'];
    }

    return ['status' => 'Eligible', 'note' => 'Passed ' . $previous['school_year_name']
        . ($previous['average'] !== null ? ' with a general average of ' . number_format($previous['average'], 2) : '')
        . ' and enrolled for ' . $current['school_year_name'] . '.'];
}

function awardRows(PDO $pdo, ?int $awardId = null, ?string $lrn = null): array
{
    $sql = "SELECT aw.*, ap.student_lrn, ap.program_id, p.program_name, p.min_general_average, p.renewal_min_average,
                   s.first_name, s.last_name, s.user_id
            FROM scholarship_awards aw
            JOIN scholarship_applications ap ON ap.application_id = aw.application_id
            JOIN scholarship_programs p ON p.program_id = ap.program_id
            JOIN students s ON s.student_lrn = ap.student_lrn
            WHERE 1 = 1";
    $params = [];
    if ($awardId) {
        $sql .= ' AND aw.award_id = ?';
        $params[] = $awardId;
    }
    if ($lrn) {
        $sql .= ' AND ap.student_lrn = ?';
        $params[] = $lrn;
    }
    $q = $pdo->prepare($sql . ' ORDER BY aw.award_id DESC');
    $q->execute($params);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function refreshRenewals(PDO $pdo, ?int $awardId = null, ?string $lrn = null): array
{
    $changed = ['Eligible' => 0, 'Not Eligible' => 0, 'Pending' => 0, 'Not Applicable' => 0];
    $update = $pdo->prepare('UPDATE scholarship_awards SET renewal_eligibility = ?, renewal_note = ?, renewal_checked_at = NOW() WHERE award_id = ?');

    foreach (awardRows($pdo, $awardId, $lrn) as $award) {
        $check = renewalCheck($pdo, $award);
        $update->execute([$check['status'], mb_substr($check['note'], 0, 255), $award['award_id']]);
        if ($check['status'] === $award['renewal_eligibility']) {
            continue;
        }
        $changed[$check['status']]++;

        if ($check['status'] === 'Eligible') {
            notifyStudent($pdo, $award['student_lrn'], 'Eligible for scholarship renewal',
                'You are eligible to renew your ' . $award['program_name'] . ' scholarship. ' . $check['note']
                . ' The Scholarship Coordinator will contact you about the renewal steps.',
                '../students/student_scholarships.php');
        } elseif ($check['status'] === 'Not Eligible') {
            notifyStudent($pdo, $award['student_lrn'], 'Not eligible for scholarship renewal',
                'Your ' . $award['program_name'] . ' scholarship cannot be renewed: ' . $check['note']
                . ' Visit the Scholarship Coordinator if you have questions.',
                '../students/student_scholarships.php');
        }
    }

    return $changed;
}

function openPrograms(PDO $pdo): array
{
    $programs = $pdo->query(
        "SELECT p.*, pr.provider_name FROM scholarship_programs p
         JOIN scholarship_providers pr ON pr.provider_id = p.provider_id
         WHERE p.program_status = 'Published' AND p.application_method = 'School Managed'"
    )->fetchAll(PDO::FETCH_ASSOC);

    return array_values(array_filter($programs, static fn($p) => programIsOpen($p)));
}

function hasApplied(PDO $pdo, string $lrn, int $programId): bool
{
    $q = $pdo->prepare('SELECT 1 FROM scholarship_applications WHERE program_id = ? AND student_lrn = ?');
    $q->execute([$programId, $lrn]);

    return (bool)$q->fetchColumn();
}

function eligibilityNotice(PDO $pdo, string $lrn, array $program): void
{
    notifyStudent($pdo, $lrn, 'You can apply for ' . mb_substr($program['program_name'], 0, 120),
        'You are eligible to apply for the ' . $program['program_name'] . ' scholarship'
        . ($program['application_deadline'] ? '. Apply on or before ' . date('F j, Y', strtotime($program['application_deadline'])) : '') . '.',
        '../students/student_scholarships.php');
}

function notifyEligibleApplicants(PDO $pdo, array $program): int
{
    if (!programIsOpen($program) || $program['application_method'] !== 'School Managed') {
        return 0;
    }
    $students = $pdo->query(
        "SELECT DISTINCT s.student_lrn FROM students s
         JOIN enrollments e ON e.student_lrn = s.student_lrn
         JOIN school_years sy ON sy.school_year_id = e.school_year_id AND sy.year_status = 'Current'
         WHERE s.user_id IS NOT NULL AND s.student_status = 'Active' AND e.enrollment_status = 'Officially Enrolled'"
    )->fetchAll(PDO::FETCH_COLUMN);

    $sent = 0;
    foreach ($students as $lrn) {
        if (!hasApplied($pdo, $lrn, (int)$program['program_id']) && applicationEligibility($pdo, $lrn, $program)['eligible']) {
            eligibilityNotice($pdo, $lrn, $program);
            $sent++;
        }
    }

    return $sent;
}

function notifyStudentEligibility(PDO $pdo, string $lrn): void
{
    foreach (openPrograms($pdo) as $program) {
        if (!hasApplied($pdo, $lrn, (int)$program['program_id']) && applicationEligibility($pdo, $lrn, $program)['eligible']) {
            eligibilityNotice($pdo, $lrn, $program);
        }
    }
    refreshRenewals($pdo, null, $lrn);
}

function scholarshipSummary(PDO $pdo, string $lrn): array
{
    $awards = awardRows($pdo, null, $lrn);
    $eligible = [];
    foreach (openPrograms($pdo) as $program) {
        if (!hasApplied($pdo, $lrn, (int)$program['program_id']) && applicationEligibility($pdo, $lrn, $program)['eligible']) {
            $eligible[] = $program['program_name'];
        }
    }

    return ['awards' => $awards, 'eligible_programs' => $eligible];
}
