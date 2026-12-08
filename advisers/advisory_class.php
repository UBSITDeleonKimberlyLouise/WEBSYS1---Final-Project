<?php
chdir(dirname(__DIR__));

session_start();
require_once 'dbconn.php';
require_once 'includes/functions.php';
<<<<<<< HEAD
require_once 'includes/grade_helpers.php';
=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

requireRole(['Teacher Adviser']);

$q = $pdo->prepare('SELECT teacher_id FROM teachers WHERE user_id = ?');
$q->execute([$_SESSION['user_id']]);
$tid = (int)$q->fetchColumn();

<<<<<<< HEAD
$q = $pdo->prepare(
    "SELECT cs.section_id, cs.grade_level, cs.section_name, sy.school_year_name
     FROM class_sections cs
     JOIN school_years sy ON sy.school_year_id = cs.school_year_id
     WHERE cs.adviser_teacher_id = ? AND sy.year_status = 'Current'
     ORDER BY cs.grade_level, cs.section_name"
);
$q->execute([$tid]);
$sections = $q->fetchAll();

$id = (int)($_GET['section_id'] ?? 0);
$section = null;
foreach ($sections as $s) {
    if ((int)$s['section_id'] === $id) {
        $section = $s;
    }
}
if (!$section) {
    $section = $sections[0] ?? null;
}
$id = (int)($section['section_id'] ?? 0);

$view   = ($_GET['view'] ?? 'students') === 'summary' ? 'summary' : 'students';
$period = in_array($_GET['period'] ?? '', ['Term 1', 'Term 2', 'Term 3', 'Final'], true) ? $_GET['period'] : 'Final';
$search = trim((string)($_GET['search'] ?? ''));
$page   = max(1, (int)($_GET['page'] ?? 1));
$eid    = (int)($_GET['student'] ?? 0);

$total    = 0;
$students = [];
$selected = null;
$grades   = [];
$subjects = [];
$matrix   = [];

if ($id) {
    $q = $pdo->prepare(
        "SELECT ss.section_subject_id, s.subject_name, CONCAT_WS(' ', t.first_name, t.last_name) AS teacher_name,
                EXISTS (SELECT 1 FROM student_electives se WHERE se.section_subject_id = ss.section_subject_id) AS is_elective
         FROM section_subjects ss
         JOIN subjects s ON s.subject_id = ss.subject_id
         LEFT JOIN teachers t ON t.teacher_id = ss.teacher_id
         WHERE ss.section_id = ?
         ORDER BY s.subject_name"
    );
    $q->execute([$id]);
    $subjects = $q->fetchAll();

    $q = $pdo->prepare(
        "SELECT g.enrollment_id, g.section_subject_id, g.grading_period, g.grade_value
         FROM grades g
         JOIN enrollments e ON e.enrollment_id = g.enrollment_id
         WHERE e.section_id = ?"
    );
    $q->execute([$id]);
    $gradeMap = [];
    foreach ($q->fetchAll() as $g) {
        $gradeMap[(int)$g['enrollment_id']][(int)$g['section_subject_id']][normalizePeriod($g['grading_period'])] = $g['grade_value'];
    }

    $q = $pdo->prepare(
        'SELECT se.enrollment_id, se.section_subject_id FROM student_electives se
         JOIN enrollments e ON e.enrollment_id = se.enrollment_id WHERE e.section_id = ?'
    );
    $q->execute([$id]);
    $electives = [];
    foreach ($q->fetchAll() as $row) {
        $electives[(int)$row['enrollment_id']][(int)$row['section_subject_id']] = true;
    }

    $takes = static function (int $enrollmentId, array $subject) use ($electives): bool {
        return !$subject['is_elective'] || isset($electives[$enrollmentId][(int)$subject['section_subject_id']]);
    };

    $filter = " FROM enrollments e
                JOIN students st ON st.student_lrn = e.student_lrn
                WHERE e.section_id = ? AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')";
    $params = [$id];

    if ($view === 'students' && $search !== '') {
        $filter .= " AND (e.student_lrn LIKE ? OR CONCAT_WS(' ', st.first_name, st.last_name) LIKE ?)";
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }

    $q = $pdo->prepare('SELECT COUNT(*)' . $filter);
    $q->execute($params);
    $total = (int)$q->fetchColumn();

    $columns = "SELECT e.enrollment_id, e.student_lrn, e.enrollment_status, st.sex, st.is_4ps_beneficiary,
                       CONCAT(st.last_name, ', ', st.first_name, ' ', COALESCE(st.middle_name, '')) AS student_name";
    $order = " ORDER BY st.sex = 'Female', st.last_name, st.first_name, e.enrollment_id";

    if ($view === 'summary') {
        $q = $pdo->prepare($columns . $filter . $order);
        $q->execute($params);
        $students = $q->fetchAll();

        foreach ($students as $st) {
            $sid = (int)$st['enrollment_id'];
            $row = ['student' => $st, 'cells' => [], 'finals' => []];

            foreach ($subjects as $sub) {
                $ssid = (int)$sub['section_subject_id'];
                if (!$takes($sid, $sub)) {
                    $row['cells'][$ssid] = 'n/a';
                    continue;
                }
                $terms = $gradeMap[$sid][$ssid] ?? [];
                $final = finalGrade($terms);
                $row['finals'][] = $final;
                $row['cells'][$ssid] = $period === 'Final' ? $final : ($terms[$period] ?? null);
            }

            $row['average'] = $period === 'Final'
                ? generalAverage($row['finals'])
                : generalAverage(array_values(array_filter($row['cells'], static function ($v) { return $v !== 'n/a'; })) ?: [null]);
            $matrix[] = $row;
        }
    } else {
        $page = min($page, max(1, (int)ceil($total / 25)));
        $offset = ($page - 1) * 25;

        $q = $pdo->prepare($columns . $filter . $order . " LIMIT 25 OFFSET $offset");
        $q->execute($params);
        $students = $q->fetchAll();

        foreach ($students as $st) {
            if ((int)$st['enrollment_id'] === $eid) {
                $selected = $st;
            }
        }

        if ($selected) {
            foreach ($subjects as $sub) {
                $ssid = (int)$sub['section_subject_id'];
                if (!$takes($eid, $sub)) {
                    continue;
                }
                $terms = $gradeMap[$eid][$ssid] ?? [];
                $final = finalGrade($terms);
                $grades[] = [
                    'subject' => $sub['subject_name'],
                    'teacher' => $sub['teacher_name'] ?: 'Not assigned',
                    'terms'   => $terms,
                    'final'   => $final,
                ];
            }
=======
$q = $pdo->prepare("
    SELECT cs.section_id, cs.grade_level, cs.section_name, sy.school_year_name
    FROM class_sections cs
    JOIN school_years sy ON sy.school_year_id = cs.school_year_id
    WHERE cs.adviser_teacher_id = ? AND sy.year_status = 'Current'
    ORDER BY sy.school_year_name DESC, cs.grade_level, cs.section_name
");
$q->execute([$tid]);
$sections = $q->fetchAll();

$id = (int)($_POST['section_id'] ?? ($sections[0]['section_id'] ?? 0));
$valid = false;
foreach ($sections as $s) {
    if ((int)$s['section_id'] === $id) {
        $valid = true;
    }
}
if (!$valid) {
    $id = 0;
}

$students = [];
$grades = [];
$selected = null;
$terms = ['Term 1', 'Term 2', 'Term 3'];
$gwa = [];

if ($id) {
    $q = $pdo->prepare("
        SELECT e.enrollment_id, e.student_lrn,
               CONCAT_WS(' ', st.first_name, st.middle_name, st.last_name) AS student_name
        FROM enrollments e
        JOIN students st ON st.student_lrn = e.student_lrn
        WHERE e.section_id = ? AND e.enrollment_status = 'Officially Enrolled'
        ORDER BY st.last_name, st.first_name
    ");
    $q->execute([$id]);
    $students = $q->fetchAll();

    $eid = (int)($_POST['student'] ?? 0);
    $selected = null;
    foreach ($students as $st) {
        if ((int)$st['enrollment_id'] === $eid) {
            $selected = $st;
        }
    }

    if ($selected) {
        $q = $pdo->prepare("
            SELECT s.subject_name, ss.section_subject_id,
                   CONCAT_WS(' ', t.first_name, t.last_name) AS teacher_name,
                   CASE g.grading_period
                       WHEN 'Prelim' THEN 'Term 1'
                       WHEN 'Midterm' THEN 'Term 2'
                       WHEN 'Finals' THEN 'Term 3'
                       ELSE g.grading_period
                   END AS grading_period,
                   g.grade_value, g.result_status
            FROM section_subjects ss
            JOIN subjects s ON s.subject_id = ss.subject_id
            LEFT JOIN teachers t ON t.teacher_id = ss.teacher_id
            LEFT JOIN grades g ON g.section_subject_id = ss.section_subject_id AND g.enrollment_id = ?
            WHERE ss.section_id = ? 
            ORDER BY s.subject_name,
                     FIELD(g.grading_period, 'Prelim', 'Term 1', 'Midterm', 'Term 2', 'Finals', 'Term 3')
        ");
        $q->execute([$eid, $id]);

        foreach ($q->fetchAll() as $r) {
            $key = $r['section_subject_id'];
            $grades[$key]['subject_name'] = $r['subject_name'];
            $grades[$key]['teacher_name'] = $r['teacher_name'] ?: 'Not assigned';
            $grades[$key][$r['grading_period'] ?? 'none'] = $r;
        }

        foreach ($terms as $term) {
            $sum = 0;
            $count = 0;
            foreach ($grades as $g) {
                $val = $g[$term]['grade_value'] ?? null;
                if ($val !== null && is_numeric($val)) {
                    $sum += (float)$val;
                    $count++;
                }
            }
            $gwa[$term] = ['avg' => $count ? $sum / $count : null, 'count' => $count];
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        }
    }
}

<<<<<<< HEAD
$link = static function (array $params) use ($id): string {
    return 'advisory_class.php?' . http_build_query(array_merge(['section_id' => $id], $params));
};

require 'includes/header.php';
?>

<style>
    @media print {
        .sidebar, .topbar, .no-print { display: none !important; }
        .main-content { padding: 0 !important; margin: 0 !important; }
        .summary-table { font-size: 10px; }
    }
    .summary-table th, .summary-table td { white-space: nowrap; }
    .grade-low { color: #b02a37; font-weight: 600; }
</style>

<div class="page-heading d-flex justify-content-between align-items-start flex-wrap gap-2">
    <div>
        <h1>My Advisory Class</h1>
        <p>
            <?= $section ? e($section['school_year_name'] . ' · ' . $section['grade_level'] . ' · ' . $section['section_name']) . ' · ' : '' ?>
            Grades are encoded once by subject teachers and consolidated here automatically.
        </p>
    </div>
    <div class="d-flex gap-2 no-print">
        <?php if ($id): ?>
            <a class="btn btn-outline-primary" href="../shared/modules.php?module=enrollments">Enroll Students</a>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-primary" onclick="window.print()">Print</button>
    </div>
=======
require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>My Advisory Class</h1>
        <p>Click a student to view all subjects and grades together.</p>
    </div>
    <button type="button" class="btn btn-outline-primary print-action" onclick="window.print()" aria-label="Print this page" title="Print this page">🖨️ Print</button>
</div>

<div class="card p-3 mb-3">
    <form method="post">
        <label class="form-label">School Year / Grade / Section</label>
        <select class="form-select" name="section_id" onchange="this.form.submit()">
            <option value="">Choose section</option>
            <?php foreach ($sections as $s): ?>
                <option value="<?= $s['section_id'] ?>" <?= $id === (int)$s['section_id'] ? 'selected' : '' ?>>
                    <?= e($s['school_year_name'] . ' / ' . $s['grade_level'] . ' / ' . $s['section_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
</div>

<?php if (!$sections): ?>
    <div class="alert alert-info">No advisory section is assigned to your account for the current school year.</div>
<<<<<<< HEAD
<?php else: ?>

    <?php if (count($sections) > 1): ?>
        <form method="get" class="card p-3 mb-3 no-print">
            <label class="form-label" for="section_id">Section</label>
            <select class="form-select" id="section_id" name="section_id" onchange="this.form.submit()">
                <?php foreach ($sections as $s): ?>
                    <option value="<?= (int)$s['section_id'] ?>" <?= $id === (int)$s['section_id'] ? 'selected' : '' ?>>
                        <?= e($s['school_year_name'] . ' / ' . $s['grade_level'] . ' / ' . $s['section_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    <?php endif; ?>

    <ul class="nav nav-tabs mb-3 no-print">
        <li class="nav-item"><a class="nav-link <?= $view === 'students' ? 'active' : '' ?>" href="<?= e($link([])) ?>">Students</a></li>
        <li class="nav-item"><a class="nav-link <?= $view === 'summary' ? 'active' : '' ?>" href="<?= e($link(['view' => 'summary'])) ?>">Class Grade Summary</a></li>
    </ul>

    <?php if ($view === 'summary'): ?>

        <div class="card p-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h5 class="mb-0"><?= e($period === 'Final' ? 'Final Grades and General Average' : $period . ' Grades') ?></h5>
                <form method="get" class="d-flex gap-2 align-items-center no-print">
                    <input type="hidden" name="section_id" value="<?= $id ?>">
                    <input type="hidden" name="view" value="summary">
                    <label class="small text-muted" for="period">Show</label>
                    <select class="form-select form-select-sm" id="period" name="period" onchange="this.form.submit()">
                        <?php foreach (['Term 1', 'Term 2', 'Term 3', 'Final'] as $p): ?>
                            <option <?= $period === $p ? 'selected' : '' ?>><?= $p ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <?php if (!$subjects): ?>
                <p class="text-muted mb-0">No subjects are set up for this section yet. Open <a href="adviser_subjects.php">Class Setup</a>.</p>
            <?php elseif (!$matrix): ?>
                <p class="text-muted mb-0">No enrolled learners yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle summary-table">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Learner</th>
                                <?php foreach ($subjects as $sub): ?>
                                    <th class="text-center"><?= e($sub['subject_name']) ?></th>
                                <?php endforeach; ?>
                                <th class="text-center"><?= $period === 'Final' ? 'General Average' : 'Average' ?></th>
                                <?php if ($period === 'Final'): ?><th>Remarks</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matrix as $i => $row): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td><?= e($row['student']['student_name']) ?></td>
                                    <?php foreach ($subjects as $sub): ?>
                                        <?php $v = $row['cells'][(int)$sub['section_subject_id']] ?? null; ?>
                                        <td class="text-center <?= is_numeric($v) && (float)$v < 75 ? 'grade-low' : '' ?>">
                                            <?= $v === null ? '—' : e(is_numeric($v) ? rtrim(rtrim(number_format((float)$v, 2), '0'), '.') : $v) ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="text-center fw-semibold <?= $row['average'] !== null && $row['average'] < 75 ? 'grade-low' : '' ?>">
                                        <?= $row['average'] === null ? '—' : number_format($row['average'], 2) ?>
                                    </td>
                                    <?php if ($period === 'Final'): ?>
                                        <td><?= e(promotionGuide($row['finals'])) ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mt-2 mb-0">
                    Final grade = average of Terms 1–3, rounded to a whole number. General average = average of final grades.
                    "—" means a grade is still missing; "n/a" means the learner does not take that elective.
                    Remarks follow the JHS rule (any failed area: 1–2 for remedial, 3 or more retained) and are a guide only;
                    the official promotion result is the one recorded by the school.
                </p>
            <?php endif; ?>
        </div>

    <?php else: ?>

        <div class="card p-3 mb-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h5 class="mb-0">Students (<?= $total ?>)</h5>
                <form method="get" class="d-flex gap-2 no-print">
                    <input type="hidden" name="section_id" value="<?= $id ?>">
                    <input class="form-control form-control-sm" name="search" value="<?= e($search) ?>" placeholder="Search LRN or name">
                    <button class="btn btn-sm btn-primary" type="submit">Search</button>
                </form>
            </div>

            <?php if (!$students): ?>
                <p class="text-muted mb-0">
                    <?= $search !== '' ? 'No matching learners.' : 'No learners enrolled yet.' ?>
                </p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>LRN</th>
                                <th>Student</th>
                                <th>Sex</th>
                                <th>Status</th>
                                <th>4Ps</th>
                                <th class="no-print"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $i => $st): ?>
                                <tr class="<?= $selected && (int)$st['enrollment_id'] === $eid ? 'table-primary' : '' ?>">
                                    <td><?= ($page - 1) * 25 + $i + 1 ?></td>
                                    <td><?= e($st['student_lrn']) ?></td>
                                    <td><?= e($st['student_name']) ?></td>
                                    <td><?= e($st['sex']) ?></td>
                                    <td>
                                        <span class="badge <?= $st['enrollment_status'] === 'Officially Enrolled' ? 'text-bg-success' : 'text-bg-warning' ?>">
                                            <?= e($st['enrollment_status']) ?>
                                        </span>
                                    </td>
                                    <td><?= $st['is_4ps_beneficiary'] ? 'Yes' : '—' ?></td>
                                    <td class="no-print">
                                        <a class="btn btn-sm btn-outline-primary"
                                           href="<?= e($link(['search' => $search, 'page' => $page, 'student' => (int)$st['enrollment_id']])) ?>#student-grades">
                                            Grades
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex gap-2 align-items-center no-print">
                    <?php if ($page > 1): ?>
                        <a class="btn btn-sm btn-outline-primary" href="<?= e($link(['search' => $search, 'page' => $page - 1])) ?>">Previous</a>
                    <?php endif; ?>
                    <span class="small text-muted">Page <?= $page ?> of <?= max(1, (int)ceil($total / 25)) ?></span>
                    <?php if ($page * 25 < $total): ?>
                        <a class="btn btn-sm btn-outline-primary" href="<?= e($link(['search' => $search, 'page' => $page + 1])) ?>">Next</a>
                    <?php endif; ?>
                </div>
                <p class="small text-muted mt-2 mb-0">
                    Temporarily Enrolled is a school monitoring status for learners with incomplete requirements.
                </p>
            <?php endif; ?>
        </div>

        <?php if ($selected): ?>
            <?php $average = generalAverage(array_column($grades, 'final')); ?>
            <div class="card p-3" id="student-grades">
                <h5><?= e($selected['student_name']) ?> — All Subjects</h5>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Subject</th>
                                <th>Teacher</th>
                                <th class="text-center">Term 1</th>
                                <th class="text-center">Term 2</th>
                                <th class="text-center">Term 3</th>
                                <th class="text-center">Final</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$grades): ?>
                                <tr><td colspan="7" class="text-muted">No subjects are set up for this section. Open Class Setup to add subjects.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($grades as $g): ?>
                                <tr>
                                    <td><?= e($g['subject']) ?></td>
                                    <td><?= e($g['teacher']) ?></td>
                                    <?php foreach (['Term 1', 'Term 2', 'Term 3'] as $t): ?>
                                        <td class="text-center"><?= isset($g['terms'][$t]) ? e(rtrim(rtrim((string)$g['terms'][$t], '0'), '.')) : '—' ?></td>
                                    <?php endforeach; ?>
                                    <td class="text-center fw-semibold"><?= $g['final'] ?? '—' ?></td>
                                    <td><?= $g['final'] === null ? '' : ($g['final'] >= 75 ? 'Passed' : 'Failed') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if ($grades): ?>
                            <tfoot>
                                <tr>
                                    <th colspan="5" class="text-end">General Average</th>
                                    <th class="text-center"><?= $average === null ? '—' : number_format($average, 2) ?></th>
                                    <th><?= e(promotionGuide(array_column($grades, 'final'))) ?></th>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
                <p class="small text-muted mb-0">
                    Grades are read-only here. Each subject teacher encodes their own grades; corrections to locked grades go through the Registrar.
                </p>
            </div>
        <?php endif; ?>

    <?php endif; ?>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
=======
<?php endif; ?>
<?php if ($id): ?>
    <div class="card p-3 mb-3">
        <h5>Students</h5>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>LRN</th>
                        <th>Student</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $i => $st):
                        $isOpen = $selected && (int)$selected['enrollment_id'] === (int)$st['enrollment_id'];
                    ?>
                        <tr class="<?= $isOpen ? 'table-active' : '' ?>">
                            <td><?= $i + 1 ?></td>
                            <td><?= e($st['student_lrn']) ?></td>
                            <td><?= e($st['student_name']) ?></td>
                            <td>
                                <form method="post" action="advisory_class.php<?= $isOpen ? '' : '#student-grades' ?>">
                                    <input type="hidden" name="section_id" value="<?= $id ?>">
                                    <input type="hidden" name="student" value="<?= $isOpen ? 0 : (int)$st['enrollment_id'] ?>">
                                    <button class="btn btn-sm btn-outline-primary"><?= $isOpen ? 'Hide' : 'Grades' ?></button>
                                </form>
                            </td>
                        </tr>

                        <?php if ($isOpen): ?>
                            <tr id="student-grades">
                                <td colspan="4" class="p-3 bg-light">
                                    <h6 class="mb-3"><?= e($selected['student_name']) ?> — All Subjects</h6>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered bg-white mb-2">
                                            <thead>
                                                <tr>
                                                    <th>#</th>
                                                    <th>Subject</th>
                                                    <th>Assigned Teacher</th>
                                                    <th>Term 1</th>
                                                    <th>Term 2</th>
                                                    <th>Term 3</th>
                                                    <th>Academic Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php
                                                $n = 0;
                                                if (!$grades) echo '<tr><td colspan="7">No subjects have been configured for this section. Open Class Setup to add subjects.</td></tr>';
                                                foreach ($grades as $g):
                                                    $n++;
                                                    $final = $g['Term 3'] ?? [];
                                                    $status = $final['result_status'] ?? null;
                                                    if (isset($final['grade_value']) && $final['grade_value'] !== null) {
                                                        $status = $final['grade_value'] >= 75 ? 'Passed' : 'Failed';
                                                    }
                                                ?>
                                                    <tr>
                                                        <td><?= $n ?></td>
                                                        <td><?= e($g['subject_name']) ?></td>
                                                        <td><?= e($g['teacher_name']) ?></td>
                                                        <?php foreach ($terms as $period):
                                                            $v = $g[$period] ?? [];
                                                        ?>
                                                            <td><?= e($v['grade_value'] ?? ($v['result_status'] ?? '—')) ?></td>
                                                        <?php endforeach; ?>
                                                        <td><?= e($status ?? '') ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <?php if ($grades): ?>
                                                <tfoot>
                                                    <tr class="fw-bold">
                                                        <td colspan="3" class="text-end">GWA (General Weighted Average)</td>
                                                        <?php foreach ($terms as $term): ?>
                                                            <td>
                                                                <?= $gwa[$term]['avg'] !== null ? e(number_format($gwa[$term]['avg'], 2)) : '—' ?>
                                                                <div class="small fw-normal text-muted">
                                                                    <?= (int)$gwa[$term]['count'] ?> of <?= count($grades) ?> graded
                                                                </div>
                                                            </td>
                                                        <?php endforeach; ?>
                                                        <td></td>
                                                    </tr>
                                                </tfoot>
                                            <?php endif; ?>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
