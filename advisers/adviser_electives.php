<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/flash.php';

requireRole(['Teacher Adviser']);

function adviserShsSection(PDO $pdo, bool $lock = false): ?array
{
    $q = $pdo->prepare(
        "SELECT cs.*, sy.school_year_name
         FROM class_sections cs
         JOIN teachers t ON t.teacher_id = cs.adviser_teacher_id
         JOIN school_years sy ON sy.school_year_id = cs.school_year_id
         WHERE t.user_id = ? AND sy.year_status = 'Current' LIMIT 1" . ($lock ? ' FOR UPDATE' : '')
    );
    $q->execute([$_SESSION['user_id']]);

    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

function sectionElectives(PDO $pdo, array $section): array
{
    $q = $pdo->prepare(
        "SELECT ss.section_subject_id, s.subject_name, s.subject_code,
                GROUP_CONCAT(DISTINCT ec.cluster_name ORDER BY ec.cluster_name SEPARATOR ', ') AS clusters
         FROM section_subjects ss
         JOIN subjects s ON s.subject_id = ss.subject_id
         JOIN subject_elective_clusters sec ON sec.subject_id = ss.subject_id
         JOIN elective_clusters ec ON ec.cluster_id = sec.cluster_id AND ec.is_active = 1 AND ec.track = ?
         WHERE ss.section_id = ?
         GROUP BY ss.section_subject_id, s.subject_name, s.subject_code
         ORDER BY s.subject_name"
    );
    $q->execute([$section['shs_track'], $section['section_id']]);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function sectionLearners(PDO $pdo, int $sectionId): array
{
    $q = $pdo->prepare(
        "SELECT e.enrollment_id, e.student_lrn, s.last_name, s.first_name, s.middle_name, s.sex
         FROM enrollments e
         JOIN students s ON s.student_lrn = e.student_lrn
         WHERE e.section_id = ? AND e.enrollment_status IN ('Temporarily Enrolled', 'Officially Enrolled')
         ORDER BY s.sex = 'Female', s.last_name, s.first_name"
    );
    $q->execute([$sectionId]);

    return $q->fetchAll(PDO::FETCH_ASSOC);
}

function currentChoices(PDO $pdo, int $sectionId): array
{
    $q = $pdo->prepare(
        'SELECT se.enrollment_id, se.section_subject_id,
                EXISTS (SELECT 1 FROM grades g WHERE g.enrollment_id = se.enrollment_id AND g.section_subject_id = se.section_subject_id) AS graded
         FROM student_electives se
         JOIN section_subjects ss ON ss.section_subject_id = se.section_subject_id
         WHERE ss.section_id = ?'
    );
    $q->execute([$sectionId]);

    $choices = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $choices[(int)$row['enrollment_id']][(int)$row['section_subject_id']] = (bool)$row['graded'];
    }

    return $choices;
}

$section = adviserShsSection($pdo);
$isShs = $section && in_array($section['grade_level'], ['Grade 11', 'Grade 12'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        $pdo->beginTransaction();
        $section = adviserShsSection($pdo, true);
        if (!$section || !in_array($section['grade_level'], ['Grade 11', 'Grade 12'], true)) {
            throw new RuntimeException('Only advisers of Grade 11 and 12 sections enroll learners in electives.');
        }

        $offered = array_map('intval', array_column(sectionElectives($pdo, $section), 'section_subject_id'));
        $learners = array_map('intval', array_column(sectionLearners($pdo, (int)$section['section_id']), 'enrollment_id'));
        $existing = currentChoices($pdo, (int)$section['section_id']);
        $posted = is_array($_POST['electives'] ?? null) ? $_POST['electives'] : [];

        $insert = $pdo->prepare('INSERT IGNORE INTO student_electives (enrollment_id, section_subject_id) VALUES (?, ?)');
        $delete = $pdo->prepare('DELETE FROM student_electives WHERE enrollment_id = ? AND section_subject_id = ?');
        $added = 0;
        $removed = 0;
        $kept = 0;

        foreach ($learners as $enrollmentId) {
            $wanted = array_values(array_intersect($offered, array_map('intval', (array)($posted[$enrollmentId] ?? []))));
            $have = $existing[$enrollmentId] ?? [];

            foreach ($wanted as $offeringId) {
                if (!isset($have[$offeringId])) {
                    $insert->execute([$enrollmentId, $offeringId]);
                    $added++;
                }
            }
            foreach ($have as $offeringId => $graded) {
                if (!in_array($offeringId, $wanted, true)) {
                    if ($graded) {
                        $kept++;
                        continue;
                    }
                    $delete->execute([$enrollmentId, $offeringId]);
                    $removed++;
                }
            }
        }

        $pdo->commit();

        $message = 'Electives saved: ' . $added . ' added, ' . $removed . ' removed.';
        if ($kept) {
            $message .= ' ' . $kept . ' elective(s) with recorded grades were kept.';
        }
        flashRedirect('adviser_electives.php', $kept ? 'warning' : 'success', $message);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flashRedirect('adviser_electives.php', 'danger', $e->getMessage());
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Adviser electives: ' . $e->getMessage());
        flashRedirect('adviser_electives.php', 'danger', 'Unable to save electives.');
    }
}

$electives = $isShs ? sectionElectives($pdo, $section) : [];
$learners = $isShs ? sectionLearners($pdo, (int)$section['section_id']) : [];
$choices = $isShs ? currentChoices($pdo, (int)$section['section_id']) : [];

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>SHS Elective Enrollment</h1>
        <p>Enroll the learners in your advisory section in their elective subjects.</p>
    </div>
</div>

<?php if (!$section): ?>
    <div class="alert alert-info">You have no advisory section this school year.</div>
<?php elseif (!$isShs): ?>
    <div class="alert alert-info">Electives apply to Grade 11 and 12 sections only. Your section is <?= e($section['grade_level'] . ' ' . $section['section_name']) ?>.</div>
<?php else: ?>
    <div class="card p-3 mb-3">
        <div class="text-muted small"><?= e($section['school_year_name']) ?></div>
        <h4 class="mb-0"><?= e($section['grade_level'] . ' · ' . $section['section_name']) ?> <span class="badge text-bg-secondary fs-6"><?= e($section['shs_track']) ?></span></h4>
    </div>

    <?php if (!$electives): ?>
        <div class="alert alert-warning">
            No elective subjects are in your class yet. Add the <?= e($section['shs_track']) ?> electives offered to your section in
            <a href="adviser_subjects.php">Class Setup</a> first.
        </div>
    <?php elseif (!$learners): ?>
        <div class="alert alert-info">No learners are in your section yet. Add them from <a href="../shared/modules.php?module=enrollments">Enroll Students</a>.</div>
    <?php else: ?>
        <form method="post" class="card p-3">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <p class="small text-muted">Tick each elective the learner takes. An elective that already has grades stays assigned.</p>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Learner</th>
                            <?php foreach ($electives as $elective): ?>
                                <th class="text-center">
                                    <?= e($elective['subject_name']) ?>
                                    <div class="small text-muted fw-normal"><?= e($elective['clusters']) ?></div>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($learners as $learner): ?>
                            <?php $eid = (int)$learner['enrollment_id']; ?>
                            <tr>
                                <td>
                                    <?= e($learner['last_name'] . ', ' . $learner['first_name']) ?>
                                    <div class="small text-muted"><?= e($learner['student_lrn']) ?></div>
                                </td>
                                <?php foreach ($electives as $elective): ?>
                                    <?php
                                    $oid = (int)$elective['section_subject_id'];
                                    $checked = isset($choices[$eid][$oid]);
                                    $graded = $choices[$eid][$oid] ?? false;
                                    ?>
                                    <td class="text-center">
                                        <input class="form-check-input" type="checkbox" name="electives[<?= $eid ?>][]" value="<?= $oid ?>"
                                               aria-label="<?= e($learner['last_name'] . ' — ' . $elective['subject_name']) ?>"
                                               <?= $checked ? 'checked' : '' ?> <?= $graded ? 'onclick="return false" title="Has grades"' : '' ?>>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button class="btn btn-primary align-self-start">Save Electives</button>
        </form>
    <?php endif; ?>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
