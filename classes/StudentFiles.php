<?php

class StudentFiles
{
    private const MAX_BYTES = 5 * 1024 * 1024;
    private const ALLOWED_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
    private const STATUSES = ['Pending', 'Accepted', 'Rejected'];
    private const UPLOAD_ERRORS = [
        UPLOAD_ERR_INI_SIZE   => 'The file is larger than the server allows.',
        UPLOAD_ERR_FORM_SIZE  => 'The file is too large.',
        UPLOAD_ERR_PARTIAL    => 'The upload was interrupted. Please try again.',
        UPLOAD_ERR_NO_FILE    => 'Please choose a file.',
        UPLOAD_ERR_NO_TMP_DIR => 'The server is missing its temporary upload folder.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not save the file.',
        UPLOAD_ERR_EXTENSION  => 'The upload was blocked by the server.',
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function types(): array
    {
        return [
            'PSA Birth Certificate',
            'SF9 / Report Card',
            'Certificate of Good Moral Character',
            'Certificate of Transfer / Form 137',
            '2x2 ID Picture',
            'Other Document',
        ];
    }

    public static function permanentTypes(): array
    {
        return ['PSA Birth Certificate', 'Certificate of Transfer / Form 137'];
    }

    public function show_data(string $lrn): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM student_files WHERE student_lrn = ? ORDER BY document_name');
        $stmt->execute([$lrn]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function save_file(string $lrn, string $name, array $file, ?int $uploadedBy = null): void
    {
        if (!preg_match('/^[0-9]{12}$/', $lrn)) {
            throw new RuntimeException('Invalid student LRN.');
        }
        if (!in_array($name, $this->types(), true)) {
            throw new RuntimeException('Invalid document type.');
        }

        $this->assertReplaceable($lrn, $name);
        $extension = $this->validateUpload($file);

        $directory = $this->storageDirectory($lrn);
        $previous = $this->storedPath($lrn, $name);
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $path = $directory . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $path)) {
            throw new RuntimeException('The server could not store the document. Check the permissions of the storage folder.');
        }
        @chmod($path, 0644);

        try {
            $this->pdo->prepare(
                "INSERT INTO student_files (student_lrn, document_name, file_path, verification_status, uploaded_by)
                 VALUES (?, ?, ?, 'Pending', ?)
                 ON DUPLICATE KEY UPDATE
                     file_path = VALUES(file_path),
                     verification_status = 'Pending',
                     remarks = NULL,
                     verified_by = NULL,
                     verified_at = NULL,
                     uploaded_by = VALUES(uploaded_by),
                     uploaded_at = CURRENT_TIMESTAMP"
            )->execute([$lrn, $name, 'storage/student_documents/' . $lrn . '/' . $filename, $uploadedBy]);
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }

        $this->removeStoredFile($previous, $directory);
    }

    public function update_status(int $id, string $status, string $note, int $reviewedBy): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new RuntimeException('Invalid status.');
        }
        if (mb_strlen($note) > 255) {
            throw new RuntimeException('Remarks are limited to 255 characters.');
        }

        $this->pdo->prepare(
            'UPDATE student_files
             SET verification_status = ?, remarks = ?, verified_by = ?, verified_at = NOW()
             WHERE file_id = ?'
        )->execute([$status, $note !== '' ? $note : null, $reviewedBy, $id]);
    }

    private function assertReplaceable(string $lrn, string $name): void
    {
        if (!in_array($name, self::permanentTypes(), true)) {
            return;
        }

        $stmt = $this->pdo->prepare('SELECT verification_status FROM student_files WHERE student_lrn = ? AND document_name = ?');
        $stmt->execute([$lrn, $name]);

        if ($stmt->fetchColumn() === 'Accepted') {
            throw new RuntimeException($name . ' is already verified and cannot be replaced. Ask the Registrar to set it back to Pending first.');
        }
    }

    private function storedPath(string $lrn, string $name): ?string
    {
        $stmt = $this->pdo->prepare('SELECT file_path FROM student_files WHERE student_lrn = ? AND document_name = ?');
        $stmt->execute([$lrn, $name]);
        $path = $stmt->fetchColumn();

        return $path ? (string)$path : null;
    }

    private function removeStoredFile(?string $relativePath, string $directory): void
    {
        if ($relativePath === null) {
            return;
        }

        $file = realpath(dirname(__DIR__) . '/' . ltrim($relativePath, '/'));
        $base = realpath($directory);

        if ($file && $base && str_starts_with($file, $base . DIRECTORY_SEPARATOR) && is_file($file)) {
            @unlink($file);
        }
    }

    private function validateUpload(array $file): string
    {
        if (!isset($file['error'])) {
            throw new RuntimeException('No document was received.');
        }
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(self::UPLOAD_ERRORS[(int)$file['error']] ?? 'The upload failed.');
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Invalid uploaded file.');
        }
        if ($file['size'] < 1 || $file['size'] > self::MAX_BYTES) {
            throw new RuntimeException('Files must be 5 MB or smaller.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::ALLOWED_TYPES[$mime])) {
            throw new RuntimeException('Only JPG, PNG and PDF files are accepted.');
        }

        return self::ALLOWED_TYPES[$mime];
    }

    private function storageDirectory(string $lrn): string
    {
        $root = dirname(__DIR__) . '/storage/student_documents';
        $directory = $root . '/' . $lrn;

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('The server could not create the document folder. Give Apache write access to storage/student_documents.');
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('The document folder is not writable. Give Apache write access to storage/student_documents.');
        }

        return $directory;
    }
}
