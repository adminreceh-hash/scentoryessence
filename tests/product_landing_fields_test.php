<?php
declare(strict_types=1);

/**
 * PRODUCT LANDING FIELDS TEST — migration 0003 columns + strict image_path validation
 * Isolated Database: irparfum_test_stabilization
 * HTTP host: http://irparfum2.test:8080 (nginx test runtime with forced test DB)
 *
 * Covers:
 *  P1  Columns exist in test DB (0003 idempotent applier on test DB)
 *  P2  validateProductImagePath(): strict whitelist (unit)
 *  P3  Admin can save the 4 fields via produk.php (HTTP)
 *  P4  Invalid image_path is rejected and previous values are kept (HTTP)
 *  P5  Media URL must reference PUBLISHED media (unit + HTTP)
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

$baseUrl = 'http://irparfum2.test:8080';
$cookieDir = sys_get_temp_dir() . '/plf_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

echo "=================================================================\n";
echo "SETUP: PRODUCT LANDING FIELDS TEST\n";
echo "=================================================================\n";

// P1: ensure 0003 columns exist in the TEST database (idempotent applier)
$columns = [
    'image_path' => 'ADD COLUMN `image_path` varchar(255) DEFAULT NULL AFTER `deskripsi`',
    'kategori_aroma' => 'ADD COLUMN `kategori_aroma` varchar(100) DEFAULT NULL AFTER `image_path`',
    'karakter_aroma' => 'ADD COLUMN `karakter_aroma` text DEFAULT NULL AFTER `kategori_aroma`',
    'label_produk' => 'ADD COLUMN `label_produk` varchar(100) DEFAULT NULL AFTER `karakter_aroma`',
];
$checkCol = $pdo->prepare(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = 'products' AND COLUMN_NAME = :column"
);
foreach ($columns as $name => $ddl) {
    $checkCol->execute([':schema' => 'irparfum_test_stabilization', ':column' => $name]);
    if ((int) $checkCol->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE `products` {$ddl}");
    }
}
$haveCols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'irparfum_test_stabilization' AND TABLE_NAME = 'products' AND COLUMN_NAME IN ('image_path','kategori_aroma','karakter_aroma','label_produk')")->fetchAll(PDO::FETCH_COLUMN);
check(count($haveCols) === 4, 'P1. Keempat kolom landing ada di DB test');

// Ensure media table exists in test DB
$mediaMigration = file_get_contents(__DIR__ . '/../database/migrations/0002_media.sql');
foreach (array_filter(array_map('trim', explode(';', $mediaMigration))) as $statement) {
    $statement = trim((string) preg_replace('/^--.*$/m', '', $statement));
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}

// Test users
$pdo->exec("DELETE FROM users WHERE username IN ('plf_admin','plf_reseller')");
$pdo->exec("DELETE FROM resellers WHERE user_id IN (SELECT id FROM users WHERE username IN ('plf_admin','plf_reseller'))");
$adminPass = 'PlfAdminPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('plf_admin', :p, 'PLF Admin', 'plfadmin@example.test', 'admin')")
    ->execute([':p' => password_hash($adminPass, PASSWORD_DEFAULT)]);
$adminUserId = (int)$pdo->lastInsertId();

// Cleanup old test products
$pdo->exec("DELETE FROM products WHERE name LIKE 'PLF-TEST%'");

// Formula fixture (products FK requires a formula row)
$pdo->exec("INSERT INTO formulas (name, notes) VALUES ('PLF-TEST Formula', 'test fixture') ON DUPLICATE KEY UPDATE notes = notes");
$formulaId = (int) $pdo->query("SELECT id FROM formulas WHERE name = 'PLF-TEST Formula' LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT IGNORE INTO bulk_liquids (formula_id, volume_ml, min_ml) VALUES (:fid, 0.00, 100.00)")
    ->execute([':fid' => $formulaId]);

// PUBLISHED media fixture (physical file + row) for media_public.php?id=
$mediaFileDir = MEDIA_STORAGE_DIR . DIRECTORY_SEPARATOR . date('Y') . DIRECTORY_SEPARATOR . date('m');
if (!is_dir($mediaFileDir)) {
    mkdir($mediaFileDir, 0755, true);
}
$storedName = 'plftest' . bin2hex(random_bytes(8)) . '.png';
$mediaFilePath = $mediaFileDir . DIRECTORY_SEPARATOR . $storedName;
$img = imagecreatetruecolor(40, 40);
imagefill($img, 0, 0, imagecolorallocate($img, 180, 150, 60));
imagepng($img, $mediaFilePath);
imagedestroy($img);
$pdo->prepare("INSERT INTO media (title, description, alt_text, original_filename, stored_filename, storage_path, mime_type, file_size, width, height, status, sort_order, uploaded_by)
    VALUES ('PLF-TEST Media', '', 'plf alt', 'plf.png', :stored, :path, 'image/png', :size, 40, 40, 'PUBLISHED', 1, :uid)")
    ->execute([
        ':stored' => $storedName,
        ':path' => date('Y') . '/' . date('m') . '/' . $storedName,
        ':size' => filesize($mediaFilePath),
        ':uid' => $adminUserId,
    ]);
$mediaId = (int)$pdo->lastInsertId();
$validMediaUrl = 'media_public.php?id=' . $mediaId;
$draftMediaUrl = 'media_public.php?id=99999999';

echo "Setup OK. mediaId={$mediaId}\n\n";

echo "=================================================================\n";
echo "P2: validateProductImagePath() UNIT (STRICT WHITELIST)\n";
echo "=================================================================\n";

check(validateProductImagePath('assets/irparfum.png', $pdo) === 'assets/irparfum.png', 'P2. Aset lokal valid yang ada diterima');
check(validateProductImagePath('assets/hilang-tidak-ada.jpg', $pdo) === null, 'P2. Aset lokal yang tidak ada ditolak');
check(validateProductImagePath('../../config/config.php', $pdo) === null, 'P2. Path traversal ditolak');
check(validateProductImagePath('assets/../config/config.php', $pdo) === null, 'P2. Traversal dalam assets ditolak');
check(validateProductImagePath('C:\\laragon\\www\\x.png', $pdo) === null, 'P2. Absolute path ditolak');
check(validateProductImagePath('https://evil.example/x.jpg', $pdo) === null, 'P2. URL eksternal ditolak');
check(validateProductImagePath('javascript:alert(1)', $pdo) === null, 'P2. javascript: ditolak');
check(validateProductImagePath($validMediaUrl, $pdo) === $validMediaUrl, 'P2. URL media PUBLISHED valid diterima');
check(validateProductImagePath($draftMediaUrl, $pdo) === null, 'P2. URL media tidak-PUBLISHED ditolak');
check(validateProductImagePath('media_public.php?id=abc', $pdo) === null, 'P2. URL media non-numerik ditolak');
check(validateProductImagePath('', $pdo) === null, 'P2. String kosong -> null');
check(validateProductImagePath(null, $pdo) === null, 'P2. null -> null');

echo "\n=================================================================\n";
echo "P3-P5: SAVE VIA produk.php (HTTP)\n";
echo "=================================================================\n";

$adminCookie = "{$cookieDir}/plf_admin.txt";
@unlink($adminCookie);
check(loginUser($baseUrl, 'plf_admin', $adminPass, $adminCookie), 'P3. Admin login succeeded');
$page = httpGet("{$baseUrl}/produk.php", $adminCookie);
check($page['status'] === 200, 'P3. Admin can open /produk.php (HTTP 200)');
$csrf = csrfFromBody($page);
check($csrf !== '', 'P3. CSRF token extracted');

// P3: valid save (create with 4 fields, image_path = published media URL)
$save = httpPost("{$baseUrl}/produk.php", [
    'action' => 'save',
    'name' => 'PLF-TEST Eau de Test',
    'formula_id' => $formulaId,
    'size_ml' => 50,
    'min_stock' => 5,
    'harga_jual' => 250000,
    'deskripsi' => 'PLF deskripsi',
    'image_path' => $validMediaUrl,
    'kategori_aroma' => 'Woody Test',
    'karakter_aroma' => "Top: Bergamot\nBase: Oud",
    'label_produk' => 'Signature Test',
    'csrf_token' => $csrf,
], $adminCookie);
$row = $pdo->query("SELECT * FROM products WHERE name = 'PLF-TEST Eau de Test' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
check($row !== false, 'P3. Produk dengan 4 field tersimpan');
if ($row) {
    check($row['image_path'] === $validMediaUrl, 'P3. image_path tersimpan (URL media)');
    check($row['kategori_aroma'] === 'Woody Test', 'P3. kategori_aroma tersimpan');
    check($row['karakter_aroma'] === "Top: Bergamot\nBase: Oud", 'P3. karakter_aroma tersimpan');
    check($row['label_produk'] === 'Signature Test', 'P3. label_produk tersimpan');
}

// P4: invalid image_path rejected, values unchanged
$prodId = (int)$row['id'];
$badSave = httpPost("{$baseUrl}/produk.php", [
    'action' => 'save',
    'id' => $prodId,
    'name' => 'PLF-TEST Eau de Test',
    'formula_id' => $formulaId,
    'size_ml' => 50,
    'min_stock' => 5,
    'harga_jual' => 250000,
    'deskripsi' => 'PLF deskripsi',
    'image_path' => 'https://evil.example/x.jpg',
    'kategori_aroma' => 'Woody Test',
    'karakter_aroma' => "Top: Bergamot\nBase: Oud",
    'label_produk' => 'Signature Test',
    'csrf_token' => $csrf,
], $adminCookie);
check(str_contains($badSave['body'], 'image_path tidak valid'), 'P4. Pesan error image_path tidak valid ditampilkan');
$rowAfter = $pdo->query("SELECT * FROM products WHERE id = {$prodId}")->fetch(PDO::FETCH_ASSOC);
check($rowAfter['image_path'] === $validMediaUrl, 'P4. Nilai image_path lama TIDAK berubah setelah penolakan');
check($rowAfter['label_produk'] === 'Signature Test', 'P4. Field lain tidak berubah setelah penolakan');

// P5: media URL must be PUBLISHED (server-side), via form
$badMedia = httpPost("{$baseUrl}/produk.php", [
    'action' => 'save',
    'id' => $prodId,
    'name' => 'PLF-TEST Eau de Test',
    'formula_id' => $formulaId,
    'size_ml' => 50,
    'min_stock' => 5,
    'harga_jual' => 250000,
    'deskripsi' => 'PLF deskripsi',
    'image_path' => $draftMediaUrl,
    'kategori_aroma' => 'Woody Test',
    'karakter_aroma' => "Top: Bergamot\nBase: Oud",
    'label_produk' => 'Signature Test',
    'csrf_token' => $csrf,
], $adminCookie);
check(str_contains($badMedia['body'], 'image_path tidak valid'), 'P5. URL media tidak-PUBLISHED ditolak oleh form');

// Cleanup
$pdo->exec("DELETE FROM products WHERE name LIKE 'PLF-TEST%'");
$pdo->exec("DELETE FROM bulk_liquids WHERE formula_id = {$formulaId}");
$pdo->exec("DELETE FROM formulas WHERE id = {$formulaId}");
$pdo->exec("DELETE FROM media WHERE title = 'PLF-TEST Media'");
$pdo->exec("DELETE FROM users WHERE username IN ('plf_admin','plf_reseller')");
@unlink($mediaFilePath);

echo "\n=================================================================\n";
echo "PRODUCT LANDING FIELDS TEST SUMMARY\n";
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
