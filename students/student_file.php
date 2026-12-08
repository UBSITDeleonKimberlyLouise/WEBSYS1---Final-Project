<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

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
readfile($file);
exit;
