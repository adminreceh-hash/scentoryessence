<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$startDate = sanitizeInput($_GET['start_date'] ?? date('Y-m-01'));
$endDate = sanitizeInput($_GET['end_date'] ?? date('Y-m-d'));

// 1. Sales Performance
$stmtSales = $db->prepare("
    SELECT 
        COUNT(id) as total_transaksi,
        COALESCE(SUM(total_omset), 0) as total_omset,
        COALESCE(SUM(total_owner_share), 0) as total_owner_share,
        COALESCE(SUM(total_reseller_share), 0) as total_profit
    FROM reseller_sales
    WHERE reseller_id = :rid AND status = 'completed' AND DATE(created_at) BETWEEN :sd AND :ed
");
$stmtSales->execute([':rid' => $resellerId, ':sd' => $startDate, ':ed' => $endDate]);
$salesStat = $stmtSales->fetch(PDO::FETCH_ASSOC);

// 2. Best-Selling Products
$stmtBest = $db->prepare("
    SELECT p.name as product_name, p.size_ml,
           SUM(si.qty) as total_qty_sold,
           SUM(si.subtotal_omset) as total_omset,
           SUM(si.subtotal_reseller_share) as total_profit
    FROM reseller_sale_items si
    JOIN reseller_sales s ON si.sale_id = s.id
    JOIN products p ON si.product_id = p.id
    WHERE s.reseller_id = :rid AND s.status = 'completed' AND DATE(s.created_at) BETWEEN :sd AND :ed
    GROUP BY si.product_id
    ORDER BY total_qty_sold DESC
");
$stmtBest->execute([':rid' => $resellerId, ':sd' => $startDate, ':ed' => $endDate]);
$bestSelling = $stmtBest->fetchAll(PDO::FETCH_ASSOC);

// 3. Current Consignment Stock
$stmtStock = $db->prepare("
    SELECT p.name as product_name, p.size_ml, rp.harga_jual, rp.harga_dasar,
           COALESCE(rs.stock_consignment, 0) as stock_consignment,
           COALESCE(rs.stock_allocated, 0) as stock_allocated,
           COALESCE(rs.stock_sold, 0) as stock_sold
    FROM reseller_stocks rs
    JOIN products p ON rs.product_id = p.id
    LEFT JOIN reseller_products rp ON (rs.reseller_id = rp.reseller_id AND rs.product_id = rp.product_id)
    WHERE rs.reseller_id = :rid
    ORDER BY p.name ASC
");
$stmtStock->execute([':rid' => $resellerId]);
$stockRows = $stmtStock->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kinerja Saya — <?php echo APP_NAME; ?></title>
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
                    <h1>Laporan Kinerja Penjualan & Pendapatan Saya</h1>
                </div>
                <div class="topbar-right">
                    <div class="user-profile">
                        <span class="user-name"><?php echo e($_SESSION['nama_lengkap'] ?? 'Reseller Partner'); ?></span>
                        <span class="user-role badge badge-success">Reseller</span>
                    </div>
                </div>
            </header>

            <div class="content-wrapper">
                <!-- FILTER DATE -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Filter Periode Laporan</h2>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="filter-form">
                            <div class="form-row">
                                <div class="form-group flex-1">
                                    <label>Dari Tanggal</label>
                                    <input type="date" name="start_date" value="<?php echo e($startDate); ?>">
                                </div>
                                <div class="form-group flex-1">
                                    <label>Sampai Tanggal</label>
                                    <input type="date" name="end_date" value="<?php echo e($endDate); ?>">
                                </div>
                                <div class="form-group d-flex align-items-end">
                                    <button type="submit" class="btn btn-secondary">Tampilkan</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- STATS -->
                <div class="stats-grid mb-4">
                    <div class="stat-card">
                        <h3>Total Omset Penjualan</h3>
                        <p class="stat-number"><?php echo formatCurrency((float)$salesStat['total_omset']); ?></p>
                        <span class="text-muted small"><?php echo (int)$salesStat['total_transaksi']; ?> transaksi berhasil</span>
                    </div>
                    <div class="stat-card">
                        <h3>Kewajiban Setoran Owner</h3>
                        <p class="stat-number text-warning"><?php echo formatCurrency((float)$salesStat['total_owner_share']); ?></p>
                        <span class="text-muted small">Nilai dasar produk yang terjual</span>
                    </div>
                    <div class="stat-card">
                        <h3>Keuntungan Bersih Saya</h3>
                        <p class="stat-number text-success">+<?php echo formatCurrency((float)$salesStat['total_profit']); ?></p>
                        <span class="text-muted small">Hak keuntungan reseller</span>
                    </div>
                </div>

                <!-- BEST-SELLING PRODUCTS -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Produk Paling Banyak Terjual</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Ukuran</th>
                                        <th>Jumlah Terjual</th>
                                        <th>Total Omset</th>
                                        <th>Keuntungan Anda</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($bestSelling)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-muted">Belum ada data penjualan pada periode ini.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($bestSelling as $bs): ?>
                                            <tr>
                                                <td><strong><?php echo e($bs['product_name']); ?></strong></td>
                                                <td><?php echo e((string)$bs['size_ml']); ?> ml</td>
                                                <td><strong><?php echo number_format((int)$bs['total_qty_sold']); ?></strong> botol</td>
                                                <td><?php echo formatCurrency((float)$bs['total_omset']); ?></td>
                                                <td class="text-success font-weight-bold">+<?php echo formatCurrency((float)$bs['total_profit']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- CURRENT STOCK SUMMARY -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Posisi Stok Konsinyasi Saat Ini</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Nama Produk</th>
                                        <th>Ukuran</th>
                                        <th>Harga Jual</th>
                                        <th>Stok Siap Jual</th>
                                        <th>Dalam Pengiriman</th>
                                        <th>Total Terjual</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($stockRows)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">Belum ada stok produk terdaftar.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($stockRows as $sr): ?>
                                            <tr>
                                                <td><strong><?php echo e($sr['product_name']); ?></strong></td>
                                                <td><?php echo e((string)$sr['size_ml']); ?> ml</td>
                                                <td><?php echo formatCurrency((float)$sr['harga_jual']); ?></td>
                                                <td>
                                                    <span class="badge badge-<?php echo (int)$sr['stock_consignment'] > 0 ? 'success' : 'danger'; ?>">
                                                        <?php echo number_format((int)$sr['stock_consignment']); ?> pcs
                                                    </span>
                                                </td>
                                                <td><?php echo number_format((int)$sr['stock_allocated']); ?> pcs</td>
                                                <td><?php echo number_format((int)$sr['stock_sold']); ?> pcs</td>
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
