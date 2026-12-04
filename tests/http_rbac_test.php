<?php
declare(strict_types=1);

/**
 * LIVE HTTP RBAC & SECURITY END-TO-END VERIFICATION
 * Target: http://irparfum2.test/
 * Runtime: PHP 8.4.28
 * Database: irparfum_test_stabilization
 */

putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME=irparfum_test_stabilization");
putenv("DB_USER=root");
putenv("DB_PASS=");

require_once __DIR__ . '/../config/config.php';

$pdo = (new Database())->getConnection();

// Ensure test users exist with known test passwords
$testUsers = [
    'admin_test'  => ['role' => 'admin',  'pass' => 'AdminSecret123!#',  'name' => 'Admin Tester'],
    'kasir_test'  => ['role' => 'kasir',  'pass' => 'KasirSecret123!#',  'name' => 'Kasir Tester'],
    'gudang_test' => ['role' => 'gudang', 'pass' => 'GudangSecret123!#', 'name' => 'Gudang Tester']
];

foreach ($testUsers as $u => $d) {
    $hash = password_hash($d['pass'], PASSWORD_DEFAULT);
    $pdo->prepare("DELETE FROM users WHERE username = :u")->execute([':u' => $u]);
    $stmt = $pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) 
        VALUES (:u, :p, :n, :e, :r)");
    $stmt->execute([
        ':u' => $u,
        ':p' => $hash,
        ':n' => $d['name'],
        ':e' => "{$u}@example.test",
        ':r' => $d['role']
    ]);
}

$baseUrl = 'http://irparfum2.test:8080';
$cookieDir = sys_get_temp_dir() . '/irparfum_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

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
    // 1. GET login page to obtain CSRF token and session cookie
    $get = httpGet("{$baseUrl}/login.php", $cookieFile);
    if ($get['status'] !== 200) {
        return false;
    }
    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $get['body'], $matches)) {
        return false;
    }
    $csrfToken = $matches[1];

    // 2. POST credentials
    $post = httpPost("{$baseUrl}/login.php", [
        'username' => $username,
        'password' => $password,
        'csrf_token' => $csrfToken
    ], $cookieFile);

    // Expect 302 redirect to dashboard.php
    return $post['status'] === 302 && str_contains($post['headers'], 'dashboard.php');
}

echo "=================================================================\n";
echo "1. HTTP UNAUTHENTICATED ACCESS GUARDS (GUEST)\n";
echo "=================================================================\n";

$guestPages = [
    'dashboard.php',
    'material.php',
    'customer.php',
    'users.php',
    'pembelian.php',
    'penjualan.php',
    'aset.php',
    'formula.php'
];

foreach ($guestPages as $page) {
    $res = httpGet("{$baseUrl}/{$page}");
    $redirectsToLogin = ($res['status'] === 302 && str_contains($res['headers'], 'login.php'));
    check($redirectsToLogin, "Unauthenticated GET /{$page} redirects (302) to login.php");
}

echo "\n=================================================================\n";
echo "2. HTTP AUTHENTICATED SESSION FOR KASIR\n";
echo "=================================================================\n";

$kasirCookie = "{$cookieDir}/kasir.txt";
@unlink($kasirCookie);

$kasirLogin = loginUser($baseUrl, 'kasir_test', 'KasirSecret123!#', $kasirCookie);
check($kasirLogin, "Kasir login successfully authenticated with session cookie");

// Kasir ALLOWED pages
$kasirAllowed = ['dashboard.php', 'penjualan.php', 'stok.php', 'laporan.php'];
foreach ($kasirAllowed as $page) {
    $res = httpGet("{$baseUrl}/{$page}", $kasirCookie);
    check($res['status'] === 200, "Kasir allowed to access /{$page} (HTTP 200)");
}

// Kasir FORBIDDEN pages
$kasirForbidden = ['material.php', 'formula.php', 'produksi.php', 'produk.php', 'pembelian.php', 'customer.php', 'users.php', 'aset.php'];
foreach ($kasirForbidden as $page) {
    $res = httpGet("{$baseUrl}/{$page}", $kasirCookie);
    $blocked = ($res['status'] === 302 && str_contains($res['headers'], 'unauthorized.php'));
    check($blocked, "Kasir FORBIDDEN to access /{$page} -> redirected to unauthorized.php (302)");
}

echo "\n=================================================================\n";
echo "3. HTTP AUTHENTICATED SESSION FOR GUDANG\n";
echo "=================================================================\n";

$gudangCookie = "{$cookieDir}/gudang.txt";
@unlink($gudangCookie);

$gudangLogin = loginUser($baseUrl, 'gudang_test', 'GudangSecret123!#', $gudangCookie);
check($gudangLogin, "Gudang login successfully authenticated with session cookie");

// Gudang ALLOWED pages
$gudangAllowed = ['dashboard.php', 'material.php', 'formula.php', 'produksi.php', 'produk.php', 'pembelian.php', 'stok.php', 'aset.php'];
foreach ($gudangAllowed as $page) {
    $res = httpGet("{$baseUrl}/{$page}", $gudangCookie);
    check($res['status'] === 200, "Gudang allowed to access /{$page} (HTTP 200)");
}

// Gudang FORBIDDEN pages
$gudangForbidden = ['penjualan.php', 'customer.php', 'vendor.php', 'kategori.php', 'users.php', 'pengaturan.php'];
foreach ($gudangForbidden as $page) {
    $res = httpGet("{$baseUrl}/{$page}", $gudangCookie);
    $blocked = ($res['status'] === 302 && str_contains($res['headers'], 'unauthorized.php'));
    check($blocked, "Gudang FORBIDDEN to access /{$page} -> redirected to unauthorized.php (302)");
}

echo "\n=================================================================\n";
echo "4. HTTP AUTHENTICATED SESSION FOR ADMIN\n";
echo "=================================================================\n";

$adminCookie = "{$cookieDir}/admin.txt";
@unlink($adminCookie);

$adminLogin = loginUser($baseUrl, 'admin_test', 'AdminSecret123!#', $adminCookie);
check($adminLogin, "Admin login successfully authenticated with session cookie");

$adminAllowed = ['dashboard.php', 'material.php', 'formula.php', 'produksi.php', 'produk.php', 'pembelian.php', 'penjualan.php', 'customer.php', 'vendor.php', 'kategori.php', 'aset.php', 'users.php', 'pengaturan.php'];
foreach ($adminAllowed as $page) {
    $res = httpGet("{$baseUrl}/{$page}", $adminCookie);
    check($res['status'] === 200, "Admin allowed to access /{$page} (HTTP 200)");
}

echo "\n=================================================================\n";
echo "5. CSRF PROTECTION & MUTATION SAFEGUARDS\n";
echo "=================================================================\n";

// POST to customer.php without CSRF token
$badPost = httpPost("{$baseUrl}/customer.php", ['action' => 'create', 'nama' => 'Hacker Attack'], $adminCookie);
check($badPost['status'] === 403, "POST request without CSRF token is rejected with HTTP 403 Forbidden");

// POST with invalid CSRF token
$fakePost = httpPost("{$baseUrl}/customer.php", ['action' => 'create', 'nama' => 'Hacker Attack', 'csrf_token' => 'invalid_fake_token_123'], $adminCookie);
check($fakePost['status'] === 403, "POST request with spoofed CSRF token is rejected with HTTP 403 Forbidden");

echo "\n=================================================================\n";
echo "HTTP RBAC & SECURITY TEST SUMMARY:\n";
echo "Total Assertions Passed: {$passCount}\n";
echo "Total Assertions Failed: {$failCount}\n";
if ($failCount > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
} else {
    echo "ALL HTTP RBAC & SECURITY TESTS VERIFIED AND PASSED (100% SUCCEEDED)!\n";
    exit(0);
}
