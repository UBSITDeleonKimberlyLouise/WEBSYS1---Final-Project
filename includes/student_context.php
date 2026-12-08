<?php
require_once __DIR__ . '/grade_helpers.php';

function currentStudent(PDO $pdo): array
{
    $q = $pdo->prepare('SELECT * FROM students WHERE user_id = ?');
    $q->execute([$_SESSION['user_id']]);
    $student = $q->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        http_response_code(404);
        exit('Your student profile is not linked to this account. Please contact the Registrar.');
    }

    return $student;
}

function currentEnrollment(PDO $pdo, string $lrn): ?array
{
    $q = $pdo->prepare(
        "SELECT e.*, sy.school_year_name, cs.section_name
         FROM enrollments e
         JOIN school_years sy ON sy.school_year_id = e.school_year_id
         LEFT JOIN class_sections cs ON cs.section_id = e.section_id
         WHERE e.student_lrn = ? AND sy.year_status = 'Current'
         ORDER BY e.enrollment_id DESC
         LIMIT 1"
    );
    $q->execute([$lrn]);

    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function isEnrolledInClass(?array $enrollment): bool
{
    return $enrollment !== null
        && !empty($enrollment['section_id'])
        && in_array($enrollment['enrollment_status'], ['Officially Enrolled', 'Temporarily Enrolled', 'Completed'], true);
}

function enrollmentLabel(array $enrollment): string
{
    return $enrollment['school_year_name'] . ' · ' . $enrollment['grade_level'] . ' · '
        . ($enrollment['section_name'] ?: 'No section yet');
}

function learnerSubjectsSql(): string
{
    return '(NOT EXISTS (SELECT 1 FROM student_electives x WHERE x.section_subject_id = ss.section_subject_id)
             OR EXISTS (SELECT 1 FROM student_electives se WHERE se.section_subject_id = ss.section_subject_id AND se.enrollment_id = ?))';
}

function learnerGrades(PDO $pdo, int $enrollmentId, int $sectionId): array
{
    $q = $pdo->prepare(
        'SELECT ss.section_subject_id, s.subject_name, g.grading_period, g.grade_value, g.result_status
         FROM section_subjects ss
         JOIN subjects s ON s.subject_id = ss.subject_id
         LEFT JOIN grades g ON g.section_subject_id = ss.section_subject_id AND g.enrollment_id = ?
         WHERE ss.section_id = ? AND ' . learnerSubjectsSql() . '
         ORDER BY s.subject_name, ss.section_subject_id'
    );
    $q->execute([$enrollmentId, $sectionId, $enrollmentId]);

    $subjects = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id = (int)$row['section_subject_id'];
        $subjects[$id] ??= ['name' => $row['subject_name'], 'terms' => [], 'status' => []];

        $term = normalizePeriod($row['grading_period']);
        if ($term !== null) {
            $subjects[$id]['terms'][$term] = $row['grade_value'];
            $subjects[$id]['status'][$term] = $row['result_status'];
        }
    }

    foreach ($subjects as &$subject) {
        $subject['final'] = finalGrade($subject['terms']);
    }
    unset($subject);

    return $subjects;
}

function termCell(array $subject, string $term): string
{
    $value = $subject['terms'][$term] ?? null;
    if ($value !== null && $value !== '') {
        return number_format((float)$value, 2);
    }

    return $subject['status'][$term] ?? '—';
}

function requiredDocuments(PDO $pdo, ?array $enrollment): array
{
    if ($enrollment) {
        $q = $pdo->prepare(
            "SELECT document_name FROM enrollment_documents
             WHERE enrollment_id = ? AND is_required = 1 AND verification_status <> 'Not Required'"
        );
        $q->execute([$enrollment['enrollment_id']]);
        $names = $q->fetchAll(PDO::FETCH_COLUMN);
        if ($names) {
            return $names;
        }
    }

    return ['SF9 / Report Card', 'PSA Birth Certificate'];
}

function filesByName(array $files): array
{
    return array_column($files, null, 'document_name');
}

function outstandingDocuments(array $required, array $filesByName): array
{
    return array_values(array_filter(
        $required,
        static fn($name) => ($filesByName[$name]['verification_status'] ?? '') !== 'Accepted'
    ));
}
