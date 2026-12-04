<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$invModel = new ResellerInvoice($db);
$payModel = new ResellerPayment($db);
$resellerModel = new Reseller($db);

// Filter
$filterStatus = sanitizeInput($_GET['status'] ?? '');

$invoices = $invModel->getAllInvoices($resellerId, $filterStatus);
$payments = $payModel->getAllPayments($resellerId);
$finSummary = $resellerModel->getFinancialSummary($resellerId);

$totalTagihan = (float)$finSummary['total_tagihan'];
$totalDibayar = (float)$finSummary['total_dibayar'];
$sisaTagihan = (float)$finSummary['sisa_tagihan'];

// Detail invoice view
$viewInvId = (int)($_GET['view_invoice'] ?? 0);
$selectedInvoice = $viewInvId > 0 ? $invModel->getInvoiceById($viewInvId) : null;
if ($selectedInvoice && (int)$selectedInvoice['reseller_id'] !== $resellerId) {
    $selectedInvoice = null;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tagihan & Pembayaran Saya — <?php echo APP_NAME; ?></title>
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
                    <h1>Kewajiban Tagihan & Riwayat Pembayaran</h1>
                </div>
                <div class="topbar-right">
                    <div class="user-profile">
                        <span class="user-name"><?php echo e($_SESSION['nama_lengkap'] ?? 'Reseller Partner'); ?></span>
                        <span class="user-role badge badge-success">Reseller</span>
                    </div>
                </div>
            </header>

            <div class="content-wrapper">
                <!-- STATS FINANCIAL PILLARS -->
                <div class="stats-grid mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">📑</div>
                        <div class="stat-content">
                            <h3>Total Kewajiban Tagihan</h3>
                            <p class="stat-number"><?php echo formatCurrency($totalTagihan); ?></p>
                            <span class="text-muted small">Timbul dari barang konsinyasi terjual</span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">💵</div>
                        <div class="stat-content">
                            <h3>Total Telah Disetor</h3>
                            <p class="stat-number text-success"><?php echo formatCurrency($totalDibayar); ?></p>
                            <span class="text-muted small">Diterima & diverifikasi Owner</span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">⏳</div>
                        <div class="stat-content">
                            <h3>Sisa Tagihan Berjalan</h3>
                            <p class="stat-number text-warning"><?php echo formatCurrency($sisaTagihan); ?></p>
                            <span class="text-muted small"><?php echo $sisaTagihan <= 0 ? '✓ Tidak ada tunggakan' : 'Perlu disetor ke Owner'; ?></span>
                        </div>
                    </div>
                </div>

                <!-- CARA PEMBAYARAN INFO -->
                <div class="card mb-4" style="background: rgba(198, 166, 75, 0.04); border-color: rgba(198, 166, 75, 0.2);">
                    <div class="card-body">
                        <h3>ℹ️ Informasi Rekening Penyetoran Hasil Konsinyasi</h3>
                        <p class="text-muted small mb-2">
                            Silakan setorkan hasil penjualan konsinyasi (berdasarkan harga dasar Owner) ke rekening resmi IR Parfum:
                        </p>
                        <div class="d-flex gap-3 flex-wrap">
                            <div><strong>Bank BCA:</strong> <code>678.5242.2525</code> a.n. Encang Wahyudin</div>
                            <div><strong>Bank Mandiri:</strong> <code>17300.2286.3592</code> a.n. Encang Wahyudin</div>
                        </div>
                        <small class="text-muted mt-2 d-block">Setelah melakukan transfer, konfirmasi bukti transfer Anda kepada Admin / Owner untuk pencatatan dan pelunasan tagihan.</small>
                    </div>
                </div>

                <!-- TABLE DAFTAR TAGIHAN SAYA -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Daftar Tagihan Konsinyasi Saya</h2>
                        <form method="GET" class="d-flex gap-2 align-items-center">
                            <select name="status" data-autosubmit>
                                <option value="">Semua Status</option>
                                <option value="UNPAID" <?php echo $filterStatus === 'UNPAID' ? 'selected' : ''; ?>>Belum Lunas (UNPAID)</option>
                                <option value="PARTIALLY_PAID" <?php echo $filterStatus === 'PARTIALLY_PAID' ? 'selected' : ''; ?>>Sebagian (PARTIALLY_PAID)</option>
                                <option value="PAID" <?php echo $filterStatus === 'PAID' ? 'selected' : ''; ?>>Lunas (PAID)</option>
                            </select>
                        </form>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No. Invoice</th>
                                        <th>Tanggal</th>
                                        <th>Ref. Penjualan</th>
                                        <th>Kewajiban Setoran</th>
                                        <th>Sudah Dibayar</th>
                                        <th>Sisa Kewajiban</th>
                                        <th>Status</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($invoices)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">Tidak ada tagihan konsinyasi ditemukan.</td>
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
                                                    <a href="reseller_tagihan_saya.php?view_invoice=<?php echo (int)$inv['id']; ?>" class="btn btn-sm btn-info">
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

                <!-- RIWAYAT PEMBAYARAN SAYA -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Riwayat Pembayaran & Setoran Yang Diterima Owner</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No. Pembayaran</th>
                                        <th>Tanggal</th>
                                        <th>Nominal Disetor</th>
                                        <th>Metode</th>
                                        <th>No. Referensi / Bukti</th>
                                        <th>Catatan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($payments)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">Belum ada catatan pembayaran yang diterima.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($payments as $pay): ?>
                                            <tr>
                                                <td><strong><?php echo e($pay['payment_no']); ?></strong></td>
                                                <td><?php echo date('d/m/Y', strtotime($pay['payment_date'])); ?></td>
                                                <td class="text-success font-weight-bold"><?php echo formatCurrency((float)$pay['amount']); ?></td>
                                                <td><span class="badge badge-outline"><?php echo e($pay['payment_method']); ?></span></td>
                                                <td><code><?php echo e($pay['reference_no'] ?: '-'); ?></code></td>
                                                <td class="small"><?php echo e($pay['catatan'] ?: '-'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- RINCIAN INVOICE SELECTED -->
                <?php if ($selectedInvoice): ?>
                <div class="card mb-4" id="detailInvoiceCard">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Rincian Tagihan: <?php echo e($selectedInvoice['invoice_no']); ?></h2>
                        <a href="reseller_tagihan_saya.php" class="btn btn-sm btn-secondary">&times; Tutup Rincian</a>
                    </div>
                    <div class="card-body">
                        <div class="stats-grid mb-4">
                            <div class="stat-card">
                                <h3>Total Kewajiban Setoran</h3>
                                <p class="stat-number"><?php echo formatCurrency((float)$selectedInvoice['amount']); ?></p>
                            </div>
                            <div class="stat-card">
                                <h3>Sudah Disetorkan</h3>
                                <p class="stat-number text-success"><?php echo formatCurrency((float)$selectedInvoice['paid_amount']); ?></p>
                            </div>
                            <div class="stat-card">
                                <h3>Sisa Tunggakan</h3>
                                <p class="stat-number text-warning"><?php echo formatCurrency((float)$selectedInvoice['amount'] - (float)$selectedInvoice['paid_amount']); ?></p>
                            </div>
                        </div>

                        <h3>Produk Konsinyasi Terkait</h3>
                        <div class="table-responsive mb-4">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th>Qty Terjual</th>
                                        <th>Harga Dasar</th>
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
                            <h3>Alokasi Pelunasan</h3>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>No. Pembayaran</th>
                                            <th>Tanggal</th>
                                            <th>Metode</th>
                                            <th>Jumlah Alokasi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($selectedInvoice['allocations'] as $al): ?>
                                            <tr>
                                                <td><code><?php echo e($al['payment_no']); ?></code></td>
                                                <td><?php echo date('d/m/Y', strtotime($al['payment_date'])); ?></td>
                                                <td><?php echo e($al['payment_method']); ?></td>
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
</body>
</html>
