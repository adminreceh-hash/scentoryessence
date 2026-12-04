<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$resellerModel = new Reseller($db);

$startDate = sanitizeInput($_GET['start_date'] ?? date('Y-m-01'));
$endDate = sanitizeInput($_GET['end_date'] ?? date('Y-m-d'));
$filterResellerId = isset($_GET['reseller_id']) && $_GET['reseller_id'] !== '' ? (int)$_GET['reseller_id'] : null;

$allResellers = $resellerModel->getAll('', 'active');

// 1. Sales Report per Reseller
$sqlSales = "
    SELECT r.id as reseller_id, r.kode_reseller, r.nama_reseller,
           COUNT(s.id) as total_transaksi,
           COALESCE(SUM(s.total_omset), 0) as total_omset,
           COALESCE(SUM(s.total_owner_share), 0) as total_owner_share,
           COALESCE(SUM(s.total_reseller_share), 0) as total_reseller_profit
    FROM resellers r
    LEFT JOIN reseller_sales s ON (r.id = s.reseller_id AND s.status = 'completed' AND DATE(s.created_at) BETWEEN :sd AND :ed)
    WHERE 1=1
";
$params = [':sd' => $startDate, ':ed' => $endDate];
if ($filterResellerId !== null) {
    $sqlSales .= " AND r.id = :rid";
    $params[':rid'] = $filterResellerId;
}
$sqlSales .= " GROUP BY r.id ORDER BY total_omset DESC";
$stmtSales = $db->prepare($sqlSales);
$stmtSales->execute($params);
$salesReport = $stmtSales->fetchAll(PDO::FETCH_ASSOC);

// 2. Consignment Stock Report
$sqlStock = "
    SELECT r.id as reseller_id, r.kode_reseller, r.nama_reseller, p.name as product_name, p.size_ml,
           COALESCE(rs.stock_consignment, 0) as stock_consignment,
           COALESCE(rs.stock_allocated, 0) as stock_allocated,
           COALESCE(rs.stock_sold, 0) as stock_sold,
           rp.harga_dasar,
           (COALESCE(rs.stock_consignment, 0) * rp.harga_dasar) as consignment_asset_value
    FROM reseller_stocks rs
    JOIN resellers r ON rs.reseller_id = r.id
    JOIN products p ON rs.product_id = p.id
    LEFT JOIN reseller_products rp ON (rs.reseller_id = rp.reseller_id AND rs.product_id = rp.product_id)
    WHERE (rs.stock_consignment > 0 OR rs.stock_allocated > 0 OR rs.stock_sold > 0)
";
$paramsStock = [];
if ($filterResellerId !== null) {
    $sqlStock .= " AND r.id = :rid";
    $paramsStock[':rid'] = $filterResellerId;
}
$sqlStock .= " ORDER BY r.nama_reseller ASC, p.name ASC";
$stmtStock = $db->prepare($sqlStock);
$stmtStock->execute($paramsStock);
$stockReport = $stmtStock->fetchAll(PDO::FETCH_ASSOC);

// 3. Receivable & Payment Settlement Report
$sqlFin = "
    SELECT r.id as reseller_id, r.kode_reseller, r.nama_reseller,
           COALESCE(inv.total_tagihan, 0) as total_tagihan,
           COALESCE(inv.total_bayar, 0) as total_bayar,
           (COALESCE(inv.total_tagihan, 0) - COALESCE(inv.total_bayar, 0)) as sisa_piutang
    FROM resellers r
    LEFT JOIN (
        SELECT reseller_id,
               SUM(CASE WHEN status != 'CANCELLED' THEN amount ELSE 0 END) as total_tagihan,
               SUM(CASE WHEN status != 'CANCELLED' THEN paid_amount ELSE 0 END) as total_bayar
        FROM reseller_invoices
        GROUP BY reseller_id
    ) inv ON r.id = inv.reseller_id
    WHERE 1=1
";
$paramsFin = [];
if ($filterResellerId !== null) {
    $sqlFin .= " AND r.id = :rid";
    $paramsFin[':rid'] = $filterResellerId;
}
$sqlFin .= " ORDER BY sisa_piutang DESC";
$stmtFin = $db->prepare($sqlFin);
$stmtFin->execute($paramsFin);
$finReport = $stmtFin->fetchAll(PDO::FETCH_ASSOC);

// Overall Totals
$grandOmset = array_sum(array_column($salesReport, 'total_omset'));
$grandOwnerShare = array_sum(array_column($salesReport, 'total_owner_share'));
$grandResellerProfit = array_sum(array_column($salesReport, 'total_reseller_profit'));
$grandAssetValue = array_sum(array_column($stockReport, 'consignment_asset_value'));
$grandPiutang = array_sum(array_column($finReport, 'sisa_piutang'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kemitraan Reseller — <?php echo APP_NAME; ?></title>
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
                    <h1>Laporan Konsolidasi Kemitraan Reseller</h1>
                </div>
                <div class="topbar-right">
                    <div class="user-profile">
                        <span class="user-name"><?php echo e($_SESSION['nama_lengkap'] ?? 'Administrator'); ?></span>
                        <span class="user-role badge badge-primary">Owner / Admin</span>
                    </div>
                </div>
            </header>

            <div class="content-wrapper">
                <!-- FILTER DATE & RESELLER -->
                <form method="GET" class="filter-form report-filter-grid">
                    <div class="form-group">
                        <label>Dari Tanggal</label>
                        <input type="date" name="start_date" value="<?php echo e($startDate); ?>">
                    </div>
                    <div class="form-group">
                        <label>Sampai Tanggal</label>
                        <input type="date" name="end_date" value="<?php echo e($endDate); ?>">
                    </div>
                    <div class="form-group">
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
                    <div class="form-group report-filter-submit">
                        <button type="submit" class="btn btn-secondary">Tampilkan Laporan</button>
                    </div>
                </form>

                <!-- STATS CONSOLIDATED -->
                <div class="stats-grid stats-grid--report mb-4">
                    <div class="stat-card">
                        <h3 class="stat-label">Total Omset Reseller</h3>
                        <p class="stat-number"><?php echo formatCurrency($grandOmset); ?></p>
                        <span class="stat-desc">Periode <?php echo date('d/m/Y', strtotime($startDate)); ?> - <?php echo date('d/m/Y', strtotime($endDate)); ?></span>
                    </div>
                    <div class="stat-card">
                        <h3 class="stat-label">Bagian Setoran Owner</h3>
                        <p class="stat-number text-primary"><?php echo formatCurrency($grandOwnerShare); ?></p>
                        <span class="stat-desc">Kewajiban setoran dari harga dasar</span>
                    </div>
                    <div class="stat-card">
                        <h3 class="stat-label">Bagi Hasil Keuntungan Reseller</h3>
                        <p class="stat-number text-success">+<?php echo formatCurrency($grandResellerProfit); ?></p>
                        <span class="stat-desc">Total profit mitra reseller</span>
                    </div>
                    <div class="stat-card">
                        <h3 class="stat-label">Total Piutang Berjalan</h3>
                        <p class="stat-number text-warning"><?php echo formatCurrency($grandPiutang); ?></p>
                        <span class="stat-desc">Nilai aset konsinyasi di mitra: <?php echo formatCurrency($grandAssetValue); ?></span>
                    </div>
                </div>

                <!-- TABLE 1: PENJUALAN PER RESELLER -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>1. Laporan Kinerja Penjualan Per Reseller</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Nama Reseller</th>
                                        <th>Total Transaksi</th>
                                        <th>Total Omset Pembeli</th>
                                        <th>Hak Setoran Owner</th>
                                        <th>Keuntungan Mitra</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($salesReport)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">Tidak ada aktivitas penjualan pada periode ini.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($salesReport as $sr): ?>
                                            <tr>
                                                <td><code><?php echo e($sr['kode_reseller']); ?></code></td>
                                                <td><strong><?php echo e($sr['nama_reseller']); ?></strong></td>
                                                <td><?php echo number_format((int)$sr['total_transaksi']); ?> trx</td>
                                                <td><strong><?php echo formatCurrency((float)$sr['total_omset']); ?></strong></td>
                                                <td><?php echo formatCurrency((float)$sr['total_owner_share']); ?></td>
                                                <td class="text-success font-weight-bold">+<?php echo formatCurrency((float)$sr['total_reseller_profit']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- TABLE 2: STOK KONSINYASI FISIK -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>2. Laporan Stok Konsinyasi di Tangan Reseller</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Reseller</th>
                                        <th>Produk Parfum</th>
                                        <th>Ukuran</th>
                                        <th>Stok Konsinyasi Siap Jual</th>
                                        <th>Dalam Pengiriman</th>
                                        <th>Total Terjual</th>
                                        <th>Harga Dasar Owner</th>
                                        <th>Nilai Aset Konsinyasi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($stockReport)): ?>
                                        <tr>
                                            <td colspan="8" class="text-center py-4 text-muted">Tidak ada data stok konsinyasi.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($stockReport as $stk): ?>
                                            <tr>
                                                <td><strong><?php echo e($stk['nama_reseller']); ?></strong></td>
                                                <td><?php echo e($stk['product_name']); ?></td>
                                                <td><?php echo e((string)$stk['size_ml']); ?> ml</td>
                                                <td><strong><?php echo number_format((int)$stk['stock_consignment']); ?></strong> pcs</td>
                                                <td><?php echo number_format((int)$stk['stock_allocated']); ?> pcs</td>
                                                <td><?php echo number_format((int)$stk['stock_sold']); ?> pcs</td>
                                                <td><?php echo formatCurrency((float)$stk['harga_dasar']); ?></td>
                                                <td class="font-weight-bold"><?php echo formatCurrency((float)$stk['consignment_asset_value']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- TABLE 3: KEUANGAN & PIUTANG -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>3. Laporan Tagihan & Pelunasan Piutang Konsinyasi</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Nama Reseller</th>
                                        <th>Total Tagihan Terbentuk</th>
                                        <th>Total Pembayaran Diterima</th>
                                        <th>Sisa Piutang Berjalan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($finReport)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-muted">Tidak ada data keuangan.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($finReport as $fn): ?>
                                            <tr>
                                                <td><code><?php echo e($fn['kode_reseller']); ?></code></td>
                                                <td><strong><?php echo e($fn['nama_reseller']); ?></strong></td>
                                                <td><?php echo formatCurrency((float)$fn['total_tagihan']); ?></td>
                                                <td class="text-success"><?php echo formatCurrency((float)$fn['total_bayar']); ?></td>
                                                <td class="text-warning font-weight-bold"><?php echo formatCurrency((float)$fn['sisa_piutang']); ?></td>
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
</body>
</html>
