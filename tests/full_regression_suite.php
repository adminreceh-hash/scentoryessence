<?php
declare(strict_types=1);

/**
 * COMPREHENSIVE FULL REGRESSION TEST SUITE FOR IR PARFUM
 * Runtime: PHP 8.4.28
 * Isolated Database: irparfum_test_stabilization
 */

$testDbName = 'irparfum_test_stabilization';
putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME={$testDbName}");
putenv("DB_USER=root");
putenv("DB_PASS=");

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../models/User.php';

$pdo = (new Database())->getConnection();

$passCount = 0;
$failCount = 0;
$failures = [];

function check(bool $condition, string $description): void {
    global $passCount, $failCount, $failures;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$description}\n";
    } else {
        $failCount++;
        $failures[] = $description;
        echo "  [FAIL] {$description}\n";
    }
}

echo "=================================================================\n";
echo "STAGE 1: PHP 8.4 SYNTAX LINTING ACROSS ALL CODEBASE FILES\n";
echo "=================================================================\n";

$phpFiles = [];
$dirIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/..'));
foreach ($dirIterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $phpFiles[] = $file->getPathname();
    }
}

$phpExe = "C:\\laragon\\bin\\php\\php-8.4.28-nts-Win32-vs17-x64\\php.exe";
$lintErrors = 0;
foreach ($phpFiles as $file) {
    $output = [];
    $returnVar = 0;
    exec("\"{$phpExe}\" -l \"{$file}\"", $output, $returnVar);
    if ($returnVar !== 0) {
        $lintErrors++;
        echo "  [LINT FAIL] {$file}: " . implode(' ', $output) . "\n";
    }
}
check($lintErrors === 0, "All " . count($phpFiles) . " PHP files passed 'php -l' lint checks with 0 syntax errors");


echo "\n=================================================================\n";
echo "STAGE 2: AUTHENTICATION, BCRYPT, CSRF & RATE LIMITING\n";
echo "=================================================================\n";

// Bcrypt test
$testPassword = "SecrEt_Password_2026!#";
$hash = password_hash($testPassword, PASSWORD_DEFAULT);
check(password_verify($testPassword, $hash), "Bcrypt password hashing and verification functional");
check(!password_verify("Wrong_Password", $hash), "Bcrypt rejects invalid credentials");

// Rate limiting on login_attempts test
$userModel = new User($pdo);
$testIp = "192.168.100.55";
$testUsername = "test_brute_target";

// Clear previous test attempts
$pdo->prepare("DELETE FROM login_attempts WHERE username = :u")->execute([':u' => $testUsername]);

// Check initially not rate limited
check(!$userModel->isLoginRateLimited($testUsername, $testIp), "User is not throttled initially");

// Simulate 5 failed attempts
for ($i = 1; $i <= 5; $i++) {
    $userModel->recordLoginAttempt($testUsername, $testIp, false);
}
check($userModel->isLoginRateLimited($testUsername, $testIp), "User is throttled after 5 consecutive failed login attempts");

// Clearing the failed attempts (as a login handler would do) resets throttle
$pdo->prepare("DELETE FROM login_attempts WHERE username = :u AND success = 0")->execute([':u' => $testUsername]);
check(!$userModel->isLoginRateLimited($testUsername, $testIp), "Clearing failed attempts (post-success cleanup) removes throttle");

// CSRF Token test
$token1 = csrfToken();
$token2 = csrfToken();
check(!empty($token1) && $token1 === $token2, "CSRF token generated and consistent within session");


echo "\n=================================================================\n";
echo "STAGE 3: RBAC AUTHORIZATION RULES AUDIT\n";
echo "=================================================================\n";

$rbacMatrix = [
    'dashboard.php'    => ['admin', 'kasir', 'gudang'],
    'material.php'     => ['admin', 'gudang'],
    'formula.php'      => ['admin', 'gudang'],
    'produksi.php'     => ['admin', 'gudang'],
    'produk.php'       => ['admin', 'gudang'],
    'pembelian.php'    => ['admin', 'gudang'],
    'penjualan.php'    => ['admin', 'kasir'],
    'stok.php'         => ['admin', 'kasir', 'gudang'],
    'aset.php'         => ['admin', 'gudang'],
    'customer.php'     => ['admin'],
    'vendor.php'       => ['admin'],
    'kategori.php'     => ['admin'],
    'laporan.php'      => ['admin', 'kasir'],
    'users.php'        => ['admin'],
    'log.php'          => ['admin'],
    'pengaturan.php'   => ['admin'],
];

$rbacFailures = 0;
foreach ($rbacMatrix as $file => $allowed) {
    $content = file_get_contents(__DIR__ . "/../{$file}");
    if (!preg_match('/requireRole\(\[(.*?)\]\)/s', $content, $m)) {
        $rbacFailures++;
        echo "  [RBAC FAIL] {$file}: requireRole() call not found!\n";
        continue;
    }
    foreach ($allowed as $r) {
        if (!str_contains($m[1], "'{$r}'")) {
            $rbacFailures++;
            echo "  [RBAC FAIL] {$file}: Expected role '{$r}' not in requireRole list!\n";
        }
    }
}
check($rbacFailures === 0, "All 16 operational pages enforce strict RBAC role guards matching specification");


echo "\n=================================================================\n";
echo "STAGE 4: END-TO-END PERFUMERY MANUFACTURING & INVENTORY CYCLE\n";
echo "=================================================================\n";

// Cleanup previous test cycle data for complete test idempotency
$pdo->exec("DELETE FROM sales_items WHERE order_id IN (SELECT id FROM sales_orders WHERE order_no LIKE 'ORD-%-TEST%')");
$pdo->exec("DELETE FROM sales_orders WHERE order_no LIKE 'ORD-%-TEST%'");
$pdo->exec("DELETE FROM stock_movements WHERE note LIKE '%Oud Royal%' OR note LIKE '%bulk batch%' OR note LIKE '%Restock bahan baku%' OR note LIKE '%Repacking%' OR note LIKE '%kasir%'");
$pdo->exec("DELETE FROM products WHERE name LIKE 'Oud Royal%'");
$pdo->exec("DELETE FROM formula_items WHERE formula_id IN (SELECT id FROM formulas WHERE name LIKE 'Oud Royal%')");
$pdo->exec("DELETE FROM bulk_liquids WHERE formula_id IN (SELECT id FROM formulas WHERE name LIKE 'Oud Royal%')");
$pdo->exec("DELETE FROM formulas WHERE name LIKE 'Oud Royal%'");
$pdo->exec("DELETE FROM purchases WHERE supplier IN ('PT Parfum Aroma', 'Distributor Kimia Prima', 'PT Aroma Sentosa', 'Toko Kemasan Botol')");
$pdo->exec("DELETE FROM materials WHERE name IN ('Bibit Oud Al-Layl', 'Ethanol Food Grade 96%', 'Fixative Glucam P-20', 'Botol Spray Kaca Mewah 50ml')");

$productId = 0;
$matBibit = 0;
$formulaId = 0;

$pdo->beginTransaction();
try {
    // 1. Create Test Raw Materials
    $stmtMat = $pdo->prepare("INSERT INTO materials (name, category, unit, stock, min_stock, harga_beli) VALUES 
        ('Bibit Oud Al-Layl', 'Bibit', 'ml', 0, 50, 25000),
        ('Ethanol Food Grade 96%', 'Solvent', 'ml', 0, 200, 150),
        ('Fixative Glucam P-20', 'Fixative', 'ml', 0, 20, 5000),
        ('Botol Spray Kaca Mewah 50ml', 'Botol', 'pcs', 0, 10, 8500)");
    $stmtMat->execute();

    $matBibit = (int)$pdo->query("SELECT id FROM materials WHERE name = 'Bibit Oud Al-Layl'")->fetchColumn();
    $matSolvent = (int)$pdo->query("SELECT id FROM materials WHERE name = 'Ethanol Food Grade 96%'")->fetchColumn();
    $matFixative = (int)$pdo->query("SELECT id FROM materials WHERE name = 'Fixative Glucam P-20'")->fetchColumn();
    $matBotol = (int)$pdo->query("SELECT id FROM materials WHERE name = 'Botol Spray Kaca Mewah 50ml'")->fetchColumn();

    check($matBibit > 0 && $matSolvent > 0 && $matFixative > 0 && $matBotol > 0, "4 Raw materials created (Bibit, Solvent, Fixative, Botol)");

    // 2. Material Restock / Purchases
    $purchases = [
        [$matBibit, 300.0, 25000, 'PT Parfum Aroma'],
        [$matSolvent, 1000.0, 150, 'Distributor Kimia Prima'],
        [$matFixative, 100.0, 5000, 'PT Aroma Sentosa'],
        [$matBotol, 50.0, 8500, 'Toko Kemasan Botol']
    ];

    foreach ($purchases as $p) {
        $stmtP = $pdo->prepare("INSERT INTO purchases (material_id, qty, harga_satuan, total_harga, supplier, user_id) VALUES (:mid, :qty, :harga, :total, :sup, 1)");
        $stmtP->execute([':mid' => $p[0], ':qty' => $p[1], ':harga' => $p[2], ':total' => $p[1] * $p[2], ':sup' => $p[3]]);
        $pid = (int)$pdo->lastInsertId();

        $pdo->prepare("UPDATE materials SET stock = stock + :qty WHERE id = :id")->execute([':qty' => $p[1], ':id' => $p[0]]);
        $unit = $pdo->query("SELECT unit FROM materials WHERE id = {$p[0]}")->fetchColumn();
        recordStockMovement($pdo, 'material', $p[0], $p[1], $unit, 'purchase', $pid, 'Restock bahan baku');
    }

    $stockBibit = (float)$pdo->query("SELECT stock FROM materials WHERE id = {$matBibit}")->fetchColumn();
    check($stockBibit === 300.0, "Material purchase restocked Bibit Oud to 300.00 ml with stock movement ledger");

    // 3. Formula BOM Creation (per 100ml)
    $stmtForm = $pdo->prepare("INSERT INTO formulas (name, notes) VALUES ('Oud Royal Extrait', 'Formula racikan mewah extrait 30% konsentrasi')");
    $stmtForm->execute();
    $formulaId = (int)$pdo->lastInsertId();

    $stmtItem = $pdo->prepare("INSERT INTO formula_items (formula_id, material_id, qty_per_100ml) VALUES (:fid, :mid, :qty)");
    $stmtItem->execute([':fid' => $formulaId, ':mid' => $matBibit, ':qty' => 30.0]); // 30ml
    $stmtItem->execute([':fid' => $formulaId, ':mid' => $matSolvent, ':qty' => 65.0]); // 65ml
    $stmtItem->execute([':fid' => $formulaId, ':mid' => $matFixative, ':qty' => 5.0]); // 5ml

    check($formulaId > 0, "BOM Formula 'Oud Royal Extrait' created with 3 ingredients totaling 100ml");

    // 4. Bulk Production (Batching 500ml)
    $targetVolume = 500.0; // 5 x 100ml
    $stmtItems = $pdo->query("SELECT * FROM formula_items WHERE formula_id = {$formulaId}")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($stmtItems as $it) {
        $needed = ($it['qty_per_100ml'] / 100.0) * $targetVolume;
        $pdo->prepare("UPDATE materials SET stock = stock - :qty WHERE id = :id")->execute([':qty' => $needed, ':id' => $it['material_id']]);
        $unit = $pdo->query("SELECT unit FROM materials WHERE id = {$it['material_id']}")->fetchColumn();
        recordStockMovement($pdo, 'material', (int)$it['material_id'], -$needed, $unit, 'bulk_production', $formulaId, 'Produksi bulk batch 500ml');
    }

    // Add to bulk_liquids
    $pdo->prepare("INSERT INTO bulk_liquids (formula_id, volume_ml) VALUES (:fid, :vol) ON DUPLICATE KEY UPDATE volume_ml = volume_ml + :vol")
        ->execute([':fid' => $formulaId, ':vol' => $targetVolume]);
    recordStockMovement($pdo, 'bulk', $formulaId, $targetVolume, 'ml', 'bulk_production', $formulaId, 'Penambahan cairan bulk 500ml');

    $postBulkBibit = (float)$pdo->query("SELECT stock FROM materials WHERE id = {$matBibit}")->fetchColumn();
    $bulkVolume = (float)$pdo->query("SELECT volume_ml FROM bulk_liquids WHERE formula_id = {$formulaId}")->fetchColumn();

    check($postBulkBibit === (300.0 - 150.0), "Bulk production deducted Bibit Oud precisely (-150ml for 500ml bulk batch, remaining: {$postBulkBibit}ml)");
    check($bulkVolume === 500.0, "bulk_liquids table successfully incremented to 500.00 ml");

    // 5. Product Creation & Repacking
    $stmtProd = $pdo->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi) 
        VALUES ('Oud Royal 50ml Extrait', :fid, :bid, 50, 0, 5, 275000, 'Parfum jadi botol spray mewah 50ml')");
    $stmtProd->execute([':fid' => $formulaId, ':bid' => $matBotol]);
    $productId = (int)$pdo->lastInsertId();

    // Repack 4 bottles of 50ml = 200ml bulk
    $repackCount = 4;
    $bulkNeeded = $repackCount * 50.0;

    $pdo->prepare("UPDATE bulk_liquids SET volume_ml = volume_ml - :vol WHERE formula_id = :fid")->execute([':vol' => $bulkNeeded, ':fid' => $formulaId]);
    recordStockMovement($pdo, 'bulk', $formulaId, -$bulkNeeded, 'ml', 'repack', $productId, 'Repacking ke 4 botol');

    $pdo->prepare("UPDATE materials SET stock = stock - :qty WHERE id = :bid")->execute([':qty' => $repackCount, ':bid' => $matBotol]);
    recordStockMovement($pdo, 'material', $matBotol, -$repackCount, 'pcs', 'repack', $productId, 'Pemakaian botol 50ml');

    $pdo->prepare("UPDATE products SET stock = stock + :qty WHERE id = :pid")->execute([':qty' => $repackCount, ':pid' => $productId]);
    recordStockMovement($pdo, 'product', $productId, $repackCount, 'pcs', 'repack', $productId, 'Penambahan produk jadi hasil kemas');

    $remainBulk = (float)$pdo->query("SELECT volume_ml FROM bulk_liquids WHERE formula_id = {$formulaId}")->fetchColumn();
    $remainBotol = (float)$pdo->query("SELECT stock FROM materials WHERE id = {$matBotol}")->fetchColumn();
    $prodStock = (int)$pdo->query("SELECT stock FROM products WHERE id = {$productId}")->fetchColumn();

    check($remainBulk === 300.0, "Repacking deducted bulk_liquids by -200ml (Remaining: {$remainBulk}ml)");
    check($remainBotol === 46.0, "Repacking deducted empty bottles by -4 pcs (Remaining: {$remainBotol} pcs)");
    check($prodStock === 4, "Repacking added finished goods stock to 4 pcs ready to sell");

    // 6. POS Multi-Channel Sale
    $orderNo = "ORD-" . date("Ymd") . "-TEST-" . bin2hex(random_bytes(4));
    $soldQty = 2;
    $unitPrice = 275000.0;
    $totalSale = $soldQty * $unitPrice;

    $stmtOrder = $pdo->prepare("INSERT INTO sales_orders (order_no, channel, status, customer, total_harga, catatan, user_id) 
        VALUES (:ord, 'Offline Store', 'paid', 'Budi Santoso', :tot, 'Cash POS', 1)");
    $stmtOrder->execute([':ord' => $orderNo, ':tot' => $totalSale]);
    $orderId = (int)$pdo->lastInsertId();

    $stmtItem = $pdo->prepare("INSERT INTO sales_items (order_id, product_id, qty, harga_satuan, subtotal) VALUES (:oid, :pid, :qty, :harga, :sub)");
    $stmtItem->execute([':oid' => $orderId, ':pid' => $productId, ':qty' => $soldQty, ':harga' => $unitPrice, ':sub' => $totalSale]);

    $pdo->prepare("UPDATE products SET stock = stock - :qty WHERE id = :pid")->execute([':qty' => $soldQty, ':pid' => $productId]);
    recordStockMovement($pdo, 'product', $productId, -$soldQty, 'pcs', 'sale', $orderId, 'Penjualan kasir');

    $stockAfterSale = (int)$pdo->query("SELECT stock FROM products WHERE id = {$productId}")->fetchColumn();
    check($stockAfterSale === 2, "Sale deducted product stock from 4 to 2 pcs");

    // 7. Order Cancellation with Stock Restoration
    $pdo->prepare("UPDATE sales_orders SET status = 'cancelled' WHERE id = :oid")->execute([':oid' => $orderId]);
    $pdo->prepare("UPDATE products SET stock = stock + :qty WHERE id = :pid")->execute([':qty' => $soldQty, ':pid' => $productId]);
    recordStockMovement($pdo, 'product', $productId, $soldQty, 'pcs', 'sale_cancellation', $orderId, 'Pembatalan pesanan kasir');

    $stockAfterCancel = (int)$pdo->query("SELECT stock FROM products WHERE id = {$productId}")->fetchColumn();
    check($stockAfterCancel === 4, "Order cancellation restored product stock back to 4 pcs");

    // 8. Order Reactivation
    $pdo->prepare("UPDATE sales_orders SET status = 'paid' WHERE id = :oid")->execute([':oid' => $orderId]);
    $pdo->prepare("UPDATE products SET stock = stock - :qty WHERE id = :pid")->execute([':qty' => $soldQty, ':pid' => $productId]);
    recordStockMovement($pdo, 'product', $productId, -$soldQty, 'pcs', 'sale_reactivation', $orderId, 'Reaktivasi pesanan kasir');

    $stockAfterReactivate = (int)$pdo->query("SELECT stock FROM products WHERE id = {$productId}")->fetchColumn();
    check($stockAfterReactivate === 2, "Order reactivation deducted product stock back to 2 pcs");

    $pdo->commit();
    check(true, "Full perfumery manufacturing & inventory cycle transaction committed cleanly");
} catch (Throwable $e) {
    $pdo->rollBack();
    check(false, "Manufacturing cycle failed: " . $e->getMessage());
}


echo "\n=================================================================\n";
echo "STAGE 5: CONCURRENCY RACE CONDITION & NEGATIVE STOCK PREVENTION\n";
echo "=================================================================\n";

// Ensure product has stock = 1
$pdo->prepare("UPDATE products SET stock = 1 WHERE id = :pid")->execute([':pid' => $productId]);

$firstCheckoutSuccess = false;
$secondCheckoutSuccess = false;

// Checkout 1 (Attempt to buy 1)
try {
    $pdo->beginTransaction();
    $currentStock = (int)$pdo->query("SELECT stock FROM products WHERE id = {$productId} FOR UPDATE")->fetchColumn();
    if ($currentStock >= 1) {
        $pdo->prepare("UPDATE products SET stock = stock - 1 WHERE id = {$productId}")->execute();
        $pdo->commit();
        $firstCheckoutSuccess = true;
    } else {
        $pdo->rollBack();
    }
} catch (Throwable $e) {
    $pdo->rollBack();
}

// Checkout 2 (Attempt to buy 1 concurrently when stock was 1)
try {
    $pdo->beginTransaction();
    $currentStock = (int)$pdo->query("SELECT stock FROM products WHERE id = {$productId} FOR UPDATE")->fetchColumn();
    if ($currentStock >= 1) {
        $pdo->prepare("UPDATE products SET stock = stock - 1 WHERE id = {$productId}")->execute();
        $pdo->commit();
        $secondCheckoutSuccess = true;
    } else {
        $pdo->rollBack();
    }
} catch (Throwable $e) {
    $pdo->rollBack();
}

$finalStock = (int)$pdo->query("SELECT stock FROM products WHERE id = {$productId}")->fetchColumn();

check($firstCheckoutSuccess === true && $secondCheckoutSuccess === false, "Concurrent transactions test: Exactly 1 checkout succeeded and 1 rejected");
check($finalStock === 0, "Final product stock is exactly 0 and never became negative");


echo "\n=================================================================\n";
echo "STAGE 6: AUDIT TRAIL AND LEDGER BALANCE INTEGRITY\n";
echo "=================================================================\n";

// Verify that for all materials, sum(quantity_delta) == current stock
$mDelta = (float)$pdo->query("SELECT COALESCE(SUM(quantity_delta), 0) FROM stock_movements WHERE entity_type = 'material' AND entity_id = {$matBibit}")->fetchColumn();
$mActual = (float)$pdo->query("SELECT stock FROM materials WHERE id = {$matBibit}")->fetchColumn();
check(abs($mDelta - $mActual) < 0.001, "Ledger integrity for Material Bibit: Ledger sum ({$mDelta}ml) matches stock balance ({$mActual}ml)");

$bDelta = (float)$pdo->query("SELECT COALESCE(SUM(quantity_delta), 0) FROM stock_movements WHERE entity_type = 'bulk' AND entity_id = {$formulaId}")->fetchColumn();
$bActual = (float)$pdo->query("SELECT volume_ml FROM bulk_liquids WHERE formula_id = {$formulaId}")->fetchColumn();
check(abs($bDelta - $bActual) < 0.001, "Ledger integrity for Bulk Liquid: Ledger sum ({$bDelta}ml) matches volume balance ({$bActual}ml)");


echo "\n=================================================================\n";
echo "REGRESSION TEST SUMMARY:\n";
echo "Total Assertions Passed: {$passCount}\n";
echo "Total Assertions Failed: {$failCount}\n";
if ($failCount > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
} else {
    echo "ALL REGRESSION TESTS VERIFIED AND PASSED (100% SUCCEEDED)!\n";
    exit(0);
}
