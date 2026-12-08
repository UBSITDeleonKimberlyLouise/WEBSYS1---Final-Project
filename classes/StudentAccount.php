<?php

require_once __DIR__ . '/../includes/passwords.php';

final class StudentAccount
{
    public static function ensure(PDO $pdo, string $lrn, int $operator): string
    {
        if (!$pdo->inTransaction()) {
            throw new LogicException('Student account creation must run inside a transaction.');
        }
        if (!preg_match('/^\d{12}$/D', $lrn)) {
            throw new RuntimeException('Invalid student LRN.');
        }

        $q = $pdo->prepare('SELECT user_id FROM students WHERE student_lrn = ? FOR UPDATE');
        $q->execute([$lrn]);
        $student = $q->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            throw new RuntimeException('Student not found.');
        }
        if (!empty($student['user_id'])) {
            return '';
        }

        $password = temporaryPassword();

        $pdo->prepare("INSERT INTO users (username, password_hash, role, must_change_password, created_by) VALUES (?, ?, 'Student', 1, ?)")
            ->execute([$lrn, password_hash($password, PASSWORD_DEFAULT), $operator]);
        $pdo->prepare('UPDATE students SET user_id = ? WHERE student_lrn = ?')
            ->execute([(int)$pdo->lastInsertId(), $lrn]);

        return ' Student account created. Username: ' . $lrn . ' | Temporary password: ' . $password
            . '. Give it to the learner privately; a password change is required at first login.';
    }

    public static function forEnrollment(PDO $pdo, int $enrollmentId, int $operator): string
    {
        $q = $pdo->prepare(
            "SELECT e.student_lrn
             FROM enrollments e
             JOIN school_years sy ON sy.school_year_id = e.school_year_id
             WHERE e.enrollment_id = ? AND sy.year_status = 'Current' AND e.section_id IS NOT NULL
               AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')
             FOR UPDATE"
        );
        $q->execute([$enrollmentId]);
        $lrn = $q->fetchColumn();

        return $lrn ? self::ensure($pdo, (string)$lrn, $operator) : '';
    }
}
