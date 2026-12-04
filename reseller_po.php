<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$poModel = new ResellerPO($db);
$resellerModel = new Reseller($db);

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);
    $poId = (int)($_POST['po_id'] ?? 0);

    if ($action === 'approve' && $poId > 0) {
        $notes = sanitizeInput($_POST['notes'] ?? '');
        $approvedQtys = [];
        if (isset($_POST['qty_approved']) && is_array($_POST['qty_approved'])) {
            foreach ($_POST['qty_approved'] as $pid => $q) {
                $approvedQtys[(int)$pid] = (int)$q;
            }
        }

        if ($poModel->approvePO($poId, $userId, !empty($approvedQtys) ? $approvedQtys : null, $notes)) {
            logAction('Approve PO Reseller', "PO ID {$poId} disetujui & stok pusat dialokasikan", $db);
            $message = 'Purchase Order berhasil disetujui dan stok pusat telah dialokasikan!';
            $message_type = 'success';
        } else {
            $message = 'Gagal menyetujui PO! Pastikan stok pusat Finished Goods mencukupi.';
            $message_type = 'danger';
        }
    } elseif ($action === 'reject' && $poId > 0) {
        $reason = sanitizeInput($_POST['reason'] ?? 'Permintaan tidak dapat dipenuhi.');
        if ($poModel->rejectPO($poId, $userId, $reason)) {
            logAction('Reject PO Reseller', "PO ID {$poId} ditolak: {$reason}", $db);
            $message = 'Purchase Order telah ditolak.';
            $message_type = 'info';
        } else {
            $message = 'Gagal menolak PO.';
            $message_type = 'danger';
        }
    } elseif ($action === 'ship' && $poId > 0) {
        $notes = sanitizeInput($_POST['shipping_notes'] ?? '');
        if ($poModel->shipPO($poId, $userId, $notes)) {
            logAction('Ship PO Reseller', "PO ID {$poId} dikirim ke reseller", $db);
            $message = 'Status PO diubah menjadi SHIPPED (Dalam Pengiriman).';
            $message_type = 'success';
        } else {
            $message = 'Gagal memproses pengiriman PO.';
            $message_type = 'danger';
        }
    } elseif ($action === 'cancel' && $poId > 0) {
        $reason = sanitizeInput($_POST['reason'] ?? 'Dibatalkan oleh Owner');
        if ($poModel->cancelPO($poId, $userId, 'admin', $reason)) {
            logAction('Cancel PO Reseller', "PO ID {$poId} dibatalkan & stok dikembalikan", $db);
            $message = 'Purchase Order berhasil dibatalkan dan stok telah dikembalikan ke pusat.';
            $message_type = 'warning';
        } else {
            $message = 'Gagal membatalkan PO.';
            $message_type = 'danger';
        }
    }
}

// Filters
$filterResellerId = isset($_GET['reseller_id']) && $_GET['reseller_id'] !== '' ? (int)$_GET['reseller_id'] : null;
$filterStatus = sanitizeInput($_GET['status'] ?? '');

$allPOs = $poModel->getAllPOs($filterResellerId, $filterStatus);
$allResellers = $resellerModel->getAll('', 'active');

// Detail PO if requested
$selectedPoId = (int)($_GET['view_po'] ?? 0);
$selectedPO = $selectedPoId > 0 ? $poModel->getPOById($selectedPoId) : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order Konsinyasi — <?php echo APP_NAME; ?></title>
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
                    <h1>Purchase Order & Pengiriman Konsinyasi</h1>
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

                <!-- FILTER BAR -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Filter Permintaan Konsinyasi</h2>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="filter-form">
                            <div class="form-row">
                                <div class="form-group flex-2">
                                    <label>Mitra Reseller</label>
                                    <select name="reseller_id">
                                        <option value="">Semua Reseller</option>
                                        <?php foreach ($allResellers as $r): ?>
                                            <option value="<?php echo (int)$r['id']; ?>" <?php echo $filterResellerId === (int)$r['id'] ? 'selected' : ''; ?>>
                                                <?php echo e($r['nama_reseller']); ?> (<?php echo e($r['kode_reseller']); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group flex-1">
                                    <label>Status Permintaan</label>
                                    <select name="status">
                                        <option value="">Semua Status</option>
                                        <option value="SUBMITTED" <?php echo $filterStatus === 'SUBMITTED' ? 'selected' : ''; ?>>Menunggu Persetujuan</option>
                                        <option value="APPROVED" <?php echo $filterStatus === 'APPROVED' ? 'selected' : ''; ?>>Disetujui / Siap Kirim</option>
                                        <option value="SHIPPED" <?php echo $filterStatus === 'SHIPPED' ? 'selected' : ''; ?>>Dalam Pengiriman</option>
                                        <option value="RECEIVED" <?php echo $filterStatus === 'RECEIVED' ? 'selected' : ''; ?>>Selesai Diterima</option>
                                        <option value="REJECTED" <?php echo $filterStatus === 'REJECTED' ? 'selected' : ''; ?>>Ditolak</option>
                                        <option value="CANCELLED" <?php echo $filterStatus === 'CANCELLED' ? 'selected' : ''; ?>>Dibatalkan</option>
                                    </select>
                                </div>
                                <div class="form-group d-flex align-items-end">
                                    <button type="submit" class="btn btn-secondary">Filter</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- TABLE DAFTAR PO -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Daftar Purchase Order Konsinyasi</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No. PO</th>
                                        <th>Tanggal</th>
                                        <th>Reseller</th>
                                        <th>Total Qty</th>
                                        <th>Est. Nilai Dasar</th>
                                        <th>Status</th>
                                        <th>Catatan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($allPOs)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">Tidak ada Purchase Order ditemukan.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($allPOs as $po): ?>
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
                                                <td>
                                                    <strong><?php echo e($po['nama_reseller']); ?></strong>
                                                    <span class="text-muted small">(<?php echo e($po['kode_reseller']); ?>)</span>
                                                </td>
                                                <td><strong><?php echo number_format((int)$po['total_items']); ?></strong> botol</td>
                                                <td><?php echo formatCurrency((float)$po['total_estimated_value']); ?></td>
                                                <td>
                                                    <span class="badge badge-<?php echo $badgeClass; ?>">
                                                        <?php echo e($po['status']); ?>
                                                    </span>
                                                </td>
                                                <td class="small text-muted"><?php echo e($po['catatan'] ?: '-'); ?></td>
                                                <td>
                                                    <a href="reseller_po.php?view_po=<?php echo (int)$po['id']; ?>" class="btn btn-sm btn-info">
                                                        Detail & Proses
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- MODAL / DETAIL PO VIEW -->
                <?php if ($selectedPO): ?>
                <div class="card mb-4" id="detailPoCard">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Detail PO: <?php echo e($selectedPO['po_no']); ?> — Status: <span class="badge badge-primary"><?php echo e($selectedPO['status']); ?></span></h2>
                        <a href="reseller_po.php" class="btn btn-sm btn-secondary">&times; Tutup Detail</a>
                    </div>
                    <div class="card-body">
                        <div class="stats-grid mb-4">
                            <div class="stat-card">
                                <h3>Reseller Pemesan</h3>
                                <p class="stat-number" style="font-size:1.2rem;"><?php echo e($selectedPO['nama_reseller']); ?></p>
                                <span class="text-muted small">Telepon: <?php echo e($selectedPO['telepon'] ?: '-'); ?></span>
                            </div>
                            <div class="stat-card">
                                <h3>Total Barang</h3>
                                <p class="stat-number"><?php echo number_format((int)$selectedPO['total_items']); ?> botol</p>
                            </div>
                            <div class="stat-card">
                                <h3>Estimasi Nilai Dasar Owner</h3>
                                <p class="stat-number"><?php echo formatCurrency((float)$selectedPO['total_estimated_value']); ?></p>
                            </div>
                        </div>

                        <h3>Item Produk Yang Diminta</h3>
                        <div class="table-responsive mb-4">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th>Harga Dasar Snapshot</th>
                                        <th>Qty Diminta</th>
                                        <th>Qty Disetujui</th>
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

                        <!-- ACTION CONTROLS BASED ON STATUS -->
                        <div class="form-container">
                            <h3>Tindakan Operasional Owner</h3>
                            <div class="d-flex gap-2 flex-wrap">
                                <?php if (in_array($selectedPO['status'], ['SUBMITTED', 'DRAFT'], true)): ?>
                                    <!-- FORM APPROVE -->
                                    <form method="POST" style="display:inline;" data-confirm="Setujui Purchase Order ini dan alokasikan stok pusat?">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <input type="text" name="notes" placeholder="Catatan persetujuan (opsional)" class="mb-2">
                                        <button type="submit" class="btn btn-success">✓ Setujui & Alokasikan Stok</button>
                                    </form>

                                    <!-- FORM REJECT -->
                                    <form method="POST" style="display:inline;" data-confirm="Tolak Purchase Order ini?">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <input type="text" name="reason" placeholder="Alasan penolakan" required class="mb-2">
                                        <button type="submit" class="btn btn-danger">✗ Tolak Permintaan</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($selectedPO['status'] === 'APPROVED'): ?>
                                    <!-- FORM SHIP -->
                                    <form method="POST" style="display:inline;" data-confirm="Kirimkan barang konsinyasi ke alamat reseller?">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="ship">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <input type="text" name="shipping_notes" placeholder="No. Resi / Kurir / Ekspedisi" class="mb-2">
                                        <button type="submit" class="btn btn-primary">🚚 Proses Pengiriman (SHIPPED)</button>
                                    </form>
                                <?php endif; ?>

                                <?php if (in_array($selectedPO['status'], ['SUBMITTED', 'APPROVED', 'PREPARING', 'SHIPPED'], true)): ?>
                                    <!-- FORM CANCEL -->
                                    <form method="POST" style="display:inline;" data-confirm="Batalkan PO ini? Seluruh stok teralokasi akan dikembalikan ke pusat.">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="cancel">
                                        <input type="hidden" name="po_id" value="<?php echo (int)$selectedPO['id']; ?>">
                                        <input type="text" name="reason" placeholder="Alasan pembatalan" required class="mb-2">
                                        <button type="submit" class="btn btn-outline-danger">Batalkan PO</button>
                                    </form>
                                <?php endif; ?>

                                <?php if ($selectedPO['status'] === 'RECEIVED'): ?>
                                    <div class="alert alert-success">
                                        ✓ Barang telah diterima oleh Reseller pada <?php echo date('d/m/Y H:i', strtotime($selectedPO['received_at'])); ?> dan masuk ke etalase konsinyasi mereka.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
