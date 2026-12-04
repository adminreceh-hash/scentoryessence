<?php
declare(strict_types=1);

require_once 'config/config.php';
$resellerId = requireActiveReseller();

$database = new Database();
$db = $database->getConnection();

$saleModel = new ResellerSale($db);
$rpModel = new ResellerProduct($db);

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'create_sale') {
        $customerName = sanitizeInput($_POST['customer_name'] ?? 'Pelanggan Toko');
        $catatan = sanitizeInput($_POST['catatan'] ?? '');
        $productId = (int)($_POST['product_id'] ?? 0);
        $qty = (int)($_POST['qty'] ?? 0);

        if ($productId > 0 && $qty > 0) {
            $items = [
                ['product_id' => $productId, 'qty' => $qty]
            ];

            $saleId = $saleModel->createSale($resellerId, $items, $customerName, $catatan);
            if ($saleId) {
                logAction('Penjualan Etalase Reseller', "Penjualan ID {$saleId} dicatat oleh Reseller {$resellerId}", $db);
                $message = 'Transaksi penjualan etalase berhasil dicatat! Stok konsinyasi telah dipotong dan tagihan setoran telah diterbitkan.';
                $message_type = 'success';
            } else {
                $message = 'Gagal mencatat penjualan! Pastikan stok konsinyasi etalase Anda mencukupi.';
                $message_type = 'danger';
            }
        } else {
            $message = 'Pilih produk dan masukkan jumlah penjualan yang valid!';
            $message_type = 'danger';
        }
    } elseif ($action === 'cancel_sale') {
        $saleId = (int)($_POST['sale_id'] ?? 0);
        $reason = sanitizeInput($_POST['reason'] ?? 'Dibatalkan oleh Reseller');

        // Pastikan hanya bisa membatalkan transaksi miliknya sendiri
        $curSale = $saleModel->getSaleById($saleId);
        if ($curSale && (int)$curSale['reseller_id'] === $resellerId) {
            if ($saleModel->cancelSale($saleId, $userId, $reason)) {
                logAction('Batal Penjualan Reseller', "Penjualan ID {$saleId} dibatalkan oleh Reseller {$resellerId}", $db);
                $message = 'Transaksi penjualan berhasil dibatalkan dan stok konsinyasi telah dikembalikan ke etalase Anda.';
                $message_type = 'warning';
            } else {
                $message = 'Gagal membatalkan transaksi! Tagihan mungkin sudah memiliki pembayaran.';
                $message_type = 'danger';
            }
        } else {
            $message = 'Akses ditolak atau transaksi tidak ditemukan!';
            $message_type = 'danger';
        }
    }
}

// Fetch etalase products with available stock for cashier selection
$etalase = $rpModel->getResellerEtalase($resellerId, true);

// Fetch reseller's sales history
$sales = $saleModel->getAllSales($resellerId);

// View sale detail
$viewSaleId = (int)($_GET['view_sale'] ?? 0);
$selectedSale = $viewSaleId > 0 ? $saleModel->getSaleById($viewSaleId) : null;
if ($selectedSale && (int)$selectedSale['reseller_id'] !== $resellerId) {
    $selectedSale = null;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kasir Penjualan Etalase — <?php echo APP_NAME; ?></title>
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
                    <h1>Kasir Penjualan Konsinyasi</h1>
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

                <!-- FORM KASIR PENJUALAN -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Input Transaksi Penjualan Etalase Baru</h2>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="form-container" id="cashierForm">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="action" value="create_sale">

                            <div class="form-row">
                                <div class="form-group flex-2">
                                    <label>Pilih Produk Dari Etalase *</label>
                                    <select name="product_id" id="saleProductId" required>
                                        <option value="">-- Pilih Produk Konsinyasi --</option>
                                        <?php foreach ($etalase as $item): ?>
                                            <option value="<?php echo (int)$item['product_id']; ?>" 
                                                data-stok="<?php echo (int)$item['stock_consignment']; ?>"
                                                data-dasar="<?php echo (float)$item['harga_dasar']; ?>"
                                                data-jual="<?php echo (float)$item['harga_jual']; ?>">
                                                <?php echo e($item['product_name']); ?> (<?php echo e((string)$item['size_ml']); ?>ml) — Stok: <?php echo (int)$item['stock_consignment']; ?> pcs — Jual: <?php echo formatCurrency((float)$item['harga_jual']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="form-group flex-1">
                                    <label>Jumlah Terjual (Pcs) *</label>
                                    <input type="number" min="1" name="qty" id="saleQty" value="1" required>
                                </div>
                                <div class="form-group flex-1">
                                    <label>Nama Pelanggan</label>
                                    <input type="text" name="customer_name" value="Pelanggan Umum">
                                </div>
                            </div>

                            <!-- LIVE CALCULATION PREVIEW -->
                            <div class="stats-grid mb-4" id="previewCalcBox" style="background: rgba(198,166,75,0.05); padding: 15px; border-radius: 8px; border: 1px solid var(--border-color);">
                                <div>
                                    <span class="text-muted small">Total Omset Pembeli:</span>
                                    <div class="h4 font-weight-bold" id="prevOmset">Rp 0</div>
                                </div>
                                <div>
                                    <span class="text-muted small">Kewajiban Setoran Owner (Harga Dasar):</span>
                                    <div class="h4 text-warning font-weight-bold" id="prevOwner">Rp 0</div>
                                </div>
                                <div>
                                    <span class="text-muted small">Keuntungan Anda (Profit Margin):</span>
                                    <div class="h4 text-success font-weight-bold" id="prevProfit">Rp 0</div>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Catatan Transaksi</label>
                                <input type="text" name="catatan" placeholder="Catatan pembayaran tunai / transfer / no. struk...">
                            </div>

                            <button type="submit" class="btn btn-primary" id="btnSubmitSale">
                                🛍️ Catat Penjualan & Potong Stok
                            </button>
                        </form>
                    </div>
                </div>

                <!-- RIWAYAT PENJUALAN RESELLER -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Riwayat Transaksi Penjualan Saya</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>No. Transaksi</th>
                                        <th>Tanggal</th>
                                        <th>Pelanggan</th>
                                        <th>Total Omset</th>
                                        <th>Kewajiban Owner</th>
                                        <th>Keuntungan Anda</th>
                                        <th>Status Transaksi</th>
                                        <th>Status Tagihan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($sales)): ?>
                                        <tr>
                                            <td colspan="9" class="text-center py-4 text-muted">Belum ada transaksi penjualan tercatat.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($sales as $s): ?>
                                            <tr>
                                                <td><code><?php echo e($s['sale_no']); ?></code></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($s['created_at'])); ?></td>
                                                <td><?php echo e($s['customer_name']); ?></td>
                                                <td><strong><?php echo formatCurrency((float)$s['total_omset']); ?></strong></td>
                                                <td><?php echo formatCurrency((float)$s['total_owner_share']); ?></td>
                                                <td class="text-success font-weight-bold">+<?php echo formatCurrency((float)$s['total_reseller_share']); ?></td>
                                                <td>
                                                    <span class="badge badge-<?php echo $s['status'] === 'completed' ? 'success' : 'danger'; ?>">
                                                        <?php echo strtoupper($s['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php if ($s['invoice_status']): ?>
                                                        <span class="badge badge-<?php echo $s['invoice_status'] === 'PAID' ? 'success' : ($s['invoice_status'] === 'PARTIALLY_PAID' ? 'warning' : 'danger'); ?>">
                                                            <?php echo e($s['invoice_status']); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-muted small">-</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group">
                                                        <a href="reseller_penjualan.php?view_sale=<?php echo (int)$s['id']; ?>" class="btn btn-sm btn-info">
                                                            Detail
                                                        </a>
                                                        <?php if ($s['status'] === 'completed'): ?>
                                                            <form method="POST" style="display:inline;" data-confirm="Batalkan transaksi ini? Stok konsinyasi akan dikembalikan ke etalase.">
                                                                <?php echo csrfField(); ?>
                                                                <input type="hidden" name="action" value="cancel_sale">
                                                                <input type="hidden" name="sale_id" value="<?php echo (int)$s['id']; ?>">
                                                                <button type="submit" class="btn btn-sm btn-danger">
                                                                    Batal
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

                <!-- MODAL / DETAIL SALE RECEIPT -->
                <?php if ($selectedSale): ?>
                <div class="card mb-4" id="detailSaleSection">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Bukti Transaksi Penjualan: <?php echo e($selectedSale['sale_no']); ?></h2>
                        <a href="reseller_penjualan.php" class="btn btn-sm btn-secondary">&times; Tutup Rincian</a>
                    </div>
                    <div class="card-body">
                        <div class="stats-grid mb-4">
                            <div class="stat-card">
                                <h3>Total Omset Pembeli</h3>
                                <p class="stat-number"><?php echo formatCurrency((float)$selectedSale['total_omset']); ?></p>
                                <span class="text-muted small">Pelanggan: <?php echo e($selectedSale['customer_name']); ?></span>
                            </div>
                            <div class="stat-card">
                                <h3>Kewajiban Setoran ke Owner</h3>
                                <p class="stat-number text-warning"><?php echo formatCurrency((float)$selectedSale['total_owner_share']); ?></p>
                                <span class="text-muted small">Status Invoice: <?php echo e($selectedSale['invoice_status'] ?: 'UNPAID'); ?></span>
                            </div>
                            <div class="stat-card">
                                <h3>Keuntungan Bersih Reseller</h3>
                                <p class="stat-number text-success">+<?php echo formatCurrency((float)$selectedSale['total_reseller_share']); ?></p>
                                <span class="text-muted small">Margin selisih harga jual</span>
                            </div>
                        </div>

                        <h3>Rincian Item Parfum Terjual</h3>
                        <div class="table-responsive mb-4">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Produk</th>
                                        <th>Ukuran</th>
                                        <th>Qty</th>
                                        <th>Harga Jual ke Pembeli</th>
                                        <th>Harga Dasar Owner</th>
                                        <th>Subtotal Omset</th>
                                        <th>Keuntungan Anda</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($selectedSale['items'] as $item): ?>
                                        <tr>
                                            <td><strong><?php echo e($item['product_name']); ?></strong></td>
                                            <td><?php echo e((string)$item['size_ml']); ?> ml</td>
                                            <td><strong><?php echo (int)$item['qty']; ?></strong> pcs</td>
                                            <td><?php echo formatCurrency((float)$item['harga_jual_snapshot']); ?></td>
                                            <td><?php echo formatCurrency((float)$item['harga_dasar_snapshot']); ?></td>
                                            <td><?php echo formatCurrency((float)$item['subtotal_omset']); ?></td>
                                            <td class="text-success font-weight-bold">+<?php echo formatCurrency((float)$item['subtotal_reseller_share']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button type="button" class="btn btn-secondary" data-action="print">🖨️ Cetak Struk Penjualan</button>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    function calculateSaleEstimates(select) {
        var opt = select.options[select.selectedIndex];
        var dasar = parseFloat(opt.getAttribute('data-dasar') || 0);
        var jual = parseFloat(opt.getAttribute('data-jual') || 0);
        var stok = parseInt(opt.getAttribute('data-stok') || 0, 10);
        var qty = parseInt(document.getElementById('saleQty').value || 1, 10);

        if (qty < 1) qty = 1;

        var omset = jual * qty;
        var owner = dasar * qty;
        var profit = (jual - dasar) * qty;

        document.getElementById('prevOmset').innerText = 'Rp ' + Number(omset).toLocaleString('id-ID');
        document.getElementById('prevOwner').innerText = 'Rp ' + Number(owner).toLocaleString('id-ID');
        document.getElementById('prevProfit').innerText = '+Rp ' + Number(profit).toLocaleString('id-ID');

        var btn = document.getElementById('btnSubmitSale');
        if (stok < qty) {
            btn.disabled = true;
            btn.innerText = 'Stok Tidak Cukup (Tersedia: ' + stok + ')';
        } else {
            btn.disabled = false;
            btn.innerText = '🛍️ Catat Penjualan & Potong Stok';
        }
    }
    
// Delegated wiring (Tahap 6 CSP hardening)
var saleSelect = document.getElementById('saleProductId');
var saleQtyInput = document.getElementById('saleQty');
if (saleSelect) {
    saleSelect.addEventListener('change', function() { calculateSaleEstimates(saleSelect); });
    saleQtyInput.addEventListener('input', function() { calculateSaleEstimates(saleSelect); });
    calculateSaleEstimates(saleSelect);
}
</script>
</body>
</html>
