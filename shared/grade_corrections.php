<<<<<<< HEAD
<?php
=======

<?php

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/grading_schedule.php';

requireRole(['System Administrator', 'School Registrar', 'School Head']);

$role       = $_SESSION['role'];
$isAdmin    = $role === 'System Administrator';
$canReview  = in_array($role, ['System Administrator', 'School Registrar'], true);
$error      = '';
$message    = '';
=======

requireRole(['System Administrator', 'School Registrar']);

require_once 'includes/grading_schedule.php';

$error = '';
$message = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        $pdo->beginTransaction();

        $action = $_POST['action'] ?? '';
<<<<<<< HEAD
        $uid    = (int)$_SESSION['user_id'];

        if ($action === 'schedule') {
            if (!$isAdmin) {
                throw new Exception('Only the System Administrator can change the grading schedule.');
            }

            $q = $pdo->query("SELECT school_year_id FROM school_years WHERE year_status = 'Current' FOR UPDATE");
            $year = $q->fetchColumn();
            if (!$year || $q->fetchColumn()) {
                throw new Exception('Exactly one current school year is required.');
            }

            $old    = gradingSchedule($pdo, $year);
            $new    = [];
            $reason = trim($_POST['reason'] ?? '');

            if ($reason === '' || strlen($reason) > 500) {
                throw new Exception('Enter a reason for the schedule change.');
            }

            for ($i = 1; $i <= 3; $i++) {
                $start  = $_POST['start'][$i] ?? '';
                $end    = $_POST['end'][$i] ?? '';
                $closed = isset($_POST['closed'][$i]) ? 1 : 0;

                foreach ([$start, $end] as $date) {
                    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                    if (!$dt || $dt->format('Y-m-d') !== $date) {
                        throw new Exception('Enter valid dates for every term.');
                    }
                }

                if ($start > $end || ($i > 1 && $start <= $new[$i - 1]['end_date'])) {
                    throw new Exception('Terms must be in order and cannot overlap.');
                }

                if (
                    isset($old[$i], $old[$i + 1])
                    && gradingState($old[$i]) === 'Closed'
                    && gradingToday() >= $old[$i + 1]['start_date']
                    && ($start !== $old[$i]['start_date'] || $end !== $old[$i]['end_date'] || $closed != (int)$old[$i]['manually_closed'])
                ) {
                    throw new Exception('A previous term cannot be changed after the next term starts. Use correction requests.');
                }

                $new[$i] = ['start_date' => $start, 'end_date' => $end, 'manually_closed' => $closed];
            }

            $save = $pdo->prepare(
                'INSERT INTO grading_schedules (school_year_id, term, start_date, end_date, manually_closed)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE start_date = VALUES(start_date), end_date = VALUES(end_date), manually_closed = VALUES(manually_closed)'
            );
            foreach ($new as $term => $row) {
                $save->execute([$year, $term, $row['start_date'], $row['end_date'], $row['manually_closed']]);
            }

            $pdo->prepare(
                'INSERT INTO grading_schedule_history (school_year_id, changed_by, old_schedule, new_schedule, reason) VALUES (?, ?, ?, ?, ?)'
            )->execute([$year, $uid, json_encode($old), json_encode($new), $reason]);

            $message = 'Grading schedule saved.';
        } elseif (in_array($action, ['approve', 'reject'], true)) {
            if (!$canReview) {
                throw new Exception('Your account can view correction requests but cannot review them.');
            }

            $id = (int)($_POST['request_id'] ?? 0);
            $q = $pdo->prepare(
                'SELECT r.*, g.grade_value, g.result_status
                 FROM grade_correction_requests r
                 JOIN grades g ON g.grade_id = r.grade_id
                 WHERE r.request_id = ? FOR UPDATE'
            );
            $q->execute([$id]);
            $request = $q->fetch();

            if (!$request || $request['request_status'] !== 'Pending') {
                throw new Exception('This request was already reviewed or no longer exists.');
            }

            if ($action === 'approve') {
                if ($request['old_grade'] !== $request['grade_value'] || $request['old_status'] !== $request['result_status']) {
                    throw new Exception('The grade changed after this request was made. Reject it and ask the teacher to request again.');
                }
                $pdo->prepare('UPDATE grades SET grade_value = ?, result_status = NULL WHERE grade_id = ?')
                    ->execute([$request['proposed_grade'], $request['grade_id']]);
            }

            $pdo->prepare('UPDATE grade_correction_requests SET request_status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?')
                ->execute([$action === 'approve' ? 'Approved' : 'Rejected', $uid, $id]);

            $message = 'Request ' . ($action === 'approve' ? 'approved' : 'rejected') . '.';
=======
        $uid = (int) $_SESSION['user_id'];

        if ($action === 'schedule') {
            if ($_SESSION['role'] !== 'System Administrator') {
                throw new Exception('Only Admin can change schedules.');
            }

            $q = $pdo->query("
                SELECT school_year_id
                FROM school_years
                WHERE year_status = 'Current'
                FOR UPDATE
            ");

            $year = $q->fetchColumn();

            if (!$year || $q->fetchColumn()) {
                throw new Exception('Select one current school year.');
            }

            $old = gradingSchedule($pdo, $year);
            $new = [];
            $reason = trim($_POST['reason'] ?? '');

            if (!$reason || strlen($reason) > 500) {
                throw new Exception('Enter a reason.');
            }

            for ($i = 1; $i <= 3; $i++) {
                $s = $_POST['start'][$i] ?? '';
                $e = $_POST['end'][$i] ?? '';
                $closed = isset($_POST['closed'][$i]) ? 1 : 0;

                foreach ([$s, $e] as $d) {
                    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $d);

                    if (!$dt || $dt->format('Y-m-d') !== $d) {
                        throw new Exception('Invalid date.');
                    }
                }

                if ($s > $e || ($i > 1 && $s <= $new[$i - 1]['end_date'])) {
                    throw new Exception('Terms must be sequential and cannot overlap.');
                }

                if (
                    isset($old[$i])
                    && gradingState($old[$i]) === 'Closed'
                    && isset($old[$i + 1])
                    && gradingToday() >= $old[$i + 1]['start_date']
                    && (
                        $s !== $old[$i]['start_date']
                        || $e !== $old[$i]['end_date']
                        || $closed !== (int) $old[$i]['manually_closed']
                    )
                ) {
                    throw new Exception(
                        'Previous term cannot be changed after the next term starts. Use correction requests.'
                    );
                }

                $new[$i] = [
                    'start_date' => $s,
                    'end_date' => $e,
                    'manually_closed' => $closed
                ];
            }

            $q = $pdo->prepare("
                INSERT INTO grading_schedules (
                    school_year_id,
                    term,
                    start_date,
                    end_date,
                    manually_closed
                )
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    start_date = VALUES(start_date),
                    end_date = VALUES(end_date),
                    manually_closed = VALUES(manually_closed)
            ");

            foreach ($new as $i => $r) {
                $q->execute([
                    $year,
                    $i,
                    $r['start_date'],
                    $r['end_date'],
                    $r['manually_closed']
                ]);
            }

            $pdo->prepare("
                INSERT INTO grading_schedule_history (
                    school_year_id,
                    changed_by,
                    old_schedule,
                    new_schedule,
                    reason
                )
                VALUES (?, ?, ?, ?, ?)
            ")->execute([
                $year,
                $uid,
                json_encode($old),
                json_encode($new),
                $reason
            ]);

            $message = 'Schedule saved.';
        } elseif (in_array($action, ['approve', 'reject'], true)) {
            $id = (int) ($_POST['request_id'] ?? 0);

            $q = $pdo->prepare("
                SELECT
                    r.*,
                    g.grade_value,
                    g.result_status
                FROM grade_correction_requests r
                JOIN grades g
                    ON g.grade_id = r.grade_id
                WHERE r.request_id = ?
                FOR UPDATE
            ");

            $q->execute([$id]);
            $r = $q->fetch();

            if (!$r || $r['request_status'] !== 'Pending') {
                throw new Exception('Request already reviewed or missing.');
            }

            if ($action === 'approve') {
                if (
                    $r['old_grade'] !== $r['grade_value']
                    || $r['old_status'] !== $r['result_status']
                ) {
                    throw new Exception(
                        'Grade changed since request. Reject and request again.'
                    );
                }

                $pdo->prepare("
                    UPDATE grades
                    SET
                        grade_value = ?,
                        result_status = NULL
                    WHERE grade_id = ?
                ")->execute([
                    $r['proposed_grade'],
                    $r['grade_id']
                ]);
            }

            $pdo->prepare("
                UPDATE grade_correction_requests
                SET
                    request_status = ?,
                    reviewed_by = ?,
                    reviewed_at = NOW()
                WHERE request_id = ?
            ")->execute([
                $action === 'approve' ? 'Approved' : 'Rejected',
                $uid,
                $id
            ]);

            $message = 'Request reviewed.';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        } else {
            throw new Exception('Invalid action.');
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
<<<<<<< HEAD
        $error = $ex instanceof PDOException ? 'Unable to save.' : $ex->getMessage();
=======

        $error = $ex instanceof PDOException
            ? 'Unable to save.'
            : $ex->getMessage();

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        error_log($ex->getMessage());
    }
}

<<<<<<< HEAD
$tabs = ['monitoring' => 'Submission Monitoring', 'schedule' => 'Grading Schedule', 'corrections' => 'Correction Requests'];
$tab = array_key_exists($_GET['tab'] ?? '', $tabs) ? $_GET['tab'] : 'monitoring';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tab = ($_POST['action'] ?? '') === 'schedule' ? 'schedule' : 'corrections';
}

$year = $pdo->query(
    "SELECT school_year_id, school_year_name, open_grading_term FROM school_years WHERE year_status = 'Current'"
)->fetch();

$schedule = $year ? gradingSchedule($pdo, $year['school_year_id']) : [];
$today = gradingToday();

$legacyPeriods = [1 => 'Prelim', 2 => 'Midterm', 3 => 'Finals'];

$term = (int)($_GET['term'] ?? 0);
if ($term < 1 || $term > 3) {
    $term = gradingOpen($schedule);
    if ($term < 1 || $term > 3) {
        $term = 1;
        foreach ($schedule as $t => $row) {
            if ($row && $today >= $row['start_date']) {
                $term = (int)$t;
            }
        }
    }
}
$deadline = $schedule[$term]['end_date'] ?? null;
$pastDeadline = $deadline && $today > $deadline;

$monitorRows = [];
$teacherSummary = [];
$monitorFilter = ($_GET['show'] ?? 'incomplete') === 'all' ? 'all' : 'incomplete';

if ($year && $tab === 'monitoring') {
    $periods = ['Term ' . $term, $legacyPeriods[$term]];

    $q = $pdo->prepare(
        "SELECT ss.section_subject_id, cs.grade_level, cs.section_name, s.subject_name, ss.teacher_id,
                CONCAT_WS(' ', t.first_name, t.last_name) AS teacher_name,
                CASE
                    WHEN EXISTS (SELECT 1 FROM student_electives se WHERE se.section_subject_id = ss.section_subject_id)
                    THEN (SELECT COUNT(*) FROM student_electives se
                          JOIN enrollments e ON e.enrollment_id = se.enrollment_id
                          WHERE se.section_subject_id = ss.section_subject_id
                            AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled'))
                    ELSE (SELECT COUNT(*) FROM enrollments e
                          WHERE e.section_id = cs.section_id
                            AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled'))
                END AS learners,
                (SELECT COUNT(DISTINCT g.enrollment_id) FROM grades g
                 JOIN enrollments e ON e.enrollment_id = g.enrollment_id
                 WHERE g.section_subject_id = ss.section_subject_id
                   AND g.grading_period IN (?, ?)
                   AND g.grade_value IS NOT NULL
                   AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')) AS encoded,
                (SELECT COUNT(*) FROM grade_period_locks l
                 WHERE l.section_subject_id = ss.section_subject_id AND l.grading_period IN (?, ?)) AS locked
         FROM section_subjects ss
         JOIN class_sections cs ON cs.section_id = ss.section_id
         JOIN subjects s ON s.subject_id = ss.subject_id
         LEFT JOIN teachers t ON t.teacher_id = ss.teacher_id
         WHERE cs.school_year_id = ?
         ORDER BY cs.grade_level, cs.section_name, s.subject_name"
    );
    $q->execute([$periods[0], $periods[1], $periods[0], $periods[1], $year['school_year_id']]);

    foreach ($q->fetchAll() as $row) {
        $learners = (int)$row['learners'];
        $encoded  = min((int)$row['encoded'], $learners);

        if ((int)$row['locked'] > 0) {
            $status = 'Submitted';
        } elseif ($learners > 0 && $encoded >= $learners) {
            $status = 'Complete';
        } elseif ($encoded > 0) {
            $status = 'In progress';
        } else {
            $status = 'Not started';
        }

        $row['encoded']  = $encoded;
        $row['status']   = $status;
        $row['done']     = in_array($status, ['Submitted', 'Complete'], true) || $learners === 0;
        $row['overdue']  = $pastDeadline && !$row['done'];

        $teacherKey = $row['teacher_id'] ? $row['teacher_name'] : 'No teacher assigned';
        $teacherSummary[$teacherKey] = $teacherSummary[$teacherKey] ?? ['total' => 0, 'pending' => 0];
        $teacherSummary[$teacherKey]['total']++;
        if (!$row['done']) {
            $teacherSummary[$teacherKey]['pending']++;
        }

        if ($monitorFilter === 'all' || !$row['done']) {
            $monitorRows[] = $row;
        }
    }

    uasort($teacherSummary, static function ($a, $b) {
        return $b['pending'] <=> $a['pending'];
    });
}

$totals = [
    'subjects' => array_sum(array_column($teacherSummary, 'total')),
    'pending'  => array_sum(array_column($teacherSummary, 'pending')),
    'teachers' => count(array_filter($teacherSummary, static function ($s) { return $s['pending'] > 0; })),
];

$filter = $_GET['status'] ?? 'Pending';
if (!in_array($filter, ['Pending', 'Approved', 'Rejected', 'All'], true)) {
    $filter = 'Pending';
}
$page   = max(1, min(100000, (int)($_GET['page'] ?? 1)));
$offset = ($page - 1) * 25;
$rows   = [];
$more   = false;

if ($tab === 'corrections') {
    $rowsQuery = $pdo->prepare(
        "SELECT r.*, g.grading_period, s.subject_name, st.first_name, st.last_name, sy.school_year_name,
                CONCAT_WS(' ', t.first_name, t.last_name) AS teacher_name
         FROM grade_correction_requests r
         JOIN grades g ON g.grade_id = r.grade_id
         JOIN enrollments en ON en.enrollment_id = g.enrollment_id
         JOIN students st ON st.student_lrn = en.student_lrn
         JOIN school_years sy ON sy.school_year_id = en.school_year_id
         JOIN section_subjects ss ON ss.section_subject_id = g.section_subject_id
         JOIN subjects s ON s.subject_id = ss.subject_id
         LEFT JOIN teachers t ON t.user_id = r.requested_by
         WHERE (? = 'All' OR r.request_status = ?)
         ORDER BY r.requested_at DESC, r.request_id DESC
         LIMIT 26 OFFSET $offset"
    );
    $rowsQuery->execute([$filter, $filter]);
    $rows = $rowsQuery->fetchAll();
    $more = count($rows) > 25;
    $rows = array_slice($rows, 0, 25);
}

$pendingCorrections = (int)$pdo->query("SELECT COUNT(*) FROM grade_correction_requests WHERE request_status = 'Pending'")->fetchColumn();

$statusBadges = [
    'Submitted'   => 'text-bg-success',
    'Complete'    => 'text-bg-success',
    'In progress' => 'text-bg-warning',
    'Not started' => 'text-bg-secondary',
];
=======
$y = $pdo->query("
    SELECT
        school_year_id,
        school_year_name,
        open_grading_term
    FROM school_years
    WHERE year_status = 'Current'
")->fetch();

$rows = $pdo->query("
    SELECT
        r.*,
        g.grading_period,
        s.subject_name,
        st.first_name,
        st.last_name,
        sy.school_year_name
    FROM grade_correction_requests r
    JOIN grades g
        ON g.grade_id = r.grade_id
    JOIN enrollments en
        ON en.enrollment_id = g.enrollment_id
    JOIN students st
        ON st.student_lrn = en.student_lrn
    JOIN school_years sy
        ON sy.school_year_id = en.school_year_id
    JOIN section_subjects ss
        ON ss.section_subject_id = g.section_subject_id
    JOIN subjects s
        ON s.subject_id = ss.subject_id
    ORDER BY r.requested_at DESC
")->fetchAll();
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

require 'includes/header.php';
?>

<<<<<<< HEAD
<style>
    @media print {
        .sidebar, .topbar, .no-print { display: none !important; }
        .main-content { padding: 0 !important; margin: 0 !important; }
    }
</style>

<div class="page-heading d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1>Grading Management</h1>
        <p>
            <?= $year ? 'School Year ' . e($year['school_year_name']) . ' · ' : '' ?>
            Monitor grade encoding, set term deadlines and review correction requests.
        </p>
    </div>
    <?php if ($tab === 'monitoring' && $year): ?>
        <button class="btn btn-outline-primary no-print" type="button" onclick="window.print()">Print</button>
    <?php endif; ?>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($message): ?>
    <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>

<ul class="nav nav-tabs mb-3 no-print">
    <?php foreach ($tabs as $key => $label): ?>
        <li class="nav-item">
            <a class="nav-link <?= $tab === $key ? 'active' : '' ?>" href="?tab=<?= e($key) ?>">
                <?= e($label) ?>
                <?php if ($key === 'corrections' && $pendingCorrections): ?>
                    <span class="badge text-bg-warning"><?= $pendingCorrections ?></span>
                <?php endif; ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if (!$year && $tab !== 'corrections'): ?>
    <div class="alert alert-warning">There is no current school year.</div>

<?php elseif ($tab === 'monitoring'): ?>

    <form method="get" class="card p-3 mb-3 no-print">
        <input type="hidden" name="tab" value="monitoring">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="term">Term</label>
                <select class="form-select" id="term" name="term" onchange="this.form.submit()">
                    <?php for ($t = 1; $t <= 3; $t++): ?>
                        <option value="<?= $t ?>" <?= $term === $t ? 'selected' : '' ?>>
                            Term <?= $t ?><?= isset($schedule[$t]) ? ' · ' . e(gradingState($schedule[$t])) : '' ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="show">Show</label>
                <select class="form-select" id="show" name="show" onchange="this.form.submit()">
                    <option value="incomplete" <?= $monitorFilter === 'incomplete' ? 'selected' : '' ?>>Not yet complete</option>
                    <option value="all" <?= $monitorFilter === 'all' ? 'selected' : '' ?>>All subjects</option>
                </select>
            </div>
            <div class="col-md-6 text-md-end">
                <?php if ($deadline): ?>
                    <div class="small text-muted">Term <?= $term ?> deadline</div>
                    <strong class="<?= $pastDeadline ? 'text-danger' : '' ?>">
                        <?= e(date('F j, Y', strtotime($deadline))) ?><?= $pastDeadline ? ' · passed' : '' ?>
                    </strong>
                <?php else: ?>
                    <span class="small text-muted">No deadline set for Term <?= $term ?>.
                        <?php if ($isAdmin): ?><a href="?tab=schedule">Set the grading schedule</a>.<?php endif; ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card stat-card h-100">
                <div class="stat-label">Subject classes</div>
                <div class="stat-value"><?= (int)$totals['subjects'] ?></div>
                <div class="stat-note">Term <?= $term ?>, current school year</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card h-100 <?= $totals['pending'] && $pastDeadline ? 'border-danger' : '' ?>">
                <div class="stat-label">Not yet complete</div>
                <div class="stat-value"><?= (int)$totals['pending'] ?></div>
                <div class="stat-note"><?= $pastDeadline ? 'Past the deadline' : 'Still encoding' ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card stat-card h-100">
                <div class="stat-label">Teachers with pending grades</div>
                <div class="stat-value"><?= (int)$totals['teachers'] ?></div>
                <div class="stat-note">Out of <?= count($teacherSummary) ?></div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h5 class="mb-3">By Teacher</h5>
                <?php if (!$teacherSummary): ?>
                    <p class="text-muted mb-0">No subject classes this school year.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($teacherSummary as $teacher => $s): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                <span><?= e($teacher) ?></span>
                                <?php if ($s['pending']): ?>
                                    <span class="badge <?= $pastDeadline ? 'text-bg-danger' : 'text-bg-warning' ?>"><?= $s['pending'] ?> of <?= $s['total'] ?> pending</span>
                                <?php else: ?>
                                    <span class="badge text-bg-success">All done</span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card p-3 h-100">
                <h5 class="mb-3">Term <?= $term ?> Encoding by Subject</h5>
                <?php if (!$monitorRows): ?>
                    <p class="text-muted mb-0">
                        <?= $monitorFilter === 'incomplete' && $totals['subjects'] ? 'Every subject has complete grades for this term.' : 'No subject classes to show.' ?>
                    </p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Section</th>
                                    <th>Subject</th>
                                    <th>Teacher</th>
                                    <th class="text-center">Encoded</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($monitorRows as $r): ?>
                                    <tr class="<?= $r['overdue'] ? 'table-danger' : '' ?>">
                                        <td><?= e($r['grade_level'] . ' · ' . $r['section_name']) ?></td>
                                        <td><?= e($r['subject_name']) ?></td>
                                        <td><?= e($r['teacher_name'] ?: 'Not assigned') ?></td>
                                        <td class="text-center"><?= (int)$r['encoded'] ?> / <?= (int)$r['learners'] ?></td>
                                        <td>
                                            <span class="badge <?= $statusBadges[$r['status']] ?>"><?= e($r['status']) ?></span>
                                            <?php if ($r['overdue']): ?><span class="badge text-bg-danger">Overdue</span><?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <p class="small text-muted mt-2 mb-0">
                    Encoded counts learners with a saved Term <?= $term ?> grade. Submitted means the grades were locked for the term.
                    TLE rotation grades are tracked separately.
                </p>
            </div>
        </div>
    </div>

<?php elseif ($tab === 'schedule'): ?>

    <div class="card p-3">
        <h5 class="mb-1"><?= e($year['school_year_name']) ?> Grading Schedule</h5>
        <p class="text-muted small">The end date of each term is the grade submission deadline used in Submission Monitoring.</p>

        <?php if ($isAdmin): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="schedule">
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead class="table-light">
                    <tr><th>Term</th><th>Start</th><th>End / Deadline</th><th>Status</th><th>Manually closed</th></tr>
                </thead>
                <tbody>
                    <?php for ($i = 1; $i <= 3; $i++): ?>
                        <?php $r = $schedule[$i] ?? null; ?>
                        <tr>
                            <td>Term <?= $i ?></td>
                            <?php if ($isAdmin): ?>
                                <td><input type="date" class="form-control" name="start[<?= $i ?>]" value="<?= e($r['start_date'] ?? '') ?>" required></td>
                                <td><input type="date" class="form-control" name="end[<?= $i ?>]" value="<?= e($r['end_date'] ?? '') ?>" required></td>
                                <td><?= e(gradingState($r)) ?></td>
                                <td><input type="checkbox" class="form-check-input" name="closed[<?= $i ?>]" <?= $r && $r['manually_closed'] ? 'checked' : '' ?>
                                           aria-label="Manually close Term <?= $i ?>"></td>
                            <?php else: ?>
                                <td><?= e($r['start_date'] ?? '—') ?></td>
                                <td><?= e($r['end_date'] ?? '—') ?></td>
                                <td><?= e(gradingState($r)) ?></td>
                                <td><?= $r && $r['manually_closed'] ? 'Yes' : 'No' ?></td>
=======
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

<?php if ($y): ?>
    <?php $schedule = gradingSchedule($pdo, $y['school_year_id']); ?>

    <div class="card p-3 mb-3">
        <h5>
            <?= e($y['school_year_name']) ?> — Grading Schedule
        </h5>

        <?php if ($_SESSION['role'] === 'System Administrator'): ?>
            <form method="post">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrfToken()) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="schedule"
                >
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Term</th>
                        <th>Start</th>
                        <th>End (inclusive)</th>
                        <th>Status</th>
                        <th>Manually closed</th>
                    </tr>
                </thead>

                <tbody>
                    <?php for ($i = 1; $i <= 3; $i++): ?>
                        <?php $r = $schedule[$i] ?? null; ?>

                        <tr>
                            <td>
                                Term <?= $i ?>
                            </td>

                            <?php if ($_SESSION['role'] === 'System Administrator'): ?>
                                <td>
                                    <input
                                        type="date"
                                        class="form-control"
                                        name="start[<?= $i ?>]"
                                        value="<?= e($r['start_date'] ?? '') ?>"
                                        required
                                    >
                                </td>

                                <td>
                                    <input
                                        type="date"
                                        class="form-control"
                                        name="end[<?= $i ?>]"
                                        value="<?= e($r['end_date'] ?? '') ?>"
                                        required
                                    >
                                </td>

                                <td>
                                    <?= e(gradingState($r)) ?>
                                </td>

                                <td>
                                    <input
                                        type="checkbox"
                                        name="closed[<?= $i ?>]"
                                        <?= $r && $r['manually_closed'] ? 'checked' : '' ?>
                                    >
                                </td>
                            <?php else: ?>
                                <td>
                                    <?= e($r['start_date'] ?? '') ?>
                                </td>

                                <td>
                                    <?= e($r['end_date'] ?? '') ?>
                                </td>

                                <td>
                                    <?= e(gradingState($r)) ?>
                                </td>

                                <td>
                                    <?= $r && $r['manually_closed'] ? 'Yes' : 'No' ?>
                                </td>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            <?php endif; ?>
                        </tr>
                    <?php endfor; ?>
                </tbody>
            </table>
        </div>

<<<<<<< HEAD
        <?php if ($isAdmin): ?>
                <label class="form-label" for="reason">Reason for schedule change</label>
                <textarea id="reason" name="reason" class="form-control mb-2" maxlength="500" required></textarea>
                <button class="btn btn-primary" type="submit">Save Schedule</button>
            </form>
        <?php endif; ?>
    </div>

<?php else: ?>

    <div class="card p-3">
        <form method="get" class="d-flex gap-2 align-items-end mb-3">
            <input type="hidden" name="tab" value="corrections">
            <div>
                <label class="form-label" for="status">Request status</label>
                <select id="status" name="status" class="form-select" onchange="this.form.submit()">
                    <?php foreach (['Pending', 'Approved', 'Rejected', 'All'] as $option): ?>
                        <option <?= $filter === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <noscript><button class="btn btn-secondary" type="submit">Filter</button></noscript>
        </form>

        <?php if (!$rows): ?>
            <p class="text-muted mb-0">No <?= $filter === 'All' ? '' : strtolower($filter) . ' ' ?>correction requests.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Student / Subject</th>
                            <th>Term</th>
                            <th>Previous</th>
                            <th>Proposed</th>
                            <th>Reason</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td>
                                    <strong><?= e($r['last_name'] . ', ' . $r['first_name']) ?></strong>
                                    <div class="small text-muted"><?= e($r['subject_name'] . ' · ' . $r['school_year_name']) ?></div>
                                    <?php if ($r['teacher_name']): ?>
                                        <div class="small text-muted">Requested by <?= e($r['teacher_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($r['grading_period']) ?></td>
                                <td><?= e($r['old_grade'] ?? $r['old_status'] ?? '') ?></td>
                                <td><?= e($r['proposed_grade']) ?></td>
                                <td><?= e($r['reason']) ?></td>
                                <td>
                                    <?php if ($r['request_status'] === 'Pending' && $canReview): ?>
                                        <form method="post" class="d-flex gap-1">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">
                                            <button class="btn btn-sm btn-primary" name="action" value="approve">Approve</button>
                                            <button class="btn btn-sm btn-outline-secondary" name="action" value="reject">Reject</button>
                                        </form>
                                    <?php else: ?>
                                        <?= e($r['request_status']) ?>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="d-flex gap-2">
            <?php if ($page > 1): ?>
                <a class="btn btn-outline-secondary btn-sm" href="?<?= e(http_build_query(['tab' => 'corrections', 'status' => $filter, 'page' => $page - 1])) ?>">Previous</a>
            <?php endif; ?>
            <?php if ($more): ?>
                <a class="btn btn-outline-secondary btn-sm" href="?<?= e(http_build_query(['tab' => 'corrections', 'status' => $filter, 'page' => $page + 1])) ?>">Next</a>
            <?php endif; ?>
        </div>
    </div>

<?php endif; ?>

=======
        <?php if ($_SESSION['role'] === 'System Administrator'): ?>
            <label>
                Reason for schedule change
            </label>

            <textarea
                name="reason"
                class="form-control mb-2"
                maxlength="500"
                required
            ></textarea>

            <button class="btn btn-primary">
                Save Schedule
            </button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="card p-3">
    <h5>Correction Requests</h5>

    <div class="table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <th>Student / Subject</th>
                    <th>Term</th>
                    <th>Previous</th>
                    <th>Proposed</th>
                    <th>Reason</th>
                    <th>Status / Action</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <?= e(
                                $r['last_name']
                                . ', '
                                . $r['first_name']
                                . ' / '
                                . $r['subject_name']
                                . ' / '
                                . $r['school_year_name']
                            ) ?>
                        </td>

                        <td>
                            <?= e($r['grading_period']) ?>
                        </td>

                        <td>
                            <?= e($r['old_grade'] ?? $r['old_status'] ?? '') ?>
                        </td>

                        <td>
                            <?= e($r['proposed_grade']) ?>
                        </td>

                        <td>
                            <?= e($r['reason']) ?>
                        </td>

                        <td>
                            <?= e($r['request_status']) ?>

                            <?php if ($r['request_status'] === 'Pending'): ?>
                                <form method="post" class="d-flex gap-1">
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e(csrfToken()) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="request_id"
                                        value="<?= $r['request_id'] ?>"
                                    >

                                    <button
                                        class="btn btn-sm btn-primary"
                                        name="action"
                                        value="approve"
                                    >
                                        Approve
                                    </button>

                                    <button
                                        class="btn btn-sm btn-outline-secondary"
                                        name="action"
                                        value="reject"
                                    >
                                        Reject
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php require 'includes/footer.php'; ?>
