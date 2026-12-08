<?php
chdir(dirname(__DIR__));

session_start();
require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['Teacher Adviser']);

$teacherStmt = $pdo->prepare('SELECT teacher_id FROM teachers WHERE user_id = ?');
$teacherStmt->execute([$_SESSION['user_id']]);
$teacherId = (int)$teacherStmt->fetchColumn();

$sectionsStmt = $pdo->prepare("
<<<<<<< HEAD
    SELECT cs.section_id, cs.grade_level, cs.section_name, sy.school_year_name, sy.start_date, sy.end_date
=======
    SELECT cs.section_id, cs.grade_level, cs.section_name, sy.school_year_name
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    FROM class_sections cs
    JOIN school_years sy ON sy.school_year_id = cs.school_year_id
    WHERE cs.adviser_teacher_id = ? AND sy.year_status = 'Current'
    ORDER BY cs.grade_level, cs.section_name
");
$sectionsStmt->execute([$teacherId]);
$sections = $sectionsStmt->fetchAll(PDO::FETCH_ASSOC);

<<<<<<< HEAD
$sectionId = (int)($_POST['section_id'] ?? $_GET['section_id'] ?? ($sections[0]['section_id'] ?? 0));
=======
$sectionId = (int)($_GET['section_id'] ?? $_POST['section_id'] ?? ($sections[0]['section_id'] ?? 0));
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
$allowed = array_column($sections, 'section_id');
if (!in_array($sectionId, array_map('intval', $allowed), true)) {
    $sectionId = 0;
}

<<<<<<< HEAD
$date = (string)($_POST['date'] ?? $_GET['date'] ?? date('Y-m-d'));
=======
$date = (string)($_GET['date'] ?? $_POST['date'] ?? date('Y-m-d'));
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
    $date = date('Y-m-d');
}

$error = '';
$success = '';
$students = [];

if ($sectionId) {
    $q = $pdo->prepare("
<<<<<<< HEAD
        SELECT e.enrollment_id, e.student_lrn, e.enrollment_status, st.last_name, st.first_name, st.sex
=======
        SELECT e.enrollment_id, e.student_lrn, st.last_name, st.first_name, st.sex
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        FROM enrollments e
        JOIN students st ON st.student_lrn = e.student_lrn
        JOIN class_sections cs ON cs.section_id = e.section_id
        WHERE e.section_id = ?
          AND e.school_year_id = cs.school_year_id
<<<<<<< HEAD
          AND e.enrollment_status IN ('Officially Enrolled','Temporarily Enrolled')
          AND e.enrollment_date <= ?
        ORDER BY st.sex = 'Female', st.last_name, st.first_name
=======
          AND e.enrollment_status = 'Officially Enrolled'
          AND e.enrollment_date <= ?
        ORDER BY st.last_name, st.first_name
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    ");
    $q->execute([$sectionId, $date]);
    $students = $q->fetchAll(PDO::FETCH_ASSOC);
}

<<<<<<< HEAD
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {
=======
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    try {
        if (!$sectionId) {
            throw new RuntimeException('No advisory section assigned.');
        }
        if (!hash_equals((string)($_SESSION['attendance_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Session expired. Reload the page.');
        }
<<<<<<< HEAD
        foreach ($sections as $section) { if ((int)$section['section_id'] === $sectionId && ($date < $section['start_date'] || $date > $section['end_date'])) throw new RuntimeException('Date is outside the school year.'); }
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('Future dates cannot be marked.');
        }
        if ((int)date('N', strtotime($date)) >= 6) {
            throw new RuntimeException('Weekend attendance needs school calendar verification.');
        }
        if (!$students) {
<<<<<<< HEAD
            throw new RuntimeException('No active enrolled students for this date.');
=======
            throw new RuntimeException('No officially enrolled students for this date.');
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        }

        $valid = ['Present', 'Absent', 'Tardy', 'Excused'];
        $posted = $_POST['status'] ?? [];
<<<<<<< HEAD
        $postedRemarks = is_array($_POST['remarks'] ?? null) ? $_POST['remarks'] : [];
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

        if (!is_array($posted) || count($posted) !== count($students)) {
            throw new RuntimeException('Please mark every learner before saving.');
        }

        foreach ($students as $s) {
            $id = (int)$s['enrollment_id'];
            if (!isset($posted[$id]) || !in_array($posted[$id], $valid, true)) {
                throw new RuntimeException('Please mark every learner before saving.');
            }
        }

        $pdo->beginTransaction();

        $save = $pdo->prepare('
            INSERT INTO official_daily_attendance (enrollment_id, attendance_date, attendance_status, remarks, recorded_by)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                attendance_status = VALUES(attendance_status),
                remarks = VALUES(remarks),
                recorded_by = VALUES(recorded_by)
        ');

        foreach ($students as $s) {
            $id = (int)$s['enrollment_id'];
<<<<<<< HEAD
            $remark = trim((string)($postedRemarks[$id] ?? ''));
            $remark = $remark === '' ? null : mb_substr($remark, 0, 255);
            $save->execute([$id, $date, $posted[$id], $remark, (int)$_SESSION['user_id']]);
        }

        $pdo->commit();
        $success = 'Attendance for ' . date('F j, Y', strtotime($date)) . ' saved. It is included in this month\'s SF 2 automatically.';
=======
            $save->execute([$id, $date, $posted[$id], null, (int)$_SESSION['user_id']]);
        }

        $pdo->commit();
        $success = 'Official daily attendance saved successfully.';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Adviser attendance: ' . $ex->getMessage());
        $error = $ex instanceof PDOException
            ? 'Unable to save. Check if you imported 01_official_attendance.sql.'
            : $ex->getMessage();
    }
}

if (empty($_SESSION['attendance_csrf'])) {
    $_SESSION['attendance_csrf'] = bin2hex(random_bytes(24));
}

$existing = [];
<<<<<<< HEAD
$existingRemarks = [];
if ($sectionId) {
    try {
        $q = $pdo->prepare('
            SELECT a.enrollment_id, a.attendance_status, a.remarks
=======
if ($sectionId) {
    try {
        $q = $pdo->prepare('
            SELECT a.enrollment_id, a.attendance_status
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            FROM official_daily_attendance a
            JOIN enrollments e ON e.enrollment_id = a.enrollment_id
            WHERE e.section_id = ? AND a.attendance_date = ?
        ');
        $q->execute([$sectionId, $date]);
<<<<<<< HEAD
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existing[(int)$row['enrollment_id']] = $row['attendance_status'];
            $existingRemarks[(int)$row['enrollment_id']] = $row['remarks'];
        }
=======
        $existing = $q->fetchAll(PDO::FETCH_KEY_PAIR);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    } catch (PDOException $ex) {
        $error = 'Official attendance table is missing. Import 01_official_attendance.sql first.';
    }
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Official Daily Attendance</h1>
<<<<<<< HEAD
        <p>Encode attendance once a day. The monthly SF 2 is generated from these records automatically.</p>
    </div>
    <?php if ($sectionId): ?>
        <a class="btn btn-outline-primary"
           href="../admin/principal_reports.php?<?= e(http_build_query(['form' => 'SF2', 'section_id' => $sectionId, 'month' => substr($date, 0, 7), 'generate' => 1])) ?>">
            SF 2 for <?= e(date('F Y', strtotime($date))) ?>
        </a>
    <?php endif; ?>
=======
        <p>Advisory class attendance for SF2 and monthly summaries. One record per learner per school day.</p>
    </div>
    <a class="btn btn-outline-primary" href="../advisers/adviser_monthly_attendance.php?section_id=<?= $sectionId ?>">Monthly Summary</a>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
</div>

<?php if ($error): ?>
    <div class="alert alert-warning"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>

<div class="card p-3 mb-3">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-md-7">
            <label class="form-label fw-semibold">My Advisory Section</label>
<<<<<<< HEAD
            <?php if (count($sections) > 1): ?>
                <select class="form-select" name="section_id" required>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?= (int)$s['section_id'] ?>" <?= $sectionId === (int)$s['section_id'] ? 'selected' : '' ?>>
                            <?= e($s['school_year_name'] . ' · ' . $s['grade_level'] . ' · ' . $s['section_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php elseif ($sections): ?>
                <input type="hidden" name="section_id" value="<?= (int)$sections[0]['section_id'] ?>">
                <div class="form-control bg-light"><?= e($sections[0]['school_year_name'] . ' · ' . $sections[0]['grade_level'] . ' · ' . $sections[0]['section_name']) ?></div>
            <?php else: ?>
                <div class="form-control bg-light text-muted">No advisory section</div>
            <?php endif; ?>
=======
            <select class="form-select" name="section_id" required>
                <?php foreach ($sections as $s): ?>
                    <option value="<?= (int)$s['section_id'] ?>" <?= $sectionId === (int)$s['section_id'] ? 'selected' : '' ?>>
                        <?= e($s['school_year_name'] . ' · ' . $s['grade_level'] . ' · ' . $s['section_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        </div>

        <div class="col-md-3">
            <label class="form-label fw-semibold">Attendance Date</label>
<<<<<<< HEAD
            <input class="form-control" type="date" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>" required onchange="this.form.submit()">
=======
            <input class="form-control" type="date" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>" required>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        </div>

        <div class="col-md-2">
            <button class="btn btn-primary w-100">Load</button>
        </div>
    </form>
</div>

<?php if (!$sections): ?>
    <div class="alert alert-info">No current advisory section assigned.</div>
<?php elseif (!$students): ?>
<<<<<<< HEAD
    <div class="alert alert-info">
        No enrolled learners in this section for the selected date.
        <a href="../shared/modules.php?module=enrollments">Enroll registered students</a> first.
    </div>
<?php else: ?>
    <div class="card p-3">
        <form method="post" id="attendanceForm">
            <input type="hidden" name="save_attendance" value="1">
=======
    <div class="alert alert-info">No officially enrolled learners in this section for the selected date.</div>
<?php else: ?>
    <div class="card p-3">
        <form method="post" id="attendanceForm">
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
            <input type="hidden" name="csrf" value="<?= e($_SESSION['attendance_csrf']) ?>">
            <input type="hidden" name="section_id" value="<?= $sectionId ?>">
            <input type="hidden" name="date" value="<?= e($date) ?>">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="mb-1">Learners <span class="text-muted">(<?= count($students) ?>)</span></h5>
<<<<<<< HEAD
                    <small class="text-muted">Choose P, A, T, or E. Every learner must be marked before saving.</small>
=======
                    <small class="text-muted">Choose P, A, T, or E. Unmarked learners are not saved.</small>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                </div>
                <button class="btn btn-outline-primary btn-sm" type="button" onclick="document.querySelectorAll('input[data-attendance][value=Present]').forEach(el => el.checked = true); updateCounts()">Mark All Present</button>
            </div>

            <div class="row g-2 mb-3">
                <div class="col"><div class="border rounded p-2 text-center">Present <strong id="countPresent">0</strong></div></div>
                <div class="col"><div class="border rounded p-2 text-center">Absent <strong id="countAbsent">0</strong></div></div>
<<<<<<< HEAD
                <div class="col"><div class="border rounded p-2 text-center">Tardy <strong id="countTardy">0</strong></div></div>
                <div class="col"><div class="border rounded p-2 text-center">Excused <strong id="countExcused">0</strong></div></div>
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                <div class="col"><div class="border rounded p-2 text-center">Unmarked <strong id="countUnmarked">0</strong></div></div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Learner</th>
                            <th>Attendance</th>
<<<<<<< HEAD
                            <th>Remarks <span class="text-muted small fw-normal">(optional)</span></th>
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $i => $s):
                            $id = (int)$s['enrollment_id'];
                        ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td>
                                    <strong><?= e($s['last_name'] . ', ' . $s['first_name']) ?></strong>
<<<<<<< HEAD
                                    <div class="text-muted small">
                                        <?= e($s['student_lrn']) ?> · <?= e($s['sex'] === 'Female' ? 'F' : 'M') ?>
                                        <?php if ($s['enrollment_status'] === 'Temporarily Enrolled'): ?>
                                            · <span class="badge text-bg-warning">Temporarily Enrolled</span>
                                        <?php endif; ?>
                                    </div>
=======
                                    <div class="text-muted small"><?= e($s['student_lrn']) ?></div>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach (['Present' => 'P', 'Absent' => 'A', 'Tardy' => 'T', 'Excused' => 'E'] as $status => $short): ?>
                                            <label class="btn btn-sm btn-outline-secondary">
                                                <input
                                                    data-attendance
                                                    type="radio"
                                                    name="status[<?= $id ?>]"
                                                    value="<?= $status ?>"
                                                    <?= ($existing[$id] ?? '') === $status ? 'checked' : '' ?>
                                                    onchange="updateCounts()"
                                                >
                                                <?= $short ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
<<<<<<< HEAD
                                <td>
                                    <input class="form-control form-control-sm" name="remarks[<?= $id ?>]" maxlength="255"
                                           value="<?= e($existingRemarks[$id] ?? '') ?>" placeholder="e.g. sick, family emergency"
                                           aria-label="Remarks for <?= e($s['last_name']) ?>">
                                </td>
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <small class="text-muted">P = Present · A = Absent · T = Tardy · E = Excused</small>
                <button class="btn btn-primary" type="submit" <?= $error ? 'disabled' : '' ?>>Save Attendance</button>
            </div>
        </form>
    </div>

    <script>
    function updateCounts() {
        const all = document.querySelectorAll('input[data-attendance]');
        const chosen = [...all].filter(x => x.checked);
        document.getElementById('countPresent').textContent = chosen.filter(x => x.value === 'Present').length;
        document.getElementById('countAbsent').textContent = chosen.filter(x => x.value === 'Absent').length;
<<<<<<< HEAD
        document.getElementById('countTardy').textContent = chosen.filter(x => x.value === 'Tardy').length;
        document.getElementById('countExcused').textContent = chosen.filter(x => x.value === 'Excused').length;
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        document.getElementById('countUnmarked').textContent = <?= count($students) ?> - chosen.length;
    }
    updateCounts();
    </script>
<?php endif; ?>

<<<<<<< HEAD
<?php require 'includes/footer.php'; ?>
=======
<?php require 'includes/footer.php'; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
