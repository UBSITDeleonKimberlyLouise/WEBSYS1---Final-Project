<?php
chdir(dirname(__DIR__));

session_start();

require_once 'dbconn.php';
require_once 'includes/functions.php';

requireRole(['School Registrar', 'System Administrator']);

$id = (int) ($_GET['id'] ?? 0);

$q = $pdo->prepare(
    'SELECT file_path, document_name
    FROM enrollment_documents
    WHERE enrollment_document_id = ?'
);

$q->execute([$id]);

$doc = $q->fetch();

if (!$doc || !$doc['file_path']) {
    http_response_code(404);
    exit('File not found.');
}

$base = realpath(dirname(__DIR__) . '/uploads/requirements');
$file = realpath(dirname(__DIR__) . '/' . $doc['file_path']);

if (
    !$base
    || !$file
    || strpos($file, $base . DIRECTORY_SEPARATOR) !== 0
) {
    http_response_code(404);
    exit('File not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file);
if (!is_file($file) || !in_array($mime, ['application/pdf','image/jpeg','image/png'], true)) {
    http_response_code(415); exit('Unsupported file type.');
}
header('Content-Type: ' . $mime);
header('Cache-Control: private, no-store');
header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', basename($file)) . '"');
header('X-Content-Type-Options: nosniff');

readfile($file);
exit;
