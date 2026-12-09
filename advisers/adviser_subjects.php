<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/class_schedule.php';

requireRole(['Teacher Adviser']);

function advisorySection(PDO $pdo, bool $lock = false): ?array
{
    $q = $pdo->prepare(
        "SELECT cs.*, sy.school_year_name
         FROM class_sections cs
         JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE t.user_id = ? AND sy.year_status = 'Current'
         LIMIT 1" . ($lock ? ' FOR UPDATE' : '')
    );
    $q->execute([$_SESSION['user_id']]);

    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function availableSubjects(PDO $pdo, array $section): array
{
    $q = $pdo->prepare(
        "SELECT s.subject_id, s.subject_code, s.subject_name,
                EXISTS (SELECT 1 FROM subject_elective_clusters sec WHERE sec.subject_id = s.subject_id) AS is_elective
         FROM subjects s
         WHERE s.grade_level = ? AND s.subject_status = 'Active'
           AND NOT EXISTS (SELECT 1 FROM section_subjects ss WHERE ss.section_id = ? AND ss.subject_id = s.subject_id)
           AND (
               NOT EXISTS (SELECT 1 FROM subject_elective_clusters sec WHERE sec.subject_id = s.subject_id)
               OR EXISTS (SELECT 1 FROM subject_elective_clusters sec
                          JOIN elective_clusters ec ON ec.cluster_id = sec.cluster_id
                          WHERE sec.subject_id = s.subject_id AND ec.is_active = 1 AND ec.track <=> ?)
           )
         ORDER BY is_elective, s.subject_name"
    );
    $q->execute([$section['grade_level'], $section['section_id'], $section['shs_track']]);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function saveClassRow(PDO $pdo, array $section, array $input): string
{
    $rows = sectionClassRows($pdo, (int)$section['section_id']);
    $id = (int)($input['section_subject_id'] ?? 0);
    if (!isset($rows[$id])) {
        throw new RuntimeException('That subject is not in your class.');
    }
    $row = $rows[$id];

    $row['days'] = scheduleDayList(implode(',', array_filter((array)($input['days'] ?? []), 'is_string')));
    $slot = (string)($input['slot'] ?? '');

    if ($slot === 'current' && $row['start'] !== '') {
    } elseif ($slot === '') {
        $row['start'] = '';
        $row['end'] = '';
    } else {
        $slots = classTimeSlots($pdo);
        if (!isset($slots[(int)$slot])) {
            throw new RuntimeException('Choose one of the school time slots.');
        }
        $row['start'] = $slots[(int)$slot]['start'];
        $row['end'] = $slots[(int)$slot]['end'];
    }

    if (($row['days'] === []) !== ($row['start'] === '')) {
        throw new RuntimeException('Choose both the days and the time for ' . $row['label'] . ', or leave both blank.');
    }

    $teacher = (int)($input['teacher_id'] ?? 0);
    if ($teacher) {
        $qualified = qualifiedTeachers($pdo, [$row['subject']])[$row['subject']] ?? [];
        if (!isset($qualified[$teacher])) {
            throw new RuntimeException('That teacher is not assigned to handle ' . $row['label'] . '. Ask the Administrator to add the subject to the teacher.');
        }
    }
    $row['teacher'] = $teacher ?: null;

    $room = trim((string)($input['room'] ?? ''));
    if (mb_strlen($room) > 40) {
        throw new RuntimeException('The room name is too long.');
    }

    $conflict = sectionTimeConflict($row, $rows)
        ?? teacherTimeConflict($row, $rows, teacherBusyTimes($pdo, (int)$section['section_id']));
    if ($conflict !== null) {
        throw new RuntimeException($conflict);
    }

    $pdo->prepare('UPDATE section_subjects SET schedule_days = ?, start_time = ?, end_time = ?, teacher_id = ?, room = ? WHERE section_subject_id = ?')
        ->execute([
            $row['days'] ? implode(',', $row['days']) : null,
            $row['start'] !== '' ? $row['start'] . ':00' : null,
            $row['end'] !== '' ? $row['end'] . ':00' : null,
            $row['teacher'],
            $room !== '' ? $room : null,
            $id,
        ]);

    return $row['label'] . ' saved.';
}

$section = advisorySection($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        $pdo->beginTransaction();
        $section = advisorySection($pdo, true);
        if (!$section) {
            throw new RuntimeException('You have no advisory section this school year.');
        }

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'add_subject') {
            $subjectId = (int)($_POST['subject_id'] ?? 0);
            $allowed = array_map('intval', array_column(availableSubjects($pdo, $section), 'subject_id'));
            if (!in_array($subjectId, $allowed, true)) {
                throw new RuntimeException('That subject is not available for your class or was already added.');
            }
            $pdo->prepare('INSERT INTO section_subjects (section_id, subject_id) VALUES (?, ?)')->execute([$section['section_id'], $subjectId]);
            $message = 'Subject added. Set its days, time and teacher below.';
        } elseif ($action === 'save_row') {
            $message = saveClassRow($pdo, $section, $_POST);
        } elseif ($action === 'remove_subject') {
            $rows = sectionClassRows($pdo, (int)$section['section_id']);
            $id = (int)($_POST['section_subject_id'] ?? 0);
            if (!isset($rows[$id])) {
                throw new RuntimeException('That subject is not in your class.');
            }
            if ($rows[$id]['in_use']) {
                throw new RuntimeException($rows[$id]['label'] . ' already has grades or enrolled electives, so it cannot be removed.');
            }
            $pdo->prepare('DELETE FROM section_subjects WHERE section_subject_id = ?')->execute([$id]);
            $message = $rows[$id]['label'] . ' removed from your class.';
        } else {
            throw new RuntimeException('Unknown action.');
        }

        $pdo->commit();
        flashRedirect('adviser_subjects.php', 'success', $message);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flashRedirect('adviser_subjects.php', 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Class setup: ' . $e->getMessage());
        flashRedirect('adviser_subjects.php', 'danger', 'Unable to save. Check that the database update (alter_tables.sql) was applied.');
    }
}

$rows = $section ? sectionClassRows($pdo, (int)$section['section_id']) : [];
$available = $section ? availableSubjects($pdo, $section) : [];
$slots = classTimeSlots($pdo);
$qualified = qualifiedTeachers($pdo, array_unique(array_column($rows, 'subject')));
$busy = $section ? teacherBusyTimes($pdo, (int)$section['section_id']) : [];

$slotIdFor = static function (array $row) use ($slots): string {
    foreach ($slots as $slot) {
        if ($slot['start'] === $row['start'] && $slot['end'] === $row['end']) {
            return (string)$slot['id'];
        }
    }

    return $row['start'] !== '' ? 'current' : '';
};

$scheduleData = [
    'slots' => array_values($slots),
    'rows'  => array_map(static fn($r) => [
        'id' => $r['id'], 'label' => $r['label'], 'teacher' => $r['teacher'], 'days' => $r['days'],
        'start' => $r['start'], 'end' => $r['end'], 'elective' => $r['elective'],
    ], array_values($rows)),
    'busy'  => $busy,
];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Subjects &amp; Class Schedule</h1>
        <p>Choose your class subjects, then set each subject's days, time slot and teacher.</p>
    </div>
    <?php if ($rows): ?>
        <a class="btn btn-outline-primary" href="../teachers/teacher_schedule.php">View Schedule</a>
    <?php endif; ?>
</div>

<?php if (!$section): ?>
    <div class="alert alert-info">You have no advisory section this school year. Ask the Registrar or Administrator to assign one.</div>
<?php else: ?>
    <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between flex-wrap gap-2 align-items-end">
            <div>
                <div class="text-muted small">My advisory section · <?= e($section['school_year_name']) ?></div>
                <h4 class="mb-0">
                    <?= e($section['grade_level'] . ' · ' . $section['section_name']) ?>
                    <?php if ($section['shs_track']): ?><span class="badge text-bg-secondary fs-6"><?= e($section['shs_track']) ?></span><?php endif; ?>
                </h4>
            </div>

            <?php if ($available): ?>
                <form method="post" class="d-flex gap-2 flex-wrap">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="add_subject">
                    <select class="form-select" name="subject_id" required aria-label="Subject to add">
                        <option value="">Add a <?= e($section['grade_level']) ?> subject</option>
                        <?php foreach ([0 => 'Subjects', 1 => 'Electives'] as $isElective => $groupLabel): ?>
                            <?php $group = array_filter($available, static fn($s) => (int)$s['is_elective'] === $isElective); ?>
                            <?php if ($group): ?>
                                <optgroup label="<?= e($groupLabel) ?>">
                                    <?php foreach ($group as $subject): ?>
                                        <option value="<?= (int)$subject['subject_id'] ?>"><?= e($subject['subject_name'] . ' (' . $subject['subject_code'] . ')') ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary">Add Subject</button>
                </form>
            <?php else: ?>
                <span class="small text-muted">All <?= e($section['grade_level']) ?> subjects are already in your class.</span>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$slots): ?>
        <div class="alert alert-warning">No class time slots are set up yet. Ask the Administrator to add them in Grading Management → Class Time Slots.</div>
    <?php endif; ?>

    <?php if (!$rows): ?>
        <div class="card p-4 text-muted">No subjects yet. Add the subjects for your class using the list above.</div>
    <?php else: ?>
        <p class="small text-muted mb-2">
            Pick the days first; time slots already taken by another subject in your class on those days are greyed out.
            Only teachers assigned to the subject are listed, and teachers who already have a class at that time are greyed out.
        </p>

        <?php foreach ($rows as $row): ?>
            <?php $teachers = $qualified[$row['subject']] ?? []; $slotValue = $slotIdFor($row); ?>
            <form method="post" class="card p-3 mb-2 class-row" data-row="<?= $row['id'] ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="save_row">
                <input type="hidden" name="section_subject_id" value="<?= $row['id'] ?>">

                <div class="row g-2 align-items-end">
                    <div class="col-lg-3">
                        <strong><?= e($row['label']) ?></strong>
                        <div class="small text-muted">
                            <?= e($row['code']) ?><?= $row['elective'] ? ' · Elective' : '' ?>
                            <?php if ($row['start'] !== ''): ?>
                                · <?= e(implode(', ', array_map(static fn($d) => SCHEDULE_DAYS[$d], $row['days'])) . ' ' . scheduleTimeLabel($row['start'], $row['end'])) ?>
                            <?php else: ?>
                                · <span class="text-warning">Not scheduled</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="col-lg-3">
                        <span class="form-label d-block">Days</span>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach (SCHEDULE_DAYS as $code => $label): ?>
                                <label class="form-check-label small">
                                    <input class="form-check-input" type="checkbox" name="days[]" value="<?= $code ?>" <?= in_array($code, $row['days'], true) ? 'checked' : '' ?>>
                                    <?= e($label) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label" for="slot-<?= $row['id'] ?>">Time</label>
                        <select class="form-select form-select-sm" id="slot-<?= $row['id'] ?>" name="slot">
                            <option value="">Not scheduled</option>
                            <?php if ($slotValue === 'current'): ?>
                                <option value="current" data-start="<?= e($row['start']) ?>" data-end="<?= e($row['end']) ?>" selected>
                                    <?= e(scheduleTimeLabel($row['start'], $row['end'])) ?> (current)
                                </option>
                            <?php endif; ?>
                            <?php foreach ($slots as $slot): ?>
                                <option value="<?= $slot['id'] ?>" data-start="<?= e($slot['start']) ?>" data-end="<?= e($slot['end']) ?>"
                                    <?= $slotValue === (string)$slot['id'] ? 'selected' : '' ?>><?= e($slot['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-lg-2">
                        <label class="form-label" for="teacher-<?= $row['id'] ?>">Teacher</label>
                        <select class="form-select form-select-sm" id="teacher-<?= $row['id'] ?>" name="teacher_id">
                            <option value="">TBA</option>
                            <?php foreach ($teachers as $teacherId => $name): ?>
                                <option value="<?= $teacherId ?>" <?= $row['teacher'] === $teacherId ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                            <?php if ($row['teacher'] && !isset($teachers[$row['teacher']])): ?>
                                <option value="<?= $row['teacher'] ?>" selected disabled data-unassigned>Current teacher (not assigned to this subject)</option>
                            <?php endif; ?>
                        </select>
                        <?php if (!$teachers): ?>
                            <div class="small text-danger mt-1">No teacher is assigned to this subject yet.</div>
                        <?php endif; ?>
                    </div>

                    <div class="col-lg-1">
                        <label class="form-label" for="room-<?= $row['id'] ?>">Room</label>
                        <input class="form-control form-control-sm" id="room-<?= $row['id'] ?>" name="room" maxlength="40" value="<?= e($row['room']) ?>">
                    </div>

                    <div class="col-lg-1 d-flex gap-1">
                        <button class="btn btn-sm btn-primary">Save</button>
                    </div>
                </div>

                <?php if (!$row['in_use']): ?>
                    <div class="text-end">
                        <button class="btn btn-link btn-sm text-danger p-0" name="action" value="remove_subject"
                                formnovalidate onclick="return confirm('Remove <?= e($row['label']) ?> from your class?');">Remove subject</button>
                    </div>
                <?php endif; ?>
            </form>
        <?php endforeach; ?>
    <?php endif; ?>

    <script id="schedule-data" type="application/json"><?= json_encode($scheduleData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
    <script>
        (() => {
            const data = JSON.parse(document.getElementById('schedule-data').textContent);
            const overlaps = (a, b) => a.start && a.end && b.start && b.end
                && a.days.some((d) => b.days.includes(d)) && a.start < b.end && b.start < a.end;

            const mark = (option, reason) => {
                option.dataset.label ??= option.textContent.trim();
                option.disabled = reason !== '';
                option.textContent = option.dataset.label + (reason ? ' — ' + reason : '');
            };

            document.querySelectorAll('.class-row').forEach((form) => {
                const id = Number(form.dataset.row);
                const me = data.rows.find((r) => r.id === id);
                const slot = form.querySelector('[name="slot"]');
                const teacher = form.querySelector('[name="teacher_id"]');
                const others = data.rows.filter((r) => r.id !== id);

                const refresh = () => {
                    const days = [...form.querySelectorAll('[name="days[]"]:checked')].map((c) => c.value);
                    slot.disabled = days.length === 0;

                    slot.querySelectorAll('option[data-start]').forEach((option) => {
                        const planned = { days, start: option.dataset.start, end: option.dataset.end };
                        const clash = others.find((o) => !(me.elective && o.elective) && overlaps(planned, o));
                        mark(option, clash ? 'taken by ' + clash.label : '');
                    });
                    if (slot.selectedOptions[0]?.disabled) {
                        slot.value = '';
                    }

                    const chosen = slot.selectedOptions[0];
                    const planned = { days, start: chosen?.dataset.start ?? '', end: chosen?.dataset.end ?? '' };

                    teacher.querySelectorAll('option[value]:not([value=""]):not([data-unassigned])').forEach((option) => {
                        const tid = Number(option.value);
                        const inSection = others.find((o) => o.teacher === tid && overlaps(planned, o));
                        const elsewhere = (data.busy[tid] ?? []).find((b) => overlaps(planned, b));
                        const clash = inSection ? inSection.label : (elsewhere ? elsewhere.label : '');
                        mark(option, clash ? 'busy: ' + clash : '');
                    });
                    if (teacher.selectedOptions[0]?.disabled && !teacher.selectedOptions[0].hasAttribute('data-unassigned')) {
                        teacher.value = '';
                    }
                };

                form.addEventListener('change', refresh);
                refresh();
            });
        })();
    </script>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
