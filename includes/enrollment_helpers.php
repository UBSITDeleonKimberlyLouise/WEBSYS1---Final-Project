<?php

const ENROLLMENT_GRADES = ['Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12'];

const GUIDANCE_INTERVIEW_CATEGORIES = ['Incoming', 'Transferee'];

function guidanceStatusFor(string $category): string
{
    return in_array($category, GUIDANCE_INTERVIEW_CATEGORIES, true) ? 'Pending' : 'Not Required';
}

function enrollmentCurrentYear(PDO $pdo): ?array
{
    $year = $pdo->query(
        "SELECT school_year_id, school_year_name FROM school_years
         WHERE year_status = 'Current' ORDER BY school_year_id DESC LIMIT 1"
    )->fetch(PDO::FETCH_ASSOC);

    return $year ?: null;
}

function enrollmentGradeAfter(string $grade): ?string
{
    $index = array_search($grade, ENROLLMENT_GRADES, true);
    return $index === false ? null : (ENROLLMENT_GRADES[$index + 1] ?? null);
}

function enrollmentGradeFromCompleted(string $text): ?string
{
    if (!preg_match('/(\d{1,2})/', $text, $m)) {
        return null;
    }
    $next = (int)$m[1] + 1;
    return $next >= 7 && $next <= 12 ? 'Grade ' . $next : null;
}

function prospectiveEnrollees(PDO $pdo, int $yearId, ?string $grade = null): array
{
    if (!$yearId) {
        return [];
    }

    $q = $pdo->prepare(
        "SELECT s.student_lrn, s.last_name, s.first_name, s.middle_name, s.extension_name, s.sex,
                pe.grade_level AS last_grade, pe.final_result AS last_result, psy.school_year_name AS last_year,
                app.enrollment_category AS app_category, app.application_data,
                (SELECT r.request_status FROM reenrollment_requests r
                 WHERE r.student_lrn = s.student_lrn AND r.school_year_id = ? LIMIT 1) AS reenroll_status
         FROM students s
         LEFT JOIN enrollments pe ON pe.enrollment_id = (
             SELECT e.enrollment_id FROM enrollments e
             WHERE e.student_lrn = s.student_lrn AND e.school_year_id <> ?
               AND e.enrollment_status NOT IN ('Rejected')
             ORDER BY e.school_year_id DESC, e.enrollment_id DESC LIMIT 1
         )
         LEFT JOIN school_years psy ON psy.school_year_id = pe.school_year_id
         LEFT JOIN student_registration_applications app ON app.application_id = (
             SELECT a.application_id FROM student_registration_applications a
             WHERE a.student_lrn = s.student_lrn AND a.application_status = 'Approved'
             ORDER BY a.reviewed_at DESC, a.application_id DESC LIMIT 1
         )
         WHERE s.student_status = 'Active'
           AND NOT EXISTS (SELECT 1 FROM enrollments ce WHERE ce.student_lrn = s.student_lrn AND ce.school_year_id = ?)
         ORDER BY s.last_name, s.first_name"
    );
    $q->execute([$yearId, $yearId, $yearId]);

    $list = [];

    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ($row['last_grade']) {
            $repeat = in_array($row['last_result'], ['Failed', 'INC', 'DRP/Dropped'], true);
            if ($row['last_grade'] === 'Grade 12' && !$repeat) {
                continue;
            }
            $row['expected_grade'] = $repeat ? $row['last_grade'] : enrollmentGradeAfter($row['last_grade']);
            $row['category'] = 'Returning';
            $row['basis'] = $row['last_grade'] . ' · ' . ($row['last_result'] ?: 'result not finalized') . ' (' . $row['last_year'] . ')';
        } else {
            $data = json_decode((string)$row['application_data'], true) ?: [];
            $completed = trim((string)($data['last_grade_completed'] ?? ''));
            $row['expected_grade'] = $completed !== '' ? enrollmentGradeFromCompleted($completed) : null;
            $row['category'] = $row['app_category'] ?: 'Incoming';
            $row['basis'] = $completed !== '' ? 'Completed ' . $completed . ' (registration)' : 'No previous grade on record';
        }

        $row['name'] = trim($row['last_name'] . ', ' . $row['first_name'] . ' ' . ($row['extension_name'] ?? '') . ' ' . ($row['middle_name'] ?? ''));
        $row['guidance_required'] = in_array($row['category'], GUIDANCE_INTERVIEW_CATEGORIES, true);

        if ($grade === null || $row['expected_grade'] === $grade) {
            unset($row['application_data']);
            $list[] = $row;
        }
    }

    return $list;
}

const SHS_GRADES = ['Grade 11', 'Grade 12'];
const SHS_TRACKS = ['Academic', 'TechPro'];
const SECTION_SEAT_STATUSES = ['Officially Enrolled', 'Pending', 'Temporarily Enrolled'];

function enrollmentDocumentDefaults(string $category): array
{
    return [
        ['PSA Birth Certificate', 1],
        ['SF9 / Report Card', 1],
        ['Certificate of Good Moral Character', $category === 'Returning' ? 0 : 1],
        ['Certificate of Transfer / Form 137', $category === 'Transferee' ? 1 : 0],
        ['2x2 ID Picture', 0],
    ];
}

function validateGradePlacement(string $grade, ?string $track, string $category): ?string
{
    if (!in_array($grade, ENROLLMENT_GRADES, true)) {
        throw new InvalidArgumentException('Choose a valid grade level.');
    }
    if (!in_array($category, ['Incoming', 'Returning', 'Transferee', 'Balik-Aral'], true)) {
        throw new InvalidArgumentException('Choose a valid enrollment category.');
    }
    if (!in_array($grade, SHS_GRADES, true)) {
        return null;
    }
    if (!in_array($track, SHS_TRACKS, true)) {
        throw new InvalidArgumentException('Choose the SHS track (Academic or TechPro) for Grades 11 and 12.');
    }

    return $track;
}

function assignGradeLevel(PDO $pdo, string $lrn, int $yearId, string $grade, ?string $track, string $category, int $operator): int
{
    $track = validateGradePlacement($grade, $track, $category);

    $q = $pdo->prepare("SELECT student_status FROM students WHERE student_lrn = ? FOR UPDATE");
    $q->execute([$lrn]);
    $status = $q->fetchColumn();
    if ($status === false) {
        throw new InvalidArgumentException('This LRN has no approved student profile yet.');
    }
    if ($status !== 'Active') {
        throw new InvalidArgumentException('Only active students can be enrolled.');
    }

    $q = $pdo->prepare('SELECT enrollment_id FROM enrollments WHERE student_lrn = ? AND school_year_id = ?');
    $q->execute([$lrn, $yearId]);
    if ($q->fetchColumn()) {
        throw new InvalidArgumentException('This learner already has a grade level for the current school year.');
    }

    $guidance = guidanceStatusFor($category);
    $pdo->prepare(
        "INSERT INTO enrollments (student_lrn, school_year_id, grade_level, enrollment_category, shs_track, section_id,
                                  enrollment_date, enrollment_status, guidance_assessment_status, guidance_approval_status, processed_by)
         VALUES (?, ?, ?, ?, ?, NULL, CURDATE(), 'Pending', ?, ?, ?)"
    )->execute([$lrn, $yearId, $grade, $category, $track, $guidance, $guidance, $operator]);
    $enrollmentId = (int)$pdo->lastInsertId();

    $doc = $pdo->prepare('INSERT INTO enrollment_documents (enrollment_id, document_name, is_required) VALUES (?, ?, ?)');
    foreach (enrollmentDocumentDefaults($category) as [$name, $required]) {
        $doc->execute([$enrollmentId, $name, $required]);
    }

    $pdo->prepare(
        "UPDATE reenrollment_requests SET request_status = 'Approved', reviewed_by = ?, reviewed_at = NOW(),
                review_notes = COALESCE(review_notes, 'Grade level assigned')
         WHERE student_lrn = ? AND school_year_id = ? AND request_status = 'Pending'"
    )->execute([$operator, $lrn, $yearId]);

    return $enrollmentId;
}

function awaitingSectioning(PDO $pdo, int $yearId, ?string $grade = null, ?string $track = null): array
{
    if (!$yearId) {
        return [];
    }

    $sql = "SELECT e.enrollment_id, e.student_lrn, e.grade_level, e.shs_track, e.enrollment_category, e.guidance_assessment_status,
                   s.last_name, s.first_name, s.middle_name, s.extension_name, s.sex
            FROM enrollments e
            JOIN students s ON s.student_lrn = e.student_lrn
            WHERE e.school_year_id = ? AND e.section_id IS NULL AND e.enrollment_status = 'Pending'";
    $args = [$yearId];

    if ($grade !== null) {
        $sql .= ' AND e.grade_level = ?';
        $args[] = $grade;
    }
    if ($track !== null) {
        $sql .= ' AND e.shs_track = ?';
        $args[] = $track;
    }

    $q = $pdo->prepare($sql . ' ORDER BY e.grade_level, e.shs_track, s.sex, s.last_name, s.first_name');
    $q->execute($args);

    return array_map(static function (array $row): array {
        $row['name'] = trim($row['last_name'] . ', ' . $row['first_name'] . ' ' . ($row['extension_name'] ?? '') . ' ' . ($row['middle_name'] ?? ''));
        return $row;
    }, $q->fetchAll(PDO::FETCH_ASSOC));
}

function sectionSeatsTaken(PDO $pdo, int $sectionId): int
{
    $q = $pdo->prepare(
        "SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND enrollment_status IN ('Officially Enrolled', 'Pending', 'Temporarily Enrolled')"
    );
    $q->execute([$sectionId]);

    return (int)$q->fetchColumn();
}
