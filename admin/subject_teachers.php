<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';

requireRole(['System Administrator']);

function setupRows(PDO $pdo, string $sql, array $args = []): array
{
    $q = $pdo->prepare($sql);
    $q->execute($args);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function saveTeacherSubjects(PDO $pdo, int $teacherId, array $subjectIds, int $userId): string
{
    $pdo->beginTransaction();

    $teacher = setupRows(
        $pdo,
        "SELECT t.teacher_id, t.last_name, t.first_name FROM teachers t JOIN users u ON u.user_id = t.user_id
         WHERE t.teacher_id = ? AND u.role IN ('Subject Teacher', 'Teacher Adviser') FOR UPDATE",
        [$teacherId]
    );
    if (!$teacher) {
        throw new RuntimeException('Teacher not found.');
    }

    $valid = array_map('intval', array_column(setupRows($pdo, "SELECT subject_id FROM subjects WHERE subject_status = 'Active'"), 'subject_id'));
    $wanted = array_values(array_intersect($valid, array_map('intval', $subjectIds)));
    $current = array_map('intval', array_column(setupRows($pdo, 'SELECT subject_id FROM teacher_subjects WHERE teacher_id = ?', [$teacherId]), 'subject_id'));
    $removed = array_diff($current, $wanted);

    if ($removed) {
        $placeholders = implode(',', array_fill(0, count($removed), '?'));
        $busy = setupRows(
            $pdo,
            "SELECT s.subject_name, cs.grade_level, cs.section_name
             FROM section_subjects ss
             JOIN subjects s ON s.subject_id = ss.subject_id
             JOIN class_sections cs ON cs.section_id = ss.section_id
             JOIN school_years sy ON sy.school_year_id = cs.school_year_id
             WHERE ss.teacher_id = ? AND sy.year_status = 'Current' AND ss.subject_id IN ($placeholders)",
            [$teacherId, ...array_values($removed)]
        );
        if ($busy) {
            $classes = array_map(static fn($b) => $b['subject_name'] . ' (' . $b['grade_level'] . ' ' . $b['section_name'] . ')', $busy);
            throw new RuntimeException('This teacher still teaches ' . implode(', ', $classes) . '. Ask the adviser to change the teacher first.');
        }
        $pdo->prepare("DELETE FROM teacher_subjects WHERE teacher_id = ? AND subject_id IN ($placeholders)")
            ->execute([$teacherId, ...array_values($removed)]);
    }

    $insert = $pdo->prepare('INSERT IGNORE INTO teacher_subjects (teacher_id, subject_id, assigned_by) VALUES (?, ?, ?)');
    foreach (array_diff($wanted, $current) as $subjectId) {
        $insert->execute([$teacherId, $subjectId, $userId]);
    }

    $pdo->commit();

    return $teacher[0]['last_name'] . ', ' . $teacher[0]['first_name'] . ' now handles ' . count($wanted) . ' subject(s).';
}

function addTimeSlot(PDO $pdo, string $start, string $end): string
{
    foreach ([$start, $end] as $time) {
        if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
            throw new RuntimeException('Enter valid start and end times.');
        }
    }
    if ($start >= $end) {
        throw new RuntimeException('The end time must be later than the start time.');
    }

    $overlap = setupRows(
        $pdo,
        'SELECT TIME_FORMAT(start_time, "%h:%i %p") AS s, TIME_FORMAT(end_time, "%h:%i %p") AS e FROM class_time_slots WHERE start_time < ? AND end_time > ?',
        [$end . ':00', $start . ':00']
    );
    if ($overlap) {
        throw new RuntimeException('That time overlaps the ' . $overlap[0]['s'] . '–' . $overlap[0]['e'] . ' slot.');
    }

    $pdo->prepare('INSERT INTO class_time_slots (start_time, end_time) VALUES (?, ?)')->execute([$start . ':00', $end . ':00']);

    return 'Time slot added.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $back = 'subject_teachers.php';

    try {
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'teacher_subjects') {
            $message = saveTeacherSubjects($pdo, (int)($_POST['teacher_id'] ?? 0), (array)($_POST['subject_ids'] ?? []), (int)$_SESSION['user_id']);
        } elseif ($action === 'add_slot') {
            $message = addTimeSlot($pdo, (string)($_POST['start_time'] ?? ''), (string)($_POST['end_time'] ?? ''));
        } elseif ($action === 'delete_slot') {
            $pdo->prepare('DELETE FROM class_time_slots WHERE slot_id = ?')->execute([(int)($_POST['slot_id'] ?? 0)]);
            $message = 'Time slot removed. Classes already scheduled at that time keep their schedule.';
        } else {
            throw new RuntimeException('Unknown action.');
        }

        flashRedirect($back, 'success', $message);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flashRedirect($back, 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Subject teachers: ' . $e->getMessage());
        flashRedirect($back, 'danger', 'Unable to save. Check that the database update (alter_tables.sql) was applied.');
    }
}

$subjects = setupRows($pdo, "SELECT subject_id, subject_code, subject_name, grade_level FROM subjects WHERE subject_status = 'Active' ORDER BY grade_level, subject_name");
$subjectsByGrade = [];
foreach ($subjects as $subject) {
    $subjectsByGrade[$subject['grade_level']][] = $subject;
}

$teachers = setupRows(
    $pdo,
    "SELECT t.teacher_id, t.first_name, t.last_name, u.role,
            (SELECT COUNT(*) FROM section_subjects ss JOIN class_sections cs ON cs.section_id = ss.section_id
             JOIN school_years sy ON sy.school_year_id = cs.school_year_id
             WHERE ss.teacher_id = t.teacher_id AND sy.year_status = 'Current') AS classes
     FROM teachers t
     JOIN users u ON u.user_id = t.user_id
     WHERE t.employment_status = 'Active' AND u.account_status = 'Active' AND u.role IN ('Subject Teacher', 'Teacher Adviser')
     ORDER BY t.last_name, t.first_name"
);

$assigned = [];
foreach (setupRows($pdo, 'SELECT ts.teacher_id, ts.subject_id, s.subject_name FROM teacher_subjects ts JOIN subjects s ON s.subject_id = ts.subject_id ORDER BY s.subject_name') as $row) {
    $assigned[(int)$row['teacher_id']][(int)$row['subject_id']] = $row['subject_name'];
}

$slots = setupRows($pdo, 'SELECT slot_id, start_time, end_time FROM class_time_slots ORDER BY start_time');

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Subject Teachers &amp; Time Slots</h1>
        <p>Choose the subjects each teacher can handle and the time slots advisers pick from in Class Setup.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-8">
        <div class="card p-3">
            <h5 class="mb-1">Subject Teachers</h5>
            <p class="small text-muted">A teacher can handle several subjects. Advisers can only choose teachers assigned to a subject.</p>

            <?php if (!$teachers): ?>
                <p class="text-muted mb-0">No active Subject Teacher or Teacher Adviser accounts yet.</p>
            <?php endif; ?>

            <?php foreach ($teachers as $teacher): ?>
                <?php $tid = (int)$teacher['teacher_id']; $mine = $assigned[$tid] ?? []; ?>
                <details class="border rounded p-2 mb-2">
                    <summary class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>
                            <strong><?= e($teacher['last_name'] . ', ' . $teacher['first_name']) ?></strong>
                            <span class="small text-muted"><?= e($teacher['role']) ?> · <?= (int)$teacher['classes'] ?> class(es) this year</span>
                        </span>
                        <span class="small">
                            <?php if ($mine): ?>
                                <?php foreach ($mine as $name): ?><span class="badge text-bg-light border me-1"><?= e($name) ?></span><?php endforeach; ?>
                            <?php else: ?>
                                <span class="text-muted">No subjects yet</span>
                            <?php endif; ?>
                        </span>
                    </summary>

                    <form method="post" class="mt-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="teacher_subjects">
                        <input type="hidden" name="teacher_id" value="<?= $tid ?>">
                        <div class="row g-3">
                            <?php foreach ($subjectsByGrade as $grade => $gradeSubjects): ?>
                                <div class="col-sm-6 col-lg-4">
                                    <div class="fw-semibold small mb-1"><?= e($grade) ?></div>
                                    <?php foreach ($gradeSubjects as $subject): ?>
                                        <?php $sid = (int)$subject['subject_id']; ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="subject_ids[]" value="<?= $sid ?>"
                                                   id="ts-<?= $tid ?>-<?= $sid ?>" <?= isset($mine[$sid]) ? 'checked' : '' ?>>
                                            <label class="form-check-label small" for="ts-<?= $tid ?>-<?= $sid ?>"><?= e($subject['subject_name']) ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="btn btn-primary btn-sm mt-3">Save Subjects</button>
                    </form>
                </details>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="col-xl-4">
        <div class="card p-3">
            <h5 class="mb-1">Class Time Slots</h5>
            <p class="small text-muted">Advisers schedule each subject in one of these slots. Change them anytime; existing schedules are kept.</p>

            <table class="table table-sm align-middle">
                <tbody>
                    <?php foreach ($slots as $slot): ?>
                        <tr>
                            <td><?= e(date('g:i A', strtotime($slot['start_time'])) . ' – ' . date('g:i A', strtotime($slot['end_time']))) ?></td>
                            <td class="text-end">
                                <form method="post" onsubmit="return confirm('Remove this time slot?');">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete_slot">
                                    <input type="hidden" name="slot_id" value="<?= (int)$slot['slot_id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$slots): ?><tr><td class="text-muted">No time slots yet.</td></tr><?php endif; ?>
                </tbody>
            </table>

            <form method="post" class="row g-2 align-items-end">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="add_slot">
                <div class="col-5">
                    <label class="form-label" for="slot-start">Start</label>
                    <input class="form-control" type="time" id="slot-start" name="start_time" required>
                </div>
                <div class="col-5">
                    <label class="form-label" for="slot-end">End</label>
                    <input class="form-control" type="time" id="slot-end" name="end_time" required>
                </div>
                <div class="col-2">
                    <button class="btn btn-primary w-100" aria-label="Add time slot">Add</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
