<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$resellerModel = new Reseller($db);
$rpModel = new ResellerProduct($db);
$userModel = new User($db);

$message = '';
$message_type = '';

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'create') {
        $nama = sanitizeInput($_POST['nama_reseller'] ?? '');
        $telp = sanitizeInput($_POST['telepon'] ?? '');
        $email = sanitizeInput($_POST['email'] ?? '');
        $alamat = sanitizeInput($_POST['alamat'] ?? '');
        $wilayah = sanitizeInput($_POST['wilayah'] ?? '');
        $catatan = sanitizeInput($_POST['catatan'] ?? '');

        // User account fields
        $username = sanitizeInput($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($nama)) {
            $message = 'Nama Reseller wajib diisi!';
            $message_type = 'danger';
        } else {
            $db->beginTransaction();
            try {
                $newUserId = null;
                if (!empty($username) && !empty($password)) {
                    // Check username availability
                    $stmtCheck = $db->prepare("SELECT id FROM users WHERE username = :u");
                    $stmtCheck->execute([':u' => $username]);
                    if ($stmtCheck->fetch()) {
                        throw new RuntimeException("Username '{$username}' sudah digunakan!");
                    }

                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmtUser = $db->prepare("
                        INSERT INTO users (username, password, nama_lengkap, email, role)
                        VALUES (:u, :p, :n, :e, 'reseller')
                    ");
                    $stmtUser->execute([
                        ':u' => $username,
                        ':p' => $hash,
                        ':n' => $nama,
                        ':e' => $email ?: null
                    ]);
                    $newUserId = (int)$db->lastInsertId();
                }

                $resellerModel->user_id = $newUserId;
                $resellerModel->kode_reseller = $resellerModel->generateKode();
                $resellerModel->nama_reseller = $nama;
                $resellerModel->telepon = $telp ?: null;
                $resellerModel->email = $email ?: null;
                $resellerModel->alamat = $alamat ?: null;
                $resellerModel->wilayah = $wilayah ?: null;
                $resellerModel->status = 'active';
                $resellerModel->catatan = $catatan ?: null;

                if ($resellerModel->create()) {
                    $db->commit();
                    logAction('Tambah Reseller', "Reseller {$nama} ({$resellerModel->kode_reseller}) ditambahkan", $db);
                    $message = "Reseller '{$nama}' berhasil didaftarkan!";
                    $message_type = 'success';
                } else {
                    throw new RuntimeException("Gagal menyimpan data reseller.");
                }
            } catch (Throwable $e) {
                $db->rollBack();
                $message = $e->getMessage();
                $message_type = 'danger';
            }
        }
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $resellerModel->id = $id;
        $resellerModel->nama_reseller = sanitizeInput($_POST['nama_reseller'] ?? '');
        $resellerModel->telepon = sanitizeInput($_POST['telepon'] ?? '');
        $resellerModel->email = sanitizeInput($_POST['email'] ?? '');
        $resellerModel->alamat = sanitizeInput($_POST['alamat'] ?? '');
        $resellerModel->wilayah = sanitizeInput($_POST['wilayah'] ?? '');
        $resellerModel->catatan = sanitizeInput($_POST['catatan'] ?? '');

        if ($resellerModel->id > 0 && $resellerModel->update()) {
            logAction('Update Reseller', "Update info reseller ID {$id}", $db);
            $message = 'Informasi reseller berhasil diperbarui!';
            $message_type = 'success';
        } else {
            $message = 'Gagal memperbarui reseller!';
            $message_type = 'danger';
        }
    } elseif ($action === 'toggle_status') {
        $id = (int)($_POST['id'] ?? 0);
        $newStatus = sanitizeInput($_POST['status'] ?? '');
        if ($id > 0 && in_array($newStatus, ['active', 'inactive'], true)) {
            if ($resellerModel->setStatus($id, $newStatus)) {
                logAction('Status Reseller', "Status reseller ID {$id} diubah menjadi {$newStatus}", $db);
                $message = "Status akun reseller berhasil diubah menjadi: " . strtoupper($newStatus);
                $message_type = 'success';
            } else {
                $message = 'Gagal mengubah status reseller!';
                $message_type = 'danger';
            }
        }
    } elseif ($action === 'authorize_product') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        $hargaDasar = (float)($_POST['harga_dasar'] ?? 0);
        $hargaJual = (float)($_POST['harga_jual'] ?? 0);

        if ($resellerId > 0 && $productId > 0 && $hargaDasar > 0 && $hargaJual >= $hargaDasar) {
            if ($rpModel->authorizeProduct($resellerId, $productId, $hargaDasar, $hargaJual)) {
                logAction('Otorisasi Produk Reseller', "Reseller {$resellerId} diberi otorisasi produk {$productId} (Dasar: {$hargaDasar}, Jual: {$hargaJual})", $db);
                $message = 'Produk berhasil diotorisasi untuk etalase reseller!';
                $message_type = 'success';
            } else {
                $message = 'Gagal menambahkan otorisasi produk!';
                $message_type = 'danger';
            }
        } else {
            $message = 'Data produk atau harga tidak valid! Harga jual harus lebih besar atau sama dengan harga dasar.';
            $message_type = 'danger';
        }
    } elseif ($action === 'remove_authorization') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        if ($resellerId > 0 && $productId > 0) {
            $rpModel->removeAuthorization($resellerId, $productId);
            logAction('Cabut Otorisasi Produk Reseller', "Reseller {$resellerId} dicabut dari produk {$productId}", $db);
            $message = 'Otorisasi produk berhasil dicabut dari etalase reseller.';
            $message_type = 'info';
        }
    }
}

// Fetch Resellers
$search = sanitizeInput($_GET['search'] ?? '');
$filterStatus = sanitizeInput($_GET['status'] ?? '');
$resellers = $resellerModel->getAll($search, $filterStatus);

// Products catalog for authorization modal
$allProducts = $db->query("SELECT id, name, size_ml, stock, harga_jual FROM products ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Selected reseller for product management modal / view
$selectedResellerId = (int)($_GET['manage_products'] ?? 0);
$selectedReseller = $selectedResellerId > 0 ? $resellerModel->findById($selectedResellerId) : null;
$selectedEtalase = $selectedResellerId > 0 ? $rpModel->getResellerEtalase($selectedResellerId, false) : [];

// Aggregate metrics
$totalResellers = count($resellers);
$activeResellers = count(array_filter($resellers, fn($r) => $r['status'] === 'active'));
$totalConsignmentUnits = array_sum(array_column($resellers, 'total_consignment_stock'));
$totalSisaPiutang = array_sum(array_column($resellers, 'sisa_tagihan'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Reseller — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dynamic.php">
</head>
<body class="dashboard-body">
    <div class="dashboard-container">
        <?php include 'sidebar.php'; ?>

        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" id="sidebarToggle" aria-label="Toggle Menu">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <h1>Kemitraan & Manajemen Reseller</h1>
                </div>
                <div class="topbar-right">
                    <div class="user-profile">
                        <span class="user-name"><?php echo e($_SESSION['nama_lengkap'] ?? 'Administrator'); ?></span>
                        <span class="user-role badge badge-primary">Owner / Admin</span>
                    </div>
                </div>
            </header>

            <div class="content-wrapper">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo e($message_type); ?> mb-4">
                        <?php echo e($message); ?>
                    </div>
                <?php endif; ?>

                <!-- KPI METRICS -->
                <div class="stats-grid mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">👥</div>
                        <div class="stat-content">
                            <h3>Total Reseller</h3>
                            <p class="stat-number"><?php echo (int)$totalResellers; ?> <span class="stat-label">(<?php echo (int)$activeResellers; ?> Aktif)</span></p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">📦</div>
                        <div class="stat-content">
                            <h3>Stok Konsinyasi</h3>
                            <p class="stat-number"><?php echo number_format($totalConsignmentUnits); ?> <span class="stat-label">botol</span></p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">💰</div>
                        <div class="stat-content">
                            <h3>Total Piutang Reseller</h3>
                            <p class="stat-number"><?php echo formatCurrency($totalSisaPiutang); ?></p>
                        </div>
                    </div>
                </div>

                <!-- ACTION BAR & SEARCH -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Daftar Mitra Reseller</h2>
                        <button class="btn btn-primary" data-action="open-modal" data-target="addResellerModal">
                            + Daftarkan Reseller Baru
                        </button>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="filter-form mb-4">
                            <div class="form-row">
                                <div class="form-group flex-2">
                                    <input type="text" name="search" placeholder="Cari nama, kode, atau telepon reseller..." value="<?php echo e($search); ?>">
                                </div>
                                <div class="form-group flex-1">
                                    <select name="status">
                                        <option value="">Semua Status</option>
                                        <option value="active" <?php echo $filterStatus === 'active' ? 'selected' : ''; ?>>Aktif</option>
                                        <option value="inactive" <?php echo $filterStatus === 'inactive' ? 'selected' : ''; ?>>Nonaktif</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <button type="submit" class="btn btn-secondary">Filter</button>
                                </div>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Nama Reseller</th>
                                        <th>Kontak / Wilayah</th>
                                        <th>User Akun</th>
                                        <th>Status</th>
                                        <th>Stok Konsinyasi</th>
                                        <th>Total Tagihan</th>
                                        <th>Sisa Bayar</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($resellers)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-4 text-muted">Belum ada data reseller terdaftar.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($resellers as $r): ?>
                                            <tr>
                                                <td><span class="badge badge-outline"><?php echo e($r['kode_reseller']); ?></span></td>
                                                <td>
                                                    <strong><?php echo e($r['nama_reseller']); ?></strong>
                                                    <?php if ($r['alamat']): ?>
                                                        <div class="text-muted small"><?php echo e($r['alamat']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div><?php echo e($r['telepon'] ?: '-'); ?></div>
                                                    <span class="text-muted small"><?php echo e($r['wilayah'] ?: '-'); ?></span>
                                                </td>
                                                <td>
                                                    <?php if ($r['username']): ?>
                                                        <code>@<?php echo e($r['username']); ?></code>
                                                    <?php else: ?>
                                                        <span class="text-muted small">Belum terhubung</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge badge-<?php echo $r['status'] === 'active' ? 'success' : 'danger'; ?>">
                                                        <?php echo strtoupper($r['status']); ?>
                                                    </span>
                                                </td>
                                                <td><strong><?php echo number_format((int)$r['total_consignment_stock']); ?></strong> botol</td>
                                                <td><?php echo formatCurrency((float)$r['total_tagihan']); ?></td>
                                                <td class="text-warning"><strong><?php echo formatCurrency((float)$r['sisa_tagihan']); ?></strong></td>
                                                <td>
                                                    <div class="btn-group">
                                                        <a href="reseller.php?manage_products=<?php echo (int)$r['id']; ?>" class="btn btn-sm btn-info" title="Kelola Etalase Produk">
                                                            Etalase
                                                        </a>
                                                        <button type="button" class="btn btn-sm btn-secondary" data-action="open-edit" data-item='<?php echo json_encode($r, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP); ?>'>
                                                            Edit
                                                        </button>
                                                        <form method="POST" style="display:inline;" data-confirm="Ubah status reseller ini?">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="toggle_status">
                                                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                                            <input type="hidden" name="status" value="<?php echo $r['status'] === 'active' ? 'inactive' : 'active'; ?>">
                                                            <button type="submit" class="btn btn-sm btn-<?php echo $r['status'] === 'active' ? 'danger' : 'success'; ?>">
                                                                <?php echo $r['status'] === 'active' ? 'Nonaktifkan' : 'Aktifkan'; ?>
                                                            </button>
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

                <!-- MANAGE PRODUCTS FOR SELECTED RESELLER -->
                <?php if ($selectedReseller): ?>
                <div class="card mb-4" id="etalaseSection">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Kelola Otorisasi Etalase: <?php echo e($selectedReseller['nama_reseller']); ?> (<?php echo e($selectedReseller['kode_reseller']); ?>)</h2>
                        <a href="reseller.php" class="btn btn-sm btn-secondary">&times; Tutup Etalase</a>
                    </div>
                    <div class="card-body">
                        <!-- Form Tambah Otorisasi Produk -->
                        <div class="form-container mb-4">
                            <h3>Beri Izin Produk Baru untuk Reseller Ini</h3>
                            <form method="POST" class="form-row">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="authorize_product">
                                <input type="hidden" name="reseller_id" value="<?php echo (int)$selectedReseller['id']; ?>">

                                <div class="form-group flex-2">
                                    <label>Pilih Produk Master</label>
                                    <select name="product_id" id="authProductId" required>
                                        <option value="">-- Pilih Produk Jadi --</option>
                                        <?php foreach ($allProducts as $p): ?>
                                            <option value="<?php echo (int)$p['id']; ?>" data-harga="<?php echo (float)$p['harga_jual']; ?>">
                                                <?php echo e($p['name']); ?> (<?php echo e((string)$p['size_ml']); ?>ml) — Stok Pusat: <?php echo (int)$p['stock']; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group flex-1">
                                    <label>Harga Dasar Owner (Rp)</label>
                                    <input type="number" step="0.01" name="harga_dasar" id="authHargaDasar" required placeholder="Nilai setoran kewajiban">
                                </div>
                                <div class="form-group flex-1">
                                    <label>Harga Jual Reseller (Rp)</label>
                                    <input type="number" step="0.01" name="harga_jual" id="authHargaJual" required placeholder="Harga jual ke konsumen">
                                </div>
                                <div class="form-group d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary">Otorisasi Produk</button>
                                </div>
                            </form>
                        </div>

                        <!-- Tabel Etalase Reseller Terotorisasi -->
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Ukuran</th>
                                        <th>Harga Dasar Owner</th>
                                        <th>Harga Jual Reseller</th>
                                        <th>Margin Reseller</th>
                                        <th>Stok Konsinyasi</th>
                                        <th>Stok Dialokasikan</th>
                                        <th>Terjual</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($selectedEtalase)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-4 text-muted">Belum ada produk yang diotorisasi untuk reseller ini.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($selectedEtalase as $ep): ?>
                                            <tr>
                                                <td><strong><?php echo e($ep['product_name']); ?></strong></td>
                                                <td><?php echo e((string)$ep['size_ml']); ?> ml</td>
                                                <td><?php echo formatCurrency((float)$ep['harga_dasar']); ?></td>
                                                <td><?php echo formatCurrency((float)$ep['harga_jual']); ?></td>
                                                <td class="text-success">+<?php echo formatCurrency((float)$ep['reseller_margin']); ?></td>
                                                <td><strong><?php echo number_format((int)$ep['stock_consignment']); ?></strong></td>
                                                <td><?php echo number_format((int)$ep['stock_allocated']); ?></td>
                                                <td><?php echo number_format((int)$ep['stock_sold']); ?></td>
                                                <td>
                                                    <form method="POST" style="display:inline;" data-confirm="Cabut otorisasi produk ini dari etalase reseller?">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="remove_authorization">
                                                        <input type="hidden" name="reseller_id" value="<?php echo (int)$selectedReseller['id']; ?>">
                                                        <input type="hidden" name="product_id" value="<?php echo (int)$ep['product_id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger">Hapus Izin</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- MODAL ADD RESELLER -->
    <div id="addResellerModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Registrasi Mitra Reseller Baru</h2>
                <button type="button" class="close" data-action="close-modal" data-target="addResellerModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="create">
                <div class="modal-body">
                    <div class="form-row">
                        <div class="form-group flex-2">
                            <label>Nama Reseller / Toko Mitra *</label>
                            <input type="text" name="nama_reseller" required placeholder="Contoh: Toko Wangi Elegan">
                        </div>
                        <div class="form-group flex-1">
                            <label>Wilayah / Kota</label>
                            <input type="text" name="wilayah" placeholder="Contoh: Jakarta Barat">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group flex-1">
                            <label>No. Telepon / WhatsApp</label>
                            <input type="text" name="telepon" placeholder="0812xxxxxxxx">
                        </div>
                        <div class="form-group flex-1">
                            <label>Email Reseller</label>
                            <input type="email" name="email" placeholder="reseller@example.com">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Alamat Lengkap</label>
                        <textarea name="alamat" rows="2" placeholder="Alamat gerai / toko reseller..."></textarea>
                    </div>

                    <hr class="my-4 border-subtle">
                    <h4>Akun Login Reseller (Opsional)</h4>
                    <p class="text-muted small">Buat akun untuk akses ke Dashboard Reseller mandiri.</p>
                    <div class="form-row">
                        <div class="form-group flex-1">
                            <label>Username</label>
                            <input type="text" name="username" placeholder="Username login">
                        </div>
                        <div class="form-group flex-1">
                            <label>Password</label>
                            <input type="password" name="password" placeholder="Minimal 8 karakter">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Catatan Kemitraan</label>
                        <textarea name="catatan" rows="2" placeholder="Catatan internal Owner..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="addResellerModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan & Daftarkan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL EDIT RESELLER -->
    <div id="editResellerModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Ubah Data Reseller</h2>
                <button type="button" class="close" data-action="close-modal" data-target="editResellerModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Nama Reseller *</label>
                        <input type="text" name="nama_reseller" id="editNama" required>
                    </div>
                    <div class="form-row">
                        <div class="form-group flex-1">
                            <label>No. Telepon / WhatsApp</label>
                            <input type="text" name="telepon" id="editTelepon">
                        </div>
                        <div class="form-group flex-1">
                            <label>Wilayah / Kota</label>
                            <input type="text" name="wilayah" id="editWilayah">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Email Reseller</label>
                        <input type="email" name="email" id="editEmail">
                    </div>
                    <div class="form-group">
                        <label>Alamat Lengkap</label>
                        <textarea name="alamat" id="editAlamat" rows="2"></textarea>
                    </div>
                    <div class="form-group">
                        <label>Catatan</label>
                        <textarea name="catatan" id="editCatatan" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="editResellerModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    function openModal(id) {
        document.getElementById(id).style.display = 'block';
    }
    function closeModal(id) {
        document.getElementById(id).style.display = 'none';
    }
    function editReseller(data) {
        document.getElementById('editId').value = data.id;
        document.getElementById('editNama').value = data.nama_reseller || '';
        document.getElementById('editTelepon').value = data.telepon || '';
        document.getElementById('editWilayah').value = data.wilayah || '';
        document.getElementById('editEmail').value = data.email || '';
        document.getElementById('editAlamat').value = data.alamat || '';
        document.getElementById('editCatatan').value = data.catatan || '';
        openModal('editResellerModal');
    }
    function onSelectProduct(select) {
        var opt = select.options[select.selectedIndex];
        var harga = opt.getAttribute('data-harga') || 0;
        if (harga > 0) {
            // Suggest base price = 80% of standard, selling price = standard
            var dasar = Math.round(harga * 0.85);
            document.getElementById('authHargaDasar').value = dasar;
            document.getElementById('authHargaJual').value = harga;
        }
    }
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
        }
    };

    // Delegated wiring (Tahap 6 CSP hardening)
    document.addEventListener('click', function(e) {
        var openBtn = e.target.closest ? e.target.closest('[data-action="open-modal"]') : null;
        if (openBtn) { e.preventDefault(); openModal(openBtn.getAttribute('data-target')); return; }
        var closeBtn = e.target.closest ? e.target.closest('[data-action="close-modal"]') : null;
        if (closeBtn) { e.preventDefault(); closeModal(closeBtn.getAttribute('data-target')); return; }
        var editBtn = e.target.closest ? e.target.closest('[data-action="open-edit"]') : null;
        if (editBtn) { e.preventDefault(); editReseller(JSON.parse(editBtn.getAttribute('data-item'))); }
    });
    var authSelect = document.getElementById('authProductId');
    if (authSelect) {
        authSelect.addEventListener('change', function() { onSelectProduct(authSelect); });
    }
    </script>
</body>
</html>
