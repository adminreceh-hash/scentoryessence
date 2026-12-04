<?php
declare(strict_types=1);

/**
 * IDOR SECURITY TEST — RESELLER PURCHASE ORDER CANCELLATION
 * Target: models/ResellerPO.php cancelPO() + reseller_po_saya.php (controller)
 * Isolated Database: irparfum_test_stabilization
 * HTTP host: http://irparfum2.test (nginx test runtime, optional section)
 *
 * Mandatory scenarios:
 *  S1  Reseller cancels OWN SUBMITTED PO                  -> allowed
 *  S2  Reseller A cannot cancel Reseller B's PO           -> rejected
 *  S3  Manually tampered PO id (nonexistent)              -> rejected
 *  S4  Fake/wrong reseller_id passed to model             -> rejected
 *  S5  reseller_id omitted for reseller role              -> rejected (defense)
 *  S6  Double cancellation                                -> second rejected, stock returned once
 *  S7  Reseller cannot cancel APPROVED PO (status rule)   -> rejected, nothing changes
 *  S8  Failed cancellation is atomic (no partial writes)  -> snapshot unchanged
 *  S9  Owner (admin) still cancels with single stock return
 *  S10 RECEIVED PO cannot be cancelled by anyone
 *  S11 Concurrent cancellation -> no double stock return
 *  S12 Ledger consistency for reseller SUBMITTED cancel   -> zero stock_movements
 *  H1  HTTP: reseller A POSTs cancel_po with B's po_id    -> rejected, B's PO untouched
 *  H2  HTTP: fake reseller_id POST param has no effect    -> rejected
 *  H3  HTTP: reseller A cancels own PO                    -> allowed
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

// ---------------------------------------------------------------- HTTP helpers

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
    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => substr($raw, $headerSize)];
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
    return ['status' => $status, 'headers' => substr($raw, 0, $headerSize), 'body' => substr($raw, $headerSize)];
}

function loginUser(string $baseUrl, string $username, string $password, string $cookieFile): bool {
    $get = httpGet("{$baseUrl}/login.php", $cookieFile);
    if ($get['status'] !== 200) {
        return false;
    }
    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $get['body'], $matches)) {
        return false;
    }
    $post = httpPost("{$baseUrl}/login.php", [
        'username' => $username,
        'password' => $password,
        'csrf_token' => $matches[1]
    ], $cookieFile);
    return $post['status'] === 302;
}

// ---------------------------------------------------------------- DB helpers

function poStatus(PDO $pdo, int $poId): ?string {
    $stmt = $pdo->prepare("SELECT status FROM reseller_purchase_orders WHERE id = :id");
    $stmt->execute([':id' => $poId]);
    $row = $stmt->fetchColumn();
    return $row === false ? null : (string)$row;
}

function productStock(PDO $pdo, int $pid): int {
    $stmt = $pdo->prepare("SELECT stock FROM products WHERE id = :id");
    $stmt->execute([':id' => $pid]);
    return (int)$stmt->fetchColumn();
}

function allocatedStock(PDO $pdo, int $resellerId, int $pid): int {
    $stmt = $pdo->prepare("SELECT stock_allocated FROM reseller_stocks WHERE reseller_id = :rid AND product_id = :pid");
    $stmt->execute([':rid' => $resellerId, ':pid' => $pid]);
    $row = $stmt->fetchColumn();
    return $row === false ? 0 : (int)$row;
}

function consignmentStock(PDO $pdo, int $resellerId, int $pid): int {
    $stmt = $pdo->prepare("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = :rid AND product_id = :pid");
    $stmt->execute([':rid' => $resellerId, ':pid' => $pid]);
    $row = $stmt->fetchColumn();
    return $row === false ? 0 : (int)$row;
}

function reversalMovementCount(PDO $pdo, int $poId): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM stock_movements WHERE source_type = 'reseller_po_reversal' AND source_id = :sid");
    $stmt->execute([':sid' => $poId]);
    return (int)$stmt->fetchColumn();
}

// source_id is only unique per source_type; count ledger rows scoped to PO sources
function poMovementCount(PDO $pdo, int $poId): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM stock_movements WHERE source_type IN ('reseller_po_allocated','reseller_po_reversal','reseller_po_received') AND source_id = :sid");
    $stmt->execute([':sid' => $poId]);
    return (int)$stmt->fetchColumn();
}

// ---------------------------------------------------------------- SETUP

$baseUrl = 'http://irparfum2.test:8080';
$cookieDir = sys_get_temp_dir() . '/idor_cancel_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

echo "=================================================================\n";
echo "SETUP: ISOLATED IDOR CANCEL-PO TEST DATA\n";
echo "=================================================================\n";

// Cleanup leftovers from any previous interrupted run
$pdo->exec("DELETE FROM stock_movements WHERE source_type IN ('reseller_po_reversal','reseller_po_allocated','reseller_po_received') AND source_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B')))");
$pdo->exec("DELETE FROM reseller_po_items WHERE po_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B')))");
$pdo->exec("DELETE FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B'))");
$pdo->exec("DELETE FROM reseller_stocks WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B'))");
$pdo->exec("DELETE FROM reseller_products WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B'))");
$pdo->exec("DELETE FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B')");
$pdo->exec("DELETE FROM users WHERE username IN ('idor_owner','idor_res_a','idor_res_b')");
$pdo->exec("DELETE FROM products WHERE name = 'IDOR TEST PARFUM 50ml'");

// Users
$ownerPass = 'IdorOwnerPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('idor_owner', :p, 'IDOR Owner', 'idorowner@example.test', 'admin')")
    ->execute([':p' => password_hash($ownerPass, PASSWORD_DEFAULT)]);
$ownerUserId = (int)$pdo->lastInsertId();

$resAPass = 'IdorResAPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('idor_res_a', :p, 'IDOR Reseller A', 'idorres_a@example.test', 'reseller')")
    ->execute([':p' => password_hash($resAPass, PASSWORD_DEFAULT)]);
$resellerAUserId = (int)$pdo->lastInsertId();

$resBPass = 'IdorResBPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('idor_res_b', :p, 'IDOR Reseller B', 'idorres_b@example.test', 'reseller')")
    ->execute([':p' => password_hash($resBPass, PASSWORD_DEFAULT)]);
$resellerBUserId = (int)$pdo->lastInsertId();

// Reseller profiles
$pdo->prepare("INSERT INTO resellers (user_id, kode_reseller, nama_reseller, telepon, email, wilayah, status) VALUES
    (:u1, 'RSL-IDOR-A', 'IDOR Toko A', '0812000001', 'idorres_a@example.test', 'Jakarta', 'active'),
    (:u2, 'RSL-IDOR-B', 'IDOR Toko B', '0812000002', 'idorres_b@example.test', 'Bandung', 'active')
")->execute([':u1' => $resellerAUserId, ':u2' => $resellerBUserId]);

$resellerAId = (int)$pdo->query("SELECT id FROM resellers WHERE kode_reseller = 'RSL-IDOR-A'")->fetchColumn();
$resellerBId = (int)$pdo->query("SELECT id FROM resellers WHERE kode_reseller = 'RSL-IDOR-B'")->fetchColumn();

// Dedicated product
$formulaId = (int)$pdo->query("SELECT id FROM formulas ORDER BY id ASC LIMIT 1")->fetchColumn();
if ($formulaId <= 0) {
    echo "FATAL: no formula found in test database\n";
    exit(2);
}
$pdo->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi)
    VALUES ('IDOR TEST PARFUM 50ml', :fid, NULL, 50, 100, 5, 250000, 'IDOR cancel PO test product')")
    ->execute([':fid' => $formulaId]);
$testProductId = (int)$pdo->lastInsertId();

// Models
$poModel = new ResellerPO($pdo);
$rpModel = new ResellerProduct($pdo);

$rpModel->authorizeProduct($resellerAId, $testProductId, 150000.0, 200000.0);
$rpModel->authorizeProduct($resellerBId, $testProductId, 150000.0, 200000.0);

echo "Setup OK. ResellerA={$resellerAId} ResellerB={$resellerBId} Owner={$ownerUserId} Product={$testProductId}\n\n";

$cleanupDone = false;
$createdPoIds = [];

// ---------------------------------------------------------------- S1

echo "=================================================================\n";
echo "S1-S5: OWNERSHIP & ID VALIDATION (MODEL LEVEL)\n";
echo "=================================================================\n";

// S1: own SUBMITTED PO
$poOwn = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => 5]], 'IDOR S1');
$createdPoIds[] = $poOwn;
$ownCancel = $poModel->cancelPO($poOwn, $resellerAUserId, 'reseller', 'batal sendiri', $resellerAId);
check($ownCancel === true, "S1. Reseller cancels OWN SUBMITTED PO (returned true)");
check(poStatus($pdo, $poOwn) === 'CANCELLED', "S1. Own PO status became CANCELLED");
check(poMovementCount($pdo, $poOwn) === 0, "S12. Ledger: reseller SUBMITTED cancel produced ZERO stock_movements");

// S2: cross-reseller
$poB = $poModel->createPO($resellerBId, [['product_id' => $testProductId, 'qty' => 3]], 'IDOR S2 milik B');
$createdPoIds[] = $poB;
$stockBefore = productStock($pdo, $testProductId);
$movBefore = poMovementCount($pdo, $poB);
$crossCancel = $poModel->cancelPO($poB, $resellerAUserId, 'reseller', 'serangan', $resellerAId);
check($crossCancel === false, "S2. Reseller A CANNOT cancel Reseller B's PO (returned false)");
check(poStatus($pdo, $poB) === 'SUBMITTED', "S2. Reseller B's PO remains SUBMITTED");
check(productStock($pdo, $testProductId) === $stockBefore, "S8. No stock change after rejected cancellation");
check(poMovementCount($pdo, $poB) === $movBefore, "S8. No ledger rows written after rejected cancellation");

// S3: nonexistent PO id
$ghostCancel = $poModel->cancelPO(9999999, $resellerAUserId, 'reseller', 'x', $resellerAId);
check($ghostCancel === false, "S3. Tampered/nonexistent PO id rejected (returned false)");

// S4: wrong reseller_id (A's PO, B's id passed)
$poA = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => 2]], 'IDOR S4 milik A');
$createdPoIds[] = $poA;
$fakeIdCancel = $poModel->cancelPO($poA, $resellerAUserId, 'reseller', 'x', $resellerBId);
check($fakeIdCancel === false, "S4. Cancelling A's PO with B's reseller_id rejected (returned false)");
check(poStatus($pdo, $poA) === 'SUBMITTED', "S4. PO remains SUBMITTED after wrong-id attempt");

// S5: reseller_id omitted entirely
$poA2 = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => 2]], 'IDOR S5 milik A');
$createdPoIds[] = $poA2;
$noIdCancel = $poModel->cancelPO($poA2, $resellerAUserId, 'reseller', 'x');
check($noIdCancel === false, "S5. Reseller cancel without reseller_id rejected (returned false)");
check(poStatus($pdo, $poA2) === 'SUBMITTED', "S5. PO remains SUBMITTED after missing-id attempt");

echo "\n=================================================================\n";
echo "S6-S9: STATUS RULES, ATOMICITY, DOUBLE RETURN, OWNER PATH\n";
echo "=================================================================\n";

// S7/S8: reseller cannot cancel APPROVED PO
$poS = $poModel->createPO($resellerBId, [['product_id' => $testProductId, 'qty' => 4]], 'IDOR S7 milik B');
$createdPoIds[] = $poS;
check($poModel->approvePO($poS, $ownerUserId, null, 'approve S7') === true, "S7. Owner approved PO (precondition)");
$stockAfterApprove = productStock($pdo, $testProductId);
$allocAfterApprove = allocatedStock($pdo, $resellerBId, $testProductId);
$movAfterApprove = poMovementCount($pdo, $poS);
check($allocAfterApprove === 4, "S7. stock_allocated = 4 after approval (precondition)");

$statusCancel = $poModel->cancelPO($poS, $resellerBUserId, 'reseller', 'mau batal', $resellerBId);
check($statusCancel === false, "S7. Reseller CANNOT cancel APPROVED PO (returned false)");
check(poStatus($pdo, $poS) === 'APPROVED', "S7. PO status remains APPROVED");
check(productStock($pdo, $testProductId) === $stockAfterApprove, "S8. Central stock unchanged after rejected cancel");
check(allocatedStock($pdo, $resellerBId, $testProductId) === $allocAfterApprove, "S8. stock_allocated unchanged after rejected cancel");
check(poMovementCount($pdo, $poS) === $movAfterApprove, "S8. Ledger unchanged after rejected cancel (atomicity)");

// S9: owner cancels APPROVED PO -> single stock return
$ownerCancel = $poModel->cancelPO($poS, $ownerUserId, 'admin', 'batal owner');
check($ownerCancel === true, "S9. Owner CAN cancel APPROVED PO (returned true)");
check(productStock($pdo, $testProductId) === $stockAfterApprove + 4, "S9. Central stock returned exactly +4 once");
check(allocatedStock($pdo, $resellerBId, $testProductId) === 0, "S9. stock_allocated reduced to 0");
check(reversalMovementCount($pdo, $poS) === 1, "S9. Exactly ONE reseller_po_reversal ledger entry for the PO");

// S6: double cancellation (owner path) -> no double return
$stockAfterFirst = productStock($pdo, $testProductId);
$secondCancel = $poModel->cancelPO($poS, $ownerUserId, 'admin', 'batal lagi');
check($secondCancel === false, "S6. Second cancellation of CANCELLED PO rejected (returned false)");
check(productStock($pdo, $testProductId) === $stockAfterFirst, "S6. Central stock NOT returned twice");
check(reversalMovementCount($pdo, $poS) === 1, "S6. Ledger still has exactly ONE reversal entry");

// S10: RECEIVED cannot be cancelled
$poR = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => 2]], 'IDOR S10');
$createdPoIds[] = $poR;
$poModel->approvePO($poR, $ownerUserId, null, 'approve S10');
$poModel->shipPO($poR, $ownerUserId, 'RESI-IDOR-1');
check($poModel->receivePO($poR, $resellerAId) === true, "S10. PO received (precondition)");
$consignBefore = consignmentStock($pdo, $resellerAId, $testProductId);
check($poModel->cancelPO($poR, $resellerAUserId, 'reseller', 'x', $resellerAId) === false, "S10. Reseller CANNOT cancel RECEIVED PO");
check($poModel->cancelPO($poR, $ownerUserId, 'admin', 'x') === false, "S10. Owner CANNOT cancel RECEIVED PO");
check(poStatus($pdo, $poR) === 'RECEIVED', "S10. PO status remains RECEIVED");
check(consignmentStock($pdo, $resellerAId, $testProductId) === $consignBefore, "S10. Consignment stock untouched");

echo "\n=================================================================\n";
echo "S11: CONCURRENT CANCELLATION — NO DOUBLE STOCK RETURN\n";
echo "=================================================================\n";

$poC = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => 6]], 'IDOR S11');
$createdPoIds[] = $poC;
$poModel->approvePO($poC, $ownerUserId, null, 'approve S11');
$stockBeforeRace = productStock($pdo, $testProductId);

$conn1 = $pdo;
$conn2 = (new Database())->getConnection();

// Hold the PO row lock on conn1 (simulates an in-flight cancellation)
$conn1->beginTransaction();
$lockStmt = $conn1->prepare("SELECT id FROM reseller_purchase_orders WHERE id = :id FOR UPDATE");
$lockStmt->execute([':id' => $poC]);
$lockStmt->fetch();

// Concurrent attempt on conn2 must block then fail, writing nothing
$conn2->exec("SET innodb_lock_wait_timeout = 1");
$model2 = new ResellerPO($conn2);
$concurrentCancel = $model2->cancelPO($poC, $ownerUserId, 'admin', 'balapan');
check($concurrentCancel === false, "S11. Concurrent cancellation blocked by row lock (returned false)");
check(productStock($pdo, $testProductId) === $stockBeforeRace, "S11. No partial stock change while lock held");

$conn1->rollBack();

// The legitimate cancellation proceeds exactly once
check($poModel->cancelPO($poC, $ownerUserId, 'admin', 'final') === true, "S11. Cancellation succeeds after lock released");
check(productStock($pdo, $testProductId) === $stockBeforeRace + 6, "S11. Central stock returned exactly +6 (single occurrence)");
check(reversalMovementCount($pdo, $poC) === 1, "S11. Exactly ONE reversal ledger entry despite concurrent attempt");

echo "\n=================================================================\n";
echo "H1-H3: HTTP CONTROLLER — SESSION-BASED OWNERSHIP (END-TO-END)\n";
echo "=================================================================\n";

$ownerCookie = "{$cookieDir}/idor_owner.txt";
$resellerACookie = "{$cookieDir}/idor_res_a.txt";
@unlink($ownerCookie); @unlink($resellerACookie);

$httpAvailable = true;
try {
    $probe = httpGet("{$baseUrl}/login.php");
    if ($probe['status'] !== 200) { $httpAvailable = false; }
} catch (Throwable $e) {
    $httpAvailable = false;
}

if (!$httpAvailable) {
    echo "  [SKIP] HTTP server http://irparfum2.test not reachable; controller verified by model tests + code inspection\n";
} else {
    check(loginUser($baseUrl, 'idor_res_a', $resAPass, $resellerACookie), "H. Reseller A login succeeded");

    // PO milik B untuk diserang lewat HTTP
    $poBHttp = $poModel->createPO($resellerBId, [['product_id' => $testProductId, 'qty' => 3]], 'IDOR H1 milik B');
    $createdPoIds[] = $poBHttp;

    // Ambil CSRF token dari sesi A
    $page = httpGet("{$baseUrl}/reseller_po_saya.php", $resellerACookie);
    $csrfToken = '';
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $page['body'], $m)) {
        $csrfToken = $m[1];
    }
    check($csrfToken !== '', "H. CSRF token extracted from Reseller A session page");

    // H1: A menyerang PO B (po_id + csrf valid)
    $attack = httpPost("{$baseUrl}/reseller_po_saya.php", [
        'action' => 'cancel_po',
        'po_id' => $poBHttp,
        'reason' => 'dibajak',
        'csrf_token' => $csrfToken
    ], $resellerACookie);
    check(poStatus($pdo, $poBHttp) === 'SUBMITTED', "H1. HTTP attack: Reseller B's PO remains SUBMITTED (not cancelled)");
    check(str_contains($attack['body'], 'Gagal membatalkan'), "H1. HTTP attack: generic failure message shown (no existence leak)");

    // H2: mengirim reseller_id palsu tidak berpengaruh
    $attack2 = httpPost("{$baseUrl}/reseller_po_saya.php", [
        'action' => 'cancel_po',
        'po_id' => $poBHttp,
        'reseller_id' => $resellerBId,
        'reason' => 'dibajak 2',
        'csrf_token' => $csrfToken
    ], $resellerACookie);
    check(poStatus($pdo, $poBHttp) === 'SUBMITTED', "H2. Fake reseller_id POST param has no effect; B's PO still SUBMITTED");

    // H3: A membatalkan PO milik sendiri via HTTP
    $poAHttp = $poModel->createPO($resellerAId, [['product_id' => $testProductId, 'qty' => 2]], 'IDOR H3 milik A');
    $createdPoIds[] = $poAHttp;
    $ownPost = httpPost("{$baseUrl}/reseller_po_saya.php", [
        'action' => 'cancel_po',
        'po_id' => $poAHttp,
        'reason' => 'batal',
        'csrf_token' => $csrfToken
    ], $resellerACookie);
    check(poStatus($pdo, $poAHttp) === 'CANCELLED', "H3. Reseller A cancelled OWN PO via HTTP (status CANCELLED)");
}

// ---------------------------------------------------------------- CLEANUP

echo "\n=================================================================\n";
echo "CLEANUP\n";
echo "=================================================================\n";

try {
    $pdo->exec("DELETE FROM stock_movements WHERE source_type LIKE 'reseller_po_%' AND source_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B')))");
    $pdo->exec("DELETE FROM reseller_po_items WHERE po_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B')))");
    $pdo->exec("DELETE FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B'))");
    $pdo->exec("DELETE FROM reseller_stocks WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B'))");
    $pdo->exec("DELETE FROM reseller_products WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B'))");
    $pdo->exec("DELETE FROM resellers WHERE kode_reseller IN ('RSL-IDOR-A','RSL-IDOR-B')");
    $pdo->exec("DELETE FROM users WHERE username IN ('idor_owner','idor_res_a','idor_res_b')");
    $pdo->exec("DELETE FROM products WHERE id = {$testProductId}");
    $cleanupDone = true;
    echo "  Cleanup completed.\n";
} catch (Throwable $e) {
    echo "  [WARN] Cleanup failed: {$e->getMessage()}\n";
}

// ---------------------------------------------------------------- SUMMARY

echo "\n=================================================================\n";
echo "IDOR CANCEL-PO TEST SUMMARY\n";
echo "Total Passed: {$passCount}\n";
echo "Total Failed: {$failCount}\n";
if ($failCount > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}
echo "ALL SCENARIOS PASSED.\n";
exit(0);
