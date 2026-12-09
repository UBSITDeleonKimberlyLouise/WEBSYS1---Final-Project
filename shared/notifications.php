<?php
chdir(dirname(__DIR__));

session_start();
require_once 'dbconn.php';
require_once 'includes/functions.php';
require_once 'includes/announcement_audience.php';
requireLogin();

$uid = (int) $_SESSION['user_id'];
$role = $_SESSION['role'];

$wantsJson = ($_GET['format'] ?? $_POST['format'] ?? '') === 'json';

function unreadCount(PDO $pdo, int $uid): int
{
    $q = $pdo->prepare('SELECT COUNT(*) FROM user_notifications WHERE user_id = ? AND is_read = 0');
    $q->execute([$uid]);
    return (int)$q->fetchColumn();
}

function sendJson(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    if (isset($_POST['mark_all'])) {
        $pdo->prepare('UPDATE user_notifications SET is_read = 1 WHERE user_id = ?')->execute([$uid]);
    } elseif (isset($_POST['read_id'])) {
        $pdo->prepare('UPDATE user_notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?')
            ->execute([(int)$_POST['read_id'], $uid]);
    }

    if ($wantsJson) {
        sendJson(['count' => unreadCount($pdo, $uid)]);
    }
    header('Location: notifications.php', true, 303);
    exit;
}

if ($wantsJson) {
    $items = [];
    if (($_GET['items'] ?? '') === '1') {
        $q = $pdo->prepare(
            'SELECT notification_id, title, message, created_at, related_url, is_read
             FROM user_notifications WHERE user_id = ? ORDER BY is_read, created_at DESC LIMIT 8'
        );
        $q->execute([$uid]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $n) {
            $items[] = [
                'id'      => (int)$n['notification_id'],
                'title'   => $n['title'],
                'message' => mb_strimwidth($n['message'], 0, 160, '…'),
                'time'    => date('M j, g:i A', strtotime((string)$n['created_at'])),
                'url'     => $n['related_url'] ?: '',
                'unread'  => !(int)$n['is_read'],
            ];
        }
    }
    sendJson(['count' => unreadCount($pdo, $uid), 'items' => $items]);
}

$q = $pdo->prepare(
    'SELECT notification_id, title, message, notification_type, created_at, related_url, is_read
     FROM user_notifications
     WHERE user_id = ?
     ORDER BY created_at DESC
     LIMIT 40'
);
$q->execute([$uid]);
$rows = $q->fetchAll(PDO::FETCH_ASSOC);
$unread = count(array_filter($rows, static fn($n) => !(int)$n['is_read']));

$audiences = announcementAudiencesForRole($role);
if ($audiences) {
    $placeholders = implode(',', array_fill(0, count($audiences), '?'));
    $a = $pdo->prepare(
        "SELECT NULL AS notification_id, title, content AS message, 'Announcement' AS notification_type,
                publish_date AS created_at, 'modules.php?module=announcements' AS related_url, 1 AS is_read
         FROM announcements
         WHERE announcement_status = 'Published'
           AND publish_date <= NOW()
           AND (expiry_date IS NULL OR expiry_date >= NOW())
           AND target_audience IN ($placeholders)
         ORDER BY publish_date DESC
         LIMIT 20"
    );
    $a->execute($audiences);
    $rows = array_merge($rows, $a->fetchAll(PDO::FETCH_ASSOC));
}

usort($rows, static fn($x, $y) => strcmp((string)$y['created_at'], (string)$x['created_at']));

require 'includes/header.php';
?>

<div class="page-heading">
    <div>
        <h1>Notifications</h1>
        <p><?= $role === 'Student'
            ? 'Announcements, your enrollment status, requirements and scholarship updates.'
            : 'Announcements, document submissions, and account requests.' ?></p>
    </div>
</div>

<?php if ($role === 'School Registrar'): ?>
    <?php
    $pending = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM password_reset_requests
         WHERE request_status = 'Pending'"
    )->fetchColumn();
    ?>

    <div class="card p-3 mb-3">
        <h5>
            Password Reset Requests
            <span class="badge text-bg-warning"><?= $pending ?></span>
        </h5>

        <a href="../auth/password_resets.php">
            Open requests and reset student passwords
        </a>
    </div>
<?php endif; ?>

<div class="card p-3">
    <div class="d-flex justify-content-between align-items-center gap-2">
        <h5>Recent Updates</h5>

        <?php if ($unread): ?>
            <form method="post">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e(csrfToken()) ?>"
                >

                <button
                    class="btn btn-sm btn-outline-secondary"
                    name="mark_all"
                    value="1"
                >
                    Mark all read
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$rows): ?>
        <p class="text-muted mb-0">No notifications yet.</p>
    <?php else: ?>
        <?php foreach ($rows as $i => $n): ?>
            <div class="border-bottom py-3">
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <strong>
                        <?= e($n['title']) ?>
                    </strong>

                    <?php if (!empty($n['notification_id']) && !(int) $n['is_read']): ?>
                        <span class="badge text-bg-primary">Unread</span>
                    <?php endif; ?>
                </div>

                <p class="mb-1">
                    <?= nl2br(e($n['message'])) ?>
                </p>

                <small class="text-muted">
                    <?= e($n['notification_type']) ?>
                    ·
                    <?= e(date('M j, Y g:i A', strtotime((string)$n['created_at']))) ?>
                </small>

                <div class="d-flex align-items-center gap-3 mt-2">
                    <?php if (!empty($n['related_url'])): ?>
                        <a href="<?= e($n['related_url']) ?>">Open</a>
                    <?php endif; ?>

                    <?php if (!empty($n['notification_id']) && !(int) $n['is_read']): ?>
                        <form method="post" class="mb-0">
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e(csrfToken()) ?>"
                            >

                            <button
                                class="btn btn-sm btn-outline-secondary"
                                name="read_id"
                                value="<?= (int) $n['notification_id'] ?>"
                            >
                                Mark as read
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
