<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$invModel = new ResellerInvoice($db);
$payModel = new ResellerPayment($db);
$resellerModel = new Reseller($db);

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'record_payment') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $amount = (float)($_POST['amount'] ?? 0);
        $method = sanitizeInput($_POST['payment_method'] ?? 'Transfer Bank');
        $date = sanitizeInput($_POST['payment_date'] ?? date('Y-m-d'));
        $ref = sanitizeInput($_POST['reference_no'] ?? '');
        $notes = sanitizeInput($_POST['catatan'] ?? '');

        if ($resellerId > 0 && $amount > 0) {
            $paymentId = $payModel->recordPayment($resellerId, $amount, $method, $date, $ref ?: null, $notes, null, $userId);
            if ($paymentId) {
                logAction('Catat Pembayaran Reseller', "Pembayaran ID {$paymentId} sejumlah Rp{$amount} untuk Reseller ID {$resellerId}", $db);
                $message = "Pembayaran sebesar " . formatCurrency($amount) . " berhasil dicatat dan dialokasikan ke tagihan konsinyasi!";
                $message_type = 'success';
            } else {
                $message = 'Gagal mencatat pembayaran!';
                $message_type = 'danger';
            }
        } else {
            $message = 'Nominal pembayaran atau reseller tidak valid!';
            $message_type = 'danger';
        }
    }
}

// Filters
$filterResellerId = isset($_GET['reseller_id']) && $_GET['reseller_id'] !== '' ? (int)$_GET['reseller_id'] : null;
$filterStatus = sanitizeInput($_GET['status'] ?? '');

$invoices = $invModel->getAllInvoices($filterResellerId, $filterStatus);
$payments = $payModel->getAllPayments($filterResellerId);
$allResellers = $resellerModel->getAll('', 'active');

// Metrics
$totalTagihanAll = array_sum(array_column($invoices, 'amount'));
$totalPaidAll = array_sum(array_column($invoices, 'paid_amount'));
$totalSisaAll = $totalTagihanAll - $totalPaidAll;

// Invoice detail modal/view
$viewInvId = (int)($_GET['view_invoice'] ?? 0);
$selectedInvoice = $viewInvId > 0 ? $invModel->getInvoiceById($viewInvId) : null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tagihan & Pembayaran Konsinyasi — <?php echo APP_NAME; ?></title>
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
                    <h1>Tagihan & Pembayaran Konsinyasi</h1>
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

                <!-- STATS CARDS -->
                <div class="stats-grid mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">📑</div>
                        <div class="stat-content">
                            <h3>Total Tagihan Terbentuk</h3>
                            <p class="stat-number"><?php echo formatCurrency($totalTagihanAll); ?></p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">💵</div>
                        <div class="stat-content">
                            <h3>Total Pembayaran Diterima</h3>
                            <p class="stat-number text-success"><?php echo formatCurrency($totalPaidAll); ?></p>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">⏳</div>
                        <div class="stat-content">
                            <h3>Total Sisa Piutang Konsinyasi</h3>
                            <p class="stat-number text-warning"><?php echo formatCurrency($totalSisaAll); ?></p>
                        </div>
                    </div>
                </div>

                <!-- ACTIONS & FILTERS -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Tagihan Konsinyasi Reseller</h2>
                        <button class="btn btn-primary" data-action="open-modal" data-target="recordPaymentModal">
                            + Catat Pembayaran Reseller
                        </button>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="filter-form mb-4">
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
                                    <label>Status Tagihan</label>
                                    <select name="status">
                                        <option value="">Semua Status</option>
                                        <option value="UNPAID" <?php echo $filterStatus === 'UNPAID' ? 'selected' : ''; ?>>Belum Bayar (UNPAID)</option>
                                        <option value="PARTIALLY_PAID" <?php echo $filterStatus === 'PARTIALLY_PAID' ? 'selected' : ''; ?>>Sebagian (PARTIALLY_PAID)</option>
                                        <option value="PAID" <?php echo $filterStatus === 'PAID' ? 'selected' : ''; ?>>Lunas (PAID)</option>
                                    </select>
                                </div>
                                <div class="form-group d-flex align-items-end">
                                    <button type="submit" class="btn btn-secondary">Filter</button>
                                </div>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No. Invoice</th>
                                        <th>Tanggal</th>
                                        <th>Reseller</th>
                                        <th>Ref. Penjualan</th>
                                        <th>Kewajiban Owner</th>
                                        <th>Sudah Dibayar</th>
                                        <th>Sisa Tagihan</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($invoices)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-4 text-muted">Tidak ada data tagihan ditemukan.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($invoices as $inv): ?>
                                            <?php
                                            $badgeClass = match($inv['status']) {
                                                'PAID' => 'success',
                                                'PARTIALLY_PAID' => 'warning',
                                                'UNPAID' => 'danger',
                                                default => 'secondary'
                                            };
                                            ?>
                                            <tr>
                                                <td><strong><?php echo e($inv['invoice_no']); ?></strong></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($inv['created_at'])); ?></td>
                                                <td>
                                                    <strong><?php echo e($inv['nama_reseller']); ?></strong>
                                                    <span class="text-muted small">(<?php echo e($inv['kode_reseller']); ?>)</span>
                                                </td>
                                                <td><code><?php echo e($inv['sale_no']); ?></code></td>
                                                <td><strong><?php echo formatCurrency((float)$inv['amount']); ?></strong></td>
                                                <td class="text-success"><?php echo formatCurrency((float)$inv['paid_amount']); ?></td>
                                                <td class="text-warning font-weight-bold"><?php echo formatCurrency((float)$inv['sisa_tagihan']); ?></td>
                                                <td>
                                                    <span class="badge badge-<?php echo $badgeClass; ?>">
                                                        <?php echo e($inv['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <a href="reseller_tagihan.php?view_invoice=<?php echo (int)$inv['id']; ?>" class="btn btn-sm btn-info">
                                                        Rincian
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

                <!-- RIWAYAT PEMBAYARAN TABLE -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Riwayat Pembayaran & Setoran Reseller</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No. Pembayaran</th>
                                        <th>Tanggal Bayar</th>
                                        <th>Reseller</th>
                                        <th>Nominal</th>
                                        <th>Metode</th>
                                        <th>No. Referensi / Bukti</th>
                                        <th>Catatan</th>
                                        <th>Dicatat Oleh</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($payments)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">Belum ada riwayat pembayaran tercatat.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($payments as $pay): ?>
                                            <tr>
                                                <td><strong><?php echo e($pay['payment_no']); ?></strong></td>
                                                <td><?php echo date('d/m/Y', strtotime($pay['payment_date'])); ?></td>
                                                <td>
                                                    <strong><?php echo e($pay['nama_reseller']); ?></strong>
                                                    <span class="text-muted small">(<?php echo e($pay['kode_reseller']); ?>)</span>
                                                </td>
                                                <td class="text-success font-weight-bold"><?php echo formatCurrency((float)$pay['amount']); ?></td>
                                                <td><span class="badge badge-outline"><?php echo e($pay['payment_method']); ?></span></td>
                                                <td><code><?php echo e($pay['reference_no'] ?: '-'); ?></code></td>
                                                <td class="small"><?php echo e($pay['catatan'] ?: '-'); ?></td>
                                                <td class="small text-muted">@<?php echo e($pay['creator_name'] ?: 'System'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- DETAIL INVOICE CARD IF SELECTED -->
                <?php if ($selectedInvoice): ?>
                <div class="card mb-4" id="detailInvoiceSection">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Rincian Tagihan: <?php echo e($selectedInvoice['invoice_no']); ?> (Status: <?php echo e($selectedInvoice['status']); ?>)</h2>
                        <a href="reseller_tagihan.php" class="btn btn-sm btn-secondary">&times; Tutup Rincian</a>
                    </div>
                    <div class="card-body">
                        <div class="stats-grid mb-4">
                            <div class="stat-card">
                                <h3>Reseller</h3>
                                <p class="stat-number" style="font-size:1.2rem;"><?php echo e($selectedInvoice['nama_reseller']); ?></p>
                                <span class="text-muted small">Telepon: <?php echo e($selectedInvoice['telepon'] ?: '-'); ?></span>
                            </div>
                            <div class="stat-card">
                                <h3>Transaksi Terkait</h3>
                                <p class="stat-number" style="font-size:1.2rem;"><?php echo e($selectedInvoice['sale_no']); ?></p>
                                <span class="text-muted small">Pembeli: <?php echo e($selectedInvoice['customer_name']); ?></span>
                            </div>
                            <div class="stat-card">
                                <h3>Kewajiban Setoran Owner</h3>
                                <p class="stat-number"><?php echo formatCurrency((float)$selectedInvoice['amount']); ?></p>
                                <span class="text-muted small">Sisa: <?php echo formatCurrency((float)$selectedInvoice['amount'] - (float)$selectedInvoice['paid_amount']); ?></span>
                            </div>
                        </div>

                        <h3>Produk Konsinyasi Yang Terjual</h3>
                        <div class="table-responsive mb-4">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th>Qty Terjual</th>
                                        <th>Harga Dasar Owner</th>
                                        <th>Subtotal Setoran</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($selectedInvoice['items'] as $item): ?>
                                        <tr>
                                            <td><strong><?php echo e($item['product_name']); ?></strong></td>
                                            <td><?php echo e((string)$item['size_ml']); ?> ml</td>
                                            <td><strong><?php echo (int)$item['qty']; ?></strong> pcs</td>
                                            <td><?php echo formatCurrency((float)$item['harga_dasar_snapshot']); ?></td>
                                            <td><?php echo formatCurrency((float)$item['subtotal_owner_share']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php if (!empty($selectedInvoice['allocations'])): ?>
                            <h3>Alokasi Pembayaran Masuk</h3>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>No. Pembayaran</th>
                                            <th>Tanggal Bayar</th>
                                            <th>Metode</th>
                                            <th>Referensi</th>
                                            <th>Jumlah Dialokasikan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($selectedInvoice['allocations'] as $al): ?>
                                            <tr>
                                                <td><strong><?php echo e($al['payment_no']); ?></strong></td>
                                                <td><?php echo date('d/m/Y', strtotime($al['payment_date'])); ?></td>
                                                <td><?php echo e($al['payment_method']); ?></td>
                                                <td><code><?php echo e($al['reference_no'] ?: '-'); ?></code></td>
                                                <td class="text-success font-weight-bold"><?php echo formatCurrency((float)$al['allocated_amount']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- MODAL RECORD PAYMENT -->
    <div id="recordPaymentModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Pencatatan Pembayaran Konsinyasi</h2>
                <button type="button" class="close" data-action="close-modal" data-target="recordPaymentModal">&times;</button>
            </div>
            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="record_payment">
                <div class="modal-body">
                    <div class="form-group">
                        <label>Mitra Reseller *</label>
                        <select name="reseller_id" required>
                            <option value="">-- Pilih Reseller --</option>
                            <?php foreach ($allResellers as $r): ?>
                                <option value="<?php echo (int)$r['id']; ?>">
                                    <?php echo e($r['nama_reseller']); ?> (Sisa Piutang: <?php echo formatCurrency((float)$r['sisa_tagihan']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group flex-1">
                            <label>Nominal Pembayaran (Rp) *</label>
                            <input type="number" step="0.01" name="amount" required placeholder="Contoh: 500000">
                        </div>
                        <div class="form-group flex-1">
                            <label>Metode Pembayaran</label>
                            <select name="payment_method">
                                <option value="Transfer Bank BCA">Transfer Bank BCA</option>
                                <option value="Transfer Bank Mandiri">Transfer Bank Mandiri</option>
                                <option value="Transfer Bank BNI / BRI">Transfer Bank BNI / BRI</option>
                                <option value="QRIS / E-Wallet">QRIS / E-Wallet</option>
                                <option value="Tunai / Cash">Tunai / Cash</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group flex-1">
                            <label>Tanggal Pembayaran</label>
                            <input type="date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-group flex-1">
                            <label>No. Referensi / No. Resi Transfer</label>
                            <input type="text" name="reference_no" placeholder="Contoh: TRX123456789">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Catatan Pembayaran</label>
                        <textarea name="catatan" rows="2" placeholder="Catatan internal..."></textarea>
                    </div>
                    <div class="alert alert-info small">
                        ℹ️ Pembayaran ini akan otomatis dialokasikan ke tagihan-tagihan konsinyasi reseller yang belum lunas (metode FIFO: tagihan tertua terlebih dahulu).
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-modal" data-target="recordPaymentModal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Pembayaran</button>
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
