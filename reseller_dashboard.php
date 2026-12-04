<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$resellerModel = new Reseller($db);
$rpModel = new ResellerProduct($db);
$poModel = new ResellerPO($db);
$saleModel = new ResellerSale($db);
$invModel = new ResellerInvoice($db);

$resellerProfile = $resellerModel->findById($resellerId);

// 1. KPI Financials
$finSummary = $resellerModel->getFinancialSummary($resellerId);
$totalTagihan = (float)$finSummary['total_tagihan'];
$totalDibayar = (float)$finSummary['total_dibayar'];
$sisaTagihan = (float)$finSummary['sisa_tagihan'];

// 2. Sales Summary
$stmtSales = $db->prepare("
    SELECT 
        COALESCE(SUM(total_omset), 0) as total_omset,
        COALESCE(SUM(total_owner_share), 0) as total_owner,
        COALESCE(SUM(total_reseller_share), 0) as total_profit,
        COUNT(id) as total_transaksi
    FROM reseller_sales
    WHERE reseller_id = :rid AND status = 'completed'
");
$stmtSales->execute([':rid' => $resellerId]);
$salesStat = $stmtSales->fetch(PDO::FETCH_ASSOC);

$totalOmset = (float)$salesStat['total_omset'];
$totalProfit = (float)$salesStat['total_profit'];
$totalTrx = (int)$salesStat['total_transaksi'];

// 3. Stock Summary
$stmtStock = $db->prepare("
    SELECT 
        COALESCE(SUM(stock_consignment), 0) as stock_consignment,
        COALESCE(SUM(stock_allocated), 0) as stock_allocated,
        COALESCE(SUM(stock_sold), 0) as stock_sold,
        COUNT(product_id) as total_products
    FROM reseller_stocks
    WHERE reseller_id = :rid
");
$stmtStock->execute([':rid' => $resellerId]);
$stockStat = $stmtStock->fetch(PDO::FETCH_ASSOC);

$stokEtalase = (int)$stockStat['stock_consignment'];
$stokDalamProses = (int)$stockStat['stock_allocated'];
$stokTerjual = (int)$stockStat['stock_sold'];
$totalKatalogProduk = (int)$stockStat['total_products'];

// 4. Recent Sales (5)
$stmtRecentSales = $db->prepare("
    SELECT s.*, inv.status as invoice_status
    FROM reseller_sales s
    LEFT JOIN reseller_invoices inv ON s.id = inv.sale_id
    WHERE s.reseller_id = :rid
    ORDER BY s.id DESC LIMIT 5
");
$stmtRecentSales->execute([':rid' => $resellerId]);
$recentSales = $stmtRecentSales->fetchAll(PDO::FETCH_ASSOC);

// 5. Recent POs (5)
$recentPOs = $poModel->getAllPOs($resellerId);
$recentPOs = array_slice($recentPOs, 0, 5);

// 6. Notifications: Price proposals status updates & unpaid invoices
$stmtPriceNotice = $db->prepare("
    SELECT rpp.*, p.name as product_name
    FROM reseller_price_proposals rpp
    JOIN products p ON rpp.product_id = p.id
    WHERE rpp.reseller_id = :rid AND rpp.status IN ('approved', 'rejected')
    ORDER BY rpp.id DESC LIMIT 3
");
$stmtPriceNotice->execute([':rid' => $resellerId]);
$priceNotices = $stmtPriceNotice->fetchAll(PDO::FETCH_ASSOC);

$unpaidInvoices = $invModel->getUnpaidInvoices($resellerId);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workspace Reseller — <?php echo APP_NAME; ?></title>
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
                    <div>
                        <h1>Workspace Mitra: <?php echo e($resellerProfile['nama_reseller']); ?></h1>
                        <span class="text-muted small">Kode Mitra: <code><?php echo e($resellerProfile['kode_reseller']); ?></code> | Wilayah: <?php echo e($resellerProfile['wilayah'] ?: 'Pusat'); ?></span>
                    </div>
                </div>
                <div class="topbar-right">
                    <div class="user-profile">
                        <span class="user-name"><?php echo e($_SESSION['nama_lengkap'] ?? $resellerProfile['nama_reseller']); ?></span>
                        <span class="user-role badge badge-success">Reseller Partner</span>
                    </div>
                </div>
            </header>

            <div class="content-wrapper">
                <!-- NOTIFICATIONS & ALERTS -->
                <?php if ($sisaTagihan > 0): ?>
                    <div class="alert alert-warning mb-4 d-flex justify-content-between align-items-center">
                        <div>
                            <strong>Tagihan Konsinyasi Berjalan:</strong> Anda memiliki sisa kewajiban setoran sebesar <strong><?php echo formatCurrency($sisaTagihan); ?></strong> untuk barang yang telah terjual.
                        </div>
                        <a href="reseller_tagihan_saya.php" class="btn btn-sm btn-secondary">Lihat Rincian Tagihan</a>
                    </div>
                <?php endif; ?>

                <?php foreach ($priceNotices as $pn): ?>
                    <div class="alert alert-<?php echo $pn['status'] === 'approved' ? 'success' : 'danger'; ?> mb-3 small">
                        Pemberitahuan Harga: Pengajuan harga jual untuk <strong><?php echo e($pn['product_name']); ?></strong> menjadi <strong><?php echo formatCurrency((float)$pn['harga_diajukan']); ?></strong> telah <strong><?php echo strtoupper($pn['status']); ?></strong> oleh Owner.
                        <?php if ($pn['owner_notes']): ?>(Catatan: <?php echo e($pn['owner_notes']); ?>)<?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <!-- STATS GRID: 4 KEY PILLARS -->
                <div class="stats-grid mb-4">
                    <div class="stat-card">
                        <div class="stat-icon">🛍️</div>
                        <div class="stat-content">
                            <h3>Stok Konsinyasi Etalase</h3>
                            <p class="stat-number"><?php echo number_format($stokEtalase); ?> <span class="stat-label">botol siap jual</span></p>
                            <span class="text-muted small">Dalam pengiriman: <?php echo number_format($stokDalamProses); ?> botol</span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">📈</div>
                        <div class="stat-content">
                            <h3>Total Omset Penjualan</h3>
                            <p class="stat-number"><?php echo formatCurrency($totalOmset); ?></p>
                            <span class="text-muted small">Terjual: <?php echo number_format($stokTerjual); ?> botol (<?php echo $totalTrx; ?> transaksi)</span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">✨</div>
                        <div class="stat-content">
                            <h3>Keuntungan Bersih Saya</h3>
                            <p class="stat-number text-success">+<?php echo formatCurrency($totalProfit); ?></p>
                            <span class="text-muted small">Margin selisih harga jual vs harga dasar</span>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon">💳</div>
                        <div class="stat-content">
                            <h3>Sisa Tagihan Setoran</h3>
                            <p class="stat-number text-warning"><?php echo formatCurrency($sisaTagihan); ?></p>
                            <span class="text-muted small">Total disetor: <?php echo formatCurrency($totalDibayar); ?></span>
                        </div>
                    </div>
                </div>

                <!-- QUICK ACTIONS -->
                <div class="d-flex gap-2 mb-4 flex-wrap">
                    <a href="reseller_penjualan.php" class="btn btn-primary">
                        + Catat Penjualan Kasir Baru
                    </a>
                    <a href="reseller_po_saya.php" class="btn btn-secondary">
                        📦 Buat Permintaan Stok (PO)
                    </a>
                    <a href="reseller_etalase.php" class="btn btn-outline-primary">
                        🏷️ Lihat Etalase Produk Saya
                    </a>
                    <a href="reseller_tagihan_saya.php" class="btn btn-outline-primary">
                        📑 Riwayat Tagihan & Pembayaran
                    </a>
                </div>

                <!-- TWO COLUMNS: RECENT SALES & RECENT PO -->
                <div class="dashboard-grid mb-4">
                    <!-- RECENT SALES -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h2>Penjualan Etalase Terbaru</h2>
                            <a href="reseller_penjualan.php" class="btn btn-sm btn-secondary">Lihat Semua</a>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>No. Transaksi</th>
                                            <th>Tanggal</th>
                                            <th>Pelanggan</th>
                                            <th>Omset</th>
                                            <th>Profit Saya</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($recentSales)): ?>
                                            <tr>
                                                <td colspan="5" class="text-center py-4 text-muted">Belum ada transaksi penjualan tercatat.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($recentSales as $rs): ?>
                                                <tr>
                                                    <td><code><?php echo e($rs['sale_no']); ?></code></td>
                                                    <td><?php echo date('d/m H:i', strtotime($rs['created_at'])); ?></td>
                                                    <td><?php echo e($rs['customer_name']); ?></td>
                                                    <td><strong><?php echo formatCurrency((float)$rs['total_omset']); ?></strong></td>
                                                    <td class="text-success font-weight-bold">+<?php echo formatCurrency((float)$rs['total_reseller_share']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- RECENT PURCHASE ORDERS -->
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h2>Status Permintaan Stok (PO)</h2>
                            <a href="reseller_po_saya.php" class="btn btn-sm btn-secondary">Lihat Semua</a>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>No. PO</th>
                                            <th>Tanggal</th>
                                            <th>Total Qty</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($recentPOs)): ?>
                                            <tr>
                                                <td colspan="4" class="text-center py-4 text-muted">Belum ada pengajuan Purchase Order.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($recentPOs as $po): ?>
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
                                                    <td><code><?php echo e($po['po_no']); ?></code></td>
                                                    <td><?php echo date('d/m/Y', strtotime($po['created_at'])); ?></td>
                                                    <td><strong><?php echo (int)$po['total_items']; ?></strong> pcs</td>
                                                    <td>
                                                        <span class="badge badge-<?php echo $badgeClass; ?>">
                                                            <?php echo e($po['status']); ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
