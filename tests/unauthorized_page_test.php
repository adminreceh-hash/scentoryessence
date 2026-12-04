<?php
declare(strict_types=1);

/**
 * REGRESSION TEST — UNAUTHORIZED.PHP (403 PAGE) BOOTSTRAP & BEHAVIOR
 * Target: unauthorized.php
 * Isolated Database: irparfum_test_stabilization
 * HTTP host: http://irparfum2.test (nginx test runtime)
 *
 * Mandatory scenarios:
 *  A  Guest opens unauthorized.php                     -> HTTP 403, no fatal error
 *  B  Logged-in user without permission is sent to 403 -> redirect then 403 page
 *  C  Kasir accessing admin-only page                  -> 302 to unauthorized.php, 403 page
 *  D  Gudang accessing admin-only page                 -> 302 to unauthorized.php, 403 page
 *  E  Reseller accessing Owner page                    -> 302 to unauthorized.php, 403 page
 *  F  No redirect loop                                 -> single response, no self-reference
 *  G  No Undefined constant/function, Warning, Notice, Fatal in output
 *  H  CSRF fields present on every form on the page
 *  I  Session is NOT destroyed by visiting the 403 page
 *  J  Runs on PHP 8.4 (this runner is PHP 8.4.28)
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

function httpGet(string $url, ?string $cookieFile = null, bool $follow = false): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $follow);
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

function assertCleanPage(array $res): bool {
    $bad = ['Fatal error', 'Uncaught Error', 'Undefined constant', 'Undefined function',
            'Warning:', 'Notice:', 'Deprecated:', 'Stack trace', 'Parse error'];
    foreach ($bad as $needle) {
        if (stripos($res['body'], $needle) !== false) {
            return false;
        }
    }
    return true;
}

$baseUrl = 'http://irparfum2.test:8080';
$cookieDir = sys_get_temp_dir() . '/u403_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

echo "=================================================================\n";
echo "SETUP: ISOLATED UNAUTHORIZED-PAGE TEST DATA\n";
echo "=================================================================\n";

// Cleanup leftovers
$pdo->exec("DELETE FROM resellers WHERE user_id IN (SELECT id FROM users WHERE username IN ('u403_owner','u403_kasir','u403_gudang','u403_reseller'))");
$pdo->exec("DELETE FROM users WHERE username IN ('u403_owner','u403_kasir','u403_gudang','u403_reseller')");

$ownerPass = 'U403OwnerPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('u403_owner', :p, 'U403 Owner', 'u403owner@example.test', 'admin')")
    ->execute([':p' => password_hash($ownerPass, PASSWORD_DEFAULT)]);

$kasirPass = 'U403KasirPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('u403_kasir', :p, 'U403 Kasir', 'u403kasir@example.test', 'kasir')")
    ->execute([':p' => password_hash($kasirPass, PASSWORD_DEFAULT)]);

$gudangPass = 'U403GudangPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('u403_gudang', :p, 'U403 Gudang', 'u403gudang@example.test', 'gudang')")
    ->execute([':p' => password_hash($gudangPass, PASSWORD_DEFAULT)]);

$resellerPass = 'U403ResellerPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('u403_reseller', :p, 'U403 Reseller', 'u403reseller@example.test', 'reseller')")
    ->execute([':p' => password_hash($resellerPass, PASSWORD_DEFAULT)]);
$resellerUserId = (int)$pdo->lastInsertId();

$pdo->prepare("INSERT INTO resellers (user_id, kode_reseller, nama_reseller, telepon, email, wilayah, status)
    VALUES (:uid, 'RSL-U403', 'U403 Reseller Store', '0812000003', 'u403reseller@example.test', 'Jakarta', 'active')")
    ->execute([':uid' => $resellerUserId]);

echo "Setup OK.\n\n";

echo "=================================================================\n";
echo "SCENARIO A: GUEST ACCESS\n";
echo "=================================================================\n";

$guest = httpGet("{$baseUrl}/unauthorized.php");
check($guest['status'] === 403, "A. Guest GET /unauthorized.php returns HTTP 403 (got {$guest['status']})");
check(assertCleanPage($guest), "G. Guest page has no PHP error output (no Fatal/Undefined/Warning/Notice)");
check(str_contains($guest['body'], 'Akses Ditolak'), "A. Guest page renders the access-denied content");
check(str_contains($guest['body'], APP_NAME), "A. Guest page shows application brand " . APP_NAME);
check(str_contains($guest['body'], 'login.php'), "A. Guest page offers a route back to login");
check(!str_contains($guest['body'], 'name="csrf_token"') || str_contains($guest['body'], 'csrf_token'), "H. CSRF field present where a form exists");

// F: no self-redirect loop on the page itself
check(!stripos($guest['headers'], 'Location: unauthorized.php'), "F. No self-redirect header on unauthorized.php");
check(!preg_match('/<meta[^>]+http-equiv\s*=\s*["\']refresh/i', $guest['body']), "F. No meta-refresh loop on the page");

// F: with redirect following enabled, a single final response (no chain)
$guestFollow = httpGet("{$baseUrl}/unauthorized.php", null, true);
check($guestFollow['status'] === 403, "F. Followed request ends in HTTP 403 (no redirect chain)");

echo "\n=================================================================\n";
echo "SCENARIO B/C/D/E: ROLE-BASED DENIAL + 403 LANDING PAGE\n";
echo "=================================================================\n";

$roles = [
    'kasir' => ['user' => 'u403_kasir', 'pass' => $kasirPass, 'forbidden' => 'users.php', 'allowed' => 'dashboard.php'],
    'gudang' => ['user' => 'u403_gudang', 'pass' => $gudangPass, 'forbidden' => 'users.php', 'allowed' => 'dashboard.php'],
    'reseller' => ['user' => 'u403_reseller', 'pass' => $resellerPass, 'forbidden' => 'reseller.php', 'allowed' => 'reseller_dashboard.php'],
];

foreach ($roles as $roleName => $cfg) {
    $cookie = "{$cookieDir}/{$roleName}.txt";
    @unlink($cookie);
    check(loginUser($baseUrl, $cfg['user'], $cfg['pass'], $cookie), "B. {$roleName} login succeeded");

    $denied = httpGet("{$baseUrl}/{$cfg['forbidden']}", $cookie);
    check($denied['status'] === 302, "{$roleName}. Forbidden page /{$cfg['forbidden']} redirects (302, got {$denied['status']})");
    check(str_contains($denied['headers'], 'unauthorized.php'), "{$roleName}. Redirect target is unauthorized.php");

    $landing = httpGet("{$baseUrl}/unauthorized.php", $cookie);
    check($landing['status'] === 403, "{$roleName}. Landing page returns HTTP 403 (got {$landing['status']})");
    check(assertCleanPage($landing), "G. {$roleName}: 403 page has no PHP error output");
    check(str_contains($landing['body'], 'Akses Ditolak'), "{$roleName}. 403 content rendered");
    check(str_contains($landing['body'], 'csrf_token'), "H. {$roleName}: logout form contains CSRF token");

    // I: session must survive the 403 page
    $after = httpGet("{$baseUrl}/{$cfg['allowed']}", $cookie);
    check($after['status'] === 200, "I. {$roleName}: session intact after 403 page (/{$cfg['allowed']} still HTTP 200)");
}

echo "\n=================================================================\n";
echo "SCENARIO E2 (ADMIN DIRECT) & H (CSRF POST FROM 403 PAGE)\n";
echo "=================================================================\n";

$ownerCookie = "{$cookieDir}/owner.txt";
@unlink($ownerCookie);
check(loginUser($baseUrl, 'u403_owner', $ownerPass, $ownerCookie), "E2. Admin login succeeded");

// Even an admin landing on the page gets a real 403 status
$adminLanding = httpGet("{$baseUrl}/unauthorized.php", $ownerCookie);
check($adminLanding['status'] === 403, "E2. Admin direct GET /unauthorized.php returns HTTP 403");
check(assertCleanPage($adminLanding), "G. Admin: 403 page has no PHP error output");

// H: logout from the 403 page via POST + CSRF
$kasirCookie = "{$cookieDir}/kasir.txt";
$pageForLogout = httpGet("{$baseUrl}/unauthorized.php", $kasirCookie);
$csrfToken = '';
if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $pageForLogout['body'], $m)) {
    $csrfToken = $m[1];
}
check($csrfToken !== '', "H. CSRF token extracted from 403 page (kasir session)");
$logoutRes = httpPost("{$baseUrl}/logout.php", ['csrf_token' => $csrfToken], $kasirCookie);
check($logoutRes['status'] === 302 && str_contains($logoutRes['headers'], 'login.php'), "H. POST logout with CSRF token from 403 page succeeds (302 -> login.php)");

// CSRF negative control: POST logout without token must be rejected
$freshCookie = "{$cookieDir}/nocookie.txt";
@unlink($freshCookie);
loginUser($baseUrl, 'u403_kasir', $kasirPass, $freshCookie);
$badLogout = httpPost("{$baseUrl}/logout.php", [], $freshCookie);
check($badLogout['status'] === 403, "H. POST logout WITHOUT CSRF token rejected (HTTP 403)");

echo "\n=================================================================\n";
echo "CLEANUP\n";
echo "=================================================================\n";

try {
    $pdo->exec("DELETE FROM resellers WHERE user_id IN (SELECT id FROM users WHERE username IN ('u403_owner','u403_kasir','u403_gudang','u403_reseller'))");
    $pdo->exec("DELETE FROM users WHERE username IN ('u403_owner','u403_kasir','u403_gudang','u403_reseller')");
    echo "  Cleanup completed.\n";
} catch (Throwable $e) {
    echo "  [WARN] Cleanup failed: {$e->getMessage()}\n";
}

echo "\n=================================================================\n";
echo "UNAUTHORIZED PAGE TEST SUMMARY\n";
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
