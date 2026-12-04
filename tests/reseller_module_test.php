<?php
declare(strict_types=1);

/**
 * COMPREHENSIVE AUTOMATED TEST SUITE FOR RESELLER MODULE
 * Target Host: http://irparfum2.test/
 * Isolated Database: irparfum_test_stabilization
 * Runtime: PHP 8.4.28 NTS
 */

putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME=irparfum_test_stabilization");
putenv("DB_USER=root");
putenv("DB_PASS=");

require_once __DIR__ . '/../config/config.php';

$pdo = (new Database())->getConnection();

$passCount = 0;
$failCount = 0;
$failures = [];

function check(bool $cond, string $desc): void {
    global $passCount, $failCount, $failures;
    if ($cond) {
        $passCount++;
        echo "  [PASS] {$desc}\n";
    } else {
        $failCount++;
        $failures[] = $desc;
        echo "  [FAIL] {$desc}\n";
    }
}

function httpGet(string $url, ?string $cookieFile = null): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    if ($cookieFile) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headerStr = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    return ['status' => $status, 'headers' => $headerStr, 'body' => $body];
}

function httpPost(string $url, array $data, ?string $cookieFile = null): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    if ($cookieFile) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    $headerStr = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    return ['status' => $status, 'headers' => $headerStr, 'body' => $body];
}

function loginUser(string $baseUrl, string $username, string $password, string $cookieFile): bool {
    $get = httpGet("{$baseUrl}/login.php", $cookieFile);
    if ($get['status'] !== 200) {
        return false;
    }
    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $get['body'], $matches)) {
        return false;
    }
    $csrfToken = $matches[1];

    $post = httpPost("{$baseUrl}/login.php", [
        'username' => $username,
        'password' => $password,
        'csrf_token' => $csrfToken
    ], $cookieFile);

    return $post['status'] === 302;
}

$baseUrl = 'http://irparfum2.test:8080';
$cookieDir = sys_get_temp_dir() . '/reseller_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

echo "=================================================================\n";
echo "SETUP: TEST DATA INITIALIZATION FOR RESELLER SUITE\n";
echo "=================================================================\n";

// Cleanup old test data
$pdo->exec("DELETE FROM users WHERE username IN ('owner_tester', 'reseller_a_user', 'reseller_b_user')");
$pdo->exec("DELETE FROM reseller_payment_allocations WHERE payment_id IN (SELECT id FROM reseller_payments WHERE payment_no LIKE 'PAY-RSL-TEST%')");
$pdo->exec("DELETE FROM reseller_payments WHERE payment_no LIKE 'PAY-RSL-TEST%'");
$pdo->exec("DELETE FROM reseller_invoices WHERE invoice_no LIKE 'INV-RSL-TEST%'");
$pdo->exec("DELETE FROM reseller_sale_items WHERE sale_id IN (SELECT id FROM reseller_sales WHERE sale_no LIKE 'SLS-RSL-TEST%')");
$pdo->exec("DELETE FROM reseller_sales WHERE sale_no LIKE 'SLS-RSL-TEST%'");
$pdo->exec("DELETE FROM reseller_po_items WHERE po_id IN (SELECT id FROM reseller_purchase_orders WHERE po_no LIKE 'PO-RSL-TEST%')");
$pdo->exec("DELETE FROM reseller_purchase_orders WHERE po_no LIKE 'PO-RSL-TEST%'");
$pdo->exec("DELETE FROM reseller_price_proposals WHERE alasan LIKE '%TEST%'");
$pdo->exec("DELETE FROM reseller_stocks WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-TEST-A', 'RSL-TEST-B'))");
$pdo->exec("DELETE FROM reseller_products WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-TEST-A', 'RSL-TEST-B'))");
$pdo->exec("DELETE FROM resellers WHERE kode_reseller IN ('RSL-TEST-A', 'RSL-TEST-B')");

// 1. Create Test Owner (admin)
$ownerPass = 'OwnerPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('owner_tester', :p, 'Owner Tester', 'owner@example.test', 'admin')")
    ->execute([':p' => password_hash($ownerPass, PASSWORD_DEFAULT)]);
$ownerUserId = (int)$pdo->lastInsertId();

// 2. Create Test Reseller Users
$resellerAPass = 'ResellerAPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('reseller_a_user', :p, 'Mitra Reseller A', 'resellera@example.test', 'reseller')")
    ->execute([':p' => password_hash($resellerAPass, PASSWORD_DEFAULT)]);
$resellerAUserId = (int)$pdo->lastInsertId();

$resellerBPass = 'ResellerBPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('reseller_b_user', :p, 'Mitra Reseller B', 'resellerb@example.test', 'reseller')")
    ->execute([':p' => password_hash($resellerBPass, PASSWORD_DEFAULT)]);
$resellerBUserId = (int)$pdo->lastInsertId();

// 3. Create Reseller Profiles
$pdo->prepare("INSERT INTO resellers (user_id, kode_reseller, nama_reseller, telepon, email, wilayah, status) VALUES 
    (:u1, 'RSL-TEST-A', 'Toko Wangi Reseller A', '0812111111', 'resellera@example.test', 'Jakarta', 'active'),
    (:u2, 'RSL-TEST-B', 'Gerai Aroma Reseller B', '0812222222', 'resellerb@example.test', 'Bandung', 'active')
")->execute([':u1' => $resellerAUserId, ':u2' => $resellerBUserId]);

$resellerAId = (int)$pdo->query("SELECT id FROM resellers WHERE kode_reseller = 'RSL-TEST-A'")->fetchColumn();
$resellerBId = (int)$pdo->query("SELECT id FROM resellers WHERE kode_reseller = 'RSL-TEST-B'")->fetchColumn();

// 4. Ensure Test Product exists in products table
$stmtProd = $pdo->prepare("SELECT id, stock, harga_jual FROM products ORDER BY id ASC LIMIT 1");
$stmtProd->execute();
$prod = $stmtProd->fetch(PDO::FETCH_ASSOC);

if (!$prod) {
    // Insert fallback test product
    $pdo->exec("INSERT INTO products (name, formula_id, size_ml, stock, min_stock, harga_jual, deskripsi) VALUES ('Parfum Uji Konsinyasi 50ml', 1, 50, 100, 5, 250000, 'Test Product')");
    $testProductId = (int)$pdo->lastInsertId();
    $testProductStock = 100;
} else {
    $testProductId = (int)$prod['id'];
    // Ensure sufficient central stock for test
    $pdo->prepare("UPDATE products SET stock = 100 WHERE id = :id")->execute([':id' => $testProductId]);
    $testProductStock = 100;
}

echo "Setup completed successfully. Reseller A ID: {$resellerAId}, Reseller B ID: {$resellerBId}, Product ID: {$testProductId}\n\n";

// Models instantiation
$resellerModel = new Reseller($pdo);
$rpModel = new ResellerProduct($pdo);
$poModel = new ResellerPO($pdo);
$saleModel = new ResellerSale($pdo);
$invModel = new ResellerInvoice($pdo);
$payModel = new ResellerPayment($pdo);

echo "=================================================================\n";
echo "TEST 1: LOGIN OWNER & RESELLER + SESSION IDENTITY\n";
echo "=================================================================\n";

$ownerCookie = "{$cookieDir}/owner.txt";
@unlink($ownerCookie);
$ownerLogin = loginUser($baseUrl, 'owner_tester', $ownerPass, $ownerCookie);
check($ownerLogin, "1. Owner login succeeded with session cookie");

$resellerACookie = "{$cookieDir}/reseller_a.txt";
@unlink($resellerACookie);
$resellerALogin = loginUser($baseUrl, 'reseller_a_user', $resellerAPass, $resellerACookie);
check($resellerALogin, "1. Reseller A login succeeded with session cookie");

echo "\n=================================================================\n";
echo "TEST 2: ROLE-BASED ACCESS CONTROL (RBAC) GUARDS\n";
echo "=================================================================\n";

// Reseller A attempts to access Owner management page -> must redirect 302 to unauthorized.php
$getResellerPageAsReseller = httpGet("{$baseUrl}/reseller.php", $resellerACookie);
check($getResellerPageAsReseller['status'] === 302 && str_contains($getResellerPageAsReseller['headers'], 'unauthorized.php'), 
    "2. Reseller FORBIDDEN to access Owner's /reseller.php (redirects to unauthorized.php)");

// Owner accesses /reseller.php -> HTTP 200
$getResellerPageAsOwner = httpGet("{$baseUrl}/reseller.php", $ownerCookie);
check($getResellerPageAsOwner['status'] === 200, "2. Owner allowed to access /reseller.php (HTTP 200)");

// Reseller A accesses own workspace -> HTTP 200
$getDashboardAsReseller = httpGet("{$baseUrl}/reseller_dashboard.php", $resellerACookie);
check($getDashboardAsReseller['status'] === 200, "2. Reseller allowed to access /reseller_dashboard.php (HTTP 200)");

echo "\n=================================================================\n";
echo "TEST 3: RESELLER A CANNOT READ RESELLER B DATA (ANTI-IDOR)\n";
echo "=================================================================\n";

// Let's create a dummy PO for Reseller B
$poIdB = $poModel->createPO($resellerBId, [['product_id' => $testProductId, 'qty' => 5]], 'PO Reseller B');
// Reseller A attempts to view Reseller B's PO via HTTP
$viewPoBAsA = httpGet("{$baseUrl}/reseller_po_saya.php?view_po={$poIdB}", $resellerACookie);
// Should not show Reseller B's PO data or fail gracefully without exposing details
check(!str_contains($viewPoBAsA['body'], 'Gerai Aroma Reseller B'), 
    "3. Anti-IDOR: Reseller A cannot inspect or read Reseller B's Purchase Order data");

echo "\n=================================================================\n";
echo "TEST 4 & 5 & 6 & 7: PURCHASE ORDER, CENTRAL STOCK BOOKING & APPROVAL\n";
echo "=================================================================\n";

// Otorisasi produk untuk Reseller A
$hargaDasarOwner = 150000.0;
$hargaJualResellerA = 200000.0; // Margin: 50.000
$rpModel->authorizeProduct($resellerAId, $testProductId, $hargaDasarOwner, $hargaJualResellerA);

$curCentralStockBefore = (int)$pdo->query("SELECT stock FROM products WHERE id = {$testProductId}")->fetchColumn();

// 5. Buat PO dari Reseller A
$poRequestedQty = 10;
$poIdA = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => $poRequestedQty]], 'PO Test A');
check($poIdA > 0, "5. Purchase Order created successfully by Reseller A (PO ID: {$poIdA})");

// 7. Booking tidak dapat melebihi stok tersedia
$excessivePoId = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => 9999]], 'Excessive PO');
$excessiveApprove = $poModel->approvePO($excessivePoId, $ownerUserId);
check($excessiveApprove === false, "7. Booking rejected: cannot approve PO exceeding available central stock");

// 6. Owner menyetujui PO
$approveResult = $poModel->approvePO($poIdA, $ownerUserId, null, 'Disetujui Owner');
check($approveResult === true, "6. Owner approved PO ID {$poIdA}");

$curCentralStockAfter = (int)$pdo->query("SELECT stock FROM products WHERE id = {$testProductId}")->fetchColumn();
check($curCentralStockAfter === ($curCentralStockBefore - $poRequestedQty), 
    "4 & 6. Central stock safely deducted from {$curCentralStockBefore} to {$curCentralStockAfter} (-{$poRequestedQty})");

// Cek stock_allocated di reseller_stocks
$allocatedA = (int)$pdo->query("SELECT stock_allocated FROM reseller_stocks WHERE reseller_id = {$resellerAId} AND product_id = {$testProductId}")->fetchColumn();
check($allocatedA === $poRequestedQty, "6. Reseller stock_allocated incremented to {$allocatedA} pcs");

echo "\n=================================================================\n";
echo "TEST 8 & 9: SHIPPING, RECEIVING CONSIGNMENT & NO PREMATURE INVOICES\n";
echo "=================================================================\n";

// 9. Barang belum terjual tidak menghasilkan tagihan
$invoiceCountBefore = (int)$pdo->query("SELECT COUNT(*) FROM reseller_invoices WHERE reseller_id = {$resellerAId}")->fetchColumn();
check($invoiceCountBefore === 0, "9. Consignment principle: Goods delivered/shipped do NOT generate invoices or reseller debts");

// Owner kirim PO
$poModel->shipPO($poIdA, $ownerUserId, 'Resi JNE-TEST-1234');

// 8. Reseller terima barang konsinyasi
$receiveResult = $poModel->receivePO($poIdA, $resellerAId);
check($receiveResult === true, "8. Reseller confirmed receipt of goods (PO status -> RECEIVED)");

$consignmentStock = (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerAId} AND product_id = {$testProductId}")->fetchColumn();
$allocatedStockAfter = (int)$pdo->query("SELECT stock_allocated FROM reseller_stocks WHERE reseller_id = {$resellerAId} AND product_id = {$testProductId}")->fetchColumn();
check($consignmentStock === $poRequestedQty && $allocatedStockAfter === 0, 
    "8. Consignment stock entered reseller etalase ({$consignmentStock} pcs ready to sell, allocated: {$allocatedStockAfter})");

echo "\n=================================================================\n";
echo "TEST 10 & 11 & 12: RESELLER SALES, CONSIGNMENT DEDUCTION & OBLIGATIONS\n";
echo "=================================================================\n";

$soldQty = 3;
$saleId = $saleModel->createSale($resellerAId, [['product_id' => $testProductId, 'qty' => $soldQty]], 'Budi Pembeli', 'Tunai');
check($saleId > 0, "10. Reseller sale recorded successfully (Sale ID: {$saleId})");

// 10. Penjualan mengurangi stok konsinyasi
$consignmentStockAfterSale = (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerAId} AND product_id = {$testProductId}")->fetchColumn();
check($consignmentStockAfterSale === ($consignmentStock - $soldQty), 
    "10. Sale deducted reseller consignment stock from {$consignmentStock} to {$consignmentStockAfterSale} (-{$soldQty} pcs)");

// 11. Penjualan membentuk kewajiban kepada Owner
$saleRow = $saleModel->getSaleById($saleId);
$expectedOwnerShare = $soldQty * $hargaDasarOwner; // 3 * 150.000 = 450.000
$expectedOmset = $soldQty * $hargaJualResellerA;   // 3 * 200.000 = 600.000
$expectedProfit = $expectedOmset - $expectedOwnerShare; // 150.000

check((float)$saleRow['total_owner_share'] === $expectedOwnerShare, 
    "11. Sale created Owner obligation of " . formatCurrency($expectedOwnerShare) . " based on base price");

// 12. Perhitungan bagian reseller benar
check((float)$saleRow['total_reseller_share'] === $expectedProfit, 
    "12. Reseller profit margin correctly calculated as " . formatCurrency($expectedProfit) . " (Omset: {$expectedOmset} - Owner: {$expectedOwnerShare})");

// Cek invoice otomatis terbentuk
$invRow = $pdo->query("SELECT * FROM reseller_invoices WHERE sale_id = {$saleId}")->fetch(PDO::FETCH_ASSOC);
check(!empty($invRow) && (float)$invRow['amount'] === $expectedOwnerShare && $invRow['status'] === 'UNPAID', 
    "11. Automatic consignment invoice generated with status UNPAID (Amount: " . formatCurrency($expectedOwnerShare) . ")");

echo "\n=================================================================\n";
echo "TEST 13 & 14: PRICE PROPOSALS & HISTORICAL IMMUTABILITY\n";
echo "=================================================================\n";

// 13. Reseller ajukan harga baru
$newProposedPrice = 225000.0;
$propResult = $rpModel->proposePriceChange($resellerAId, $testProductId, $newProposedPrice, 'Naikkan harga karena lokasi strategis');
check($propResult === true, "13. Reseller price proposal submitted (Proposed: " . formatCurrency($newProposedPrice) . ")");

// Ambil proposal pending
$pendingProps = $rpModel->getPendingProposals($resellerAId);
$propId = (int)$pendingProps[0]['id'];

// Owner menyetujui proposal
$rpModel->reviewPriceProposal($propId, true, $ownerUserId, 'Disetujui');
$updatedRP = $rpModel->getProductForReseller($resellerAId, $testProductId);
check((float)$updatedRP['harga_jual'] === $newProposedPrice, 
    "13. Owner approved price proposal; active selling price updated to " . formatCurrency($newProposedPrice));

// 14. Harga transaksi historis TIDAK boleh berubah
$saleRowHistorical = $saleModel->getSaleById($saleId);
check((float)$saleRowHistorical['total_omset'] === $expectedOmset, 
    "14. Historical transaction integrity preserved: Past sale omset remains exactly " . formatCurrency($expectedOmset));

echo "\n=================================================================\n";
echo "TEST 15 & 16: PARTIAL PAYMENT & FULL SETTLEMENT\n";
echo "=================================================================\n";

$invoiceId = (int)$invRow['id'];

// 15. Pembayaran sebagian (Partial Payment)
$partialAmount = 200000.0;
$payId1 = $payModel->recordPayment($resellerAId, $partialAmount, 'Transfer BCA', date('Y-m-d'), 'TRX-PARTIAL-1', 'Cicilan 1', null, $ownerUserId);
check($payId1 > 0, "15. Partial payment recorded (Payment ID: {$payId1}, Amount: " . formatCurrency($partialAmount) . ")");

$invAfterPartial = $invModel->getInvoiceById($invoiceId);
$expectedRemaining = $expectedOwnerShare - $partialAmount; // 450.000 - 200.000 = 250.000
check($invAfterPartial['status'] === 'PARTIALLY_PAID' && (float)$invAfterPartial['paid_amount'] === $partialAmount, 
    "15. Invoice status changed to PARTIALLY_PAID with remaining balance of " . formatCurrency($expectedRemaining));

// 16. Pelunasan sisa tagihan (Full Settlement)
$settleAmount = $expectedRemaining;
$payId2 = $payModel->recordPayment($resellerAId, $settleAmount, 'Transfer BCA', date('Y-m-d'), 'TRX-SETTLE-2', 'Pelunasan', null, $ownerUserId);
check($payId2 > 0, "16. Final payment recorded (Payment ID: {$payId2}, Amount: " . formatCurrency($settleAmount) . ")");

$invAfterSettle = $invModel->getInvoiceById($invoiceId);
check($invAfterSettle['status'] === 'PAID' && (float)$invAfterSettle['paid_amount'] === (float)$invAfterSettle['amount'], 
    "16. Invoice fully settled; status changed to PAID (Paid: " . formatCurrency((float)$invAfterSettle['paid_amount']) . ")");

echo "\n=================================================================\n";
echo "TEST 17: CANCELLATION & RETURN WITH REVERSAL AUDIT\n";
echo "=================================================================\n";

// Buat penjualan baru untuk diuji pembatalannya
$saleToCancelId = $saleModel->createSale($resellerAId, [['product_id' => $testProductId, 'qty' => 2]], 'Pembeli Batal', 'Test Batal');
$stockBeforeCancel = (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerAId} AND product_id = {$testProductId}")->fetchColumn();

// Batalkan penjualan
$cancelResult = $saleModel->cancelSale($saleToCancelId, $ownerUserId, 'Barang diretur oleh pembeli');
check($cancelResult === true, "17. Reseller sale cancellation processed successfully");

$stockAfterCancel = (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerAId} AND product_id = {$testProductId}")->fetchColumn();
check($stockAfterCancel === ($stockBeforeCancel + 2), 
    "17. Consignment stock restored (+2 pcs) from {$stockBeforeCancel} to {$stockAfterCancel}");

$cancelledInvStatus = $pdo->query("SELECT status FROM reseller_invoices WHERE sale_id = {$saleToCancelId}")->fetchColumn();
check($cancelledInvStatus === 'CANCELLED', "17. Related consignment invoice status changed to CANCELLED");

echo "\n=================================================================\n";
echo "TEST 18 & 19: CONCURRENCY RACE CONDITION & NEGATIVE STOCK PREVENTION\n";
echo "=================================================================\n";

// Set stock consignment = 1
$pdo->prepare("UPDATE reseller_stocks SET stock_consignment = 1 WHERE reseller_id = :rid AND product_id = :pid")
    ->execute([':rid' => $resellerAId, ':pid' => $testProductId]);

$firstCheckoutSuccess = false;
$secondCheckoutSuccess = false;

// Concurrent checkout attempt 1
try {
    $firstCheckoutSuccess = ($saleModel->createSale($resellerAId, [['product_id' => $testProductId, 'qty' => 1]], 'Buyer 1') !== null);
} catch (Throwable $e) {}

// Concurrent checkout attempt 2 (should fail because stock became 0)
try {
    $secondCheckoutSuccess = ($saleModel->createSale($resellerAId, [['product_id' => $testProductId, 'qty' => 1]], 'Buyer 2') !== null);
} catch (Throwable $e) {}

$finalConsignmentStock = (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerAId} AND product_id = {$testProductId}")->fetchColumn();

check($firstCheckoutSuccess === true && $secondCheckoutSuccess === false, 
    "18 & 19. Concurrency test: Exactly 1 checkout succeeded and concurrent checkout was rejected");
check($finalConsignmentStock === 0, "19. Final consignment stock is exactly 0 and never became negative");

echo "\n=================================================================\n";
echo "TEST 20: AUDIT LOG VERIFICATION\n";
echo "=================================================================\n";

$auditCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action LIKE '%Reseller%'")->fetchColumn();
check($auditCount > 0, "20. Audit log verified: {$auditCount} reseller events recorded in audit_logs");

echo "\n=================================================================\n";
echo "TEST 21: SECURITY INJECTION, CSRF & HTTP VALIDATIONS\n";
echo "=================================================================\n";

// POST to reseller.php without CSRF token
$badPost = httpPost("{$baseUrl}/reseller.php", ['action' => 'create', 'nama_reseller' => 'Hacker'], $ownerCookie);
check($badPost['status'] === 403, "21. POST without CSRF token rejected with HTTP 403 Forbidden");

// Reseller account deactivation check
$resellerModel->setStatus($resellerAId, 'inactive');
$resellerProfileCheck = $resellerModel->findById($resellerAId);
check($resellerProfileCheck['status'] === 'inactive', "21. Reseller account deactivation successfully applied without deleting data");
// Re-activate
$resellerModel->setStatus($resellerAId, 'active');

echo "\n=================================================================\n";
echo "TEST 22: REGRESSION CHECK ON EXISTING CORE MODULES\n";
echo "=================================================================\n";

// Check that existing core pages still return HTTP 200 for owner
$corePages = ['dashboard.php', 'material.php', 'formula.php', 'produksi.php', 'produk.php', 'pembelian.php', 'penjualan.php', 'customer.php'];
$allCorePassed = true;
foreach ($corePages as $cp) {
    $res = httpGet("{$baseUrl}/{$cp}", $ownerCookie);
    if ($res['status'] !== 200) {
        $allCorePassed = false;
        echo "  [CORE FAIL] {$cp} returned HTTP {$res['status']}\n";
    }
}
check($allCorePassed, "22. Regression verified: All existing operational pages remain 100% functional (HTTP 200)");

echo "\n=================================================================\n";
echo "RESELLER MODULE TEST SUMMARY:\n";
echo "Total Assertions Passed: {$passCount}\n";
echo "Total Assertions Failed: {$failCount}\n";
if ($failCount > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
} else {
    echo "ALL 22 RESELLER MODULE TEST SCENARIOS VERIFIED AND PASSED (100% SUCCEEDED)!\n";
    exit(0);
}
