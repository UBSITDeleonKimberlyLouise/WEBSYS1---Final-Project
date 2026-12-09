<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['System Administrator']);

function validDate(string $value): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

function readYearForm(): array
{
    $name  = trim($_POST['school_year_name'] ?? '');
    $start = trim($_POST['start_date'] ?? '');
    $end   = trim($_POST['end_date'] ?? '');

    if (!preg_match('/^(\d{4})-(\d{4})$/', $name, $m)) {
        throw new Exception('Use the school year format YYYY-YYYY, for example 2027-2028.');
    }
    if ((int)$m[2] !== (int)$m[1] + 1) {
        throw new Exception('The ending year must be the year after the starting year.');
    }
    if (($start !== '' && !validDate($start)) || ($end !== '' && !validDate($end))) {
        throw new Exception('Enter valid start and end dates.');
    }
    if ($start !== '' && $end !== '' && $end <= $start) {
        throw new Exception('The end date must be after the start date.');
    }
    foreach (['start' => $start, 'end' => $end] as $label => $date) {
        if ($date !== '' && ((int)substr($date, 0, 4) < (int)$m[1] || (int)substr($date, 0, 4) > (int)$m[2])) {
            throw new Exception('The ' . $label . ' date must fall within ' . $name . '.');
        }
    }

    return [$name, $start ?: null, $end ?: null];
}

function assertUniqueYear(PDO $pdo, string $name, int $exceptId): void
{
    $q = $pdo->prepare('SELECT COUNT(*) FROM school_years WHERE school_year_name = ? AND school_year_id <> ?');
    $q->execute([$name, $exceptId]);
    if ($q->fetchColumn()) {
        throw new Exception('School year ' . $name . ' already exists.');
    }
}

function closeSchoolYear(PDO $pdo, int $id, string $typedName, int $userId): string
{
    $pdo->beginTransaction();

    $q = $pdo->prepare("SELECT school_year_name FROM school_years WHERE school_year_id = ? AND year_status = 'Current' FOR UPDATE");
    $q->execute([$id]);
    $name = $q->fetchColumn();
    if ($name === false) {
        throw new Exception('Only the current school year can be closed.');
    }
    if ($typedName !== $name) {
        throw new Exception('Type ' . $name . ' exactly to confirm closing the school year.');
    }

    $finished = $pdo->prepare(
        "UPDATE enrollments SET enrollment_status = 'Completed'
         WHERE school_year_id = ? AND enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled')"
    );
    $finished->execute([$id]);

    $unplaced = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE school_year_id = ? AND enrollment_status = 'Pending'");
    $unplaced->execute([$id]);
    $pending = (int)$unplaced->fetchColumn();

    $pdo->prepare("UPDATE class_sections SET section_status = 'Closed' WHERE school_year_id = ?")->execute([$id]);
    $pdo->prepare(
        "UPDATE school_years SET year_status = 'Completed', open_grading_term = 0, closed_at = NOW(), closed_by = ? WHERE school_year_id = ?"
    )->execute([$userId, $id]);

    $pdo->commit();

    return $name . ' is closed. ' . $finished->rowCount() . ' enrollment(s) were marked Completed and all sections were closed.'
        . ($pending ? ' ' . $pending . ' learner(s) were never placed in a section and stay Pending in the records.' : '')
        . ' The records are in Past Records.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create') {
            [$name, $start, $end] = readYearForm();
            assertUniqueYear($pdo, $name, 0);

            $hasCurrent = (int)$pdo->query("SELECT COUNT(*) FROM school_years WHERE year_status = 'Current'")->fetchColumn() > 0;

            $pdo->prepare('INSERT INTO school_years (school_year_name, start_date, end_date, year_status) VALUES (?, ?, ?, ?)')
                ->execute([$name, $start, $end, $hasCurrent ? 'Upcoming' : 'Current']);

            $message = $hasCurrent
                ? 'School year ' . $name . ' added as Upcoming. Close the current year first, then start this one.'
                : 'School year ' . $name . ' added and started as the current school year.';
        } elseif ($action === 'update') {
            $id = (int)($_POST['school_year_id'] ?? 0);
            [$name, $start, $end] = readYearForm();
            assertUniqueYear($pdo, $name, $id);

            $check = $pdo->prepare('SELECT school_year_id FROM school_years WHERE school_year_id = ?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) {
                throw new Exception('School year not found.');
            }

            $terms = $pdo->prepare('SELECT term, start_date, end_date FROM grading_schedules WHERE school_year_id = ?');
            $terms->execute([$id]);
            $terms = array_column($terms->fetchAll(PDO::FETCH_ASSOC), null, 'term');
            if ($start && isset($terms[1]) && $start > $terms[1]['end_date']) {
                throw new Exception('The school year cannot start after Term 1 ends (' . $terms[1]['end_date'] . '). Adjust the Grading Schedule first.');
            }
            if ($end && isset($terms[3]) && $end < $terms[3]['start_date']) {
                throw new Exception('The school year cannot end before Term 3 starts (' . $terms[3]['start_date'] . '). Adjust the Grading Schedule first.');
            }

            $pdo->beginTransaction();
            $pdo->prepare('UPDATE school_years SET school_year_name = ?, start_date = ?, end_date = ? WHERE school_year_id = ?')
                ->execute([$name, $start, $end, $id]);
            if ($start) {
                $pdo->prepare('UPDATE grading_schedules SET start_date = ? WHERE school_year_id = ? AND term = 1')->execute([$start, $id]);
            }
            if ($end) {
                $pdo->prepare('UPDATE grading_schedules SET end_date = ? WHERE school_year_id = ? AND term = 3')->execute([$end, $id]);
            }
            $pdo->commit();

            $message = 'School year ' . $name . ' updated.';
        } elseif ($action === 'set_current') {
            $id = (int)($_POST['school_year_id'] ?? 0);

            $pdo->beginTransaction();
            $locked = $pdo->query('SELECT school_year_id, school_year_name, year_status FROM school_years FOR UPDATE')->fetchAll();
            $target = null;
            foreach ($locked as $year) {
                if ($year['year_status'] === 'Current') {
                    throw new Exception('Close ' . $year['school_year_name'] . ' first before starting another school year.');
                }
                if ((int)$year['school_year_id'] === $id) {
                    $target = $year;
                }
            }
            if (!$target || $target['year_status'] !== 'Upcoming') {
                throw new Exception('Only an upcoming school year can be started.');
            }

            $pdo->prepare("UPDATE school_years SET year_status = 'Current' WHERE school_year_id = ?")->execute([$id]);
            $pdo->commit();

            $message = $target['school_year_name'] . ' is now the current school year.';
        } elseif ($action === 'close') {
            $message = closeSchoolYear($pdo, (int)($_POST['school_year_id'] ?? 0), trim((string)($_POST['confirm_name'] ?? '')), (int)$_SESSION['user_id']);
        } else {
            throw new Exception('Unknown action.');
        }

        $_SESSION['years_flash'] = ['success', $message];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['years_flash'] = ['danger', $e instanceof PDOException
            ? 'Unable to save. Check whether this school year already exists.'
            : $e->getMessage()];
    }

    header('Location: school_years.php', true, 303);
    exit;
}

$flash = $_SESSION['years_flash'] ?? null;
unset($_SESSION['years_flash']);

$years = $pdo->query(
    "SELECT sy.school_year_id, sy.school_year_name, sy.start_date, sy.end_date, sy.year_status,
            (SELECT COUNT(*) FROM class_sections cs WHERE cs.school_year_id = sy.school_year_id) AS sections,
            (SELECT COUNT(*) FROM enrollments e WHERE e.school_year_id = sy.school_year_id
               AND e.enrollment_status IN ('Officially Enrolled', 'Temporarily Enrolled', 'Completed')) AS learners
     FROM school_years sy
     ORDER BY sy.school_year_name DESC"
)->fetchAll();

$currentYear = null;
foreach ($years as $year) {
    if ($year['year_status'] === 'Current') {
        $currentYear = $year;
    }
}

$suggested = $years
    ? ((int)substr($years[0]['school_year_name'], 0, 4) + 1) . '-' . ((int)substr($years[0]['school_year_name'], 0, 4) + 2)
    : (date('n') >= 6 ? date('Y') . '-' . (date('Y') + 1) : (date('Y') - 1) . '-' . date('Y'));

function formatDate(?string $date): string
{
    return $date ? date('M j, Y', strtotime($date)) : 'Not set';
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>School Year Management</h1>
        <p>Only one school year is current at a time. Close it when the year ends; its records move to Past Records.</p>
    </div>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?= e($flash[0]) ?>"><?= e($flash[1]) ?></div>
<?php endif; ?>

<?php if ($currentYear): ?>
    <div class="card p-4 mb-3 border-primary">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
            <div>
                <div class="text-muted small text-uppercase">Current school year</div>
                <div class="h2 mb-1"><?= e($currentYear['school_year_name']) ?></div>
                <div class="text-muted">
                    <?= e(formatDate($currentYear['start_date'])) ?> – <?= e(formatDate($currentYear['end_date'])) ?>
                </div>
            </div>
            <div class="d-flex gap-4 text-center">
                <div>
                    <div class="h3 mb-0"><?= (int)$currentYear['sections'] ?></div>
                    <div class="small text-muted">Sections</div>
                </div>
                <div>
                    <div class="h3 mb-0"><?= (int)$currentYear['learners'] ?></div>
                    <div class="small text-muted">Enrolled learners</div>
                </div>
            </div>
        </div>

        <?php if (!$currentYear['start_date'] || !$currentYear['end_date']): ?>
            <div class="alert alert-warning mt-3 mb-0">
                Add the start and end dates below. SF 2 uses them to know which days are school days.
            </div>
        <?php endif; ?>

        <details class="mt-3">
            <summary class="btn btn-sm btn-outline-danger">Close School Year</summary>
            <form method="post" class="border rounded p-3 mt-2">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="close">
                <input type="hidden" name="school_year_id" value="<?= (int)$currentYear['school_year_id'] ?>">
                <p class="small mb-2">
                    Closing ends <?= e($currentYear['school_year_name']) ?>: enrolled learners are marked Completed, every section is closed,
                    and grade encoding stops. This cannot be undone. Finish final grades and promotions first.
                </p>
                <label class="form-label" for="confirm_name">Type <strong><?= e($currentYear['school_year_name']) ?></strong> to confirm</label>
                <div class="d-flex gap-2">
                    <input class="form-control" id="confirm_name" name="confirm_name" autocomplete="off" required>
                    <button class="btn btn-danger" type="submit">Close</button>
                </div>
            </form>
        </details>
    </div>
<?php else: ?>
    <div class="alert alert-warning">
        <strong>No current school year.</strong>
        Add one below or start an upcoming year. Enrollment, attendance and grades need a current school year.
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card p-3 h-100">
            <h5 class="mb-3">All School Years</h5>

            <?php if (!$years): ?>
                <p class="text-muted mb-0">No school years yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>School Year</th>
                                <th>Dates</th>
                                <th class="text-center">Learners</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($years as $year): ?>
                                <?php
                                $isCurrent = $year['year_status'] === 'Current';
                                $isUpcoming = $year['year_status'] === 'Upcoming';
                                ?>
                                <tr>
                                    <td><strong><?= e($year['school_year_name']) ?></strong></td>
                                    <td class="small">
                                        <?= e(formatDate($year['start_date'])) ?> – <?= e(formatDate($year['end_date'])) ?>
                                    </td>
                                    <td class="text-center"><?= (int)$year['learners'] ?></td>
                                    <td>
                                        <span class="badge <?= $isCurrent ? 'text-bg-primary' : ($isUpcoming ? 'text-bg-info' : 'text-bg-secondary') ?>">
                                            <?= $isCurrent ? 'Current' : ($isUpcoming ? 'Upcoming' : 'Completed') ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex gap-1 justify-content-end flex-wrap">
                                            <?php if ($isUpcoming && !$currentYear): ?>
                                                <form method="post" onsubmit="return confirm('Start <?= e($year['school_year_name']) ?> as the current school year?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="set_current">
                                                    <input type="hidden" name="school_year_id" value="<?= (int)$year['school_year_id'] ?>">
                                                    <button class="btn btn-sm btn-outline-primary" type="submit">Start School Year</button>
                                                </form>
                                            <?php endif; ?>
                                            <details class="text-start">
                                                <summary class="btn btn-sm btn-outline-secondary">Edit</summary>
                                                <form method="post" class="p-2 border rounded mt-1 bg-white" style="min-width: 240px;">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="update">
                                                    <input type="hidden" name="school_year_id" value="<?= (int)$year['school_year_id'] ?>">
                                                    <label class="form-label small mb-0">School year</label>
                                                    <input class="form-control form-control-sm mb-2" name="school_year_name"
                                                           value="<?= e($year['school_year_name']) ?>" pattern="[0-9]{4}-[0-9]{4}" required>
                                                    <label class="form-label small mb-0">Start date</label>
                                                    <input class="form-control form-control-sm mb-2" type="date" name="start_date"
                                                           value="<?= e($year['start_date'] ?? '') ?>">
                                                    <label class="form-label small mb-0">End date</label>
                                                    <input class="form-control form-control-sm mb-2" type="date" name="end_date"
                                                           value="<?= e($year['end_date'] ?? '') ?>">
                                                    <button class="btn btn-sm btn-primary" type="submit">Save</button>
                                                </form>
                                            </details>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card p-3 h-100">
            <h5 class="mb-3">Add School Year</h5>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="create">

                <label class="form-label" for="school_year_name">School year</label>
                <input class="form-control mb-2" id="school_year_name" name="school_year_name"
                       value="<?= e($suggested) ?>" pattern="[0-9]{4}-[0-9]{4}" required>

                <label class="form-label" for="start_date">Start date <span class="text-muted small">(optional)</span></label>
                <input class="form-control mb-2" type="date" id="start_date" name="start_date">

                <label class="form-label" for="end_date">End date <span class="text-muted small">(optional)</span></label>
                <input class="form-control mb-3" type="date" id="end_date" name="end_date">

                <button class="btn btn-primary w-100" type="submit">Add School Year</button>
            </form>
            <p class="small text-muted mt-3 mb-0">
                <?= $currentYear
                    ? 'The new year is added as Upcoming. Close the current year when it ends, then start the new one.'
                    : 'Since there is no current year, the new year starts right away.' ?>
            </p>
        </div>
    </div>
</div>

<?php require 'includes/footer.php'; ?>
