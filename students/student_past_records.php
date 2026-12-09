<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/student_context.php';

requireRole(['Student']);

$student = currentStudent($pdo);

$q = $pdo->prepare(
    "SELECT e.enrollment_id, e.section_id, e.grade_level, e.enrollment_status, e.final_result,
            sy.school_year_name, cs.section_name
     FROM enrollments e
     JOIN school_years sy ON sy.school_year_id = e.school_year_id
     LEFT JOIN class_sections cs ON cs.section_id = e.section_id
     WHERE e.student_lrn = ? AND sy.year_status = 'Completed'
     ORDER BY sy.school_year_id DESC, e.enrollment_id DESC"
);
$q->execute([$student['student_lrn']]);
$history = array_column($q->fetchAll(PDO::FETCH_ASSOC), null, 'enrollment_id');

$selectedId = (int)($_GET['record'] ?? 0);
$selected = $history[$selectedId] ?? null;
$subjects = $selected && $selected['section_id']
    ? learnerGrades($pdo, $selectedId, (int)$selected['section_id'])
    : [];
$average = generalAverage(array_column($subjects, 'final'));

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Academic History</h1>
        <p>Your completed school years, results and grades · Read-only</p>
    </div>
</div>

<div class="card p-3 mb-3">
    <h5 class="mb-3">Enrollment History</h5>

    <?php if (!$history): ?>
        <p class="text-muted mb-0">No completed school-year records yet.</p>
    <?php else: ?>
        <div class="list-group">
            <?php foreach ($history as $id => $record): ?>
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 <?= $id === $selectedId ? 'active' : '' ?>"
                   href="?record=<?= (int)$id ?>#grades"
                   <?= $id === $selectedId ? 'aria-current="true"' : '' ?>>
                    <span>
                        <strong><?= e($record['school_year_name']) ?></strong>
                        <span class="d-block small"><?= e($record['grade_level'] . ' · ' . ($record['section_name'] ?: 'Unassigned')) ?></span>
                    </span>
                    <span class="badge <?= $record['final_result'] === 'Passed' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                        <?= e($record['final_result'] ?: $record['enrollment_status']) ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($selected): ?>
    <div class="card p-3" id="grades">
        <h5 class="mb-1"><?= e($selected['school_year_name'] . ' · ' . $selected['grade_level'] . ' · ' . ($selected['section_name'] ?: 'Unassigned')) ?></h5>
        <p class="small text-muted">A dash means no grade was saved for that term.</p>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Subject</th>
                        <?php foreach (GRADE_TERMS as $term): ?>
                            <th class="text-center"><?= e($term) ?></th>
                        <?php endforeach; ?>
                        <th class="text-center">Final Grade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($subjects as $subject): ?>
                        <tr>
                            <td><?= e($subject['name']) ?></td>
                            <?php foreach (GRADE_TERMS as $term): ?>
                                <td class="text-center"><?= e(termCell($subject, $term)) ?></td>
                            <?php endforeach; ?>
                            <td class="text-center fw-semibold"><?= $subject['final'] ?? '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$subjects): ?>
                        <tr><td colspan="5" class="text-muted text-center py-3">No saved subject records for this year.</td></tr>
                    <?php endif; ?>
                </tbody>
                <?php if ($subjects): ?>
                    <tfoot>
                        <tr>
                            <th colspan="4" class="text-end">General Average</th>
                            <th class="text-center"><?= $average !== null ? e(number_format($average, 2)) : '—' ?></th>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
