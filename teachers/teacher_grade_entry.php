<<<<<<< HEAD
<?php
chdir(dirname(__DIR__));

=======

<?php

chdir(dirname(__DIR__));
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/flash.php';
require_once 'includes/grading_schedule.php';
require_once 'includes/grade_helpers.php';

requireRole(['Teacher Adviser', 'Subject Teacher']);

const LEGACY_PERIODS = ['Prelim', 'Midterm', 'Finals'];
const EDITABLE_RESULTS = [null, 'INC', 'Passed', 'Failed'];
const ACTIVE_STATUSES = ['Officially Enrolled', 'Temporarily Enrolled'];
const LEFT_SCHOOL = ['Dropped Out', 'Transferred Out'];

$uid = (int)$_SESSION['user_id'];

$q = $pdo->prepare(
    "SELECT ss.section_subject_id, cs.section_id, cs.school_year_id, cs.grade_level, cs.section_name, s.subject_name
     FROM section_subjects ss
     JOIN teachers t ON t.teacher_id = ss.teacher_id
     JOIN users u ON u.user_id = t.user_id
     JOIN class_sections cs ON cs.section_id = ss.section_id
     JOIN school_years sy ON sy.school_year_id = cs.school_year_id
     JOIN subjects s ON s.subject_id = ss.subject_id
     WHERE t.user_id = ? AND t.employment_status = 'Active' AND u.account_status = 'Active' AND sy.year_status = 'Current'
     ORDER BY cs.grade_level, cs.section_name, s.subject_name"
);
$q->execute([$uid]);
$assignments = array_column($q->fetchAll(PDO::FETCH_ASSOC), null, 'section_subject_id');

$id = (int)($_GET['assignment_id'] ?? $_POST['assignment_id'] ?? 0);
$assignment = $assignments[$id] ?? null;
$returnUrl = 'teacher_grade_entry.php' . ($assignment ? '?assignment_id=' . $id : '');

function gradeRows(PDO $pdo, array $assignment, int $id): array
{
    $isElective = $pdo->prepare('SELECT COUNT(*) FROM student_electives WHERE section_subject_id = ?');
    $isElective->execute([$id]);
    $electiveFilter = $isElective->fetchColumn()
        ? ' AND EXISTS (SELECT 1 FROM student_electives se WHERE se.enrollment_id = e.enrollment_id AND se.section_subject_id = ' . $id . ')'
        : '';

    $q = $pdo->prepare(
        "SELECT e.enrollment_id, e.enrollment_status, st.student_lrn, st.first_name, st.last_name, st.sex,
                (SELECT movement_type FROM learner_movements m WHERE m.enrollment_id = e.enrollment_id
                 ORDER BY movement_date DESC, movement_id DESC LIMIT 1) AS movement
         FROM enrollments e
         JOIN students st ON st.student_lrn = e.student_lrn
         WHERE e.section_id = ? AND e.school_year_id = ?
           AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled', 'Withdrawn', 'Completed')"
        . $electiveFilter .
        " ORDER BY CASE WHEN st.sex = 'Male' THEN 0 ELSE 1 END, st.last_name, st.first_name"
    );
    $q->execute([$assignment['section_id'], $assignment['school_year_id']]);
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    $q = $pdo->prepare('SELECT * FROM grades WHERE section_subject_id = ?');
    $q->execute([$id]);
    $grades = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $g) {
        $grades[$g['enrollment_id']][normalizePeriod($g['grading_period'])] = $g;
    }

    return [$rows, $grades];
}

function isGradeValue($value): bool
{
    return is_string($value) && preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $value) && (float)$value <= 100;
}

function learnerCanBeGraded(array $row): bool
{
    return in_array($row['enrollment_status'], ACTIVE_STATUSES, true) && !in_array($row['movement'], LEFT_SCHOOL, true);
}

function termLocked(PDO $pdo, int $id, int $term): bool
{
    $q = $pdo->prepare('SELECT COUNT(*) FROM grade_period_locks WHERE section_subject_id = ? AND grading_period IN (?, ?)');
    $q->execute([$id, GRADE_TERMS[$term - 1], LEGACY_PERIODS[$term - 1]]);

    return (bool)$q->fetchColumn();
=======

requireRole(['Teacher Adviser', 'Subject Teacher']);

require_once 'includes/grading_schedule.php';

$uid = (int) $_SESSION['user_id'];

$terms = ['Term 1', 'Term 2', 'Term 3'];
$legacy = ['Prelim', 'Midterm', 'Finals'];

$q = $pdo->prepare("
    SELECT
        ss.section_subject_id,
        cs.section_id,
        cs.school_year_id,
        cs.grade_level,
        cs.section_name,
        s.subject_name,
        sy.open_grading_term
    FROM section_subjects ss
    JOIN teachers t ON t.teacher_id = ss.teacher_id
    JOIN users u ON u.user_id = t.user_id
    JOIN class_sections cs ON cs.section_id = ss.section_id
    JOIN school_years sy ON sy.school_year_id = cs.school_year_id
    JOIN subjects s ON s.subject_id = ss.subject_id
    WHERE
        t.user_id = ?
        AND t.employment_status = 'Active'
        AND u.account_status = 'Active'
        AND sy.year_status = 'Current'
    ORDER BY
        cs.grade_level,
        cs.section_name,
        s.subject_name
");

$q->execute([$uid]);

$assignments = $q->fetchAll(PDO::FETCH_ASSOC);
$map = array_column($assignments, null, 'section_subject_id');

$id = (int) (
    $_POST['assignment_id']
    ?? $_GET['assignment_id']
    ?? ($assignments[0]['section_subject_id'] ?? 0)
);

$a = $map[$id] ?? null;

$error = '';
$message = '';

function loadGradeRows($pdo, $a, $id)
{
    $q = $pdo->prepare("
        SELECT
            e.enrollment_id,
            e.enrollment_status,
            st.student_lrn,
            st.first_name,
            st.last_name,
            (
                SELECT movement_type
                FROM learner_movements m
                WHERE m.enrollment_id = e.enrollment_id
                ORDER BY movement_date DESC, movement_id DESC
                LIMIT 1
            ) movement
        FROM enrollments e
        JOIN students st ON st.student_lrn = e.student_lrn
        WHERE
            e.section_id = ?
            AND e.school_year_id = ?
            AND e.enrollment_status IN (
                'Officially Enrolled',
                'Withdrawn',
                'Completed'
            )
        ORDER BY st.last_name, st.first_name
    ");

    $q->execute([
        $a['section_id'],
        $a['school_year_id']
    ]);

    $rows = $q->fetchAll(PDO::FETCH_ASSOC);

    $q = $pdo->prepare("
        SELECT *
        FROM grades
        WHERE section_subject_id = ?
        ORDER BY FIELD(
            grading_period,
            'Prelim',
            'Midterm',
            'Finals',
            'Term 1',
            'Term 2',
            'Term 3'
        )
    ");

    $q->execute([$id]);

    $g = [];

    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $p = [
            'Prelim' => 'Term 1',
            'Midterm' => 'Term 2',
            'Finals' => 'Term 3'
        ][$r['grading_period']] ?? $r['grading_period'];

        $g[$r['enrollment_id']][$p] = $r;
    }

    return [$rows, $g];
}

function gradeNumber($v)
{
    return is_string($v)
        && preg_match('/^\d{1,3}(\.\d{1,2})?$/D', $v)
        && (float) $v <= 100;
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
<<<<<<< HEAD
        if (!$assignment) {
            throw new RuntimeException('Select one of your assigned subjects.');
=======
        if (!$a) {
            throw new Exception('Select an assigned subject.');
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        }

        $pdo->beginTransaction();

<<<<<<< HEAD
        $q = $pdo->prepare("SELECT school_year_id FROM school_years WHERE school_year_id = ? AND year_status = 'Current' FOR UPDATE");
        $q->execute([$assignment['school_year_id']]);
        if ($q->fetchColumn() === false) {
            throw new RuntimeException('This school year is no longer current.');
        }

        $q = $pdo->prepare(
            "SELECT ss.section_subject_id FROM section_subjects ss
             JOIN teachers t ON t.teacher_id = ss.teacher_id
             JOIN users u ON u.user_id = t.user_id
             WHERE ss.section_subject_id = ? AND t.user_id = ? AND t.employment_status = 'Active' AND u.account_status = 'Active'
             FOR UPDATE"
        );
        $q->execute([$id, $uid]);
        if (!$q->fetchColumn()) {
            throw new RuntimeException('This subject is no longer assigned to you.');
        }

        $schedule = gradingSchedule($pdo, $assignment['school_year_id']);
        $open = gradingOpen($schedule);
        [$rows, $grades] = gradeRows($pdo, $assignment, $id);
        $learners = array_column($rows, null, 'enrollment_id');
        $action = $_POST['action'] ?? '';

        if ($action === 'save') {
            if (!$open) {
                throw new RuntimeException('No grading term is open right now.');
            }
            if ((int)($_POST['term'] ?? 0) !== $open) {
                throw new RuntimeException('The open term changed while you were encoding. Reload the page and try again.');
            }
            if (termLocked($pdo, $id, $open)) {
                throw new RuntimeException('This subject term has been closed.');
            }

            $period = GRADE_TERMS[$open - 1];
            $insert = $pdo->prepare('INSERT INTO grades (enrollment_id, section_subject_id, grading_period, grade_value, result_status, encoded_by) VALUES (?, ?, ?, ?, ?, ?)');
            $update = $pdo->prepare('UPDATE grades SET grade_value = ?, result_status = ?, encoded_by = ? WHERE grade_id = ?');
            $saved = 0;

            foreach ((array)($_POST['grades'] ?? []) as $eid => $value) {
                $value = strtoupper(trim((string)$value));
                if ($value === '') {
                    continue;
                }

                $learner = $learners[$eid] ?? null;
                $old = $grades[$eid][$period] ?? null;

                if (!$learner || !learnerCanBeGraded($learner)) {
                    throw new RuntimeException('One of the learners can no longer be graded.');
                }
                if ($old && !in_array($old['result_status'], EDITABLE_RESULTS, true)) {
                    throw new RuntimeException('A finalized grade cannot be edited here.');
                }
                if ($value !== 'INC' && !isGradeValue($value)) {
                    throw new RuntimeException('Grades must be 0–100 (up to 2 decimals) or INC. Check ' . $learner['last_name'] . ', ' . $learner['first_name'] . '.');
                }

                $number = $value === 'INC' ? null : $value;
                $status = $value === 'INC' ? 'INC' : null;

                if ($old) {
                    $update->execute([$number, $status, $uid, $old['grade_id']]);
                } else {
                    $insert->execute([$eid, $id, $period, $number, $status, $uid]);
                }
                $saved++;
            }

            $pdo->commit();
            flashRedirect($returnUrl, 'success', $saved . ' grade' . ($saved === 1 ? '' : 's') . ' saved for ' . $period . '.');
        }

        if ($action === 'request') {
            $gradeId = (int)($_POST['grade_id'] ?? 0);
            $proposed = trim((string)($_POST['proposed_grade'] ?? ''));
            $reason = trim((string)($_POST['reason'] ?? ''));

            $found = null;
            foreach ($grades as $entries) {
                foreach ($entries as $period => $g) {
                    if ((int)$g['grade_id'] === $gradeId) {
                        $found = $g + ['term' => array_search($period, GRADE_TERMS, true) + 1];
=======
        $q = $pdo->prepare("
            SELECT open_grading_term
            FROM school_years
            WHERE
                school_year_id = ?
                AND year_status = 'Current'
            FOR UPDATE
        ");

        $q->execute([$a['school_year_id']]);
        $exists = $q->fetchColumn();

        if ($exists === false) {
            throw new Exception('School year is no longer current.');
        }

        $schedule = gradingSchedule($pdo, $a['school_year_id']);
        $open = gradingOpen($schedule);

        $q = $pdo->prepare("
            SELECT ss.section_subject_id
            FROM section_subjects ss
            JOIN teachers t ON t.teacher_id = ss.teacher_id
            JOIN users u ON u.user_id = t.user_id
            WHERE
                ss.section_subject_id = ?
                AND t.user_id = ?
                AND t.employment_status = 'Active'
                AND u.account_status = 'Active'
            FOR UPDATE
        ");

        $q->execute([$id, $uid]);

        if (!$q->fetchColumn()) {
            throw new Exception('Assignment changed.');
        }

        [$rows, $g] = loadGradeRows($pdo, $a, $id);
        $allowed = array_column($rows, null, 'enrollment_id');

        if (($_POST['action'] ?? '') === 'save') {
            $p = $terms[(int) $open - 1] ?? null;

            if ((int) ($_POST['term'] ?? 0) !== $open) {
                throw new Exception('Term changed. Reload before saving.');
            }

            if (!$p) {
                throw new Exception('No term is open.');
            }

            $q = $pdo->prepare("
                SELECT COUNT(*)
                FROM grade_period_locks
                WHERE
                    section_subject_id = ?
                    AND grading_period IN (?, ?)
            ");

            $q->execute([
                $id,
                $p,
                $legacy[(int) $open - 1]
            ]);

            if ($q->fetchColumn()) {
                throw new Exception('This subject term is closed.');
            }

            foreach (($_POST['grades'] ?? []) as $eid => $v) {
                if ($v === '') {
                    continue;
                }

                $r = $allowed[$eid] ?? null;
                $old = $g[$eid][$p] ?? null;

                if (
                    !$r
                    || $r['enrollment_status'] !== 'Officially Enrolled'
                    || in_array(
                        $r['movement'],
                        ['Dropped Out', 'Transferred Out'],
                        true
                    )
                ) {
                    throw new Exception('Learner is not eligible.');
                }

                if (
                    $old
                    && !in_array(
                        $old['result_status'],
                        [null, 'INC', 'Passed', 'Failed'],
                        true
                    )
                ) {
                    throw new Exception('A saved grade cannot be edited.');
                }

                if ($v !== 'INC' && !gradeNumber($v)) {
                    throw new Exception('Enter 0–100 or INC.');
                }

                $num = $v === 'INC' ? null : $v;
                $status = $v === 'INC' ? 'INC' : null;

                if ($old) {
                    $q = $pdo->prepare("
                        UPDATE grades
                        SET
                            grade_value = ?,
                            result_status = ?,
                            encoded_by = ?
                        WHERE grade_id = ?
                    ");

                    $q->execute([
                        $num,
                        $status,
                        $uid,
                        $old['grade_id']
                    ]);
                } else {
                    $q = $pdo->prepare("
                        INSERT INTO grades (
                            enrollment_id,
                            section_subject_id,
                            grading_period,
                            grade_value,
                            result_status,
                            encoded_by
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $q->execute([
                        $eid,
                        $id,
                        $p,
                        $num,
                        $status,
                        $uid
                    ]);
                }
            }

            $message = 'Grades saved.';
        } elseif (($_POST['action'] ?? '') === 'request') {
            $gid = (int) ($_POST['grade_id'] ?? 0);
            $v = $_POST['proposed_grade'] ?? '';
            $reason = trim($_POST['reason'] ?? '');
            $found = null;

            foreach ($g as $entries) {
                foreach ($entries as $r) {
                    if ((int) $r['grade_id'] === $gid) {
                        $found = $r;
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    }
                }
            }

<<<<<<< HEAD
            if (!$found || !isset($learners[$found['enrollment_id']])
                || gradingState($schedule[$found['term']] ?? null) !== 'Closed'
                || ($found['grade_value'] === null && $found['result_status'] !== 'INC')) {
                throw new RuntimeException('Corrections can only be requested for saved grades in a closed term.');
            }
            if (!isGradeValue($proposed)) {
                throw new RuntimeException('The corrected grade must be from 0 to 100.');
            }
            if ($reason === '' || mb_strlen($reason) > 500) {
                throw new RuntimeException('Give a reason (up to 500 characters).');
            }

            $q = $pdo->prepare("SELECT COUNT(*) FROM grade_correction_requests WHERE grade_id = ? AND request_status = 'Pending'");
            $q->execute([$gradeId]);
            if ($q->fetchColumn()) {
                throw new RuntimeException('A correction request for this grade is already pending.');
            }

            $pdo->prepare('INSERT INTO grade_correction_requests (grade_id, requested_by, proposed_grade, reason, old_grade, old_status) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$gradeId, $uid, $proposed, $reason, $found['grade_value'], $found['result_status']]);

            $pdo->commit();
            flashRedirect($returnUrl, 'success', 'Correction request submitted for review.');
        }

        throw new RuntimeException('Invalid action.');
=======
            if (
                !$found
                || gradingState(
                    $schedule[
                        array_search(
                            [
                                'Prelim' => 'Term 1',
                                'Midterm' => 'Term 2',
                                'Finals' => 'Term 3'
                            ][$found['grading_period']] ?? $found['grading_period'],
                            $terms
                        ) + 1
                    ] ?? null
                ) !== 'Closed'
                || !isset($allowed[$found['enrollment_id']])
                || (
                    $found['grade_value'] === null
                    && $found['result_status'] !== 'INC'
                )
                || !gradeNumber($v)
                || $reason === ''
                || strlen($reason) > 500
            ) {
                throw new Exception('Invalid correction request.');
            }

            $q = $pdo->prepare("
                SELECT COUNT(*)
                FROM grade_correction_requests
                WHERE
                    grade_id = ?
                    AND request_status = 'Pending'
            ");

            $q->execute([$gid]);

            if ($q->fetchColumn()) {
                throw new Exception('A request is already pending.');
            }

            $q = $pdo->prepare("
                INSERT INTO grade_correction_requests (
                    grade_id,
                    requested_by,
                    proposed_grade,
                    reason,
                    old_grade,
                    old_status
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $q->execute([
                $gid,
                $uid,
                $v,
                $reason,
                $found['grade_value'],
                $found['result_status']
            ]);

            $message = 'Correction request submitted.';
        } else {
            throw new Exception('Invalid action.');
        }

        $pdo->commit();
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
<<<<<<< HEAD
        error_log('Grade entry failed: ' . $ex->getMessage());
        flashRedirect($returnUrl, 'danger', $ex instanceof PDOException ? 'Unable to save. Please try again.' : $ex->getMessage());
=======

        $error = $ex instanceof PDOException
            ? 'Unable to save. Check migration and server log.'
            : $ex->getMessage();

        error_log($ex->getMessage());
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    }
}

$rows = [];
<<<<<<< HEAD
$grades = [];
$schedule = [];
$open = 0;
$locked = false;
$encoded = 0;
$gradable = 0;

if ($assignment) {
    [$rows, $grades] = gradeRows($pdo, $assignment, $id);
    $schedule = gradingSchedule($pdo, $assignment['school_year_id']);
    $open = gradingOpen($schedule);
    $locked = $open ? termLocked($pdo, $id, $open) : false;

    if ($open) {
        foreach ($rows as $r) {
            if (learnerCanBeGraded($r)) {
                $gradable++;
                $g = $grades[$r['enrollment_id']][GRADE_TERMS[$open - 1]] ?? null;
                if ($g && ($g['grade_value'] !== null || $g['result_status'] !== null)) {
                    $encoded++;
                }
            }
        }
    }
}

$deadline = $open ? new DateTimeImmutable($schedule[$open]['end_date']) : null;
$daysLeft = $deadline ? (int)(new DateTimeImmutable(gradingToday()))->diff($deadline)->format('%r%a') : null;

$rotationCheck = $pdo->prepare("SELECT COUNT(*) FROM tle_group_rotations r JOIN teachers t ON t.teacher_id = r.teacher_id WHERE t.user_id = ?");
$hasTleRotations = false;
try {
    $rotationCheck->execute([$uid]);
    $hasTleRotations = (bool)$rotationCheck->fetchColumn();
} catch (PDOException $ex) {
    $hasTleRotations = false;
}

=======
$g = [];
$open = 0;
$locked = false;

if ($a) {
    [$rows, $g] = loadGradeRows($pdo, $a, $id);

    $q = $pdo->prepare("
        SELECT open_grading_term
        FROM school_years
        WHERE school_year_id = ?
    ");

    $q->execute([$a['school_year_id']]);

    $schedule = gradingSchedule($pdo, $a['school_year_id']);
    $open = gradingOpen($schedule);

    if (isset($terms[$open - 1])) {
        $q = $pdo->prepare("
            SELECT COUNT(*)
            FROM grade_period_locks
            WHERE
                section_subject_id = ?
                AND grading_period IN (?, ?)
        ");

        $q->execute([
            $id,
            $terms[$open - 1],
            $legacy[$open - 1]
        ]);

        $locked = (bool) $q->fetchColumn();
    }
}

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Grade Encoding</h1>
<<<<<<< HEAD
        <p>Encode grades while a term's grading schedule is open. Closed terms are read-only; use a correction request instead.</p>
    </div>
    <?php if ($hasTleRotations): ?>
        <a class="btn btn-outline-primary" href="../registrar/tle_rotation.php">TLE Rotation Grades</a>
    <?php endif; ?>
</div>

<?php renderFlash(); ?>

<div class="card p-3 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="assignment_id" class="form-select" required aria-label="Assigned subject">
            <option value="">Select an assigned subject</option>
            <?php foreach ($assignments as $x): ?>
                <option value="<?= (int)$x['section_subject_id'] ?>" <?= $id === (int)$x['section_subject_id'] ? 'selected' : '' ?>>
                    <?= e($x['grade_level'] . ' / ' . $x['section_name'] . ' / ' . $x['subject_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary">Open</button>
    </form>
</div>

<?php if (!$assignment): ?>
    <div class="card p-3 text-muted">
        <?= $assignments ? 'Select an assigned subject to encode grades.' : 'You have no assigned subjects for the current school year.' ?>
    </div>
<?php else: ?>

    <div class="row g-3 mb-3">
        <?php foreach (GRADE_TERMS as $i => $term):
            $row = $schedule[$i + 1] ?? null;
            $state = gradingState($row);
            $badge = ['Ongoing' => 'success', 'Closed' => 'secondary', 'Upcoming' => 'info'][$state] ?? 'light';
        ?>
            <div class="col-md-4">
                <div class="card p-3 h-100 <?= $open === $i + 1 ? 'border-success' : '' ?>">
                    <div class="d-flex justify-content-between">
                        <strong><?= e($term) ?></strong>
                        <span class="badge text-bg-<?= $badge ?>"><?= e($state) ?></span>
                    </div>
                    <div class="small text-muted">
                        <?= $row ? e(date('M j', strtotime($row['start_date'])) . ' – ' . date('M j, Y', strtotime($row['end_date']))) : 'Schedule not set by the Admin' ?>
                    </div>
                    <?php if ($open === $i + 1): ?>
                        <div class="small mt-2">
                            <strong><?= $encoded ?>/<?= $gradable ?></strong> encoded ·
                            <?= $daysLeft > 0 ? e($daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' left') : 'last day today' ?>
                            <?= $locked ? ' · <span class="text-danger">closed for this subject</span>' : '' ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card p-3 mb-3">
        <h5><?= e($assignment['subject_name'] . ' — ' . $assignment['grade_level'] . ' ' . $assignment['section_name']) ?></h5>
        <form method="post" onsubmit="return confirm('Save all entered grades?')">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
=======
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<?php if ($message): ?>
    <div class="alert alert-success">
        <?= e($message) ?>
    </div>
<?php endif; ?>

<div class="card p-3 mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="assignment_id" class="form-select">
            <?php foreach ($assignments as $x): ?>
                <option
                    value="<?= $x['section_subject_id'] ?>"
                    <?= $id == (int) $x['section_subject_id'] ? 'selected' : '' ?>
                >
                    <?= e(
                        $x['grade_level']
                        . ' / '
                        . $x['section_name']
                        . ' / '
                        . $x['subject_name']
                    ) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button class="btn btn-primary">Load</button>
    </form>
</div>

<?php if ($a): ?>
    <div class="card p-3">
        <p>
            <?= e(
                $open === 0
                    ? 'No term open'
                    : (
                        $open === 4
                            ? 'All terms closed'
                            : $terms[$open - 1]
                                . ($locked
                                    ? ' — Closed for this subject'
                                    : ' — Open')
                    )
            ) ?>
        </p>

        <form
            method="post"
            onsubmit="return confirm('Save all entered grades?')"
        >
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>"
            >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            <input type="hidden" name="assignment_id" value="<?= $id ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="term" value="<?= $open ?>">

            <div class="table-responsive">
                <table class="table align-middle">
                    <thead>
                        <tr>
<<<<<<< HEAD
                            <th>LRN</th><th>Learner</th>
                            <?php foreach (GRADE_TERMS as $term): ?><th><?= e($term) ?></th><?php endforeach; ?>
                            <th>Final</th><th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r):
                            $eid = $r['enrollment_id'];
                            $values = [];
                        ?>
=======
                            <th>LRN</th>
                            <th>Student</th>

                            <?php foreach ($terms as $p): ?>
                                <th>
                                    <?= e($p) ?>
                                    <div class="small text-muted">
                                        <?= e(
                                            gradingState(
                                                $schedule[array_search($p, $terms) + 1] ?? null
                                            )
                                        ) ?>
                                    </div>
                                </th>
                            <?php endforeach; ?>

                            <th>Average</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                            $eid = $r['enrollment_id'];
                            $nums = [];
                            ?>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            <tr>
                                <td><?= e($r['student_lrn']) ?></td>
                                <td>
                                    <?= e($r['last_name'] . ', ' . $r['first_name']) ?>
<<<<<<< HEAD
                                    <?php if (!learnerCanBeGraded($r)): ?>
                                        <div class="small text-muted"><?= e($r['movement'] ?: $r['enrollment_status']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php foreach (GRADE_TERMS as $i => $term):
                                    $old = $grades[$eid][$term] ?? null;
                                    $values[$term] = $old['grade_value'] ?? null;
                                    $shown = $old['grade_value'] ?? $old['result_status'] ?? '';
                                    $editable = $open === $i + 1 && !$locked && learnerCanBeGraded($r)
                                        && in_array($old['result_status'] ?? null, EDITABLE_RESULTS, true);
                                ?>
                                    <td>
                                        <?php if ($editable): ?>
                                            <input class="form-control form-control-sm" style="min-width:85px" name="grades[<?= (int)$eid ?>]"
                                                   value="<?= e($shown) ?>" placeholder="0–100 / INC" inputmode="decimal"
                                                   aria-label="<?= e($term . ' grade for ' . $r['last_name']) ?>">
                                        <?php else: ?>
                                            <?= e($shown !== '' ? $shown : '—') ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach;
                                    $final = finalGrade($values);
                                ?>
                                <td class="fw-semibold"><?= $final === null ? '—' : $final ?></td>
                                <td><?= $final === null ? '' : ($final >= 75 ? 'Passed' : 'Failed') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$rows): ?>
                            <tr><td colspan="7" class="text-muted">No learners enrolled in this class yet.</td></tr>
                        <?php endif; ?>
=======
                                </td>

                                <?php foreach ($terms as $i => $p): ?>
                                    <?php
                                    $old = $g[$eid][$p] ?? null;
                                    $num = $old['grade_value'] ?? null;

                                    if ($num !== null) {
                                        $nums[] = (float) $num;
                                    }

                                    $editable =
                                        $open === $i + 1
                                        && !$locked
                                        && $r['enrollment_status'] === 'Officially Enrolled'
                                        && !in_array(
                                            $r['movement'],
                                            ['Dropped Out', 'Transferred Out'],
                                            true
                                        )
                                        && in_array(
                                            $old['result_status'] ?? null,
                                            [null, 'INC', 'Passed', 'Failed'],
                                            true
                                        );
                                    ?>

                                    <td>
                                        <?php if ($editable): ?>
                                            <input
                                                class="form-control form-control-sm"
                                                style="min-width: 85px"
                                                name="grades[<?= $eid ?>]"
                                                value="<?= e($num ?? $old['result_status'] ?? '') ?>"
                                                placeholder="Grade / INC"
                                            >
                                        <?php else: ?>
                                            <?= e(
                                                $num
                                                ?? $old['result_status']
                                                ?? (
                                                    in_array(
                                                        $r['movement'],
                                                        ['Dropped Out', 'Transferred Out'],
                                                        true
                                                    )
                                                        ? $r['movement']
                                                        : ''
                                                )
                                            ) ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>

                                <td>
                                    <?= count($nums) === 3
                                        ? number_format(array_sum($nums) / 3, 2)
                                        : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                    </tbody>
                </table>
            </div>

<<<<<<< HEAD
            <?php if ($open && !$locked && $rows): ?>
                <button class="btn btn-primary">Save <?= e(GRADE_TERMS[$open - 1]) ?> Grades</button>
            <?php endif; ?>
        </form>
        <p class="small text-muted mt-2 mb-0">Final grade is the average of Terms 1–3, rounded to a whole number.</p>
    </div>

    <details class="card p-3 mb-3">
        <summary class="fw-semibold">Request a grade correction (closed terms only)</summary>
        <form method="post" class="mt-3">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
=======
            <?php if ($open >= 1 && $open <= 3 && !$locked): ?>
                <button class="btn btn-primary">Save All Grades</button>
            <?php endif; ?>
        </form>
    </div>

    <details class="card p-3 mt-3">
        <summary>Request Grade Correction</summary>

        <form method="post">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(csrfToken()) ?>"
            >
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            <input type="hidden" name="assignment_id" value="<?= $id ?>">
            <input type="hidden" name="action" value="request">

            <label class="form-label">Saved grade</label>
            <select class="form-select mb-2" name="grade_id" required>
                <option value="">Select grade</option>
<<<<<<< HEAD
                <?php foreach ($rows as $r):
                    foreach ($grades[$r['enrollment_id']] ?? [] as $term => $old):
                        $termNo = array_search($term, GRADE_TERMS, true) + 1;
                        if (gradingState($schedule[$termNo] ?? null) !== 'Closed' || ($old['grade_value'] === null && $old['result_status'] !== 'INC')) {
                            continue;
                        }
                ?>
                    <option value="<?= (int)$old['grade_id'] ?>"><?= e($r['last_name'] . ', ' . $r['first_name'] . ' / ' . $term . ' / ' . ($old['grade_value'] ?? 'INC')) ?></option>
                <?php endforeach; endforeach; ?>
            </select>

            <label class="form-label">Corrected grade</label>
            <input class="form-control mb-2" type="number" min="0" max="100" step="0.01" name="proposed_grade" required>

            <label class="form-label">Reason</label>
            <textarea class="form-control mb-2" name="reason" maxlength="500" required></textarea>
=======

                <?php foreach ($rows as $r): ?>
                    <?php foreach ($g[$r['enrollment_id']] ?? [] as $p => $old): ?>
                        <?php
                        if (
                            gradingState(
                                $schedule[array_search($p, $terms) + 1] ?? null
                            ) !== 'Closed'
                            || (
                                $old['grade_value'] === null
                                && $old['result_status'] !== 'INC'
                            )
                        ) {
                            continue;
                        }
                        ?>

                        <option value="<?= $old['grade_id'] ?>">
                            <?= e(
                                $r['last_name']
                                . ', '
                                . $r['first_name']
                                . ' / '
                                . $p
                                . ' / '
                                . ($old['grade_value'] ?? 'INC')
                            ) ?>
                        </option>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </select>

            <label>Corrected grade</label>
            <input
                class="form-control mb-2"
                type="number"
                min="0"
                max="100"
                step="0.01"
                name="proposed_grade"
                required
            >

            <label>Reason</label>
            <textarea
                class="form-control mb-2"
                name="reason"
                maxlength="500"
                required
            ></textarea>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

            <button class="btn btn-outline-primary">Submit Request</button>
        </form>
    </details>
<<<<<<< HEAD

=======
<?php else: ?>
    <p>No assigned subjects for the current school year.</p>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
