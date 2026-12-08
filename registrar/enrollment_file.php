<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['School Registrar', 'System Administrator']);

function stopWith(int $status, string $message): void
{
    http_response_code($status);
    exit($message);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    stopWith(400, 'Invalid document ID.');
}

$stmt = $pdo->prepare(
    'SELECT ed.file_path, e.student_lrn
     FROM enrollment_documents ed
     JOIN enrollments e ON e.enrollment_id = ed.enrollment_id
     WHERE ed.enrollment_document_id = ?'
);
$stmt->execute([$id]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$doc || empty($doc['file_path']) || !preg_match('/^[0-9]{12}$/', (string)$doc['student_lrn'])) {
    stopWith(404, 'No uploaded file found for this document.');
}

$root = dirname(__DIR__);
$base = realpath($root . '/storage/student_documents/' . $doc['student_lrn']);
$file = realpath($root . '/' . ltrim($doc['file_path'], '/'));

if (!$base || !$file || !is_file($file) || !str_starts_with($file, $base . DIRECTORY_SEPARATOR)) {
    stopWith(404, 'The file is missing on the server.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
    stopWith(415, 'Unsupported file type.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', basename($file)) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
exit;
