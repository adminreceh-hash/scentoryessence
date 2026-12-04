<?php
require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');
$user_id = (int)($_SESSION['user_id'] ?? 0);

$service = new MediaService($db);

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'upload') {
        try {
            $mediaId = $service->storeUpload(
                $_FILES['image'] ?? [],
                $user_id,
                sanitizeInput($_POST['title'] ?? ''),
                sanitizeInput($_POST['description'] ?? ''),
                sanitizeInput($_POST['alt_text'] ?? '')
            );
            logAction('Upload Media', "Media ID {$mediaId} diunggah (status DRAFT)", $db);
            $message = 'Gambar berhasil diunggah dan disimpan sebagai DRAFT.';
            $message_type = 'success';
        } catch (RuntimeException $exception) {
            logAction('Upload Media Gagal', $exception->getMessage(), $db);
            $message = $exception->getMessage();
            $message_type = 'error';
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $status = sanitizeInput($_POST['status'] ?? MediaService::STATUS_DRAFT);
        $ok = $service->updateMeta($id, [
            'title' => sanitizeInput($_POST['title'] ?? ''),
            'description' => sanitizeInput($_POST['description'] ?? ''),
            'alt_text' => sanitizeInput($_POST['alt_text'] ?? ''),
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'status' => $status,
        ]);
        if ($ok) {
            logAction('Ubah Media', "Media ID {$id} diperbarui (status {$status})", $db);
            $message = 'Metadata gambar berhasil diperbarui.';
            $message_type = 'success';
        } else {
            $message = 'Gagal memperbarui metadata gambar.';
            $message_type = 'error';
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $existing = $service->getById($id);
        if ($existing && $service->delete($id)) {
            logAction('Hapus Media', "Media ID {$id} dihapus ({$existing['original_filename']})", $db);
            $message = 'Gambar berhasil dihapus beserta file-nya.';
            $message_type = 'success';
        } else {
            $message = 'Gagal menghapus gambar (mungkin masih direferensikan).';
            $message_type = 'error';
        }
    }
}

$mediaItems = $service->getAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Media & Gambar — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
</head>
<body>
    <div class="main-container">
        <?php require_once 'sidebar.php'; ?>

        <main class="main-content">
            <header class="top-nav">
                <div class="top-nav-left">
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle Navigation">☰</button>
                    <div class="page-title-box">
                        <h1>Media & Gambar</h1>
                        <p>Kelola gambar untuk landing page publik IR Collections</p>
                    </div>
                </div>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
                    <div class="user-details">
                        <span class="user-name"><?php echo htmlspecialchars($user_name); ?></span>
                        <span class="user-role"><?php echo ucfirst($role); ?></span>
                    </div>
                </div>
            </header>

            <div class="content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo ($message_type === 'success') ? 'success' : 'error'; ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <!-- Upload -->
                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-top-bar">
                        <div class="table-title">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                            Unggah Gambar Baru
                        </div>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="media.php" enctype="multipart/form-data">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="upload">
                            <div class="form-group">
                                <label for="mediaFile">File Gambar (JPEG / PNG / WebP, maks 5 MB) *</label>
                                <input type="file" id="mediaFile" name="image" accept="image/jpeg,image/png,image/webp" required>
                            </div>
                            <div class="form-group">
                                <label for="mediaTitle">Judul Gambar</label>
                                <input type="text" id="mediaTitle" name="title" placeholder="Judul singkat (otomatis memakai nama file bila kosong)">
                            </div>
                            <div class="form-group">
                                <label for="mediaDesc">Deskripsi</label>
                                <textarea id="mediaDesc" name="description" placeholder="Deskripsi singkat gambar"></textarea>
                            </div>
                            <div class="form-group">
                                <label for="mediaAlt">Alt Text (aksesibilitas)</label>
                                <input type="text" id="mediaAlt" name="alt_text" placeholder="Teks alternatif gambar">
                            </div>
                            <button type="submit" class="btn btn-primary">Unggah Gambar</button>
                            <span class="hint" style="display: inline-block; margin-left: 12px;">Gambar baru tersimpan sebagai DRAFT dan belum tampil di landing page.</span>
                        </form>
                    </div>
                </div>

                <!-- Daftar Media -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Media (<?php echo count($mediaItems); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Pratinjau</th>
                                    <th>Judul / Alt</th>
                                    <th>File</th>
                                    <th style="text-align: right;">Dimensi</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Urutan</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($mediaItems)): ?>
                                <tr><td colspan="7" class="empty-state">Belum ada gambar. Unggah gambar pertama melalui form di atas.</td></tr>
                                <?php else: ?>
                                <?php foreach ($mediaItems as $m): ?>
                                <tr>
                                    <td>
                                        <?php if ($m['status'] === MediaService::STATUS_PUBLISHED): ?>
                                        <img src="<?php echo mediaPublicUrl((int)$m['id']); ?>" alt="" style="width: 56px; height: 56px; object-fit: cover; border-radius: 6px;">
                                        <?php else: ?>
                                        <div style="width: 56px; height: 56px; border-radius: 6px; background: #141414; border: 1px solid var(--border-color); display: flex; align-items: center; justify-content: center; color: var(--text-muted); font-size: 10px;"><?php echo htmlspecialchars($m['status']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong style="color: var(--text-primary);"><?php echo htmlspecialchars($m['title']); ?></strong>
                                        <div class="text-muted" style="font-size: 11px;"><?php echo htmlspecialchars($m['alt_text'] ?: '—'); ?></div>
                                    </td>
                                    <td style="font-size: 12px;">
                                        <?php echo htmlspecialchars($m['stored_filename']); ?>
                                        <div class="text-muted"><?php echo htmlspecialchars($m['mime_type']); ?> · <?php echo number_format((int)$m['file_size']); ?> B</div>
                                    </td>
                                    <td style="text-align: right; font-size: 12px;"><?php echo (int)$m['width']; ?>x<?php echo (int)$m['height']; ?></td>
                                    <td>
                                        <span class="stock-status-pill <?php echo $m['status'] === MediaService::STATUS_PUBLISHED ? 'safe' : ($m['status'] === MediaService::STATUS_ARCHIVED ? 'critical' : 'low'); ?>">
                                            <span class="stock-dot"></span><?php echo htmlspecialchars($m['status']); ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;"><?php echo (int)$m['sort_order']; ?></td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px;">
                                            <button type="button" class="btn btn-secondary btn-sm" data-action="open-edit" data-item='<?php echo json_encode($m, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>'>Edit</button>
                                            <?php if ($m['status'] !== MediaService::STATUS_PUBLISHED): ?>
                                            <form method="POST" action="media.php" style="display:inline;">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="update">
                                                <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                                <input type="hidden" name="title" value="<?php echo htmlspecialchars($m['title']); ?>">
                                                <input type="hidden" name="description" value="<?php echo htmlspecialchars($m['description'] ?? ''); ?>">
                                                <input type="hidden" name="alt_text" value="<?php echo htmlspecialchars($m['alt_text'] ?? ''); ?>">
                                                <input type="hidden" name="sort_order" value="<?php echo (int)$m['sort_order']; ?>">
                                                <input type="hidden" name="status" value="PUBLISHED">
                                                <button type="submit" class="btn btn-primary btn-sm">Terbitkan</button>
                                            </form>
                                            <?php else: ?>
                                            <form method="POST" action="media.php" style="display:inline;">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="update">
                                                <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                                <input type="hidden" name="title" value="<?php echo htmlspecialchars($m['title']); ?>">
                                                <input type="hidden" name="description" value="<?php echo htmlspecialchars($m['description'] ?? ''); ?>">
                                                <input type="hidden" name="alt_text" value="<?php echo htmlspecialchars($m['alt_text'] ?? ''); ?>">
                                                <input type="hidden" name="sort_order" value="<?php echo (int)$m['sort_order']; ?>">
                                                <input type="hidden" name="status" value="ARCHIVED">
                                                <button type="submit" class="btn btn-secondary btn-sm">Arsipkan</button>
                                            </form>
                                            <?php endif; ?>
                                            <form method="POST" action="media.php" style="display:inline;" data-confirm="Hapus gambar ini? File akan dihapus permanen.">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int)$m['id']; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- Modal Edit Metadata -->
    <div class="modal-overlay" id="editMediaModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Edit Metadata Gambar</h3>
                <button type="button" class="modal-close" data-action="close-modal">&times;</button>
            </div>
            <form method="POST" action="media.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="medId" value="">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="medTitle">Judul *</label>
                        <input type="text" id="medTitle" name="title" required>
                    </div>
                    <div class="form-group">
                        <label for="medDesc2">Deskripsi</label>
                        <textarea id="medDesc2" name="description"></textarea>
                    </div>
                    <div class="form-group">
                        <label for="medAlt2">Alt Text</label>
                        <input type="text" id="medAlt2" name="alt_text">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="medSort">Urutan Tampilan</label>
                            <input type="number" id="medSort" name="sort_order" min="0" step="1" value="0">
                        </div>
                        <div class="form-group">
                            <label for="medStatus">Status</label>
                            <select id="medStatus" name="status">
                                <option value="DRAFT">DRAFT</option>
                                <option value="PUBLISHED">PUBLISHED</option>
                                <option value="ARCHIVED">ARCHIVED</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    const editMediaModal = document.getElementById('editMediaModal');

    document.querySelectorAll('[data-action="open-edit"]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            openEditMediaModal(JSON.parse(btn.getAttribute('data-item')));
        });
    });
    document.querySelectorAll('[data-action="close-modal"]').forEach(function(btn) {
        btn.addEventListener('click', closeEditMediaModal);
    });
    function openEditMediaModal(m) {
        document.getElementById('medId').value = m.id;
        document.getElementById('medTitle').value = m.title;
        document.getElementById('medDesc2').value = m.description || '';
        document.getElementById('medAlt2').value = m.alt_text || '';
        document.getElementById('medSort').value = m.sort_order;
        document.getElementById('medStatus').value = m.status;
        editMediaModal.classList.add('active');
    }
    function closeEditMediaModal() {
        editMediaModal.classList.remove('active');
    }
    window.addEventListener('click', function(e) {
        if (e.target === editMediaModal) {
            closeEditMediaModal();
        }
    });
    </script>
</body>
</html>
