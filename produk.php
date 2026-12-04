<?php
require_once 'config/config.php';
requireRole(['admin', 'gudang']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$message = '';
$message_type = '';

// Handle POST submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $name = sanitizeInput($_POST['name'] ?? '');
        $formula_id = (int)($_POST['formula_id'] ?? 0);
        $bottle_material_id = !empty($_POST['bottle_material_id']) ? (int)$_POST['bottle_material_id'] : null;
        $size_ml = (float)($_POST['size_ml'] ?? 50.0);
        $min_stock = (int)($_POST['min_stock'] ?? 0);
        $harga_jual = (float)($_POST['harga_jual'] ?? 0);
        $deskripsi = sanitizeInput($_POST['deskripsi'] ?? '');
        $kategori_aroma = sanitizeInput($_POST['kategori_aroma'] ?? '');
        $karakter_aroma = sanitizeInput($_POST['karakter_aroma'] ?? '');
        $label_produk = sanitizeInput($_POST['label_produk'] ?? '');
        $raw_image_path = trim((string)($_POST['image_path'] ?? ''));
        $image_path = null;
        $image_path_error = false;
        if ($raw_image_path !== '') {
            $image_path = validateProductImagePath($raw_image_path, $db);
            if ($image_path === null) {
                $image_path_error = true;
            }
        }

        if (empty($name)) {
            $message = 'Nama produk parfum wajib diisi!';
            $message_type = 'error';
        } elseif ($image_path_error) {
            $message = 'image_path tidak valid. Gunakan aset lokal (assets/...) yang tersedia atau URL media_public.php?id=… milik media PUBLISHED dari menu Media & Gambar.';
            $message_type = 'error';
        } elseif ($formula_id <= 0) {
            $message = 'Pilih formula racikan parfum yang terkait!';
            $message_type = 'error';
        } elseif ($size_ml <= 0) {
            $message = 'Ukuran isi botol harus lebih dari 0 ml!';
            $message_type = 'error';
        } else {
            if ($id) {
                // Update
                $stmt = $db->prepare("UPDATE products SET 
                    name = :name, 
                    formula_id = :fid, 
                    bottle_material_id = :bid, 
                    size_ml = :size, 
                    min_stock = :min_stk, 
                    harga_jual = :harga, 
                    deskripsi = :desk,
                    image_path = :img,
                    kategori_aroma = :kat,
                    karakter_aroma = :kar,
                    label_produk = :lbl
                    WHERE id = :id");
                $res = $stmt->execute([
                    ':name' => $name,
                    ':fid' => $formula_id,
                    ':bid' => $bottle_material_id,
                    ':size' => $size_ml,
                    ':min_stk' => $min_stock,
                    ':harga' => $harga_jual,
                    ':desk' => $deskripsi,
                    ':img' => $image_path,
                    ':kat' => $kategori_aroma !== '' ? $kategori_aroma : null,
                    ':kar' => $karakter_aroma !== '' ? $karakter_aroma : null,
                    ':lbl' => $label_produk !== '' ? $label_produk : null,
                    ':id' => $id
                ]);
                if ($res) {
                    logAction('Ubah Produk', "Produk: {$name}", $db);
                    $message = "Produk '{$name}' berhasil diperbarui!";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal memperbarui produk.';
                    $message_type = 'error';
                }
            } else {
                // Insert
                $stmt = $db->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi, image_path, kategori_aroma, karakter_aroma, label_produk) 
                    VALUES (:name, :fid, :bid, :size, 0, :min_stk, :harga, :desk, :img, :kat, :kar, :lbl)");
                $res = $stmt->execute([
                    ':name' => $name,
                    ':fid' => $formula_id,
                    ':bid' => $bottle_material_id,
                    ':size' => $size_ml,
                    ':min_stk' => $min_stock,
                    ':harga' => $harga_jual,
                    ':desk' => $deskripsi,
                    ':img' => $image_path,
                    ':kat' => $kategori_aroma !== '' ? $kategori_aroma : null,
                    ':kar' => $karakter_aroma !== '' ? $karakter_aroma : null,
                    ':lbl' => $label_produk !== '' ? $label_produk : null
                ]);
                if ($res) {
                    logAction('Tambah Produk', "Produk baru: {$name} ({$size_ml} ml)", $db);
                    $message = "Produk '{$name}' berhasil ditambahkan!";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal menambahkan produk baru.';
                    $message_type = 'error';
                }
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            // Check if product is referenced in sales_items
            $chk = $db->prepare("SELECT COUNT(*) FROM sales_items WHERE product_id = :id");
            $chk->execute([':id' => $id]);
            if ($chk->fetchColumn() > 0) {
                $message = 'Produk tidak dapat dihapus karena sudah memiliki riwayat transaksi penjualan!';
                $message_type = 'error';
            } else {
                $stmtName = $db->prepare("SELECT name FROM products WHERE id = :id");
                $stmtName->execute([':id' => $id]);
                $delName = $stmtName->fetchColumn() ?: "ID #{$id}";

                $delStmt = $db->prepare("DELETE FROM products WHERE id = :id");
                if ($delStmt->execute([':id' => $id])) {
                    logAction('Hapus Produk', "Produk dihapus: {$delName}", $db);
                    $message = "Produk '{$delName}' berhasil dihapus.";
                    $message_type = 'success';
                } else {
                    $message = 'Gagal menghapus produk.';
                    $message_type = 'error';
                }
            }
        }
    }
}

// Fetch all formulas for dropdown
$stmtF = $db->query("SELECT id, name FROM formulas ORDER BY name ASC");
$allFormulas = $stmtF->fetchAll(PDO::FETCH_ASSOC);

// Fetch all bottle materials for dropdown
$stmtB = $db->query("SELECT id, name, stock FROM materials WHERE category = 'Botol' ORDER BY name ASC");
$allBottles = $stmtB->fetchAll(PDO::FETCH_ASSOC);

// Fetch products list with details
$search = trim($_GET['search'] ?? '');
$sql = "SELECT p.*, f.name as formula_name, b.volume_ml as bulk_stock, m.name as bottle_name 
    FROM products p 
    JOIN formulas f ON p.formula_id = f.id 
    LEFT JOIN bulk_liquids b ON p.formula_id = b.formula_id 
    LEFT JOIN materials m ON p.bottle_material_id = m.id 
    WHERE 1=1";
$params = [];

if (!empty($search)) {
    $sql .= " AND (p.name LIKE :search OR f.name LIKE :search)";
    $params[':search'] = '%' . $search . '%';
}
$sql .= " ORDER BY p.name ASC";

$stmtP = $db->prepare($sql);
$stmtP->execute($params);
$products = $stmtP->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Produk Jadi — <?php echo APP_NAME; ?></title>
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
                        <h1>Produk Jadi Parfum</h1>
                        <p>Katalog parfum botolan siap jual dan penetapan harga retail</p>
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

                <!-- Controls & Filter Bar -->
                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <form method="GET" action="produk.php" style="display: flex; gap: 12px; align-items: center; flex: 1; min-width: 280px;">
                            <div class="search-wrapper">
                                <span class="search-icon">🔍</span>
                                <input type="search" name="search" placeholder="Cari varian atau formula…" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <?php if (!empty($search)): ?>
                                <a href="produk.php" class="btn btn-secondary btn-sm">Reset</a>
                            <?php endif; ?>
                        </form>

                        <button type="button" class="btn btn-primary" data-action="open-add">
                            <i>+</i> Tambah Produk Baru
                        </button>
                    </div>
                </div>

                <!-- Products Table -->
                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Produk Parfum Siap Jual (<?php echo count($products); ?>)</span>
                        <a href="produksi.php?tab=repack" class="btn btn-secondary btn-sm">🧴 Buka Menu Repack</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama Produk & Varian</th>
                                    <th>Formula Aroma</th>
                                    <th>Ukuran Botol</th>
                                    <th>Material Botol</th>
                                    <th style="text-align: right;">Harga Jual</th>
                                    <th style="text-align: right;">Stok Botol</th>
                                    <th>Status</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($products)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 40px;">
                                        Belum ada produk parfum yang terdaftar. Klik "+ Tambah Produk Baru" untuk menambahkan.
                                    </td>
                                </tr>
                                <?php else: ?>
                                <?php foreach ($products as $p): 
                                    $stk = (int)$p['stock'];
                                    $min = (int)$p['min_stock'];
                                    if ($stk <= $min) {
                                        $level = 'critical';
                                        $label = 'Kritis';
                                    } elseif ($stk <= ($min * 1.5)) {
                                        $level = 'low';
                                        $label = 'Rendah';
                                    } else {
                                        $level = 'safe';
                                        $label = 'Aman';
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 700; color: var(--text-primary);">
                                            <?php echo htmlspecialchars($p['name']); ?>
                                        </div>
                                        <?php if (!empty($p['label_produk'])): ?>
                                            <span class="badge badge-info" style="font-size: 9px; padding: 1px 5px;"><?php echo htmlspecialchars($p['label_produk']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($p['kategori_aroma'])): ?>
                                            <div style="font-size: 11px; color: var(--primary-accent); margin-top: 2px;"><?php echo htmlspecialchars($p['kategori_aroma']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($p['deskripsi'])): ?>
                                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                                <?php echo htmlspecialchars($p['deskripsi']); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="font-size: 12px; color: var(--primary-accent); font-weight: 600;">
                                            <?php echo htmlspecialchars($p['formula_name']); ?>
                                        </span>
                                    </td>
                                    <td style="color: var(--text-secondary);">
                                        <?php echo formatQty($p['size_ml']); ?> ml
                                    </td>
                                    <td style="color: var(--text-muted); font-size: 12px;">
                                        <?php echo htmlspecialchars($p['bottle_name'] ?? '—'); ?>
                                    </td>
                                    <td style="text-align: right; font-weight: 700; color: var(--primary-accent);">
                                        <?php echo formatCurrency($p['harga_jual']); ?>
                                    </td>
                                    <td style="text-align: right; font-weight: 700;">
                                        <?php echo $stk; ?> <span style="font-size: 11px; color: var(--text-muted);">botol</span>
                                    </td>
                                    <td>
                                        <span class="stock-status-pill <?php echo $level; ?>">
                                            <span class="stock-dot"></span>
                                            <?php echo $label; ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px;">
                                            <button type="button" class="btn btn-secondary btn-sm" data-action="open-edit" data-item='<?php echo json_encode($p, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>'>
                                                Edit
                                            </button>
                                            <form method="POST" action="produk.php" style="display: inline;" data-confirm="Hapus produk <?php echo htmlspecialchars($p['name']); ?>?">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo $p['id']; ?>">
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

    <!-- Modal Form Product -->
    <div class="modal-overlay" id="productModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="pModalTitle">Tambah Produk Jadi Baru</h3>
                <button type="button" class="modal-close" data-action="close-modal">&times;</button>
            </div>
            <form method="POST" action="produk.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="prodId" value="">

                <div class="modal-body">
                    <div class="form-group">
                        <label for="prodName">Nama Produk & Varian *</label>
                        <input type="text" id="prodName" name="name" required placeholder="misal: IR Signature 50ml, Velvet Oud 30ml">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prodFormula">Formula / Cairan Bulk *</label>
                            <select id="prodFormula" name="formula_id" required>
                                <option value="">Pilih Formula...</option>
                                <?php foreach ($allFormulas as $f): ?>
                                    <option value="<?php echo $f['id']; ?>"><?php echo htmlspecialchars($f['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="prodBottle">Material Botol Kemasan (Opsional)</label>
                            <select id="prodBottle" name="bottle_material_id">
                                <option value="">Tanpa Botol Tertentu</option>
                                <?php foreach ($allBottles as $b): ?>
                                    <option value="<?php echo $b['id']; ?>"><?php echo htmlspecialchars($b['name']); ?> (Stok: <?php echo $b['stock']; ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prodSize">Isi Bersih per Botol (ml) *</label>
                            <input type="number" id="prodSize" name="size_ml" step="any" min="1" value="50" required>
                        </div>
                        <div class="form-group">
                            <label for="prodHarga">Harga Jual Retail (Rp) *</label>
                            <input type="number" id="prodHarga" name="harga_jual" step="1000" min="0" value="150000" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prodStock">Stok Awal (botol)</label>
                            <input type="number" id="prodStock" name="stock" min="0" value="0">
                            <span class="hint" id="pStockHint">Stok selanjutnya bertambah otomatis saat Repack.</span>
                        </div>
                        <div class="form-group">
                            <label for="prodMinStock">Batas Stok Minimum *</label>
                            <input type="number" id="prodMinStock" name="min_stock" min="0" value="5" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="prodDesc">Deskripsi Singkat / Olfactory Notes</label>
                        <textarea id="prodDesc" name="deskripsi" placeholder="Aroma segar citrus berpadu dengan kehangatan kayu oud mewah..."></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="prodKategori">Kategori Aroma (Landing)</label>
                            <input type="text" id="prodKategori" name="kategori_aroma" placeholder="misal: Woody Citrus Oriental">
                        </div>
                        <div class="form-group">
                            <label for="prodLabel">Label Produk (Landing)</label>
                            <input type="text" id="prodLabel" name="label_produk" placeholder="misal: Signature Pure Extrait">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="prodKarakter">Karakter Aroma / Komposisi (Landing)</label>
                        <textarea id="prodKarakter" name="karakter_aroma" placeholder="Top: Bergamot&#10;Heart: Rose&#10;Base: Oud"></textarea>
                    </div>

                    <div class="form-group">
                        <label for="prodImage">Gambar Produk / Image Path (Landing)</label>
                        <input type="text" id="prodImage" name="image_path" placeholder="misal: assets/hero-perfume.jpg atau media_public.php?id=1">
                        <span class="hint">Aset lokal (assets/...) yang tersedia, atau URL media_public.php?id=… milik media PUBLISHED dari menu Media & Gambar.</span>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Produk</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    const pModal = document.getElementById('productModal');

    document.querySelectorAll('[data-action="open-add"]').forEach(function(btn) {
        btn.addEventListener('click', openAddProductModal);
    });
    document.querySelectorAll('[data-action="open-edit"]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            openEditProductModal(JSON.parse(btn.getAttribute('data-item')));
        });
    });
    document.querySelectorAll('[data-action="close-modal"]').forEach(function(btn) {
        btn.addEventListener('click', closeProductModal);
    });

    function openAddProductModal() {
        document.getElementById('pModalTitle').textContent = 'Tambah Produk Jadi Baru';
        document.getElementById('prodId').value = '';
        document.getElementById('prodName').value = '';
        document.getElementById('prodFormula').value = '';
        document.getElementById('prodBottle').value = '';
        document.getElementById('prodSize').value = '50';
        document.getElementById('prodHarga').value = '250000';
        document.getElementById('prodStock').value = '0';
        document.getElementById('prodStock').disabled = false;
        document.getElementById('pStockHint').style.display = 'block';
        document.getElementById('prodMinStock').value = '5';
        document.getElementById('prodDesc').value = '';
        document.getElementById('prodKategori').value = '';
        document.getElementById('prodLabel').value = '';
        document.getElementById('prodKarakter').value = '';
        document.getElementById('prodImage').value = '';
        pModal.classList.add('active');
    }

    function openEditProductModal(p) {
        document.getElementById('pModalTitle').textContent = 'Ubah Produk: ' + p.name;
        document.getElementById('prodId').value = p.id;
        document.getElementById('prodName').value = p.name;
        document.getElementById('prodFormula').value = p.formula_id;
        document.getElementById('prodBottle').value = p.bottle_material_id || '';
        document.getElementById('prodSize').value = p.size_ml;
        document.getElementById('prodHarga').value = p.harga_jual;
        document.getElementById('prodStock').value = p.stock;
        document.getElementById('prodStock').disabled = true; // stock updated via repack
        document.getElementById('pStockHint').style.display = 'none';
        document.getElementById('prodMinStock').value = p.min_stock;
        document.getElementById('prodDesc').value = p.deskripsi || '';
        document.getElementById('prodKategori').value = p.kategori_aroma || '';
        document.getElementById('prodLabel').value = p.label_produk || '';
        document.getElementById('prodKarakter').value = p.karakter_aroma || '';
        document.getElementById('prodImage').value = p.image_path || '';
        pModal.classList.add('active');
    }

    function closeProductModal() {
        pModal.classList.remove('active');
    }

    window.addEventListener('click', function(e) {
        if (e.target === pModal) {
            closeProductModal();
        }
    });
    </script>
</body>
</html>
