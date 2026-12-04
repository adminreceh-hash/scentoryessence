<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$rpModel = new ResellerProduct($db);

$message = '';
$message_type = '';

// Handle Price Proposal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'propose_price') {
    $productId = (int)($_POST['product_id'] ?? 0);
    $hargaDiajukan = (float)($_POST['harga_diajukan'] ?? 0);
    $alasan = sanitizeInput($_POST['alasan'] ?? '');

    if ($productId > 0 && $hargaDiajukan > 0) {
        $cur = $rpModel->getProductForReseller($resellerId, $productId);
        if (!$cur) {
            $message = 'Produk tidak ditemukan di etalase Anda!';
            $message_type = 'danger';
        } elseif ($hargaDiajukan < (float)$cur['harga_dasar']) {
            $message = 'Harga yang diajukan tidak boleh lebih rendah dari harga dasar Owner (' . formatCurrency((float)$cur['harga_dasar']) . ')!';
            $message_type = 'danger';
        } else {
            if ($rpModel->proposePriceChange($resellerId, $productId, $hargaDiajukan, $alasan)) {
                logAction('Pengajuan Harga Reseller', "Reseller {$resellerId} mengajukan harga produk {$productId} menjadi {$hargaDiajukan}", $db);
                $message = 'Pengajuan perubahan harga berhasil dikirim dan menunggu persetujuan Owner!';
                $message_type = 'success';
            } else {
                $message = 'Gagal mengajukan perubahan harga!';
                $message_type = 'danger';
            }
        }
    } else {
        $message = 'Nominal harga yang diajukan tidak valid!';
        $message_type = 'danger';
    }
}

// Fetch etalase products
$etalase = $rpModel->getResellerEtalase($resellerId, true);

// Fetch proposals history for this reseller
$myProposals = $db->prepare("
    SELECT rpp.*, p.name as product_name
    FROM reseller_price_proposals rpp
    JOIN products p ON rpp.product_id = p.id
    WHERE rpp.reseller_id = :rid
    ORDER BY rpp.id DESC
");
$myProposals->execute([':rid' => $resellerId]);
$proposalsList = $myProposals->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Etalase Produk Saya — <?php echo APP_NAME; ?></title>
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
                    <h1>Etalase Produk & Harga Jual Saya</h1>
                </div>
                <div class="topbar-right">
                    <div class="user-profile">
                        <span class="user-name"><?php echo e($_SESSION['nama_lengkap'] ?? 'Reseller Partner'); ?></span>
                        <span class="user-role badge badge-success">Reseller</span>
                    </div>
                </div>
            </header>

            <div class="content-wrapper">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo e($message_type); ?> mb-4">
                        <?php echo e($message); ?>
                    </div>
                <?php endif; ?>

                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Katalog Produk Terotorisasi</h2>
                        <a href="reseller_po_saya.php" class="btn btn-primary">+ Ajukan Permintaan Stok (PO)</a>
                    </div>
                    <div class="card-body">
                        <p class="text-muted mb-4 small">
                            ℹ️ Produk di bawah ini adalah produk resmi yang telah diizinkan oleh Owner untuk dijual di gerai/etalase Anda. Stok yang tercatat adalah stok konsinyasi fisik yang saat ini berada di tangan Anda.
                        </p>

                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Ukuran</th>
                                        <th>Stok Konsinyasi Siap Jual</th>
                                        <th>Dalam Pengiriman</th>
                                        <th>Harga Dasar Owner</th>
                                        <th>Harga Jual Disetujui</th>
                                        <th>Margin Profit Anda</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($etalase)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">Belum ada produk yang diotorisasi oleh Owner untuk akun Anda.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($etalase as $item): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo e($item['product_name']); ?></strong>
                                                    <?php if ($item['deskripsi']): ?>
                                                        <div class="text-muted small"><?php echo e($item['deskripsi']); ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo e((string)$item['size_ml']); ?> ml</td>
                                                <td>
                                                    <span class="badge badge-<?php echo (int)$item['stock_consignment'] > 0 ? 'success' : 'danger'; ?>" style="font-size:0.95rem;">
                                                        <?php echo number_format((int)$item['stock_consignment']); ?> pcs
                                                    </span>
                                                </td>
                                                <td><?php echo number_format((int)$item['stock_allocated']); ?> pcs</td>
                                                <td><?php echo formatCurrency((float)$item['harga_dasar']); ?></td>
                                                <td><strong class="text-primary"><?php echo formatCurrency((float)$item['harga_jual']); ?></strong></td>
                                                <td class="text-success font-weight-bold">+<?php echo formatCurrency((float)$item['reseller_margin']); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" 
                                                        data-action="open-propose"
                                                        data-pid="<?php echo (int)$item['product_id']; ?>"
                                                        data-name="<?php echo htmlspecialchars($item['product_name']); ?>"
                                                        data-dasar="<?php echo (float)$item['harga_dasar']; ?>"
                                                        data-jual="<?php echo (float)$item['harga_jual']; ?>">
                                                        Ajukan Ubah Harga
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- RIWAYAT PENGAJUAN HARGA -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Riwayat Pengajuan Perubahan Harga</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Tanggal Pengajuan</th>
                                        <th>Produk</th>
                                        <th>Harga Saat Pengajuan</th>
                                        <th>Harga Diajukan</th>
                                        <th>Alasan Pengajuan</th>
                                        <th>Status Persetujuan</th>
                                        <th>Catatan Owner</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($proposalsList)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted">Belum ada riwayat pengajuan harga.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($proposalsList as $pr): ?>
                                            <?php
                                            $badgeClass = match($pr['status']) {
                                                'approved' => 'success',
                                                'rejected' => 'danger',
                                                default => 'warning'
                                            };
                                            ?>
                                            <tr>
                                                <td><?php echo date('d/m/Y H:i', strtotime($pr['created_at'])); ?></td>
                                                <td><strong><?php echo e($pr['product_name']); ?></strong></td>
                                                <td><?php echo formatCurrency((float)$pr['harga_lama']); ?></td>
                                                <td><strong class="text-primary"><?php echo formatCurrency((float)$pr['harga_diajukan']); ?></strong></td>
                                                <td class="small"><?php echo e($pr['alasan'] ?: '-'); ?></td>
                                                <td>
                                                    <span class="badge badge-<?php echo $badgeClass; ?>">
                                                        <?php echo strtoupper($pr['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="small text-muted"><?php echo e($pr['owner_notes'] ?: '-'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- MODAL PENGAJUAN HARGA -->
    <div id="proposeModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Pengajuan Perubahan Harga Jual</h2>
                <button type="button" class="close" data-action="close-modal" data-target="proposeModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="propose_price">
                <input type="hidden" name="product_id" id="propProductId">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Nama Produk</label>
                        <input type="text" id="propProductName" readonly class="text-muted">
                    </div>
                    <div class="form-row">
                        <div class="form-group flex-1">
                            <label>Harga Dasar Owner</label>
                            <input type="text" id="propHargaDasar" readonly class="text-muted">
                        </div>
                        <div class="form-group flex-1">
                            <label>Harga Jual Saat Ini</label>
                            <input type="text" id="propHargaJualCur" readonly class="text-muted">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Harga Jual Baru Yang Diajukan (Rp) *</label>
                        <input type="number" step="0.01" name="harga_diajukan" id="propHargaDiajukan" required placeholder="Masukkan harga jual yang diinginkan">
                        <small class="text-muted">Harga baru tidak boleh lebih rendah dari harga dasar Owner.</small>
                    </div>
                    <div class="form-group">
                        <label>Alasan Perubahan Harga *</label>
                        <textarea name="alasan" rows="3" required placeholder="Contoh: Menyesuaikan daya beli pasar lokal / biaya promosi..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="proposeModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Kirim Pengajuan ke Owner</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    function openProposeModal(pid, name, dasar, jual) {
        document.getElementById('propProductId').value = pid;
        document.getElementById('propProductName').value = name;
        document.getElementById('propHargaDasar').value = 'Rp ' + Number(dasar).toLocaleString('id-ID');
        document.getElementById('propHargaJualCur').value = 'Rp ' + Number(jual).toLocaleString('id-ID');
        document.getElementById('propHargaDiajukan').value = jual;
        document.getElementById('proposeModal').style.display = 'block';
    }
    function closeModal(id) {
        document.getElementById(id).style.display = 'none';
    }
    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = 'none';
        }
    };

    // Delegated wiring (Tahap 6 CSP hardening)
    document.addEventListener('click', function(e) {
        var proposeBtn = e.target.closest ? e.target.closest('[data-action="open-propose"]') : null;
        if (proposeBtn) {
            e.preventDefault();
            openProposeModal(
                proposeBtn.getAttribute('data-pid'),
                proposeBtn.getAttribute('data-name'),
                parseFloat(proposeBtn.getAttribute('data-dasar')),
                parseFloat(proposeBtn.getAttribute('data-jual'))
            );
            return;
        }
        var closeBtn = e.target.closest ? e.target.closest('[data-action="close-modal"]') : null;
        if (closeBtn) { e.preventDefault(); closeModal(closeBtn.getAttribute('data-target')); }
    });
    </script>
</body>
</html>
