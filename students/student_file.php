<<<<<<< HEAD
=======

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

<<<<<<< HEAD
requireRole(['Student', 'School Registrar', 'System Administrator']);

function stopWith(int $status, string $message): void
{
    http_response_code($status);
    exit($message);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    stopWith(400, 'Invalid document ID.');
}

$q = $pdo->prepare('SELECT student_lrn, file_path FROM student_files WHERE file_id = ?');
$q->execute([$id]);
$doc = $q->fetch(PDO::FETCH_ASSOC);

if (!$doc || empty($doc['file_path'])) {
    stopWith(404, 'Document not found.');
}

if ($_SESSION['role'] === 'Student') {
    $owner = $pdo->prepare('SELECT 1 FROM students WHERE user_id = ? AND student_lrn = ?');
    $owner->execute([$_SESSION['user_id'], $doc['student_lrn']]);
    if (!$owner->fetchColumn()) {
        stopWith(403, 'You do not have permission to open this document.');
    }
}

$root = dirname(__DIR__);
$base = realpath($root . '/storage/student_documents/' . $doc['student_lrn']);
$file = realpath($root . '/' . ltrim($doc['file_path'], '/'));

if (!$base || !$file || !is_file($file) || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
    stopWith(404, 'The file is missing on the server.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
    stopWith(415, 'Unsupported file type.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: inline; filename="document.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
=======
requireLogin();

$id = (int)($_GET['id'] ?? 0);

$prep = $pdo->prepare('SELECT * FROM student_files WHERE file_id = ?');
$prep->execute([$id]);
$doc = $prep->fetch(PDO::FETCH_ASSOC);

if (!$doc) {
    http_response_code(404);
    exit('Document not found.');
}

$role = $_SESSION['role'] ?? '';

if ($role === 'Student') {
    $check = $pdo->prepare('
        SELECT COUNT(*)
        FROM students
        WHERE user_id = ?
        AND student_lrn = ?
    ');
    $check->execute([$_SESSION['user_id'], $doc['student_lrn']]);

    if (!$check->fetchColumn()) {
        http_response_code(403);
        exit('Access denied.');
    }
} elseif (!in_array($role, ['School Registrar', 'System Administrator'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

$base = realpath(dirname(__DIR__) . '/storage/student_documents/' . $doc['student_lrn']);
$file = realpath(dirname(__DIR__) . '/' . $doc['file_path']);

if (
    !$base ||
    !$file ||
    strpos($file, $base . DIRECTORY_SEPARATOR) !== 0 ||
    !is_file($file)
) {
    http_response_code(404);
    exit('File not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);

if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
    http_response_code(415);
    exit('Unsupported file type.');
}

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="document.' . pathinfo($file, PATHINFO_EXTENSION) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
readfile($file);
exit;
