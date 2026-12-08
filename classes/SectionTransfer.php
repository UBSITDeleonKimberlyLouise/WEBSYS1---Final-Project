<?php

class SectionTransfer
{
    private const BLOCKING_TABLES = ['student_electives', 'tle_group_members', 'tle_term_grades'];

    public static function move(PDO $pdo, int $enrollmentId, int $destination, string $reason, int $actor): void
    {
        if (!$enrollmentId || !$destination || $reason === '' || mb_strlen($reason) > 500) {
            throw new RuntimeException('Choose a destination section and enter a reason (up to 500 characters).');
        }

        $pdo->beginTransaction();

        try {
            $enrollment = self::lockEnrollment($pdo, $enrollmentId, $destination);
            self::lockDestination($pdo, $destination, $enrollment);

            self::assertNoSpecialAssignments($pdo, $enrollmentId);
            self::assertNoPendingCorrections($pdo, $enrollmentId);

            $grades = self::lockGrades($pdo, $enrollmentId);
            $subjectMap = self::destinationSubjects($pdo, $destination);
            self::assertGradesMap($grades, $subjectMap, (int)$enrollment['section_id']);

            $pdo->prepare(
                'INSERT INTO section_transfer_history (enrollment_id, from_section_id, to_section_id, reason, transferred_by)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$enrollmentId, $enrollment['section_id'], $destination, $reason, $actor]);
            $transferId = (int)$pdo->lastInsertId();

            $history = $pdo->prepare(
                'INSERT INTO section_transfer_grade_history (transfer_id, grade_id, from_section_subject_id, to_section_subject_id)
                 VALUES (?, ?, ?, ?)'
            );
            $moveGrade = $pdo->prepare('UPDATE grades SET section_subject_id = ?, updated_at = updated_at WHERE grade_id = ? AND enrollment_id = ?');

            foreach ($grades as $grade) {
                $target = $subjectMap[$grade['subject_id']];
                $history->execute([$transferId, $grade['grade_id'], $grade['section_subject_id'], $target]);
                $moveGrade->execute([$target, $grade['grade_id'], $enrollmentId]);
            }

            $pdo->prepare('UPDATE enrollments SET section_id = ?, processed_by = ? WHERE enrollment_id = ?')
                ->execute([$destination, $actor, $enrollmentId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function lockEnrollment(PDO $pdo, int $enrollmentId, int $destination): array
    {
        $q = $pdo->prepare(
            "SELECT e.* FROM enrollments e
             JOIN school_years sy ON sy.school_year_id = e.school_year_id
             WHERE e.enrollment_id = ? AND sy.year_status = 'Current'
             FOR UPDATE"
        );
        $q->execute([$enrollmentId]);
        $enrollment = $q->fetch(PDO::FETCH_ASSOC);

        if (!$enrollment
            || !in_array($enrollment['enrollment_status'], ['Temporarily Enrolled', 'Officially Enrolled'], true)
            || !$enrollment['section_id']
            || (int)$enrollment['section_id'] === $destination) {
            throw new RuntimeException('Only a current, sectioned enrollment can move to a different section.');
        }

        return $enrollment;
    }

    private static function lockDestination(PDO $pdo, int $destination, array $enrollment): void
    {
        $q = $pdo->prepare('SELECT * FROM class_sections WHERE section_id = ? FOR UPDATE');
        $q->execute([$destination]);
        $section = $q->fetch(PDO::FETCH_ASSOC);

        if (!$section
            || $section['section_status'] !== 'Open'
            || (int)$section['school_year_id'] !== (int)$enrollment['school_year_id']
            || $section['grade_level'] !== $enrollment['grade_level']
            || $section['shs_track'] !== $enrollment['shs_track']) {
            throw new RuntimeException('The destination must be an open section of the same school year, grade and track.');
        }

        $q = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE section_id = ? AND enrollment_status NOT IN ('Withdrawn', 'Rejected', 'Completed')");
        $q->execute([$destination]);
        if ((int)$q->fetchColumn() >= (int)$section['capacity']) {
            throw new RuntimeException('The destination section is full.');
        }
    }

    private static function assertNoSpecialAssignments(PDO $pdo, int $enrollmentId): void
    {
        foreach (self::BLOCKING_TABLES as $table) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE enrollment_id = ?");
            $q->execute([$enrollmentId]);
            if ((int)$q->fetchColumn() > 0) {
                throw new RuntimeException('Academic review required: this learner has electives or TLE group records that must be settled before transferring.');
            }
        }
    }

    private static function assertNoPendingCorrections(PDO $pdo, int $enrollmentId): void
    {
        $q = $pdo->prepare(
            "SELECT COUNT(*) FROM grade_correction_requests r
             JOIN grades g ON g.grade_id = r.grade_id
             WHERE g.enrollment_id = ? AND r.request_status = 'Pending'"
        );
        $q->execute([$enrollmentId]);
        if ((int)$q->fetchColumn()) {
            throw new RuntimeException('Resolve pending grade corrections before transferring.');
        }
    }

    private static function lockGrades(PDO $pdo, int $enrollmentId): array
    {
        $q = $pdo->prepare(
            'SELECT g.grade_id, g.section_subject_id, g.grading_period, ss.subject_id, ss.section_id
             FROM grades g
             JOIN section_subjects ss ON ss.section_subject_id = g.section_subject_id
             WHERE g.enrollment_id = ?
             FOR UPDATE'
        );
        $q->execute([$enrollmentId]);

        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function destinationSubjects(PDO $pdo, int $destination): array
    {
        $q = $pdo->prepare('SELECT section_subject_id, subject_id FROM section_subjects WHERE section_id = ? FOR UPDATE');
        $q->execute([$destination]);
        $map = array_column($q->fetchAll(PDO::FETCH_ASSOC), 'section_subject_id', 'subject_id');

        if (!$map) {
            throw new RuntimeException('The destination section has no subjects set up yet.');
        }

        return $map;
    }

    private static function assertGradesMap(array $grades, array $subjectMap, int $currentSection): void
    {
        $seen = [];

        foreach ($grades as $grade) {
            if ((int)$grade['section_id'] !== $currentSection || !isset($subjectMap[$grade['subject_id']])) {
                throw new RuntimeException('Some grades belong to a subject the destination section does not offer. Review them before transferring.');
            }

            $key = $subjectMap[$grade['subject_id']] . ':' . $grade['grading_period'];
            if (isset($seen[$key])) {
                throw new RuntimeException('Two grades would land on the same subject and term in the destination section.');
            }
            $seen[$key] = true;
        }
    }
}
