<?php
chdir(dirname(__DIR__));

session_start();
<<<<<<< HEAD

=======
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['System Administrator']);

<<<<<<< HEAD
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
=======
$error = '';
$message = '';
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create') {
<<<<<<< HEAD
            [$name, $start, $end] = readYearForm();
            assertUniqueYear($pdo, $name, 0);

            $hasCurrent = (int)$pdo->query("SELECT COUNT(*) FROM school_years WHERE year_status = 'Current'")->fetchColumn() > 0;

            $pdo->prepare('INSERT INTO school_years (school_year_name, start_date, end_date, year_status) VALUES (?, ?, ?, ?)')
                ->execute([$name, $start, $end, $hasCurrent ? 'Completed' : 'Current']);

            $message = $hasCurrent
                ? 'School year ' . $name . ' added. Click "Set as Current" when the school is ready to switch.'
                : 'School year ' . $name . ' added and set as the current school year.';
        } elseif ($action === 'update') {
            $id = (int)($_POST['school_year_id'] ?? 0);
            [$name, $start, $end] = readYearForm();
            assertUniqueYear($pdo, $name, $id);

            $check = $pdo->prepare('SELECT school_year_id FROM school_years WHERE school_year_id = ?');
            $check->execute([$id]);
            if (!$check->fetchColumn()) {
                throw new Exception('School year not found.');
            }

            $pdo->prepare('UPDATE school_years SET school_year_name = ?, start_date = ?, end_date = ? WHERE school_year_id = ?')
                ->execute([$name, $start, $end, $id]);

            $message = 'School year ' . $name . ' updated.';
        } elseif ($action === 'set_current') {
            $id = (int)($_POST['school_year_id'] ?? 0);

            $pdo->beginTransaction();

            $locked = $pdo->query('SELECT school_year_id, school_year_name FROM school_years FOR UPDATE')->fetchAll();
            $target = null;
            foreach ($locked as $year) {
                if ((int)$year['school_year_id'] === $id) {
                    $target = $year;
                }
            }
            if (!$target) {
                throw new Exception('School year not found.');
            }

            $pdo->prepare("UPDATE school_years SET year_status = 'Completed' WHERE year_status = 'Current' AND school_year_id <> ?")->execute([$id]);
            $pdo->prepare("UPDATE school_years SET year_status = 'Current' WHERE school_year_id = ?")->execute([$id]);

            $pdo->commit();

            $message = $target['school_year_name'] . ' is now the current school year. The previous year was marked Completed; its records remain in Past Records.';
        } else {
            throw new Exception('Unknown action.');
        }

        $_SESSION['years_flash'] = ['success', $message];
=======
            $name = trim($_POST['school_year_name'] ?? '');

            if (!preg_match('/^\d{4}-\d{4}$/', $name)) {
                throw new Exception('Use the school year format YYYY-YYYY.');
            }

            $parts = explode('-', $name);
            if ((int)$parts[1] !== (int)$parts[0] + 1) {
                throw new Exception('The ending year must be the next year.');
            }

            $count = (int)$pdo->query("SELECT COUNT(*) FROM school_years WHERE year_status = 'Current'")->fetchColumn();
            $status = $count ? 'Completed' : 'Current';

            $stmt = $pdo->prepare('INSERT INTO school_years (school_year_name, year_status) VALUES (?, ?)');
            $stmt->execute([$name, $status]);

            $message = 'School year created. Set it to Current when the school is ready.';
        } elseif ($action === 'status') {
            $yearId = (int)($_POST['school_year_id'] ?? 0);
            $status = $_POST['year_status'] ?? '';

            if (!in_array($status, ['Current', 'Completed'], true)) {
                throw new Exception('Select Current or Completed.');
            }

            $pdo->beginTransaction();

            $lockedYears = $pdo->query('SELECT school_year_id, year_status FROM school_years ORDER BY school_year_id FOR UPDATE')->fetchAll();
            $target = null;
            foreach ($lockedYears as $year) {
                if ((int)$year['school_year_id'] === $yearId) $target = $year;
            }
            if (!$target) throw new Exception('School year not found.');
            if ($status === 'Completed' && $target['year_status'] === 'Current') {
                throw new Exception('Activate another school year first. The current year will be completed automatically.');
            }
            if ($status === 'Current') {
                $pdo->prepare("UPDATE school_years SET year_status = 'Completed' WHERE year_status = 'Current' AND school_year_id <> ?")->execute([$yearId]);
            }

            $save = $pdo->prepare('UPDATE school_years SET year_status = ? WHERE school_year_id = ?');
            $save->execute([$status, $yearId]);

            $pdo->commit();
            $message = 'School year updated. Completed records appear in Past Records / Archive.';
        }
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
<<<<<<< HEAD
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
=======
        $error = $e instanceof PDOException
            ? 'Unable to save. Check whether this school year already exists.'
            : $e->getMessage();
    }
}

$years = $pdo->query('SELECT school_year_id, school_year_name, year_status FROM school_years ORDER BY school_year_name DESC')->fetchAll();
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
<<<<<<< HEAD
        <h1>School Year Management</h1>
        <p>Only one school year is current at a time. Completed years stay available in Past Records.</p>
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

        <div class="d-flex flex-wrap gap-2 mt-3">
            <a class="btn btn-sm btn-outline-primary" href="../shared/modules.php?module=enrollments">Sections &amp; enrollment</a>
            <a class="btn btn-sm btn-outline-primary" href="teacher_assignments.php">Assign advisers</a>
            <a class="btn btn-sm btn-outline-primary" href="../shared/grade_corrections.php">Grading terms</a>
        </div>
    </div>
<?php else: ?>
    <div class="alert alert-warning">
        <strong>No current school year.</strong>
        Add one below or set an existing year as current. Enrollment, attendance and grades need a current school year.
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
                                $isUpcoming = !$isCurrent && $currentYear && $year['school_year_name'] > $currentYear['school_year_name'];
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
                                            <?php if (!$isCurrent): ?>
                                                <form method="post"
                                                      onsubmit="return confirm('Set <?= e($year['school_year_name']) ?> as the current school year? <?= $currentYear ? e($currentYear['school_year_name']) . ' will be marked Completed.' : '' ?>');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                                    <input type="hidden" name="action" value="set_current">
                                                    <input type="hidden" name="school_year_id" value="<?= (int)$year['school_year_id'] ?>">
                                                    <button class="btn btn-sm btn-outline-primary" type="submit">Set as Current</button>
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
                    ? 'The new year is added as Completed so the current year is not interrupted. Use "Set as Current" when the school switches.'
                    : 'Since there is no current year, the new year becomes current right away.' ?>
            </p>
        </div>
    </div>
=======
        <h1>School Year Management</h1><a href="../shared/grade_corrections.php">Grading Management</a>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($message): ?>
    <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>

<div class="card p-4 mb-3">
    <h5>School Years</h5>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>School Year</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($years as $year): ?>
                    <tr>
                        <td><?= e($year['school_year_name']) ?></td>
                        <td><?= e($year['year_status']) ?></td>
                        <td>
                            <form method="post" class="d-flex gap-2 align-items-center flex-wrap">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="action" value="status">
                                <input type="hidden" name="school_year_id" value="<?= (int)$year['school_year_id'] ?>">
                                <select name="year_status" class="form-select form-select-sm" style="max-width: 160px">
                                    <option value="Current" <?= $year['year_status'] === 'Current' ? 'selected' : '' ?>>Current</option>
                                    <option value="Completed" <?= $year['year_status'] === 'Completed' ? 'selected' : '' ?>>Completed</option>
                                </select>
                                <button type="submit" class="btn btn-sm btn-outline-primary" onclick="return confirm('Save status? Activating this year automatically completes the previous current year.')">Save Changes</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card p-4">
    <h5>Add School Year</h5>
    <form method="post" class="row g-3 align-items-end">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="action" value="create">
        <div class="col-md-6">
            <label class="form-label" for="school_year_name">School Year</label>
            <input id="school_year_name" name="school_year_name" class="form-control" placeholder="2027-2028" pattern="[0-9]{4}-[0-9]{4}" required>
        </div>
        <div class="col-md-6">
            <button type="submit" class="btn btn-primary">Add School Year</button>
        </div>
    </form>
    <p class="small-note mt-3 mb-0">A new school year is created as Completed when another year is Current. Set the new year to Current to automatically complete the previous year. This page does not delete or move student records.</p>
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
</div>

<?php require 'includes/footer.php'; ?>
