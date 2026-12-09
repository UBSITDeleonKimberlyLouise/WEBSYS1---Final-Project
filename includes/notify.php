<?php

require_once __DIR__ . '/../classes/StudentFiles.php';

function notifyUsers(PDO $pdo, array $userIds, string $title, string $message, ?string $url = null): void
{
    $userIds = array_unique(array_filter(array_map('intval', $userIds)));
    if (!$userIds) {
        return;
    }

    $title = mb_substr($title, 0, 160);
    $message = mb_substr($message, 0, 500);

    $duplicate = $pdo->prepare('SELECT 1 FROM user_notifications WHERE user_id = ? AND is_read = 0 AND title = ? AND message = ? LIMIT 1');
    $insert = $pdo->prepare(
        "INSERT INTO user_notifications (user_id, title, message, notification_type, related_url) VALUES (?, ?, ?, 'System', ?)"
    );

    foreach ($userIds as $userId) {
        $duplicate->execute([$userId, $title, $message]);
        if (!$duplicate->fetchColumn()) {
            $insert->execute([$userId, $title, $message, $url]);
        }
    }
}

function notifyRole(PDO $pdo, string $role, string $title, string $message, ?string $url = null): void
{
    $q = $pdo->prepare("SELECT user_id FROM users WHERE role = ? AND account_status = 'Active'");
    $q->execute([$role]);
    notifyUsers($pdo, $q->fetchAll(PDO::FETCH_COLUMN), $title, $message, $url);
}

function notifyStudent(PDO $pdo, string $lrn, string $title, string $message, ?string $url = null): void
{
    $q = $pdo->prepare('SELECT user_id FROM students WHERE student_lrn = ?');
    $q->execute([$lrn]);
    $userId = (int)$q->fetchColumn();
    if ($userId) {
        notifyUsers($pdo, [$userId], $title, $message, $url);
    }
}

function ensureRequirementChecklist(PDO $pdo, int $enrollmentId): void
{
    $q = $pdo->prepare('SELECT student_lrn, enrollment_category FROM enrollments WHERE enrollment_id = ?');
    $q->execute([$enrollmentId]);
    $enrollment = $q->fetch(PDO::FETCH_ASSOC);
    if (!$enrollment) {
        return;
    }

    $category = $enrollment['enrollment_category'] ?? '';
    $defaults = [
        ['PSA Birth Certificate', 1],
        ['SF9 / Report Card', 1],
        ['Certificate of Good Moral Character', $category === 'Returning' ? 0 : 1],
        ['Certificate of Transfer / Form 137', $category === 'Transferee' ? 1 : 0],
        ['2x2 ID Picture', 0],
    ];

    $exists = $pdo->prepare('SELECT COUNT(*) FROM enrollment_documents WHERE enrollment_id = ? AND document_name = ?');
    $insert = $pdo->prepare('INSERT INTO enrollment_documents (enrollment_id, document_name, is_required) VALUES (?, ?, ?)');
    foreach ($defaults as [$name, $required]) {
        $exists->execute([$enrollmentId, $name]);
        if (!$exists->fetchColumn()) {
            $insert->execute([$enrollmentId, $name, $required]);
        }
    }

    if ($category === 'Returning') {
        $reuse = $pdo->prepare(
            "UPDATE enrollment_documents d SET d.verification_status = 'Accepted'
             WHERE d.enrollment_id = ? AND d.verification_status = 'Not Submitted' AND d.verified_at IS NULL
               AND d.document_name IN (?, ?)
               AND EXISTS (SELECT 1 FROM student_files sf
                           WHERE sf.student_lrn = ? AND sf.document_name = d.document_name
                             AND sf.verification_status = 'Accepted' AND sf.file_path IS NOT NULL AND sf.file_path <> '')"
        );
        $reuse->execute(array_merge([$enrollmentId], StudentFiles::permanentTypes(), [$enrollment['student_lrn']]));
    }
}

function missingRequirements(PDO $pdo, int $enrollmentId): array
{
    ensureRequirementChecklist($pdo, $enrollmentId);

    $q = $pdo->prepare(
        "SELECT d.document_name, d.verification_status,
                (SELECT sf.verification_status FROM student_files sf
                 WHERE sf.student_lrn = e.student_lrn AND sf.document_name = d.document_name
                   AND sf.file_path IS NOT NULL AND sf.file_path <> '' LIMIT 1) AS file_status
         FROM enrollment_documents d
         JOIN enrollments e ON e.enrollment_id = d.enrollment_id
         WHERE d.enrollment_id = ? AND d.is_required = 1
         ORDER BY d.enrollment_document_id"
    );
    $q->execute([$enrollmentId]);

    $missing = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $doc) {
        if ($doc['verification_status'] === 'Accepted' && $doc['file_status'] === 'Accepted') {
            continue;
        }
        $missing[] = $doc['document_name'] . match (true) {
            $doc['file_status'] === null       => ' (not uploaded)',
            $doc['file_status'] === 'Rejected' => ' (rejected, upload again)',
            default                            => ' (waiting for verification)',
        };
    }

    return $missing;
}

function guidanceDecidesEnrollment(?string $category): bool
{
    return $category === 'Incoming';
}

function officialEnrollmentGaps(PDO $pdo, int $enrollmentId): array
{
    $q = $pdo->prepare('SELECT enrollment_category, guidance_assessment_status, section_id FROM enrollments WHERE enrollment_id = ?');
    $q->execute([$enrollmentId]);
    $enrollment = $q->fetch(PDO::FETCH_ASSOC);
    if (!$enrollment) {
        return [];
    }

    $gaps = [];
    if (empty($enrollment['section_id'])) {
        $gaps[] = 'A section from an adviser';
    }
    if (guidanceDecidesEnrollment($enrollment['enrollment_category'])) {
        if ($enrollment['guidance_assessment_status'] !== 'Passed') {
            $gaps[] = 'Guidance interview' . ($enrollment['guidance_assessment_status'] === 'Failed' ? ' (rejected by Guidance, needs follow-up)' : ' (not yet done)');
        }
        return $gaps;
    }

    return array_merge($gaps, missingRequirements($pdo, $enrollmentId));
}

function syncGuidanceEnrollment(PDO $pdo, int $enrollmentId, int $userId): ?string
{
    $q = $pdo->prepare(
        "SELECT e.enrollment_category, e.enrollment_status, e.guidance_assessment_status, e.section_id
         FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.enrollment_id = ? AND sy.year_status = 'Current' FOR UPDATE"
    );
    $q->execute([$enrollmentId]);
    $enrollment = $q->fetch(PDO::FETCH_ASSOC);
    if (!$enrollment || !guidanceDecidesEnrollment($enrollment['enrollment_category']) || empty($enrollment['section_id'])) {
        return null;
    }

    $passed = $enrollment['guidance_assessment_status'] === 'Passed';
    $target = match (true) {
        $passed && $enrollment['enrollment_status'] === 'Temporarily Enrolled'  => 'Officially Enrolled',
        !$passed && $enrollment['enrollment_status'] === 'Officially Enrolled' => 'Temporarily Enrolled',
        default => null,
    };
    if ($target === null) {
        return null;
    }

    $pdo->prepare('UPDATE enrollments SET enrollment_status = ?, processed_by = ? WHERE enrollment_id = ?')
        ->execute([$target, $userId, $enrollmentId]);
    sendEnrollmentNotices($pdo, $enrollmentId);

    return $target;
}

function scholarshipStatus(PDO $pdo, string $lrn): array
{
    $q = $pdo->prepare('SELECT is_4ps_beneficiary FROM students WHERE student_lrn = ?');
    $q->execute([$lrn]);
    if (!(int)$q->fetchColumn()) {
        return ['beneficiary' => false, 'renewal' => null, 'note' => ''];
    }

    $q = $pdo->prepare(
        "SELECT e.enrollment_status, sy.school_year_id, sy.school_year_name
         FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.student_lrn = ? AND sy.year_status = 'Current'
           AND e.enrollment_status NOT IN ('Rejected', 'Withdrawn')
         LIMIT 1"
    );
    $q->execute([$lrn]);
    $current = $q->fetch(PDO::FETCH_ASSOC) ?: null;

    $q = $pdo->prepare(
        "SELECT e.final_result, e.enrollment_status, sy.school_year_name
         FROM enrollments e JOIN school_years sy ON sy.school_year_id = e.school_year_id
         WHERE e.student_lrn = ? AND sy.year_status = 'Completed'
         ORDER BY sy.school_year_name DESC LIMIT 1"
    );
    $q->execute([$lrn]);
    $previous = $q->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$previous) {
        return ['beneficiary' => true, 'renewal' => 'New beneficiary', 'note' => 'No earlier school year to renew from.'];
    }
    if ($previous['final_result'] !== 'Passed') {
        return ['beneficiary' => true, 'renewal' => 'Not eligible', 'note' => 'The learner did not pass ' . $previous['school_year_name'] . '.'];
    }
    if (!$current || !in_array($current['enrollment_status'], ['Temporarily Enrolled', 'Officially Enrolled'], true)) {
        return ['beneficiary' => true, 'renewal' => 'Pending enrollment', 'note' => 'Eligible once enrolled for the current school year.'];
    }

    return ['beneficiary' => true, 'renewal' => 'Eligible', 'note' => 'Passed ' . $previous['school_year_name'] . ' and enrolled for ' . $current['school_year_name'] . '.'];
}

function sendEnrollmentNotices(PDO $pdo, int $enrollmentId): void
{
    $q = $pdo->prepare(
        "SELECT e.student_lrn, e.enrollment_status, e.enrollment_category, e.grade_level, cs.section_name, sy.school_year_name
         FROM enrollments e
         JOIN school_years sy ON sy.school_year_id = e.school_year_id
         LEFT JOIN class_sections cs ON cs.section_id = e.section_id
         WHERE e.enrollment_id = ? AND sy.year_status = 'Current'"
    );
    $q->execute([$enrollmentId]);
    $enrollment = $q->fetch(PDO::FETCH_ASSOC);
    if (!$enrollment) {
        return;
    }

    $lrn = $enrollment['student_lrn'];
    $place = $enrollment['grade_level'] . ($enrollment['section_name'] ? ' – ' . $enrollment['section_name'] : '');

    if ($enrollment['enrollment_status'] === 'Officially Enrolled') {
        notifyStudent($pdo, $lrn, 'You are officially enrolled',
            'You are officially enrolled in ' . $place . ' for School Year ' . $enrollment['school_year_name'] . '.',
            '../shared/dashboard.php');
    } elseif ($enrollment['enrollment_status'] === 'Temporarily Enrolled') {
        $gaps = officialEnrollmentGaps($pdo, $enrollmentId);
        $byGuidance = guidanceDecidesEnrollment($enrollment['enrollment_category']);
        notifyStudent($pdo, $lrn, $byGuidance ? 'Guidance interview needed for official enrollment' : 'Requirements needed for official enrollment',
            'You are temporarily enrolled in ' . $place . '. To be officially enrolled, complete: '
            . ($gaps ? implode('; ', $gaps) : 'the final check by the Registrar') . '.'
            . ($byGuidance ? ' Please visit the Guidance Office for your interview.' : ''),
            $byGuidance ? '../shared/dashboard.php' : '../students/student_requirements.php');
    }

    $scholarship = scholarshipStatus($pdo, $lrn);
    if ($scholarship['renewal'] === 'Eligible') {
        notifyStudent($pdo, $lrn, 'Eligible for 4Ps scholarship renewal',
            'You are eligible to renew your 4Ps scholarship for School Year ' . $enrollment['school_year_name']
            . '. Renewal steps will be announced by the school.',
            '../shared/dashboard.php');
    }
}

function notifyScholarshipApproved(PDO $pdo, string $lrn): void
{
    notifyStudent($pdo, $lrn, '4Ps scholarship approved',
        'Your 4Ps beneficiary status has been approved and recorded by the school.',
        '../shared/dashboard.php');
}
