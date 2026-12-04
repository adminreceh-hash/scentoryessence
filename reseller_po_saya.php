<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$poModel = new ResellerPO($db);
$rpModel = new ResellerProduct($db);

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'create_po') {
        $productsInput = $_POST['items'] ?? [];
        $catatan = sanitizeInput($_POST['catatan'] ?? '');

        $items = [];
        if (is_array($productsInput)) {
            foreach ($productsInput as $pid => $qty) {
                $qty = (int)$qty;
                if ($qty > 0) {
                    $items[] = [
                        'product_id' => (int)$pid,
                        'qty' => $qty
                    ];
                }
            }
        }

        if (empty($items)) {
            $message = 'Silakan tentukan jumlah produk yang ingin dipesan!';
            $message_type = 'danger';
        } else {
            $poId = $poModel->createPO($resellerId, $items, $catatan, 'SUBMITTED');
            if ($poId) {
                logAction('Buat PO Konsinyasi Reseller', "PO ID {$poId} diajukan oleh Reseller {$resellerId}", $db);
                $message = 'Permintaan Purchase Order berhasil diajukan dan sedang menunggu persetujuan Owner!';
                $message_type = 'success';
            } else {
                $message = 'Gagal membuat Purchase Order. Pastikan produk telah diotorisasi.';
                $message_type = 'danger';
            }
        }
    } elseif ($action === 'receive_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        if ($poId > 0 && $poModel->receivePO($poId, $resellerId)) {
            logAction('Terima Barang PO Reseller', "PO ID {$poId} dikonfirmasi telah diterima oleh Reseller {$resellerId}", $db);
            $message = 'Penerimaan barang konsinyasi berhasil dikonfirmasi! Stok telah masuk ke etalase Anda.';
            $message_type = 'success';
        } else {
            $message = 'Gagal mengonfirmasi penerimaan barang. Pastikan status PO adalah SHIPPED.';
            $message_type = 'danger';
        }
    } elseif ($action === 'cancel_po') {
        $poId = (int)($_POST['po_id'] ?? 0);
        $reason = sanitizeInput($_POST['reason'] ?? 'Dibatalkan oleh Reseller');
        // reseller_id diambil dari session tervalidasi server (line 10), bukan dari input POST/GET
        if ($poId > 0 && $poModel->cancelPO($poId, $userId, 'reseller', $reason, $resellerId)) {
            logAction('Batalkan PO Reseller', "PO ID {$poId} dibatalkan oleh Reseller {$resellerId}", $db);
            $message = 'Purchase Order berhasil dibatalkan.';
            $message_type = 'info';
        } else {
            // Pesan generik: tidak membocorkan keberadaan/kepemilikan PO
            $message = 'Gagal membatalkan Purchase Order.';
            $message_type = 'danger';
        }
    }
}

// Fetch etalase products for PO creation form
$etalaseProducts = $rpModel->getResellerEtalase($resellerId, true);

// Fetch reseller's POs
$myPOs = $poModel->getAllPOs($resellerId);

// Detail PO view
$viewPoId = (int)($_GET['view_po'] ?? 0);
$selectedPO = $viewPoId > 0 ? $poModel->getPOById($viewPoId) : null;
// Ensure reseller can only view their own PO
if ($selectedPO && (int)$selectedPO['reseller_id'] !== $resellerId) {
    $selectedPO = null;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order Saya — <?php echo APP_NAME; ?></title>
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
                    <h1>Permintaan Stok Konsinyasi (PO Saya)</h1>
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

                <!-- ACTIONS & NEW PO BUTTON -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Riwayat Permintaan Stok (Purchase Order)</h2>
                        <button class="btn btn-primary" data-action="open-modal" data-target="createPoModal">
                            + Buat Permintaan Stok Baru
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No. PO</th>
                                        <th>Tanggal Pengajuan</th>
                                        <th>Total Qty</th>
                                        <th>Estimasi Nilai Dasar</th>
                                        <th>Status Alur</th>
                                        <th>Catatan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($myPOs)): ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted">Belum ada Purchase Order yang dibuat.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($myPOs as $po): ?>
                                            <?php
                                            $badgeClass = match($po['status']) {
                                                'SUBMITTED' => 'warning',
                                                'APPROVED' => 'info',
                                                'SHIPPED' => 'primary',
                                                'RECEIVED' => 'success',
                                                'REJECTED', 'CANCELLED' => 'danger',
                                                default => 'secondary'
                                            };
                                            ?>
                                            <tr>
                                                <td><strong><?php echo e($po['po_no']); ?></strong></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($po['created_at'])); ?></td>
                                                <td><strong><?php echo number_format((int)$po['total_items']); ?></strong> pcs</td>
                                                <td><?php echo formatCurrency((float)$po['total_estimated_value']); ?></td>
                                                <td>
                                                    <span class="badge badge-<?php echo $badgeClass; ?>">
                                                        <?php echo e($po['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="small text-muted"><?php echo e($po['catatan'] ?: '-'); ?></td>
                                                <td>
                                                    <div class="btn-group">
                                                        <a href="reseller_po_saya.php?view_po=<?php echo (int)$po['id']; ?>" class="btn btn-sm btn-info">
                                                            Detail
                                                        </a>
                                                        <?php if ($po['status'] === 'SHIPPED'): ?>
                                                            <form method="POST" style="display:inline;" data-confirm="Konfirmasi bahwa barang fisik telah Anda terima di gerai?">
                                                                <?php echo csrfField(); ?>
                                                                <input type="hidden" name="action" value="receive_po">
                                                                <input type="hidden" name="po_id" value="<?php echo (int)$po['id']; ?>">
                                                                <button type="submit" class="btn btn-sm btn-success">
                                                                    ✓ Konfirmasi Terima
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                        <?php if ($po['status'] === 'SUBMITTED'): ?>
                                                            <form method="POST" style="display:inline;" data-confirm="Batalkan pengajuan Purchase Order ini?">
                                                                <?php echo csrfField(); ?>
                                                                <input type="hidden" name="action" value="cancel_po">
                                                                <input type="hidden" name="po_id" value="<?php echo (int)$po['id']; ?>">
                                                                <button type="submit" class="btn btn-sm btn-danger">
                                                                    Batalkan
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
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

                <!-- DETAIL PO MODAL / CARD IF SELECTED -->
                <?php if ($selectedPO): ?>
                <div class="card mb-4" id="detailPoSection">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Rincian PO: <?php echo e($selectedPO['po_no']); ?> (Status: <?php echo e($selectedPO['status']); ?>)</h2>
                        <a href="reseller_po_saya.php" class="btn btn-sm btn-secondary">&times; Tutup Detail</a>
                    </div>
                    <div class="card-body">
                        <div class="stats-grid mb-4">
                            <div class="stat-card">
                                <h3>Total Qty Diminta</h3>
                                <p class="stat-number"><?php echo number_format((int)$selectedPO['total_items']); ?> pcs</p>
                            </div>
                            <div class="stat-card">
                                <h3>Nilai Dasar Kewajiban</h3>
                                <p class="stat-number"><?php echo formatCurrency((float)$selectedPO['total_estimated_value']); ?></p>
                                <span class="text-muted small">Kewajiban setoran timbul setelah barang terjual</span>
                            </div>
                            <div class="stat-card">
                                <h3>Status Pemrosesan</h3>
                                <p class="stat-number" style="font-size:1.3rem;"><?php echo e($selectedPO['status']); ?></p>
                                <span class="text-muted small">Catatan: <?php echo e($selectedPO['catatan'] ?: '-'); ?></span>
                            </div>
                        </div>

                        <h3>Daftar Produk Yang Dipesan</h3>
                        <div class="table-responsive mb-4">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th>Harga Dasar</th>
                                        <th>Qty Diminta</th>
                                        <th>Qty Disetujui Owner</th>
                                        <th>Subtotal Nilai</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($selectedPO['items'] as $item): ?>
                                        <tr>
                                            <td><strong><?php echo e($item['product_name']); ?></strong></td>
                                            <td><?php echo e((string)$item['size_ml']); ?> ml</td>
                                            <td><?php echo formatCurrency((float)$item['harga_dasar_snapshot']); ?></td>
                                            <td><strong><?php echo (int)$item['qty_requested']; ?></strong></td>
                                            <td><strong><?php echo (int)$item['qty_approved']; ?></strong></td>
                                            <td><?php echo formatCurrency((float)$item['subtotal']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if ($selectedPO['status'] === 'SHIPPED'): ?>
                            <div class="alert alert-info d-flex justify-content-between align-items-center">
                                <div>
                                    <strong>Barang Sedang Dikirim Oleh Owner!</strong> Silakan periksa paket kiriman. Jika barang sudah tiba secara fisik di etalase Anda, klik tombol konfirmasi di samping untuk memasukkan stok ke etalase Anda.
                                </div>
                                <form method="POST" data-confirm="Konfirmasi bahwa barang fisik telah Anda terima?">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="receive_po">
                                    <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                    <button type="submit" class="btn btn-success">✓ Konfirmasi Terima Barang</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- MODAL CREATE PO -->
    <div id="createPoModal" class="modal">
        <div class="modal-content" style="max-width: 750px;">
            <div class="modal-header">
                <h2>Pengajuan Permintaan Stok Konsinyasi (PO)</h2>
                <button type="button" class="close" data-action="close-modal" data-target="createPoModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="create_po">
                <div class="modal-body">
                    <p class="text-muted small mb-3">
                        Tentukan jumlah botol yang ingin Anda minta dari katalog etalase terotorisasi. Stok Finished Goods pusat Owner akan dialokasikan setelah PO disetujui.
                    </p>

                    <div class="table-responsive mb-3">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Produk Etalase</th>
                                    <th>Stok Konsinyasi Saat Ini</th>
                                    <th>Harga Dasar Owner</th>
                                    <th>Jumlah Permintaan (Pcs)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($etalaseProducts)): ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-3 text-muted">Belum ada produk di etalase Anda. Hubungi Owner untuk otorisasi produk.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($etalaseProducts as $p): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo e($p['product_name']); ?></strong>
                                                <div class="text-muted small"><?php echo e((string)$p['size_ml']); ?> ml</div>
                                            </td>
                                            <td><?php echo number_format((int)$p['stock_consignment']); ?> pcs</td>
                                            <td><?php echo formatCurrency((float)$p['harga_dasar']); ?></td>
                                            <td>
                                                <input type="number" min="0" name="items[<?php echo (int)$p['product_id']; ?>]" value="0" style="width: 90px;" class="text-center">
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="form-group">
                        <label>Catatan Permintaan (Opsional)</label>
                        <textarea name="catatan" rows="2" placeholder="Catatan pengiriman atau instruksi khusus..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="createPoModal">Batal</button>
                    <button type="submit" class="btn btn-primary" <?php echo empty($etalaseProducts) ? 'disabled' : ''; ?>>Kirim Permintaan PO</button>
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
if (closeBtn) { e.preventDefault(); closeModal(closeBtn.getAttribute('data-target')); }
});
</script>
</body>
</html>
