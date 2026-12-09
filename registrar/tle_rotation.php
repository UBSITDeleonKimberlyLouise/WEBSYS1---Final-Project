<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';
require_once 'includes/grading_schedule.php';

requireRole(['School Registrar', 'School Head', 'Teacher Adviser', 'Subject Teacher']);

function tleRows(PDO $pdo, string $sql, array $args = []): array
{
    $q = $pdo->prepare($sql);
    $q->execute($args);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function tleOne(PDO $pdo, string $sql, array $args = []): ?array
{
    return tleRows($pdo, $sql, $args)[0] ?? null;
}

function tleId($value): int
{
    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
}

$uid = (int)$_SESSION['user_id'];
$tid = (int)(tleOne($pdo, "SELECT teacher_id FROM teachers WHERE user_id = ? AND employment_status = 'Active'", [$uid])['teacher_id'] ?? 0);
$year = tleOne($pdo, "SELECT school_year_id, school_year_name FROM school_years WHERE year_status = 'Current' LIMIT 1");
$yearId = (int)($year['school_year_id'] ?? 0);
$viewAll = in_array($_SESSION['role'], ['School Registrar', 'School Head'], true);
$mySection = $tid && $yearId ? tleOne(
    $pdo,
    "SELECT section_id, grade_level, section_name FROM class_sections
     WHERE adviser_teacher_id = ? AND school_year_id = ? AND grade_level IN ('Grade 7', 'Grade 8') LIMIT 1",
    [$tid, $yearId]
) : null;
$manager = $_SESSION['role'] === 'Teacher Adviser' && $mySection !== null;
$mySectionId = (int)($mySection['section_id'] ?? 0);
$schedule = $yearId ? gradingSchedule($pdo, $yearId) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        if (!$yearId) {
            throw new RuntimeException('No current school year.');
        }

        $action = $_POST['action'] ?? '';

        if (in_array($action, ['group', 'member', 'rotation'], true) && !$manager) {
            throw new RuntimeException('Only the adviser of a Grade 7 or 8 section manages its TLE groups and rotations.');
        }

        switch ($action) {
            case 'group':
                $name = trim((string)($_POST['group_name'] ?? ''));
                if ($name === '' || mb_strlen($name) > 60) {
                    throw new RuntimeException('Enter a group name (up to 60 characters).');
                }
                if (tleOne($pdo, 'SELECT group_id FROM tle_groups WHERE section_id = ? AND group_name = ?', [$mySectionId, $name])) {
                    throw new RuntimeException('Your section already has a group named ' . $name . '.');
                }
                $pdo->prepare('INSERT INTO tle_groups (section_id, group_name) VALUES (?, ?)')->execute([$mySectionId, $name]);
                $message = 'Group created.';
                break;

            case 'member':
                $gid = tleId($_POST['group_id'] ?? 0);
                $eid = tleId($_POST['enrollment_id'] ?? 0);
                $valid = tleOne(
                    $pdo,
                    "SELECT e.enrollment_id
                     FROM enrollments e
                     JOIN tle_groups tg ON tg.section_id = e.section_id
                     WHERE e.enrollment_id = ? AND tg.group_id = ? AND e.school_year_id = ? AND tg.section_id = ?
                       AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')",
                    [$eid, $gid, $yearId, $mySectionId]
                );
                if (!$valid) {
                    throw new RuntimeException("The learner must be enrolled in the group's section.");
                }
                $existing = tleOne($pdo, 'SELECT group_id FROM tle_group_members WHERE enrollment_id = ?', [$eid]);
                if ($existing && (int)$existing['group_id'] !== $gid) {
                    throw new RuntimeException('This learner already belongs to another group. Review their TLE grades before changing groups.');
                }
                $pdo->prepare('INSERT IGNORE INTO tle_group_members (enrollment_id, group_id) VALUES (?, ?)')->execute([$eid, $gid]);
                $message = 'Learner added to the group.';
                break;

            case 'rotation':
                $gid = tleId($_POST['group_id'] ?? 0);
                $term = tleId($_POST['term_no'] ?? 0);
                $cid = tleId($_POST['component_id'] ?? 0);
                $teacherId = tleId($_POST['teacher_id'] ?? 0);

                $valid = $term <= 3
                    && tleOne($pdo, 'SELECT group_id FROM tle_groups WHERE group_id = ? AND section_id = ?', [$gid, $mySectionId])
                    && tleOne($pdo, 'SELECT component_id FROM tle_components WHERE component_id = ?', [$cid])
                    && tleOne($pdo, "SELECT teacher_id FROM teachers WHERE teacher_id = ? AND employment_status = 'Active'", [$teacherId]);

                if (!$valid) {
                    throw new RuntimeException('Choose one of your groups, a term, a TLE component and a teacher.');
                }
                if (tleOne($pdo, 'SELECT rotation_id FROM tle_group_rotations WHERE group_id = ? AND term_no = ?', [$gid, $term])) {
                    throw new RuntimeException('This group already has a rotation for that term.');
                }
                $pdo->prepare('INSERT INTO tle_group_rotations (group_id, term_no, component_id, teacher_id) VALUES (?, ?, ?, ?)')
                    ->execute([$gid, $term, $cid, $teacherId]);
                $message = 'Rotation assigned.';
                break;

            case 'grade':
                if (!$tid) {
                    throw new RuntimeException('An active teacher profile is required.');
                }

                $rid = tleId($_POST['rotation_id'] ?? 0);
                $eid = tleId($_POST['enrollment_id'] ?? 0);
                $raw = trim((string)($_POST['grade_value'] ?? ''));
                if (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 100) {
                    throw new RuntimeException('Grades must be from 0 to 100.');
                }

                $pdo->beginTransaction();

                $rotation = tleOne(
                    $pdo,
                    "SELECT r.term_no, tg.section_id
                     FROM tle_group_rotations r
                     JOIN tle_groups tg ON tg.group_id = r.group_id
                     JOIN class_sections cs ON cs.section_id = tg.section_id
                     JOIN tle_group_members m ON m.group_id = tg.group_id
                     JOIN enrollments e ON e.enrollment_id = m.enrollment_id
                     WHERE r.rotation_id = ? AND e.enrollment_id = ? AND r.teacher_id = ?
                       AND e.section_id = tg.section_id AND cs.school_year_id = ?
                       AND e.enrollment_status NOT IN ('Rejected', 'Withdrawn')
                     FOR UPDATE",
                    [$rid, $eid, $tid, $yearId]
                );
                if (!$rotation) {
                    throw new RuntimeException('You are not assigned to this learner and rotation.');
                }

                $state = gradingState($schedule[(int)$rotation['term_no']] ?? null);
                if ($state !== 'Ongoing') {
                    throw new RuntimeException('Term ' . $rotation['term_no'] . ' grade encoding is ' . strtolower($state) . '. Grades can only be saved during the grading schedule.');
                }

                $locked = tleOne(
                    $pdo,
                    "SELECT l.lock_id
                     FROM grade_period_locks l
                     JOIN section_subjects ss ON ss.section_subject_id = l.section_subject_id
                     JOIN subjects s ON s.subject_id = ss.subject_id
                     WHERE ss.section_id = ? AND l.grading_period = ?
                       AND (LOWER(s.subject_name) = 'tle' OR LOWER(s.subject_name) LIKE 'technology and livelihood%')
                     LIMIT 1",
                    [(int)$rotation['section_id'], 'Term ' . $rotation['term_no']]
                );
                if ($locked) {
                    throw new RuntimeException('This TLE term is locked.');
                }

                $pdo->prepare(
                    'INSERT INTO tle_term_grades (enrollment_id, rotation_id, grade_value, encoded_by) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE grade_value = VALUES(grade_value), encoded_by = VALUES(encoded_by)'
                )->execute([$eid, $rid, (float)$raw, $uid]);
                $pdo->commit();
                $message = 'TLE grade saved.';
                break;

            default:
                throw new RuntimeException('Unknown action.');
        }

        flashRedirect('tle_rotation.php', 'success', $message);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($ex instanceof PDOException) {
            error_log('TLE rotation failed: ' . $ex->getMessage());
        }
        flashRedirect('tle_rotation.php', 'danger', $ex instanceof PDOException
            ? 'Unable to save. The record may already exist.'
            : $ex->getMessage());
    }
}

$scope = $viewAll ? '' : ' AND (r.teacher_id = ' . $tid . ($manager ? ' OR tg.section_id = ' . $mySectionId : '') . ')';

$groups = $manager ? tleRows(
    $pdo,
    "SELECT tg.group_id, tg.group_name,
            (SELECT COUNT(*) FROM tle_group_members m WHERE m.group_id = tg.group_id) AS members
     FROM tle_groups tg WHERE tg.section_id = ? ORDER BY tg.group_name",
    [$mySectionId]
) : [];

$ungrouped = $manager ? tleRows(
    $pdo,
    "SELECT e.enrollment_id, CONCAT(s.last_name, ', ', s.first_name) AS student_name
     FROM enrollments e JOIN students s ON s.student_lrn = e.student_lrn
     WHERE e.section_id = ? AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')
       AND NOT EXISTS (SELECT 1 FROM tle_group_members m WHERE m.enrollment_id = e.enrollment_id)
     ORDER BY s.last_name, s.first_name",
    [$mySectionId]
) : [];

$components = $manager ? tleRows($pdo, 'SELECT component_id, component_name FROM tle_components ORDER BY component_name') : [];
$teachers = $manager ? tleRows(
    $pdo,
    "SELECT t.teacher_id, CONCAT(t.last_name, ', ', t.first_name) AS teacher_name
     FROM teachers t JOIN users u ON u.user_id = t.user_id
     WHERE t.employment_status = 'Active' AND u.account_status = 'Active' AND u.role IN ('Subject Teacher', 'Teacher Adviser')
     ORDER BY t.last_name, t.first_name"
) : [];

$rotations = $yearId ? tleRows(
    $pdo,
    "SELECT r.rotation_id, r.term_no, r.teacher_id, tg.group_name, cs.section_name, cs.grade_level, c.component_name,
            CONCAT(t.last_name, ', ', t.first_name) AS teacher_name
     FROM tle_group_rotations r
     JOIN tle_groups tg ON tg.group_id = r.group_id
     JOIN class_sections cs ON cs.section_id = tg.section_id
     JOIN tle_components c ON c.component_id = r.component_id
     JOIN teachers t ON t.teacher_id = r.teacher_id
     WHERE cs.school_year_id = ?" . $scope . "
     ORDER BY cs.grade_level, cs.section_name, tg.group_name, r.term_no",
    [$yearId]
) : [];

$roster = $yearId ? tleRows(
    $pdo,
    "SELECT r.rotation_id, r.term_no, r.teacher_id, tg.group_name, cs.section_name, c.component_name,
            e.enrollment_id, e.student_lrn, CONCAT(s.last_name, ', ', s.first_name) AS student_name, g.grade_value
     FROM tle_group_rotations r
     JOIN tle_groups tg ON tg.group_id = r.group_id
     JOIN class_sections cs ON cs.section_id = tg.section_id
     JOIN tle_components c ON c.component_id = r.component_id
     JOIN tle_group_members m ON m.group_id = tg.group_id
     JOIN enrollments e ON e.enrollment_id = m.enrollment_id AND e.section_id = tg.section_id AND e.school_year_id = cs.school_year_id
     JOIN students s ON s.student_lrn = e.student_lrn
     LEFT JOIN tle_term_grades g ON g.enrollment_id = e.enrollment_id AND g.rotation_id = r.rotation_id
     WHERE cs.school_year_id = ? AND e.enrollment_status NOT IN ('Rejected', 'Withdrawn')" . $scope . "
     ORDER BY r.term_no, cs.section_name, tg.group_name, s.last_name, s.first_name",
    [$yearId]
) : [];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Grade 7–8 TLE Groups &amp; Rotation</h1>
        <p>
            School year <?= e($year['school_year_name'] ?? 'not set') ?>.
            <?= $manager ? 'Group your learners and assign each group a TLE component and teacher every term.' : 'Each group rotates through a TLE component every term.' ?>
        </p>
    </div>
</div>

<?php renderFlash(); ?>

<?php if ($manager): ?>
    <div class="card p-3 mb-3">
        <h5 class="mb-0"><?= e($mySection['grade_level'] . ' · ' . $mySection['section_name']) ?></h5>
        <p class="small text-muted mb-0">TLE components (such as Cookery or ICT) are added by the Administrator or Registrar in Subjects.</p>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h6>1. Groups</h6>
                <ul class="list-unstyled small mb-2">
                    <?php foreach ($groups as $g): ?>
                        <li><?= e($g['group_name']) ?> <span class="text-muted">(<?= (int)$g['members'] ?> learners)</span></li>
                    <?php endforeach; ?>
                    <?php if (!$groups): ?><li class="text-muted">No groups yet.</li><?php endif; ?>
                </ul>
                <form method="post" class="d-flex gap-2">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="group">
                    <input class="form-control form-control-sm" name="group_name" maxlength="60" required placeholder="New group name" aria-label="New group name">
                    <button class="btn btn-primary btn-sm">Add</button>
                </form>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h6>2. Put a learner in a group</h6>
                <?php if (!$groups || !$ungrouped): ?>
                    <p class="small text-muted mb-0"><?= !$groups ? 'Create a group first.' : 'Every learner in your section has a group.' ?></p>
                <?php else: ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="member">
                        <select class="form-select form-select-sm mb-2" name="enrollment_id" required aria-label="Learner">
                            <option value="">Learner (<?= count($ungrouped) ?> without a group)</option>
                            <?php foreach ($ungrouped as $u): ?><option value="<?= (int)$u['enrollment_id'] ?>"><?= e($u['student_name']) ?></option><?php endforeach; ?>
                        </select>
                        <select class="form-select form-select-sm mb-2" name="group_id" required aria-label="Group">
                            <option value="">Group</option>
                            <?php foreach ($groups as $g): ?><option value="<?= (int)$g['group_id'] ?>"><?= e($g['group_name']) ?></option><?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary btn-sm">Add to Group</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h6>3. Assign a term rotation</h6>
                <?php if (!$groups || !$components): ?>
                    <p class="small text-muted mb-0"><?= !$groups ? 'Create a group first.' : 'No TLE components yet. Ask the Registrar or Administrator to add them in Subjects.' ?></p>
                <?php else: ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="rotation">
                        <div class="row g-2">
                            <div class="col-6">
                                <select class="form-select form-select-sm" name="group_id" required aria-label="Group">
                                    <option value="">Group</option>
                                    <?php foreach ($groups as $g): ?><option value="<?= (int)$g['group_id'] ?>"><?= e($g['group_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <select class="form-select form-select-sm" name="term_no" aria-label="Term">
                                    <?php for ($t = 1; $t <= 3; $t++): ?><option value="<?= $t ?>">Term <?= $t ?></option><?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <select class="form-select form-select-sm" name="component_id" required aria-label="Component">
                                    <option value="">Component</option>
                                    <?php foreach ($components as $c): ?><option value="<?= (int)$c['component_id'] ?>"><?= e($c['component_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <select class="form-select form-select-sm" name="teacher_id" required aria-label="Teacher">
                                    <option value="">Teacher</option>
                                    <?php foreach ($teachers as $t): ?><option value="<?= (int)$t['teacher_id'] ?>"><?= e($t['teacher_name']) ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <button class="btn btn-primary btn-sm mt-2">Assign</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card p-3 mb-3">
    <h5><?= $viewAll ? 'All TLE Rotations' : ($manager ? 'My Section\'s Rotations' : 'My TLE Rotations') ?></h5>
    <div class="table-responsive">
        <table class="table table-sm">
            <thead><tr><th>Section</th><th>Group</th><th>Term</th><th>Component</th><th>Teacher</th><th>Encoding</th></tr></thead>
            <tbody>
                <?php foreach ($rotations as $r): ?>
                    <tr>
                        <td><?= e($r['grade_level'] . ' / ' . $r['section_name']) ?></td>
                        <td><?= e($r['group_name']) ?></td>
                        <td>Term <?= (int)$r['term_no'] ?></td>
                        <td><?= e($r['component_name']) ?></td>
                        <td><?= e($r['teacher_name']) ?></td>
                        <td><?= e(gradingState($schedule[(int)$r['term_no']] ?? null)) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rotations): ?><tr><td colspan="6" class="text-muted">No rotations assigned.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card p-3 mb-3">
    <h5>TLE Grades</h5>
    <p class="small text-muted">Only the teacher assigned to a rotation can save its grades, and only while that term's grading schedule is ongoing.</p>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Term</th><th>Section / Group</th><th>Component</th><th>Learner</th><th>Grade</th></tr></thead>
            <tbody>
                <?php foreach ($roster as $r):
                    $canEncode = (int)$r['teacher_id'] === $tid && gradingState($schedule[(int)$r['term_no']] ?? null) === 'Ongoing';
                ?>
                    <tr>
                        <td>Term <?= (int)$r['term_no'] ?></td>
                        <td><?= e($r['section_name'] . ' / ' . $r['group_name']) ?></td>
                        <td><?= e($r['component_name']) ?></td>
                        <td><?= e($r['student_name']) ?><div class="small text-muted"><?= e($r['student_lrn']) ?></div></td>
                        <td>
                            <?php if ($canEncode): ?>
                                <form method="post" class="d-flex gap-2" style="min-width:170px">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="grade">
                                    <input type="hidden" name="rotation_id" value="<?= (int)$r['rotation_id'] ?>">
                                    <input type="hidden" name="enrollment_id" value="<?= (int)$r['enrollment_id'] ?>">
                                    <input class="form-control form-control-sm" type="number" min="0" max="100" step="0.01"
                                           name="grade_value" value="<?= e($r['grade_value'] ?? '') ?>" required aria-label="TLE grade">
                                    <button class="btn btn-sm btn-primary">Save</button>
                                </form>
                            <?php else: ?>
                                <?= e($r['grade_value'] ?? '—') ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$roster): ?><tr><td colspan="5" class="text-muted">No learners in rotation groups yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
