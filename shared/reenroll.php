<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/enrollment_helpers.php';

requireRole(['Student', 'School Registrar']);

$staff = in_array($_SESSION['role'], ['School Registrar', 'System Administrator'], true);
$msg = '';
$err = '';

$year = $pdo->query("
    SELECT school_year_id, school_year_name
    FROM school_years
    WHERE year_status='Current'
    ORDER BY school_year_id DESC
    LIMIT 1
")->fetch(PDO::FETCH_ASSOC);

$yearId = (int)($year['school_year_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    try {
        if (!$yearId) {
            throw new Exception('No current school year is configured.');
        }

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'request') {
            if ($staff) {
                $lrn = trim((string)($_POST['student_lrn'] ?? ''));
            } else {
                $q = $pdo->prepare('SELECT student_lrn FROM students WHERE user_id=?');
                $q->execute([$_SESSION['user_id']]);
                $lrn = (string)$q->fetchColumn();
            }

            if (!preg_match('/^[0-9]{12}$/', $lrn)) {
                throw new Exception('Invalid LRN.');
            }

            $pdo->beginTransaction();

            $q = $pdo->prepare('SELECT student_status FROM students WHERE student_lrn=? FOR UPDATE');
            $q->execute([$lrn]);
            $status = $q->fetchColumn();

            if ($status === false) {
                throw new Exception('Student record not found.');
            }

            if ($status !== 'Active') {
                throw new Exception('Student is not active. Contact the Registrar.');
            }

            $q = $pdo->prepare('SELECT enrollment_id FROM enrollments WHERE student_lrn=? AND school_year_id=?');
            $q->execute([$lrn, $yearId]);

            if ($q->fetchColumn()) {
                throw new Exception('Already enrolled for the current school year.');
            }

            $q = $pdo->prepare('SELECT enrollment_id FROM enrollments WHERE student_lrn=? AND school_year_id<>? ORDER BY school_year_id DESC LIMIT 1');
            $q->execute([$lrn, $yearId]);

            if (!$q->fetchColumn()) {
                throw new Exception('No previous enrollment found. Use first-time enrollment instead.');
            }

            $q = $pdo->prepare('SELECT request_id FROM reenrollment_requests WHERE student_lrn=? AND school_year_id=?');
            $q->execute([$lrn,$yearId]);
            if ($q->fetchColumn()) { throw new Exception('A request already exists for this school year.'); }

            $q = $pdo->prepare('
                INSERT INTO reenrollment_requests(student_lrn, school_year_id, requested_by)
                VALUES(?,?,?)
            ');
            $q->execute([$lrn, $yearId, (int)$_SESSION['user_id']]);

            $pdo->commit();

            $msg = 'Re-enrollment request submitted. No documents or registration form required.';
        } elseif ($action === 'review' && $staff) {
            $id = (int)($_POST['request_id'] ?? 0);
            $decision = (string)($_POST['decision'] ?? '');

            if (!in_array($decision, ['Approved', 'Rejected'], true)) {
                throw new Exception('Invalid review decision.');
            }

            $pdo->beginTransaction();

            $q = $pdo->prepare("
                SELECT *
                FROM reenrollment_requests
                WHERE request_id=?
                AND school_year_id=?
                AND request_status='Pending'
                FOR UPDATE
            ");
            $q->execute([$id, $yearId]);
            $req = $q->fetch(PDO::FETCH_ASSOC);

            if (!$req) {
                throw new Exception('Pending request not found.');
            }

            $lrn = (string)$req['student_lrn'];

            if ($decision === 'Approved') {
                try {
                    assignGradeLevel(
                        $pdo,
                        $lrn,
                        $yearId,
                        (string)($_POST['grade_level'] ?? ''),
                        (string)($_POST['shs_track'] ?? '') ?: null,
                        'Returning',
                        (int)$_SESSION['user_id']
                    );
                } catch (InvalidArgumentException $placementError) {
                    throw new Exception($placementError->getMessage());
                }
            }

            $q = $pdo->prepare('
                UPDATE reenrollment_requests
                SET request_status=?,
                    reviewed_by=?,
                    reviewed_at=NOW(),
                    review_notes=?
                WHERE request_id=?
            ');
            $q->execute([
                $decision,
                (int)$_SESSION['user_id'],
                trim((string)($_POST['review_notes'] ?? '')) ?: null,
                $id
            ]);

            $pdo->commit();

            $msg = $decision === 'Approved'
                ? 'Request approved and grade level assigned. An adviser of that grade level will add the learner to a section.'
                : 'Request rejected.';
        } else {
            throw new Exception('Action not allowed.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $err = $e instanceof PDOException
            ? 'Unable to process request. Check the database migration and record constraints.'
            : $e->getMessage();

        error_log('Re-enrollment: ' . $e->getMessage());
    }
}

if ($staff) {
    $search = trim((string)($_GET['q'] ?? ''));
    $page = max(1,min(100000,(int)($_GET['p'] ?? 1)));
    $offset = ($page-1)*25;
    $q = $pdo->prepare("
        SELECT
            r.*,
            s.first_name,
            s.last_name,
            e.grade_level AS previous_grade,
            e.final_result AS previous_result,
            e.shs_track AS previous_track
        FROM reenrollment_requests r
        JOIN students s ON s.student_lrn=r.student_lrn
        LEFT JOIN enrollments e ON e.enrollment_id=(
            SELECT e2.enrollment_id
            FROM enrollments e2
            WHERE e2.student_lrn=r.student_lrn
            AND e2.school_year_id<>r.school_year_id
            ORDER BY e2.school_year_id DESC, e2.enrollment_id DESC
            LIMIT 1
        )
        WHERE r.school_year_id=? AND (r.student_lrn LIKE ? OR CONCAT_WS(' ',s.first_name,s.last_name) LIKE ? OR CONCAT_WS(' ',s.last_name,s.first_name) LIKE ?)
        ORDER BY r.created_at DESC, r.request_id DESC LIMIT 26 OFFSET $offset
    ");
    $like = "%$search%";
    $q->execute([$yearId,$like,$like,$like]);
    $requests = $q->fetchAll(PDO::FETCH_ASSOC);
    $hasNext = count($requests)>25;
    $requests = array_slice($requests,0,25);


} else {
    $q = $pdo->prepare('SELECT student_lrn FROM students WHERE user_id=?');
    $q->execute([$_SESSION['user_id']]);
    $myLrn = (string)$q->fetchColumn();

    $q = $pdo->prepare('SELECT request_status, created_at FROM reenrollment_requests WHERE student_lrn=? AND school_year_id=?');
    $q->execute([$myLrn, $yearId]);
    $myRequest = $q->fetch(PDO::FETCH_ASSOC);

    $q = $pdo->prepare('SELECT enrollment_id FROM enrollments WHERE student_lrn=? AND school_year_id=?');
    $q->execute([$myLrn, $yearId]);
    $alreadyEnrolled = (bool)$q->fetchColumn();
}

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1><?= ($_SESSION['role'] ?? '') === 'Student' ? 'Re-enrollment Request' : 'Returning Learners' ?></h1>
        <p>Use existing student records for the current school year.</p>
    </div>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success"><?= e($msg) ?></div>
<?php endif; ?>

<?php if ($err): ?>
    <div class="alert alert-danger"><?= e($err) ?></div>
<?php endif; ?>

<div class="card p-4 mb-3">
    <h5>School Year: <?= e($year['school_year_name'] ?? 'Not configured') ?></h5>
    <p class="text-muted">Returning students do not need to complete a new registration form or reupload accepted documents.</p>

    <?php if ($staff): ?>
        <form method="post" class="row g-2">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="request">

            <div class="col-md-8">
                <label class="form-label">Returning student LRN</label>
                <input
                    class="form-control"
                    name="student_lrn"
                    pattern="[0-9]{12}"
                    maxlength="12"
                    required
                >
            </div>

            <div class="col-md-4 d-flex align-items-end">
                <button class="btn btn-primary w-100">Start Re-enrollment</button>
            </div>
        </form>
    <?php elseif ($alreadyEnrolled): ?>
        <div class="alert alert-success">You already have an enrollment for this school year.</div>
    <?php elseif ($myRequest): ?>
        <div class="alert alert-info">
            Request status: <?= e($myRequest['request_status']) ?>
        </div>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="request">
            <button class="btn btn-primary">Request Re-enrollment</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($staff): ?>
    <div class="card p-4">
        <h5>Re-enrollment Requests</h5>
        <form method="get" class="d-flex gap-2 mb-3"><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search name or LRN"><button class="btn btn-primary">Search</button></form>

        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Previous Grade / Result</th>
                        <th>Status</th>
                        <th>Review</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($requests as $r): ?>
                        <tr>
                            <td>
                                <?= e($r['student_lrn']) ?>
                                <div><?= e($r['last_name'] . ', ' . $r['first_name']) ?></div>
                            </td>

                            <td>
                                <?= e($r['previous_grade'] ?? '—') ?>
                                /
                                <?= e($r['previous_result'] ?? 'Not finalized') ?>
                            </td>

                            <td><?= e($r['request_status']) ?></td>

                            <td>
                                <?php if ($r['request_status'] === 'Pending'): ?>
                                    <details><summary>Review request</summary><form method="post" class="d-grid gap-2">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="review">
                                        <input type="hidden" name="request_id" value="<?= (int)$r['request_id'] ?>">

                                        <?php
                                        $suggested = ($r['previous_result'] ?? '') === 'Passed' || ($r['previous_result'] ?? '') === 'Promoted'
                                            ? enrollmentGradeAfter((string)$r['previous_grade'])
                                            : ($r['previous_grade'] ?? null);
                                        ?>
                                        <label>Grade level to enroll</label>
                                        <select name="grade_level" class="form-select" required>
                                            <option value="">Choose grade</option>
                                            <?php foreach (ENROLLMENT_GRADES as $grade): ?>
                                                <option <?= $suggested === $grade ? 'selected' : '' ?>><?= e($grade) ?></option>
                                            <?php endforeach; ?>
                                        </select>

                                        <label>SHS track <span class="text-muted small">(Grades 11–12 only)</span></label>
                                        <select name="shs_track" class="form-select">
                                            <option value="">Not applicable</option>
                                            <?php foreach (SHS_TRACKS as $track): ?>
                                                <option <?= ($r['previous_track'] ?? '') === $track ? 'selected' : '' ?>><?= e($track) ?></option>
                                            <?php endforeach; ?>
                                        </select>

                                        <input
                                            class="form-control"
                                            name="review_notes"
                                            placeholder="Notes (optional)"
                                        >

                                        <div class="d-flex gap-2">
                                            <button class="btn btn-success btn-sm" name="decision" value="Approved">
                                                Approve
                                            </button>

                                            <button
                                                class="btn btn-outline-danger btn-sm"
                                                name="decision"
                                                value="Rejected"
                                                formnovalidate
                                            >
                                                Reject
                                            </button>
                                        </div>
                                    </form></details>
                                <?php else: ?>
                                    Reviewed
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$requests): ?>
                        <tr>
                            <td colspan="4" class="text-muted">No requests yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="d-flex gap-2">
        <?php if ($page>1): ?><a class="btn btn-outline-secondary" href="?<?= e(http_build_query(['q'=>$search,'p'=>$page-1])) ?>">Previous</a><?php endif; ?>
        <?php if ($hasNext): ?><a class="btn btn-outline-secondary" href="?<?= e(http_build_query(['q'=>$search,'p'=>$page+1])) ?>">Next</a><?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
