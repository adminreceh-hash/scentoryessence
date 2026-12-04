<?php
declare(strict_types=1);

/**
 * REGRESSION TEST — INACTIVE RESELLER ACCESS DENIAL (CENTRAL ACTIVE GUARD)
 * Target: all requireRole(['reseller']) pages + config helper requireActiveReseller()
 * Isolated Database: irparfum_test_stabilization
 * HTTP host: http://irparfum2.test (nginx test runtime)
 *
 * Each reseller page is tested with its OWN fresh live session created
 * while the reseller was active, so a missing guard on any single page
 * fails the test independently (no cross-page session masking).
 *
 * Mandatory scenarios:
 *  A  Active reseller logs in and accesses allowed pages        -> allowed
 *  B  Owner deactivates Reseller X (legit mechanism)            -> status inactive
 *  C-H X with a LIVE session is denied on each of the 6 pages   -> denied
 *  I  X POSTs sale transaction                                  -> denied, no data change
 *  J  X POSTs PO creation                                       -> denied, no data change
 *  K  X POSTs price proposal                                    -> denied, no data change
 *  L  X manipulates reseller_id / self-activation               -> denied
 *  M  Stock/finance/history unchanged by rejected requests      -> verified
 *  N  Owner reactivates X                                       -> active again
 *  O  X logs in again and uses allowed pages                    -> allowed
 *  P  Active Reseller Y unaffected throughout                   -> verified
 *  Q  Owner pages still functional                              -> verified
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

function csrfFromBody(array $res): string {
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $res['body'], $m)) {
        return $m[1];
    }
    return '';
}

function resellerStatus(PDO $pdo, int $rid): string {
    $stmt = $pdo->prepare("SELECT status FROM resellers WHERE id = :id");
    $stmt->execute([':id' => $rid]);
    return (string)$stmt->fetchColumn();
}

function setStatusHttp(string $baseUrl, string $cookie, string $csrf, int $rid, string $status): array {
    return httpPost("{$baseUrl}/reseller.php", [
        'action' => 'toggle_status',
        'id' => $rid,
        'status' => $status,
        'csrf_token' => $csrf
    ], $cookie);
}

$baseUrl = 'http://irparfum2.test:8080';
$cookieDir = sys_get_temp_dir() . '/uactive_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

echo "=================================================================\n";
echo "SETUP: ISOLATED ACTIVE-GUARD TEST DATA\n";
echo "=================================================================\n";

// Cleanup leftovers
$pdo->exec("DELETE FROM stock_movements WHERE source_type LIKE 'reseller_%' AND source_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
$pdo->exec("DELETE FROM reseller_po_items WHERE po_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
$pdo->exec("DELETE FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
$pdo->exec("DELETE FROM reseller_payment_allocations WHERE payment_id IN (SELECT id FROM reseller_payments WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
$pdo->exec("DELETE FROM reseller_payments WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
$pdo->exec("DELETE FROM reseller_invoices WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
$pdo->exec("DELETE FROM reseller_sale_items WHERE sale_id IN (SELECT id FROM reseller_sales WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
$pdo->exec("DELETE FROM reseller_sales WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
$pdo->exec("DELETE FROM reseller_price_proposals WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
$pdo->exec("DELETE FROM reseller_stocks WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
$pdo->exec("DELETE FROM reseller_products WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
$pdo->exec("DELETE FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')");
$pdo->exec("DELETE FROM users WHERE username IN ('uact_owner','uact_x','uact_y')");
$pdo->exec("DELETE FROM products WHERE name = 'ACT-GUARD TEST PARFUM 50ml'");

// Users
$ownerPass = 'UactOwnerPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('uact_owner', :p, 'Uact Owner', 'uactowner@example.test', 'admin')")
    ->execute([':p' => password_hash($ownerPass, PASSWORD_DEFAULT)]);

$xPass = 'UactXPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('uact_x', :p, 'Uact Reseller X', 'uactx@example.test', 'reseller')")
    ->execute([':p' => password_hash($xPass, PASSWORD_DEFAULT)]);
$xUserId = (int)$pdo->lastInsertId();

$yPass = 'UactYPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('uact_y', :p, 'Uact Reseller Y', 'uacty@example.test', 'reseller')")
    ->execute([':p' => password_hash($yPass, PASSWORD_DEFAULT)]);
$yUserId = (int)$pdo->lastInsertId();

// Reseller profiles
$pdo->prepare("INSERT INTO resellers (user_id, kode_reseller, nama_reseller, telepon, email, wilayah, status) VALUES
    (:u1, 'RSL-ACT-X', 'ACT Store X', '0812000101', 'uactx@example.test', 'Jakarta', 'active'),
    (:u2, 'RSL-ACT-Y', 'ACT Store Y', '0812000102', 'uacty@example.test', 'Bandung', 'active')
")->execute([':u1' => $xUserId, ':u2' => $yUserId]);

$resellerXId = (int)$pdo->query("SELECT id FROM resellers WHERE kode_reseller = 'RSL-ACT-X'")->fetchColumn();
$resellerYId = (int)$pdo->query("SELECT id FROM resellers WHERE kode_reseller = 'RSL-ACT-Y'")->fetchColumn();

// Dedicated product + authorization for both resellers
$formulaId = (int)$pdo->query("SELECT id FROM formulas ORDER BY id ASC LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi)
    VALUES ('ACT-GUARD TEST PARFUM 50ml', :fid, NULL, 50, 50, 5, 250000, 'active guard test product')")
    ->execute([':fid' => $formulaId]);
$testProductId = (int)$pdo->lastInsertId();

$rpModel = new ResellerProduct($pdo);
$rpModel->authorizeProduct($resellerXId, $testProductId, 150000.0, 200000.0);
$rpModel->authorizeProduct($resellerYId, $testProductId, 150000.0, 200000.0);

// Give X real consignment stock so a sale POST would succeed if not guarded
$pdo->prepare("UPDATE reseller_stocks SET stock_consignment = 5 WHERE reseller_id = :rid AND product_id = :pid")
    ->execute([':rid' => $resellerXId, ':pid' => $testProductId]);

echo "Setup OK. X={$resellerXId} Y={$resellerYId} Product={$testProductId}\n\n";

$xcookie = "{$cookieDir}/x.txt";
$ycookie = "{$cookieDir}/y.txt";
$ownercookie = "{$cookieDir}/owner.txt";

$resellerPages = [
    'C' => 'reseller_dashboard.php',
    'D' => 'reseller_penjualan.php',
    'E' => 'reseller_etalase.php',
    'F' => 'reseller_po_saya.php',
    'G' => 'reseller_tagihan_saya.php',
    'H' => 'reseller_laporan_saya.php',
];

echo "=================================================================\n";
echo "SCENARIO A & P: ACTIVE RESELLERS GET ACCESS\n";
echo "=================================================================\n";

@unlink($xcookie); @unlink($ycookie); @unlink($ownercookie);
check(loginUser($baseUrl, 'uact_x', $xPass, $xcookie), "A. Reseller X (active) login succeeded");
check(loginUser($baseUrl, 'uact_y', $yPass, $ycookie), "P. Reseller Y (active) login succeeded");

$xdash = httpGet("{$baseUrl}/reseller_dashboard.php", $xcookie);
check($xdash['status'] === 200, "A. X dashboard accessible while active (HTTP 200, got {$xdash['status']})");
$ydash = httpGet("{$baseUrl}/reseller_dashboard.php", $ycookie);
check($ydash['status'] === 200, "P. Y dashboard accessible (HTTP 200, got {$ydash['status']})");

echo "\n=================================================================\n";
echo "SCENARIO B: OWNER DEACTIVATES RESELLER X\n";
echo "=================================================================\n";

check(loginUser($baseUrl, 'uact_owner', $ownerPass, $ownercookie), "B. Owner login succeeded");
$ownerPage = httpGet("{$baseUrl}/reseller.php", $ownercookie);
check($ownerPage['status'] === 200, "B. Owner can open /reseller.php (HTTP 200)");
$ownerCsrf = csrfFromBody($ownerPage);
check($ownerCsrf !== '', "B. CSRF token extracted from owner page");
setStatusHttp($baseUrl, $ownercookie, $ownerCsrf, $resellerXId, 'inactive');
check(resellerStatus($pdo, $resellerXId) === 'inactive', "B. Reseller X status in database is now 'inactive'");

echo "\n=================================================================\n";
echo "SCENARIO C-H: EACH PAGE TESTED WITH ITS OWN FRESH LIVE SESSION\n";
echo "=================================================================\n";

// X is currently inactive. For each page: activate -> fresh X login -> deactivate
// -> GET page with the live session -> must be denied by THAT page's guard.
foreach ($resellerPages as $label => $page) {
    setStatusHttp($baseUrl, $ownercookie, $ownerCsrf, $resellerXId, 'active');
    check(resellerStatus($pdo, $resellerXId) === 'active', "{$label}. Precondition: X activated by owner");

    @unlink($xcookie);
    $freshLogin = loginUser($baseUrl, 'uact_x', $xPass, $xcookie);
    check($freshLogin, "{$label}. Fresh live session created for X while active");

    setStatusHttp($baseUrl, $ownercookie, $ownerCsrf, $resellerXId, 'inactive');
    check(resellerStatus($pdo, $resellerXId) === 'inactive', "{$label}. Precondition: X deactivated by owner");

    $res = httpGet("{$baseUrl}/{$page}", $xcookie);
    $denied = $res['status'] === 302 && str_contains($res['headers'], 'login.php');
    check($denied, "{$label}. X with live session DENIED on /{$page} (302 -> login.php, got {$res['status']})");
}

echo "\n=================================================================\n";
echo "SCENARIO I-L: POST TRANSACTIONS FROM INACTIVE X ARE DENIED\n";
echo "=================================================================\n";

// Snapshot before attacks
$snap = [
    'consignment' => (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerXId} AND product_id = {$testProductId}")->fetchColumn(),
    'sales' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_sales WHERE reseller_id = {$resellerXId}")->fetchColumn(),
    'invoices' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_invoices WHERE reseller_id = {$resellerXId}")->fetchColumn(),
    'po' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_purchase_orders WHERE reseller_id = {$resellerXId}")->fetchColumn(),
    'proposals' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_price_proposals WHERE reseller_id = {$resellerXId}")->fetchColumn(),
];
echo "  Snapshot X: consignment={$snap['consignment']} sales={$snap['sales']} invoices={$snap['invoices']} po={$snap['po']} proposals={$snap['proposals']}\n";

// Fresh live session while active, token taken from a reseller page of that session
setStatusHttp($baseUrl, $ownercookie, $ownerCsrf, $resellerXId, 'active');
@unlink($xcookie);
check(loginUser($baseUrl, 'uact_x', $xPass, $xcookie), "I. Fresh live session for POST attacks (X active)");
$poPage = httpGet("{$baseUrl}/reseller_po_saya.php", $xcookie);
$liveToken = csrfFromBody($poPage);
check($liveToken !== '', "I. Live-session CSRF token captured");
setStatusHttp($baseUrl, $ownercookie, $ownerCsrf, $resellerXId, 'inactive');
check(resellerStatus($pdo, $resellerXId) === 'inactive', "I. Precondition: X deactivated with live session kept");

// I: sale POST (first POST uses the live-session token; guard must reject before handler)
$saleAttack = httpPost("{$baseUrl}/reseller_penjualan.php", [
    'action' => 'create_sale',
    'product_id' => $testProductId,
    'qty' => 2,
    'customer_name' => 'Hacker',
    'csrf_token' => $liveToken
], $xcookie);
check($saleAttack['status'] === 302 && str_contains($saleAttack['headers'], 'login.php'),
    "I. Sale POST from inactive X rejected (302 -> login.php, got {$saleAttack['status']})");

// Helper: fresh guest token per attack (session was cleared by the guard)
function guestToken(string $baseUrl, string $cookieFile): string {
    $loginPage = httpGet("{$baseUrl}/login.php", $cookieFile);
    return csrfFromBody($loginPage);
}

// J: PO creation POST
$poAttack = httpPost("{$baseUrl}/reseller_po_saya.php", [
    'action' => 'create_po',
    'items' => [$testProductId => 3],
    'csrf_token' => guestToken($baseUrl, $xcookie)
], $xcookie);
check($poAttack['status'] === 302 && str_contains($poAttack['headers'], 'login.php'),
    "J. PO creation POST from inactive X rejected (302 -> login.php, got {$poAttack['status']})");

// K: price proposal POST
$propAttack = httpPost("{$baseUrl}/reseller_etalase.php", [
    'action' => 'propose_price',
    'product_id' => $testProductId,
    'harga_diajukan' => 230000,
    'alasan' => 'Hack',
    'csrf_token' => guestToken($baseUrl, $xcookie)
], $xcookie);
check($propAttack['status'] === 302 && str_contains($propAttack['headers'], 'login.php'),
    "K. Price proposal POST from inactive X rejected (302 -> login.php, got {$propAttack['status']})");

// L: reseller_id manipulation has no effect
$fakeIdAttack = httpPost("{$baseUrl}/reseller_penjualan.php", [
    'action' => 'create_sale',
    'product_id' => $testProductId,
    'qty' => 2,
    'customer_name' => 'Hacker2',
    'reseller_id' => $resellerYId,
    'csrf_token' => guestToken($baseUrl, $xcookie)
], $xcookie);
check($fakeIdAttack['status'] === 302 && str_contains($fakeIdAttack['headers'], 'login.php'),
    "L. POST with fake reseller_id rejected (302 -> login.php, got {$fakeIdAttack['status']})");

// L: X cannot re-activate itself (RBAC on admin-only page)
$selfActivate = httpPost("{$baseUrl}/reseller.php", [
    'action' => 'toggle_status',
    'id' => $resellerXId,
    'status' => 'active',
    'csrf_token' => guestToken($baseUrl, $xcookie)
], $xcookie);
check($selfActivate['status'] === 302, "L. X cannot self-activate via /reseller.php (blocked by RBAC, got {$selfActivate['status']})");
check(resellerStatus($pdo, $resellerXId) === 'inactive', "L. X status remains 'inactive' after self-activation attempt");

echo "\n=================================================================\n";
echo "SCENARIO M: NO DATA CHANGED BY REJECTED REQUESTS\n";
echo "=================================================================\n";

$after = [
    'consignment' => (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerXId} AND product_id = {$testProductId}")->fetchColumn(),
    'sales' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_sales WHERE reseller_id = {$resellerXId}")->fetchColumn(),
    'invoices' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_invoices WHERE reseller_id = {$resellerXId}")->fetchColumn(),
    'po' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_purchase_orders WHERE reseller_id = {$resellerXId}")->fetchColumn(),
    'proposals' => (int)$pdo->query("SELECT COUNT(*) FROM reseller_price_proposals WHERE reseller_id = {$resellerXId}")->fetchColumn(),
];
check($after['consignment'] === $snap['consignment'], "M. Consignment stock unchanged ({$after['consignment']})");
check($after['sales'] === $snap['sales'], "M. Sales count unchanged ({$after['sales']})");
check($after['invoices'] === $snap['invoices'], "M. Invoice count unchanged ({$after['invoices']})");
check($after['po'] === $snap['po'], "M. PO count unchanged ({$after['po']})");
check($after['proposals'] === $snap['proposals'], "M. Price proposals unchanged ({$after['proposals']})");

// Y unaffected
$yConsignment = (int)$pdo->query("SELECT stock_consignment FROM reseller_stocks WHERE reseller_id = {$resellerYId} AND product_id = {$testProductId}")->fetchColumn();
$ySales = (int)$pdo->query("SELECT COUNT(*) FROM reseller_sales WHERE reseller_id = {$resellerYId}")->fetchColumn();
check($yConsignment === 0 && $ySales === 0, "P. Reseller Y data untouched by X's deactivation");

echo "\n=================================================================\n";
echo "SCENARIO N & O: OWNER REACTIVATES, X WORKS AGAIN\n";
echo "=================================================================\n";

setStatusHttp($baseUrl, $ownercookie, $ownerCsrf, $resellerXId, 'active');
check(resellerStatus($pdo, $resellerXId) === 'active', "N. Owner reactivated Reseller X (status 'active')");

@unlink($xcookie);
check(loginUser($baseUrl, 'uact_x', $xPass, $xcookie), "O. X login succeeded after reactivation");
$xdash2 = httpGet("{$baseUrl}/reseller_dashboard.php", $xcookie);
check($xdash2['status'] === 200, "O. X dashboard accessible again (HTTP 200, got {$xdash2['status']})");
$xet = httpGet("{$baseUrl}/reseller_etalase.php", $xcookie);
check($xet['status'] === 200, "O. X etalase accessible again (HTTP 200, got {$xet['status']})");

echo "\n=================================================================\n";
echo "SCENARIO Q: OWNER FUNCTIONS UNCHANGED\n";
echo "=================================================================\n";

$ownerDashboard = httpGet("{$baseUrl}/dashboard.php", $ownercookie);
check($ownerDashboard['status'] === 200, "Q. Owner dashboard works (HTTP 200)");
$ownerResellerPage = httpGet("{$baseUrl}/reseller.php", $ownercookie);
check($ownerResellerPage['status'] === 200, "Q. Owner reseller management works (HTTP 200)");

$yend = httpGet("{$baseUrl}/reseller_dashboard.php", $ycookie);
check($yend['status'] === 200, "P. Y dashboard still accessible at end of test (HTTP 200)");

echo "\n=================================================================\n";
echo "CLEANUP\n";
echo "=================================================================\n";

try {
    $pdo->exec("DELETE FROM stock_movements WHERE source_type LIKE 'reseller_%' AND source_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
    $pdo->exec("DELETE FROM reseller_po_items WHERE po_id IN (SELECT id FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
    $pdo->exec("DELETE FROM reseller_purchase_orders WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
    $pdo->exec("DELETE FROM reseller_payment_allocations WHERE payment_id IN (SELECT id FROM reseller_payments WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
    $pdo->exec("DELETE FROM reseller_payments WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
    $pdo->exec("DELETE FROM reseller_invoices WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
    $pdo->exec("DELETE FROM reseller_sale_items WHERE sale_id IN (SELECT id FROM reseller_sales WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')))");
    $pdo->exec("DELETE FROM reseller_sales WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
    $pdo->exec("DELETE FROM reseller_price_proposals WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
    $pdo->exec("DELETE FROM reseller_stocks WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
    $pdo->exec("DELETE FROM reseller_products WHERE reseller_id IN (SELECT id FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y'))");
    $pdo->exec("DELETE FROM resellers WHERE kode_reseller IN ('RSL-ACT-X','RSL-ACT-Y')");
    $pdo->exec("DELETE FROM users WHERE username IN ('uact_owner','uact_x','uact_y')");
    $pdo->exec("DELETE FROM products WHERE id = {$testProductId}");
    echo "  Cleanup completed.\n";
} catch (Throwable $e) {
    echo "  [WARN] Cleanup failed: {$e->getMessage()}\n";
}

echo "\n=================================================================\n";
echo "INACTIVE RESELLER GUARD TEST SUMMARY\n";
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
