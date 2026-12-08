<?php
<<<<<<< HEAD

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
=======
chdir(dirname(__DIR__));

class StudentFiles {
    private $pdo;

    function __construct($pdo) {
        $this->pdo = $pdo;
    }

    function types() {
        return ['PSA Birth Certificate', 'SF9 / Report Card', 'Certificate of Good Moral Character', 'Certificate of Transfer / Form 137', '2x2 ID Picture', 'Other Document'];
    }

    function show_data($lrn) {
        $sql = 'SELECT * FROM student_files WHERE student_lrn = :lrn ORDER BY document_name';
        $prep = $this->pdo->prepare($sql);
        $prep->execute([':lrn' => $lrn]);
        return $prep->fetchAll(PDO::FETCH_ASSOC);
    }

    function save_file($lrn, $name, $file, $by = null) {
        if (!preg_match('/^[0-9]{12}$/', $lrn)) throw new Exception('Invalid student LRN.');
        if (!in_array($name, $this->types(), true)) throw new Exception('Invalid document type.');
        if (!isset($file['error'])) throw new Exception('No document was received.');
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            $messages=[UPLOAD_ERR_INI_SIZE=>'File exceeds the PHP upload_max_filesize setting.',UPLOAD_ERR_FORM_SIZE=>'File is too large.',UPLOAD_ERR_PARTIAL=>'File upload was interrupted.',UPLOAD_ERR_NO_FILE=>'Please select a file.',UPLOAD_ERR_NO_TMP_DIR=>'PHP temporary upload folder is missing.',UPLOAD_ERR_CANT_WRITE=>'PHP cannot write the uploaded file to disk.',UPLOAD_ERR_EXTENSION=>'A PHP extension blocked the upload.'];
            throw new Exception($messages[(int)$file['error']] ?? 'Upload failed.');
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) throw new Exception('Invalid uploaded file.');
        if ($file['size'] < 1 || $file['size'] > 5 * 1024 * 1024) throw new Exception('Maximum file size is 5 MB.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
        if (!isset($allowed[$mime])) throw new Exception('Only JPG, PNG and PDF files are accepted.');
        $storageRoot = dirname(__DIR__) . '/storage/student_documents';
        if (!is_dir($storageRoot) && !@mkdir($storageRoot, 0775, true) && !is_dir($storageRoot)) {
            throw new Exception('Cannot create storage/student_documents. Give Apache/PHP write permission to the storage folder.');
        }
        if (!is_writable($storageRoot)) {
            throw new Exception('storage/student_documents is not writable by Apache/PHP. Fix its folder ownership or permissions.');
        }
        $dir = $storageRoot . '/' . $lrn;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new Exception('Unable to create the document folder.');
        if (!is_writable($dir)) {
            // Try to repair permissions only when the PHP process owns the directory.
            @chmod($dir, 0775);
            if (!is_writable($dir)) throw new Exception('Document folder is not writable by Apache/PHP. Fix folder ownership/permissions on the server (storage/student_documents).');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        $path = $dir . '/' . $filename;
        if (!move_uploaded_file($file['tmp_name'], $path)) throw new Exception('PHP could not move the uploaded document into storage/student_documents. Check the folder permissions.');
        @chmod($path, 0644);
        $relative = 'storage/student_documents/' . $lrn . '/' . $filename;
        $oldPath = false;
        try {
        $prev = $this->pdo->prepare('SELECT file_path FROM student_files WHERE student_lrn = ? AND document_name = ?');
        $prev->execute([$lrn, $name]);
        $oldPath = $prev->fetchColumn();
            $sql = "INSERT INTO student_files (student_lrn, document_name, file_path, verification_status, uploaded_by)
                    VALUES (:lrn, :name, :path, 'Pending', :uid)
                    ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), verification_status = 'Pending',
                    remarks = NULL, verified_by = NULL, verified_at = NULL, uploaded_by = VALUES(uploaded_by), uploaded_at = CURRENT_TIMESTAMP";
            $prep = $this->pdo->prepare($sql);
            $prep->execute([':lrn' => $lrn, ':name' => $name, ':path' => $relative, ':uid' => $by]);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }
<<<<<<< HEAD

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
=======
        // Remove the old file only after the new database record is saved.
        if ($oldPath && $oldPath !== $relative) {
            $old = realpath(dirname(__DIR__) . '/' . $oldPath);
            $base = realpath(dirname(__DIR__) . '/storage/student_documents/' . $lrn);
            if ($old && $base && strpos($old, $base . DIRECTORY_SEPARATOR) === 0 && is_file($old)) @unlink($old);
        }
    }

    function update_status($id, $status, $note, $uid) {
        if (!in_array($status, ['Pending', 'Accepted', 'Rejected'], true)) throw new Exception('Invalid status.');
        $sql = 'UPDATE student_files SET verification_status = :status, remarks = :note,
                verified_by = :uid, verified_at = NOW() WHERE file_id = :id';
        $prep = $this->pdo->prepare($sql);
        $prep->execute([':status' => $status, ':note' => $note, ':uid' => $uid, ':id' => $id]);
>>>>>>> e7b4baa276481ac2cb894cf76a8e6255d79c5404
    }
}
