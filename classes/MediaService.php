<?php
declare(strict_types=1);

/**
 * MediaService
 * Mengelola media landing page: validasi upload, penyimpanan file di
 * filesystem (bukan BLOB), metadata database, status publikasi, dan
 * penyajian publik yang hanya menampilkan media PUBLISHED.
 *
 * Keamanan:
 * - MIME divalidasi via finfo (bukan ekstensi file).
 * - Nama file tersimpan acak (tidak dapat ditebak).
 * - Re-encoding via GD bila tersedia untuk membuang payload tersembunyi.
 * - Path traversal dicegah dengan realpath containment check.
 * - Kegagalan insert DB menghapus file (tidak ada metadata yatim);
 *   kegagalan penulisan file tidak menyentuh database.
 */
class MediaService
{
    private PDO $conn;

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_PUBLISHED = 'PUBLISHED';
    public const STATUS_ARCHIVED = 'ARCHIVED';
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED];

    public function __construct(PDO $db)
    {
        $this->conn = $db;
    }

    /**
     * Memproses satu file upload (dari $_FILES['image']) lalu mencatatnya
     * sebagai DRAFT. Mengembalikan id media atau melempar RuntimeException.
     */
    public function storeUpload(array $file, int $uploadedBy, string $title = '', string $description = '', string $altText = ''): int
    {
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload gambar gagal (kode error: ' . ($file['error'] ?? 'tidak ada file') . ').');
        }
        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('File upload tidak valid.');
        }

        $originalName = basename((string)($file['name'] ?? 'image'));

        // 1. Ukuran
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > MEDIA_MAX_BYTES) {
            throw new RuntimeException('Ukuran gambar melebihi batas maksimum ' . floor(MEDIA_MAX_BYTES / 1024 / 1024) . ' MB.');
        }

        // 2. MIME aktual via finfo (bukan ekstensi)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        $allowed = MEDIA_ALLOWED_MIME;
        if (!isset($allowed[$mime])) {
            throw new RuntimeException('Format file tidak diizinkan. Gunakan JPEG, PNG, atau WebP.');
        }
        $extension = $allowed[$mime];

        // 3. Dimensi & integritas gambar
        $dims = @getimagesize($tmpPath);
        if ($dims === false || empty($dims[0]) || empty($dims[1])) {
            throw new RuntimeException('File bukan gambar yang valid.');
        }
        $width = (int)$dims[0];
        $height = (int)$dims[1];
        if ($width > MEDIA_MAX_DIMENSION || $height > MEDIA_MAX_DIMENSION) {
            throw new RuntimeException('Dimensi gambar melebihi batas maksimum ' . MEDIA_MAX_DIMENSION . 'px.');
        }

        // 4. Nama file acak + direktori per tahun/bulan
        $storedFilename = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativeDir = date('Y') . DIRECTORY_SEPARATOR . date('m');
        $targetDir = MEDIA_STORAGE_DIR . DIRECTORY_SEPARATOR . $relativeDir;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Tidak dapat membuat direktori penyimpanan gambar.');
        }
        $targetPath = $targetDir . DIRECTORY_SEPARATOR . $storedFilename;
        $storagePath = $relativeDir . '/' . $storedFilename;

        // 5. Tulis file (re-encode via GD bila tersedia)
        $this->writeImageFile($tmpPath, $mime, $targetPath);

        // 6. Metadata ke database; kegagalan => hapus file agar tidak yatim
        $sortOrder = (int) $this->conn->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM media')->fetchColumn();
        try {
            $stmt = $this->conn->prepare(
                "INSERT INTO media
                    (title, description, alt_text, original_filename, stored_filename, storage_path,
                     mime_type, file_size, width, height, status, sort_order, uploaded_by)
                 VALUES (:title, :description, :alt, :original, :stored, :path,
                         :mime, :size, :width, :height, :status, :sort, :uploader)"
            );
            $stmt->execute([
                ':title' => trim($title) !== '' ? trim($title) : $originalName,
                ':description' => $description,
                ':alt' => $altText,
                ':original' => $originalName,
                ':stored' => $storedFilename,
                ':path' => $storagePath,
                ':mime' => $mime,
                ':size' => $size,
                ':width' => $width,
                ':height' => $height,
                ':status' => self::STATUS_DRAFT,
                ':sort' => $sortOrder,
                ':uploader' => $uploadedBy,
            ]);
        } catch (Throwable $exception) {
            @unlink($targetPath);
            error_log('MediaService: metadata insert failed, file removed: ' . $exception->getMessage());
            throw new RuntimeException('Gagal menyimpan metadata gambar.');
        }

        return (int) $this->conn->lastInsertId();
    }

    /**
     * Update metadata + status publikasi. Field di-whitelist; status wajib
     * salah satu dari DRAFT/PUBLISHED/ARCHIVED.
     */
    public function updateMeta(int $id, array $fields): bool
    {
        $allowed = ['title' => 'string', 'description' => 'string', 'alt_text' => 'string', 'sort_order' => 'int', 'status' => 'status'];
        $sets = [];
        $params = [':id' => $id];

        foreach ($allowed as $field => $type) {
            if (!array_key_exists($field, $fields)) {
                continue;
            }
            if ($type === 'status') {
                if (!in_array($fields[$field], self::STATUSES, true)) {
                    return false;
                }
                $sets[] = "`{$field}` = :{$field}";
                $params[":{$field}"] = $fields[$field];
            } elseif ($type === 'int') {
                $sets[] = "`{$field}` = :{$field}";
                $params[":{$field}"] = (int) $fields[$field];
            } else {
                $sets[] = "`{$field}` = :{$field}";
                $params[":{$field}"] = trim((string) $fields[$field]);
            }
        }

        if (empty($sets)) {
            return false;
        }

        $stmt = $this->conn->prepare('UPDATE media SET ' . implode(', ', $sets) . ' WHERE id = :id');
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    /**
     * Hapus media: cek referensi dulu, hapus baris, lalu hapus file.
     * Kegagalan unlink hanya di-log (file yatim bisa dibersihkan manual).
     */
    public function delete(int $id): bool
    {
        $media = $this->getById($id);
        if (!$media) {
            return false;
        }
        if ($this->isReferenced($id)) {
            return false;
        }

        $stmt = $this->conn->prepare('DELETE FROM media WHERE id = :id');
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() < 1) {
            return false;
        }

        $absolute = $this->absolutePath($media);
        if ($absolute !== null && is_file($absolute)) {
            if (!@unlink($absolute)) {
                error_log('MediaService: orphan file left after delete: ' . $absolute);
            }
        }
        return true;
    }

    /**
     * Cek apakah media masih direferensikan tabel lain. Saat ini belum ada
     * tabel konsumen (landing page section) yang mereferensikan media;
     * tambahkan pasangan tabel/kolom di sini ketika tabel tersebut dibuat.
     */
    public function isReferenced(int $id): bool
    {
        $referencingColumns = [
            // ['table' => 'landing_sections', 'column' => 'media_id'],
        ];
        foreach ($referencingColumns as $ref) {
            $stmt = $this->conn->prepare(
                "SELECT COUNT(*) FROM `{$ref['table']}` WHERE `{$ref['column']}` = :id"
            );
            $stmt->execute([':id' => $id]);
            if ((int) $stmt->fetchColumn() > 0) {
                return true;
            }
        }
        return false;
    }

    /** Media untuk landing page publik: hanya status PUBLISHED, urut tampilan. */
    public function getPublished(int $limit = 0): array
    {
        $sql = "SELECT id, title, description, alt_text, mime_type, file_size, width, height, sort_order
                FROM media WHERE status = :status ORDER BY sort_order ASC, id ASC";
        if ($limit > 0) {
            $sql .= ' LIMIT ' . $limit;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':status' => self::STATUS_PUBLISHED]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Satu media PUBLISHED (untuk endpoint streaming publik). */
    public function getPublishedById(int $id): ?array
    {
        $stmt = $this->conn->prepare('SELECT * FROM media WHERE id = :id AND status = :status LIMIT 1');
        $stmt->execute([':id' => $id, ':status' => self::STATUS_PUBLISHED]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getById(int $id): ?array
    {
        $stmt = $this->conn->prepare('SELECT * FROM media WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Seluruh media untuk halaman admin (semua status). */
    public function getAll(): array
    {
        $stmt = $this->conn->query(
            'SELECT m.*, u.username as uploader_name
             FROM media m LEFT JOIN users u ON m.uploaded_by = u.id
             ORDER BY m.sort_order ASC, m.id ASC'
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Path absolut file media dengan containment check terhadap
     * MEDIA_STORAGE_DIR (anti path traversal).
     */
    public function absolutePath(array $media): ?string
    {
        $storagePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)($media['storage_path'] ?? ''));
        $root = realpath(MEDIA_STORAGE_DIR) ?: MEDIA_STORAGE_DIR;
        $full = realpath($root . DIRECTORY_SEPARATOR . $storagePath);
        if ($full === false) {
            return null;
        }
        if (!str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return $full;
    }

    private function writeImageFile(string $tmpPath, string $mime, string $targetPath): void
    {
        $encoders = [
            'image/jpeg' => ['fn' => 'imagejpeg', 'quality' => 90],
            'image/png' => ['fn' => 'imagepng', 'quality' => 8],
            'image/webp' => ['fn' => 'imagewebp', 'quality' => 85],
        ];
        $encoder = $encoders[$mime] ?? null;

        if ($encoder === null || !function_exists($encoder['fn'])) {
            // GD tidak mendukung format ini: simpan byte asli yang sudah lolos finfo
            if (!move_uploaded_file($tmpPath, $targetPath)) {
                throw new RuntimeException('Gagal menyimpan file gambar.');
            }
            return;
        }

        $source = @imagecreatefromstring((string) file_get_contents($tmpPath));
        if ($source === false) {
            if (!move_uploaded_file($tmpPath, $targetPath)) {
                throw new RuntimeException('Gagal menyimpan file gambar.');
            }
            return;
        }

        try {
            $fn = $encoder['fn'];
            $ok = $fn($source, $targetPath, $encoder['quality']);
        } finally {
            imagedestroy($source);
        }

        if (!$ok || !is_file($targetPath)) {
            @unlink($targetPath);
            if (!move_uploaded_file($tmpPath, $targetPath)) {
                throw new RuntimeException('Gagal menyimpan file gambar.');
            }
        }
    }
}
