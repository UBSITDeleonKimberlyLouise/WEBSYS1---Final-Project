<?php
chdir(dirname(__DIR__));

session_start();
<<<<<<< HEAD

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
=======
require_once dirname(__DIR__) . '/dbconn.php';
require_once dirname(__DIR__) . '/includes/functions.php';
requireLogin();

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['School Registrar', 'System Administrator'], true)) {
    http_response_code(403);
    exit('Access denied.');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    http_response_code(400);
    exit('Invalid document ID.');
}

$stmt = $pdo->prepare('SELECT ed.file_path, e.student_lrn FROM enrollment_documents ed JOIN enrollments e ON e.enrollment_id = ed.enrollment_id WHERE ed.enrollment_document_id = ?');
$stmt->execute([$id]);
$doc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$doc || empty($doc['file_path'])) {
    http_response_code(404);
    exit('No uploaded file found for this document.');
}

$lrn = (string)$doc['student_lrn'];
if (!preg_match('/^[0-9]{12}$/', $lrn)) {
    http_response_code(404);
    exit('Invalid student document location.');
}

$base = realpath(dirname(__DIR__) . '/storage/student_documents/' . $lrn);
$file = realpath(dirname(__DIR__) . '/' . ltrim($doc['file_path'], '/'));
if (!$base || !$file || !is_file($file) || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0) {
    http_response_code(404);
    exit('File not found on the server. The database may contain a sample filename without a physical upload.');
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
<<<<<<< HEAD
    stopWith(415, 'Unsupported file type.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($file));
=======
    http_response_code(415);
    exit('Unsupported file type.');
}
header('Content-Type: ' . $mime);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', basename($file)) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
exit;
