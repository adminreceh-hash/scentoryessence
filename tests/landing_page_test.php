<?php
declare(strict_types=1);

/**
 * LANDING PAGE TEST — index.php as IR Parfum public landing
 * Test DB (isolated): irparfum_test_stabilization (CLI render + HTTP 8080)
 * Final-DB verification block: clearly marked, ir_collections_fix only.
 *
 * Covers:
 *  L1  / renders all reference sections, brand IR Parfum, no old brand
 *  L2  No fabricated dummy products (their names must never appear)
 *  L3  Empty-state when products empty / real card when products exist
 *  L4  Product image resolution: published media URL renders, invalid value -> placeholder
 *  L5  / is public for logged-in users too (no dashboard redirect)
 *  L6  Final DB: empty-state + real identity values from pengaturan
 */

$root = dirname(__DIR__);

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

function renderIndex(array $env): string {
    // Merge with the current environment (Windows proc_open replaces the
    // whole env, so SystemRoot etc. must be carried over) and always use
    // non-empty passwords (Windows API deletes empty env values).
    $fullEnv = array_merge(getenv(), $env);
    $cmd = ['C:/laragon/bin/php/php-8.4.28-nts-Win32-vs17-x64/php.exe', dirname(__DIR__) . '/index.php'];
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__), $fullEnv);
    if (!is_resource($process)) {
        return '';
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    return $out;
}

// Bootstrap aplikasi SEBELUM output apa pun
putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME=irparfum_test_stabilization");
putenv("DB_USER=root");
putenv("DB_PASS=");
require_once $root . '/config/config.php';
$pdo = (new Database())->getConnection();

// Selaraskan identitas brand di DB test (landing membaca pengaturan);
// 6 kunci saja, pola yang sama dengan database final.
$testIdentity = [
    'nama_toko' => 'IR Parfum',
    'deskripsi_toko' => 'Haute Parfumerie & Signature Pure Extrait',
    'alamat_toko' => 'Karawang, Jawa Barat',
    'telepon_toko' => '089675680364',
    'email_toko' => 'ircollections025@gmail.com',
    'catatan_struk' => 'Terima kasih telah berbelanja di IR Parfum.',
];
$updIdentity = $pdo->prepare('UPDATE pengaturan SET nilai = :nilai WHERE kunci = :kunci');
foreach ($testIdentity as $kunci => $nilai) {
    $updIdentity->execute([':kunci' => $kunci, ':nilai' => $nilai]);
}

echo "=================================================================\n";
echo "L1-L3 (CLI, TEST DB): SECTIONS, BRAND, NO DUMMIES\n";
echo "=================================================================\n";

// Ensure 0003 columns on test DB (idempotent)
$columns = [
    'image_path' => 'ADD COLUMN `image_path` varchar(255) DEFAULT NULL AFTER `deskripsi`',
    'kategori_aroma' => 'ADD COLUMN `kategori_aroma` varchar(100) DEFAULT NULL AFTER `image_path`',
    'karakter_aroma' => 'ADD COLUMN `karakter_aroma` text DEFAULT NULL AFTER `kategori_aroma`',
    'label_produk' => 'ADD COLUMN `label_produk` varchar(100) DEFAULT NULL AFTER `karakter_aroma`',
];
$checkCol = $pdo->prepare(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = 'irparfum_test_stabilization' AND TABLE_NAME = 'products' AND COLUMN_NAME = :column"
);
foreach ($columns as $name => $ddl) {
    $checkCol->execute([':column' => $name]);
    if ((int) $checkCol->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `products` {$ddl}");
    }
}

$cli = renderIndex(['DB_HOST' => '127.0.0.1', 'DB_NAME' => 'irparfum_test_stabilization', 'DB_USER' => 'ir_collections_test', 'DB_PASS' => 'IrTestDb9x!Pass']);
check(str_contains($cli, 'id="koleksi"'), 'L1. Section #koleksi ada');
check(str_contains($cli, 'id="filosofi"'), 'L1. Section #filosofi ada');
check(str_contains($cli, 'id="arsitektur"'), 'L1. Section #arsitektur ada');
check(!str_contains($cli, 'id="konsultasi"'), 'L1. Section #konsultasi TIDAK ada (tanpa konsultasi)');
check(str_contains($cli, 'landing-navbar'), 'L1. Navbar landing ada');
check(str_contains($cli, 'landing-footer'), 'L1. Footer landing ada');
check(str_contains($cli, 'IR Parfum'), 'L1. Brand IR Parfum tampil');
check(!str_contains($cli, 'Scentory Essence'), 'L1. Tidak ada brand lama');
check(!str_contains($cli, 'Fatal error') && !str_contains($cli, 'Uncaught'), 'L1. Tidak ada error PHP');
check(!str_contains($cli, 'wa.me'), 'L1. Tidak ada kontak/tautan WhatsApp di landing');
check(!str_contains($cli, 'Konsultasi'), 'L1. Tidak ada kata Konsultasi di landing');
check(!str_contains($cli, 'trigger-quick-order'), 'L1. Tombol pesan WhatsApp (drawer) tidak ada');
check(str_contains($cli, 'assets/vanallure.jpeg'), 'L1. Hero memakai gambar assets/vanallure.jpeg');
$dummyNames = ['IR Parfum Signature No. 5', 'Vanilla Oud Velvet', 'Rose Damask Imperiale', 'Bleu Sauvage Extrait'];
foreach ($dummyNames as $dn) {
    check(!str_contains($cli, $dn), "L2. Produk dummy '{$dn}' TIDAK muncul");
}
$productCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
if ($productCount === 0) {
    check(str_contains($cli, 'slider-empty-state'), 'L3. Empty-state slider tampil saat tidak ada produk');
} else {
    check(!str_contains($cli, 'slider-empty-state'), 'L3. Slider memuat kartu produk nyata (DB test tidak kosong)');
}

echo "\n=================================================================\n";
echo "L4-L5 (HTTP, TEST DB): PRODUK NYATA + PUBLIK UNTUK USER LOGIN\n";
echo "=================================================================\n";

$baseUrl = 'http://irparfum2.test:8080';
$cookieDir = sys_get_temp_dir() . '/landing_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

$http = httpGet("{$baseUrl}/");
check($http['status'] === 200, 'L1. HTTP GET / returns 200');
check(str_contains($http['body'], 'IR Parfum'), 'L1. HTTP body memuat brand IR Parfum');
check(!str_contains($http['body'], 'Fatal error'), 'L1. HTTP body tanpa error PHP');

// Test product with published media image
$pdo->exec("DELETE FROM products WHERE name LIKE 'LAND-TEST%'");
$pdo->exec("INSERT INTO formulas (name, notes) VALUES ('LAND-TEST Formula', 'test') ON DUPLICATE KEY UPDATE notes = notes");
$formulaId = (int) $pdo->query("SELECT id FROM formulas WHERE name = 'LAND-TEST Formula' LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT IGNORE INTO bulk_liquids (formula_id, volume_ml, min_ml) VALUES (:fid, 0.00, 100.00)")->execute([':fid' => $formulaId]);

$mediaFileDir = MEDIA_STORAGE_DIR . DIRECTORY_SEPARATOR . date('Y') . DIRECTORY_SEPARATOR . date('m');
if (!is_dir($mediaFileDir)) {
    mkdir($mediaFileDir, 0755, true);
}
$storedName = 'landtest' . bin2hex(random_bytes(8)) . '.png';
$mediaFilePath = $mediaFileDir . DIRECTORY_SEPARATOR . $storedName;
$img = imagecreatetruecolor(60, 60);
imagefill($img, 0, 0, imagecolorallocate($img, 184, 146, 74));
imagepng($img, $mediaFilePath);
imagedestroy($img);
$pdo->prepare("INSERT INTO media (title, description, alt_text, original_filename, stored_filename, storage_path, mime_type, file_size, width, height, status, sort_order, uploaded_by)
    VALUES ('LAND-TEST Media', '', 'landing alt', 'land.png', :stored, :path, 'image/png', :size, 60, 60, 'PUBLISHED', 1, NULL)")
    ->execute([
        ':stored' => $storedName,
        ':path' => date('Y') . '/' . date('m') . '/' . $storedName,
        ':size' => filesize($mediaFilePath),
    ]);
$mediaId = (int) $pdo->lastInsertId();
$validMediaUrl = 'media_public.php?id=' . $mediaId;

$pdo->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi, image_path, kategori_aroma, karakter_aroma, label_produk)
    VALUES ('LAND-TEST Oud Royal 50ml', :fid, NULL, 50, 10, 5, 350000, 'LAND-TEST deskripsi nyata', :img, 'Woody Oriental', 'Top: Bergamot', 'Signature Test')")
    ->execute([':fid' => $formulaId, ':img' => $validMediaUrl]);

// Invalid image_path product -> placeholder, no dangerous src
$pdo->prepare("INSERT INTO products (name, formula_id, bottle_material_id, size_ml, stock, min_stock, harga_jual, deskripsi, image_path, kategori_aroma, karakter_aroma, label_produk)
    VALUES ('LAND-TEST Broken Image', :fid, NULL, 30, 4, 2, 200000, 'LAND-TEST tanpa gambar valid', 'https://evil.example/x.jpg', 'Floral', 'Top: Rose', 'Test Label')")
    ->execute([':fid' => $formulaId]);

$http2 = httpGet("{$baseUrl}/");
check(str_contains($http2['body'], 'LAND-TEST Oud Royal 50ml'), 'L3. Kartu produk nyata tampil (nama)');
check(str_contains($http2['body'], 'Rp 350.000'), 'L3. Kartu produk nyata tampil (harga)');
check(str_contains($http2['body'], $validMediaUrl), 'L4. Gambar produk memakai URL media PUBLISHED');
check(str_contains($http2['body'], 'LAND-TEST Broken Image'), 'L3. Produk kedua tampil');
check(!str_contains($http2['body'], 'evil.example'), 'L4. image_path invalid TIDAK dirender sebagai src');

// L5: public for logged-in users (no dashboard redirect)
$pdo->exec("DELETE FROM users WHERE username = 'land_user'");
$landUserPass = 'LandUserPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('land_user', :p, 'Land User', 'landuser@example.test', 'admin')")
    ->execute([':p' => password_hash($landUserPass, PASSWORD_DEFAULT)]);
$userCookie = "{$cookieDir}/land_user.txt";
@unlink($userCookie);
check(loginUser($baseUrl, 'land_user', $landUserPass, $userCookie), 'L5. User login berhasil');
$loggedInVisit = httpGet("{$baseUrl}/", $userCookie);
check($loggedInVisit['status'] === 200, 'L5. GET / dengan cookie login tetap 200 (bukan redirect dashboard)');
check(!str_contains($loggedInVisit['headers'], 'Location: dashboard.php'), 'L5. Tidak ada redirect ke dashboard');

// Cleanup test artifacts
$pdo->exec("DELETE FROM products WHERE name LIKE 'LAND-TEST%'");
$pdo->exec("DELETE FROM bulk_liquids WHERE formula_id = {$formulaId}");
$pdo->exec("DELETE FROM formulas WHERE id = {$formulaId}");
$pdo->exec("DELETE FROM media WHERE title = 'LAND-TEST Media'");
$pdo->exec("DELETE FROM users WHERE username = 'land_user'");
@unlink($mediaFilePath);

echo "\n=================================================================\n";
echo "L6 (VERIFIKASI KHUSUS DATABASE FINAL): EMPTY-STATE + IDENTITAS\n";
echo "=================================================================\n";

$finalDbPass = getenv('FINAL_DB_PASS');
if ($finalDbPass === false || $finalDbPass === '') {
    echo "  [SKIP] L6: FINAL_DB_PASS tidak diset (verifikasi DB final dilewati)\n";
    echo "\nLANDING PAGE TEST SUMMARY\n";
    echo "Total Passed: {$passCount}\n";
    echo "Total Failed: {$failCount}\n";
    exit($failCount > 0 ? 1 : 0);
}

$finalCli = renderIndex([
    'DB_HOST' => '127.0.0.1',
    'DB_NAME' => 'ir_collections_fix',
    'DB_USER' => 'ir_collections_app',
    'DB_PASS' => $finalDbPass,
]);
$finalProducts = (int) (new PDO('mysql:host=127.0.0.1;dbname=ir_collections_fix;charset=utf8mb4', 'ir_collections_app', $finalDbPass))->query('SELECT COUNT(*) FROM products')->fetchColumn();
if ($finalProducts === 0) {
    check(str_contains($finalCli, 'slider-empty-state'), 'L6. DB final: empty-state tampil (produk final kosong)');
    check(!str_contains($finalCli, 'id="slidePrevBtn"'), 'L6. DB final: kontrol slider disembunyikan saat kosong');
    check(!str_contains($finalCli, '01</span> / <span id="sliderTotalIdx">00'), 'L6. DB final: tidak ada indikator 01 / 00 saat kosong');
} else {
    check(true, 'L6. DB final: produk sudah ada, empty-state tidak diharapkan (skip)');
}
check(str_contains($finalCli, 'ircollections025@gmail.com'), 'L6. DB final: email kontak tampil');
check(!str_contains($finalCli, '089675680364'), 'L6. DB final: nomor WA tidak tampil (kontak WA dihapus)');
check(str_contains($finalCli, 'Karawang, Jawa Barat'), 'L6. DB final: alamat tampil');
check(!str_contains($finalCli, 'Scentory'), 'L6. DB final: tanpa brand lama');

echo "\n=================================================================\n";
echo "LANDING PAGE TEST SUMMARY\n";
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
