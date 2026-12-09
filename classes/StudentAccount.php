<?php

require_once __DIR__ . '/../includes/passwords.php';
require_once __DIR__ . '/../includes/notify.php';

final class StudentAccount
{
    public static function ensure(PDO $pdo, string $lrn, int $operator): ?string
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
            return null;
        }

        $password = temporaryPassword();

        $pdo->prepare("INSERT INTO users (username, password_hash, role, must_change_password, created_by) VALUES (?, ?, 'Student', 1, ?)")
            ->execute([$lrn, password_hash($password, PASSWORD_DEFAULT), $operator]);
        $pdo->prepare('UPDATE students SET user_id = ? WHERE student_lrn = ?')
            ->execute([(int)$pdo->lastInsertId(), $lrn]);

        notifyStudent($pdo, $lrn, 'Welcome to the ELTNHS portal',
            'Your student account is ready. Check My Requirements to see what you still need for official enrollment.',
            '../students/student_requirements.php');

        return $password;
    }

    public static function issuePassword(PDO $pdo, string $lrn): string
    {
        $q = $pdo->prepare("SELECT u.user_id FROM students s JOIN users u ON u.user_id = s.user_id WHERE s.student_lrn = ? AND u.role = 'Student' FOR UPDATE");
        $q->execute([$lrn]);
        $userId = (int)$q->fetchColumn();
        if (!$userId) {
            throw new RuntimeException('This learner has no student account yet.');
        }

        $password = temporaryPassword();
        $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 1, credentials_issued_at = NOW() WHERE user_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);

        return $password;
    }

    public static function forEnrollment(PDO $pdo, int $enrollmentId, int $operator): ?string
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

        return $lrn ? self::ensure($pdo, (string)$lrn, $operator) : null;
    }
}
