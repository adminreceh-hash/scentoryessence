<?php
require_once 'config/config.php';
requireRole(['admin', 'kasir']);

$database = new Database();
$db = $database->getConnection();

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');
$user_id = $_SESSION['user_id'] ?? null;

$channels = ['Offline Store', 'WhatsApp / DM', 'Shopee', 'Tokopedia', 'TikTok Shop', 'B2B / Reseller', 'Event / Pop-up'];
$statuses = ['paid' => 'Selesai / Lunas', 'pending' => 'Pending', 'cancelled' => 'Dibatalkan'];

$message = '';
$message_type = '';

// Handle Status Change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    $order_id = (int)($_POST['order_id'] ?? 0);
    $new_status = sanitizeInput($_POST['status'] ?? '');

    if ($order_id > 0 && array_key_exists($new_status, $statuses)) {
        try {
        // Fetch current order
        $stmtCur = $db->prepare("SELECT * FROM sales_orders WHERE id = :id FOR UPDATE");
        $db->beginTransaction();
        $stmtCur->execute([':id' => $order_id]);
        $order = $stmtCur->fetch(PDO::FETCH_ASSOC);

        if ($order && $order['status'] !== $new_status) {
            $old_status = $order['status'];

            // Fetch order items
            $stmtItems = $db->prepare("SELECT product_id, qty FROM sales_items WHERE order_id = :oid");
            $stmtItems->execute([':oid' => $order_id]);
            $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

            // If changing TO cancelled from paid/pending -> return stock
            if ($new_status === 'cancelled' && $old_status !== 'cancelled') {
                $returnStmt = $db->prepare("UPDATE products SET stock = stock + :qty WHERE id = :pid");
                foreach ($items as $it) {
                    $returnStmt->execute([':qty' => $it['qty'], ':pid' => $it['product_id']]);
                    recordStockMovement($db, 'product', (int) $it['product_id'], (float) $it['qty'], 'pcs', 'sale_cancellation', $order_id, 'Stok dikembalikan dari pembatalan');
                }
            } 
            // If changing FROM cancelled to paid/pending -> re-deduct stock
            elseif ($old_status === 'cancelled' && $new_status !== 'cancelled') {
                $deductStmt = $db->prepare("UPDATE products SET stock = stock - :qty WHERE id = :pid AND stock >= :qty");
                foreach ($items as $it) {
                    $deductStmt->execute([':qty' => $it['qty'], ':pid' => $it['product_id']]);
                    if ($deductStmt->rowCount() !== 1) {
                        throw new RuntimeException('Stok tidak cukup untuk mengaktifkan kembali pesanan.');
                    }
                    recordStockMovement($db, 'product', (int) $it['product_id'], -(float) $it['qty'], 'pcs', 'sale_reactivation', $order_id, 'Stok dikurangi saat pesanan diaktifkan kembali');
                }
            }

            $updateStmt = $db->prepare("UPDATE sales_orders SET status = :status WHERE id = :id");
            $updateStmt->execute([':status' => $new_status, ':id' => $order_id]);
            $db->commit();

            logAction('Ubah Status Order', "Order {$order['order_no']}: {$old_status} -> {$new_status}", $db);
            $message = "Status order {$order['order_no']} berhasil diubah menjadi {$statuses[$new_status]}!";
            $message_type = 'success';
        } else {
            $db->rollBack();
        }
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Order status update failed: ' . $e->getMessage());
            $message = 'Status pesanan tidak dapat diperbarui.';
            $message_type = 'error';
        }
    }
}

// Handle New Order Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_order') {
    $channel = sanitizeInput($_POST['channel'] ?? 'Offline Store');
    $status = sanitizeInput($_POST['status'] ?? 'paid');
    $customer = sanitizeInput($_POST['customer'] ?? 'Pelanggan Umum');
    $catatan = sanitizeInput($_POST['catatan'] ?? '');
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];

    if (!in_array($channel, $channels, true) || !array_key_exists($status, $statuses)) {
        $message = 'Channel atau status pesanan tidak valid.';
        $message_type = 'error';
    } elseif (empty($product_ids) || count($product_ids) === 0 || count($product_ids) !== count($quantities)) {
        $message = 'Tambahkan minimal satu produk ke dalam pesanan!';
        $message_type = 'error';
    } else {
        $validItems = [];
        for ($i = 0; $i < count($product_ids); $i++) {
            $pid = (int)$product_ids[$i];
            $qty = isset($quantities[$i]) ? (int)$quantities[$i] : 0;
            if ($pid > 0 && $qty > 0) {
                $validItems[$pid] = ($validItems[$pid] ?? 0) + $qty;
            }
        }

        $validItems = array_map(
            static fn (int $productId, int $qty): array => ['product_id' => $productId, 'qty' => $qty],
            array_keys($validItems),
            array_values($validItems)
        );

        if (empty($validItems)) {
            $message = 'Jumlah produk yang dipesan harus lebih dari 0!';
            $message_type = 'error';
        } else {
            try {
                $db->beginTransaction();

                // Validate stock sufficiency for every product
                $totalOrderPrice = 0;
                $itemDetails = [];

                foreach ($validItems as $vi) {
                    $stmtProd = $db->prepare("SELECT id, name, stock, harga_jual FROM products WHERE id = :id FOR UPDATE");
                    $stmtProd->execute([':id' => $vi['product_id']]);
                    $p = $stmtProd->fetch(PDO::FETCH_ASSOC);

                    if (!$p) {
                        throw new Exception("Produk tidak ditemukan!");
                    }

                    if ($status !== 'cancelled' && (int)$p['stock'] < $vi['qty']) {
                        throw new Exception("Stok produk '{$p['name']}' tidak cukup! Tersedia: {$p['stock']}, Dibutuhkan: {$vi['qty']}");
                    }

                    $subtotal = (float)$p['harga_jual'] * $vi['qty'];
                    $totalOrderPrice += $subtotal;
                    $itemDetails[] = [
                        'product_id' => $p['id'],
                        'name' => $p['name'],
                        'qty' => $vi['qty'],
                        'price' => (float)$p['harga_jual'],
                        'subtotal' => $subtotal
                    ];
                }

                // Generate order number
                $orderNo = 'SE-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -4));

                // Insert sales_orders
                $orderStmt = $db->prepare("INSERT INTO sales_orders (order_no, channel, status, customer, total_harga, catatan, user_id) 
                    VALUES (:no, :channel, :status, :cust, :total, :catatan, :uid)");
                $orderStmt->execute([
                    ':no' => $orderNo,
                    ':channel' => $channel,
                    ':status' => $status,
                    ':cust' => $customer ?: 'Pelanggan Umum',
                    ':total' => $totalOrderPrice,
                    ':catatan' => $catatan,
                    ':uid' => $user_id
                ]);
                $orderId = (int)$db->lastInsertId();

                // Insert sales_items and deduct stock if not cancelled
                $itemInsertStmt = $db->prepare("INSERT INTO sales_items (order_id, product_id, qty, harga_satuan, subtotal) 
                    VALUES (:oid, :pid, :qty, :harga, :sub)");
                $deductStockStmt = $db->prepare("UPDATE products SET stock = stock - :qty WHERE id = :pid AND stock >= :qty");

                foreach ($itemDetails as $it) {
                    $itemInsertStmt->execute([
                        ':oid' => $orderId,
                        ':pid' => $it['product_id'],
                        ':qty' => $it['qty'],
                        ':harga' => $it['price'],
                        ':sub' => $it['subtotal']
                    ]);

                    if ($status !== 'cancelled') {
                        $deductStockStmt->execute([':qty' => $it['qty'], ':pid' => $it['product_id']]);
                        if ($deductStockStmt->rowCount() !== 1) {
                            throw new RuntimeException('Stok berubah sebelum pesanan selesai diproses.');
                        }
                        recordStockMovement($db, 'product', (int) $it['product_id'], -(float) $it['qty'], 'pcs', 'sale', $orderId, 'Penjualan ' . $orderNo);
                    }
                }

                $db->commit();
                logAction('Order Baru', "Order {$orderNo} ({$channel}) - " . formatCurrency($totalOrderPrice), $db);
                $message = "Order penjualan {$orderNo} berhasil diproses! Total: " . formatCurrency($totalOrderPrice);
                $message_type = 'success';
            } catch (Exception $e) {
                $db->rollBack();
            error_log('Sales order creation failed: ' . $e->getMessage());
            $message = 'Pesanan tidak dapat diproses. Tidak ada perubahan stok yang disimpan.';
                $message_type = 'error';
            }
        }
    }
}

// Fetch all available products with stock for selection
$stmtProds = $db->query("SELECT id, name, size_ml, stock, harga_jual FROM products WHERE stock > 0 ORDER BY name ASC");
$availableProducts = $stmtProds->fetchAll(PDO::FETCH_ASSOC);

// Also fetch all products for dropdown even if stock is 0
$stmtAllP = $db->query("SELECT id, name, size_ml, stock, harga_jual FROM products ORDER BY name ASC");
$allProducts = $stmtAllP->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent sales orders with items
$filterChannel = sanitizeInput($_GET['channel'] ?? '');
$filterStatus = sanitizeInput($_GET['status'] ?? '');
$searchOrder = sanitizeInput($_GET['search'] ?? '');

$sql = "SELECT o.*, u.nama_lengkap as kasir_name, COUNT(si.id) as item_count 
    FROM sales_orders o 
    LEFT JOIN users u ON o.user_id = u.id 
    LEFT JOIN sales_items si ON o.id = si.order_id 
    WHERE 1=1";
$params = [];

if (!empty($filterChannel)) {
    $sql .= " AND o.channel = :channel";
    $params[':channel'] = $filterChannel;
}
if (!empty($filterStatus)) {
    $sql .= " AND o.status = :status";
    $params[':status'] = $filterStatus;
}
if (!empty($searchOrder)) {
    $sql .= " AND (o.order_no LIKE :s OR o.customer LIKE :s)";
    $params[':s'] = '%' . $searchOrder . '%';
}
$sql .= " GROUP BY o.id ORDER BY o.created_at DESC LIMIT 50";

$stmtOrders = $db->prepare($sql);
$stmtOrders->execute($params);
$orders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

// Fetch items for all listed orders
$orderItemsMap = [];
if (!empty($orders)) {
    $orderIds = array_column($orders, 'id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmtItems = $db->prepare("SELECT si.*, p.name as product_name, p.size_ml 
        FROM sales_items si 
        JOIN products p ON si.product_id = p.id 
        WHERE si.order_id IN ($placeholders)");
    $stmtItems->execute($orderIds);
    while ($it = $stmtItems->fetch(PDO::FETCH_ASSOC)) {
        $orderItemsMap[$it['order_id']][] = $it;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penjualan & Kasir POS — <?php echo APP_NAME; ?></title>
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
                        <h1>Penjualan & Kasir POS</h1>
                        <p>Pencatatan order penjualan parfum multi-channel dan struk kasir</p>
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

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 360px), 1fr)); gap: 24px; margin-bottom: 24px;">
                    <!-- Form Order Baru -->
                    <div class="card">
                        <div class="card-top-bar">
                            <h3 class="table-title"><i>🛒</i> Buat Order Penjualan Baru</h3>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="penjualan.php" id="orderForm">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="create_order">

                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="orderChannel">Saluran Penjualan (Channel) *</label>
                                        <select id="orderChannel" name="channel" required>
                                            <?php foreach ($channels as $c): ?>
                                                <option value="<?php echo $c; ?>"><?php echo $c; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-group">
                                        <label for="orderStatus">Status Order *</label>
                                        <select id="orderStatus" name="status" required>
                                            <option value="paid">Selesai / Lunas (Potong Stok)</option>
                                            <option value="pending">Pending</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="orderCustomer">Nama Pelanggan / Customer</label>
                                    <input type="text" id="orderCustomer" name="customer" placeholder="Nama pelanggan atau username marketplace">
                                </div>

                                <div style="margin-top: 16px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center;">
                                    <label style="font-size: 13px; font-weight: 700; color: var(--text-primary); margin: 0;">Item Produk Parfum *</label>
                                    <button type="button" class="btn btn-secondary btn-sm" data-action="add-row">+ Tambah Produk</button>
                                </div>

                                <div id="orderItemsContainer" style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 16px;">
                                    <!-- Dynamic Rows -->
                                </div>

                                <div style="background: #121212; border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px 18px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
                                    <span style="font-size: 14px; font-weight: 600; color: var(--text-secondary);">Total Tagihan:</span>
                                    <span id="grandTotalText" style="font-size: 20px; font-weight: 700; color: var(--primary-accent);">Rp 0</span>
                                </div>

                                <button type="submit" class="btn btn-primary btn-full" id="btnSubmitOrder">
                                    Proses Transaksi & Simpan Order
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Riwayat & Transaksi Order -->
                    <div class="card">
                        <div class="card-top-bar" style="gap: 12px; flex-wrap: wrap;">
                            <h3 class="table-title"><i>📜</i> Riwayat Pesanan Penjualan</h3>
                            <form method="GET" action="penjualan.php" style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <select name="channel" data-autosubmit style="padding: 6px 10px; font-size: 12px; width: auto;">
                                    <option value="">Semua Saluran</option>
                                    <?php foreach ($channels as $c): ?>
                                        <option value="<?php echo $c; ?>" <?php echo ($filterChannel === $c) ? 'selected' : ''; ?>><?php echo $c; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="status" data-autosubmit style="padding: 6px 10px; font-size: 12px; width: auto;">
                                    <option value="">Semua Status</option>
                                    <?php foreach ($statuses as $sv => $sl): ?>
                                        <option value="<?php echo $sv; ?>" <?php echo ($filterStatus === $sv) ? 'selected' : ''; ?>><?php echo $sl; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                        <div class="table-responsive" style="max-height: 580px; overflow-y: auto;">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>No. Order</th>
                                        <th>Saluran & Customer</th>
                                        <th>Rincian Produk</th>
                                        <th style="text-align: right;">Total</th>
                                        <th>Status</th>
                                        <th style="text-align: right;">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($orders)): ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 40px;">
                                            Belum ada transaksi penjualan yang tercatat.
                                        </td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($orders as $o): 
                                        $items = $orderItemsMap[$o['id']] ?? [];
                                        $statusClass = ($o['status'] === 'paid') ? 'safe' : (($o['status'] === 'pending') ? 'low' : 'critical');
                                    ?>
                                    <tr>
                                        <td>
                                            <div style="font-weight: 700; color: var(--text-primary); font-family: monospace;">
                                                <?php echo htmlspecialchars($o['order_no']); ?>
                                            </div>
                                            <div style="font-size: 11px; color: var(--text-muted); margin-top: 2px;">
                                                <?php echo date('d M Y, H:i', strtotime($o['created_at'])); ?>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge badge-info" style="font-size: 10px; padding: 2px 6px;">
                                                <?php echo htmlspecialchars($o['channel']); ?>
                                            </span>
                                            <div style="font-size: 12px; font-weight: 600; color: var(--text-primary); margin-top: 4px;">
                                                <?php echo htmlspecialchars($o['customer']); ?>
                                            </div>
                                        </td>
                                        <td style="font-size: 12px;">
                                            <ul style="list-style: none; padding: 0; margin: 0;">
                                                <?php foreach ($items as $it): ?>
                                                    <li style="color: var(--text-secondary);">
                                                        <?php echo $it['qty']; ?>x <?php echo htmlspecialchars($it['product_name']); ?>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                        <td style="text-align: right; font-weight: 700; color: var(--primary-accent);">
                                            <?php echo formatCurrency($o['total_harga']); ?>
                                        </td>
                                        <td>
                                            <span class="stock-status-pill <?php echo $statusClass; ?>">
                                                <span class="stock-dot"></span>
                                                <?php echo $statuses[$o['status']] ?? $o['status']; ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right;">
                                            <div style="display: inline-flex; gap: 4px; align-items: center;">
                                                <a href="struk.php?id=<?php echo $o['id']; ?>" target="_blank" class="btn btn-secondary btn-sm" title="Cetak Struk">
                                                    🖨️ Struk
                                                </a>
                                                <form method="POST" action="penjualan.php" style="display: inline;">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="action" value="update_status">
                                                    <input type="hidden" name="order_id" value="<?php echo $o['id']; ?>">
                                                    <select name="status" data-autosubmit style="padding: 4px 8px; font-size: 11px; width: auto; background: #1a1a1a;">
                                                        <?php foreach ($statuses as $sv => $sl): ?>
                                                            <option value="<?php echo $sv; ?>" <?php echo ($o['status'] === $sv) ? 'selected' : ''; ?>>
                                                                Ubah: <?php echo $sl; ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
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

            </div>
        </main>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    const allProducts = <?php echo json_encode($allProducts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const container = document.getElementById('orderItemsContainer');

    document.querySelectorAll('[data-action="add-row"]').forEach(function(btn) {
        btn.addEventListener('click', function() { addProductItemRow(); });
    });

    function createProductRow(selectedPid = '', qty = 1) {
        const row = document.createElement('div');
        row.className = 'order-item-row';
        row.style.display = 'grid';
        row.style.gridTemplateColumns = '1fr 90px 40px';
        row.style.gap = '8px';
        row.style.alignItems = 'center';

        let options = '<option value="">Pilih Produk Parfum...</option>';
        allProducts.forEach(p => {
            const sel = (String(p.id) === String(selectedPid)) ? 'selected' : '';
            const stockColor = (p.stock > 0) ? `(Stok: ${p.stock})` : '(HABIS)';
            options += `<option value="${p.id}" data-price="${p.harga_jual}" data-stock="${p.stock}" ${sel}>${p.name} - Rp ${Number(p.harga_jual).toLocaleString('id-ID')} ${stockColor}</option>`;
        });

        row.innerHTML = `
            <select name="product_id[]" required class="row-product" style="width: 100%;">
                ${options}
            </select>
            <input type="number" name="quantity[]" min="1" step="1" required placeholder="Qty" value="${qty}" class="row-qty" style="width: 100%;">
            <button type="button" class="btn btn-danger btn-sm row-remove" style="padding: 8px; justify-content: center;" title="Hapus">✕</button>
        `;
        row.querySelector('.row-product').addEventListener('change', calculateOrderTotal);
        row.querySelector('.row-qty').addEventListener('input', calculateOrderTotal);
        row.querySelector('.row-remove').addEventListener('click', function() {
            row.remove();
            calculateOrderTotal();
        });
        return row;
    }

    function addProductItemRow(pid = '', qty = 1) {
        container.appendChild(createProductRow(pid, qty));
        calculateOrderTotal();
    }

    function calculateOrderTotal() {
        let total = 0;
        const rows = container.querySelectorAll('.order-item-row');
        rows.forEach(r => {
            const sel = r.querySelector('select');
            const qtyInput = r.querySelector('input[type="number"]');
            if (sel && sel.selectedOptions[0]) {
                const price = parseFloat(sel.selectedOptions[0].dataset.price) || 0;
                const qty = parseInt(qtyInput.value) || 0;
                total += (price * qty);
            }
        });
        document.getElementById('grandTotalText').textContent = 'Rp ' + total.toLocaleString('id-ID');
    }

    // Initialize with 1 product row
    document.addEventListener('DOMContentLoaded', function() {
        addProductItemRow();
    });
    </script>
</body>
</html>
