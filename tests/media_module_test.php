<?php
declare(strict_types=1);

/**
 * MEDIA MODULE TEST — LANDING PAGE IMAGE FOUNDATION
 * Isolated Database: irparfum_test_stabilization
 * HTTP host: http://irparfum2.test:8080 (nginx test runtime with forced test DB)
 *
 * Covers:
 *  U1  Upload valid image (PNG) succeeds -> DRAFT row + file + audit log
 *  U2  PHP upload rejected
 *  U3  Fake-MIME upload rejected
 *  U4  Oversized upload rejected
 *  U5  Reseller cannot access media management (RBAC)
 *  U6  Guest cannot upload (login redirect)
 *  U7  DRAFT not visible in public query
 *  U8  Publish -> appears in public query + public endpoint serves file
 *  U9  Public endpoint: only numeric id, PUBLISHED only, no arbitrary file read
 *  U10 Archive -> disappears from public query + endpoint 404
 *  U11 Metadata update works + audit logged
 *  U12 Delete removes row and file + audit logged
 *  U13 File/metadata consistency + no orphan files
 *  U14 Absolute path containment (path traversal defense)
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

function httpPostMultipart(string $url, array $fields, string $fileField, string $filePath, string $fileName, ?string $cookieFile = null): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    $post = $fields;
    $post[$fileField] = new CURLFile($filePath, '', $fileName);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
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
$cookieDir = sys_get_temp_dir() . '/media_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0777, true);
}

echo "=================================================================\n";
echo "SETUP: MEDIA MODULE TEST DATA\n";
echo "=================================================================\n";

// 1. Ensure media table exists in the TEST database (additive, idempotent)
$mediaMigration = file_get_contents(__DIR__ . '/../database/migrations/0002_media.sql');
foreach (array_filter(array_map('trim', explode(';', $mediaMigration))) as $statement) {
    $statement = trim((string) preg_replace('/^--.*$/m', '', $statement));
    if ($statement !== '') {
        $pdo->exec($statement);
    }
}

// 2. Cleanup leftovers
$pdo->exec("DELETE FROM media WHERE title LIKE 'MEDIA-TEST%' OR original_filename LIKE 'media-test-%'");
$pdo->exec("DELETE FROM resellers WHERE user_id IN (SELECT id FROM users WHERE username IN ('media_admin','media_reseller'))");
$pdo->exec("DELETE FROM users WHERE username IN ('media_admin','media_reseller')");

// 3. Test users
$adminPass = 'MediaAdminPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('media_admin', :p, 'Media Admin', 'mediaadmin@example.test', 'admin')")
    ->execute([':p' => password_hash($adminPass, PASSWORD_DEFAULT)]);
$adminUserId = (int)$pdo->lastInsertId();

$resellerPass = 'MediaResellerPass123!#';
$pdo->prepare("INSERT INTO users (username, password, nama_lengkap, email, role) VALUES ('media_reseller', :p, 'Media Reseller', 'mediareseller@example.test', 'reseller')")
    ->execute([':p' => password_hash($resellerPass, PASSWORD_DEFAULT)]);
$resellerUserId = (int)$pdo->lastInsertId();
$pdo->prepare("INSERT INTO resellers (user_id, kode_reseller, nama_reseller, telepon, email, wilayah, status)
    VALUES (:uid, 'RSL-MEDIA', 'Media Reseller Store', '0812000004', 'mediareseller@example.test', 'Jakarta', 'active')")
    ->execute([':uid' => $resellerUserId]);

// 4. Upload fixtures
$fixtureDir = __DIR__ . '/temp';
if (!is_dir($fixtureDir)) {
    mkdir($fixtureDir, 0777, true);
}
$validPng = $fixtureDir . '/media-test-valid.png';
$img = imagecreatetruecolor(100, 80);
imagefill($img, 0, 0, imagecolorallocate($img, 200, 170, 75));
imagepng($img, $validPng);
imagedestroy($img);

$phpFile = $fixtureDir . '/media-test-hack.php';
file_put_contents($phpFile, "<?php echo 'hacked'; ?>");

$fakePng = $fixtureDir . '/media-test-fake.png';
file_put_contents($fakePng, "this is plain text, not an image at all");

$bigFile = $fixtureDir . '/media-test-big.png';
file_put_contents($bigFile, random_bytes(6 * 1024 * 1024));

echo "Setup OK. Admin={$adminUserId} Reseller={$resellerUserId}\n\n";

$service = new MediaService($pdo);
$createdMediaIds = [];
$createdFiles = [];

// audit log marker: record current max id for cleanup later
$auditStartId = (int) $pdo->query('SELECT COALESCE(MAX(id),0) FROM audit_logs')->fetchColumn();

// ---------------------------------------------------------------- HTTP login

echo "=================================================================\n";
echo "U1-U4: UPLOAD PIPELINE (VALID + REJECTIONS) VIA HTTP\n";
echo "=================================================================\n";

$adminCookie = "{$cookieDir}/media_admin.txt";
@unlink($adminCookie);
check(loginUser($baseUrl, 'media_admin', $adminPass, $adminCookie), "U1. Admin login succeeded");

$mediaPage = httpGet("{$baseUrl}/media.php", $adminCookie);
check($mediaPage['status'] === 200, "U1. Admin can open /media.php (HTTP 200)");
$csrf = csrfFromBody($mediaPage);
check($csrf !== '', "U1. CSRF token extracted from media page");

$beforeCount = (int) $pdo->query('SELECT COUNT(*) FROM media')->fetchColumn();

// U1: valid PNG upload
$up = httpPostMultipart("{$baseUrl}/media.php", [
    'action' => 'upload',
    'title' => 'MEDIA-TEST Hero Valid',
    'description' => 'MEDIA-TEST deskripsi',
    'alt_text' => 'MEDIA-TEST alt',
    'csrf_token' => $csrf,
], 'image', $validPng, 'media-test-valid.png', $adminCookie);

check(str_contains($up['body'], 'berhasil diunggah'), "U1. Valid PNG upload accepted (success message shown)");
$newRows = $pdo->query("SELECT * FROM media WHERE title = 'MEDIA-TEST Hero Valid' ORDER BY id DESC LIMIT 1")->fetchAll(PDO::FETCH_ASSOC);
check(count($newRows) === 1, "U1. Exactly ONE media row created");
$mediaRow = $newRows[0] ?? null;
if ($mediaRow) {
    $createdMediaIds[] = (int)$mediaRow['id'];
    check($mediaRow['status'] === 'DRAFT', "U1. New media has status DRAFT");
    check($mediaRow['mime_type'] === 'image/png', "U1. Stored mime_type is image/png (from finfo)");
    check($mediaRow['width'] == 100 && $mediaRow['height'] == 80, "U1. Dimensions recorded (100x80)");
    check($mediaRow['uploaded_by'] == $adminUserId, "U1. uploaded_by references the admin account");
    check((int)$mediaRow['file_size'] > 0, "U1. file_size recorded");
    $abs = $service->absolutePath($mediaRow);
    $createdFiles[] = $abs;
    check($abs !== null && is_file($abs), "U13. Stored file exists on disk at containment-checked path");
    check(str_starts_with($mediaRow['stored_filename'], $mediaRow['original_filename']) === false, "U1. Stored filename differs from original (randomized)");
    check((int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'Upload Media' AND id > {$auditStartId}")->fetchColumn() >= 1, "U1. Audit log records Upload Media");
}

// U2: PHP upload
$beforePhp = (int) $pdo->query('SELECT COUNT(*) FROM media')->fetchColumn();
$upPhp = httpPostMultipart("{$baseUrl}/media.php", [
    'action' => 'upload',
    'title' => 'MEDIA-TEST Hack',
    'csrf_token' => $csrf,
], 'image', $phpFile, 'media-test-hack.php', $adminCookie);
check(str_contains($upPhp['body'], 'Format file tidak diizinkan'), "U2. PHP upload rejected with format error");
check((int) $pdo->query('SELECT COUNT(*) FROM media')->fetchColumn() === $beforePhp, "U2. No media row created for PHP upload");

// U3: fake MIME (text renamed .png)
$beforeFake = (int) $pdo->query('SELECT COUNT(*) FROM media')->fetchColumn();
$upFake = httpPostMultipart("{$baseUrl}/media.php", [
    'action' => 'upload',
    'title' => 'MEDIA-TEST FakeMime',
    'csrf_token' => $csrf,
], 'image', $fakePng, 'media-test-fake.png', $adminCookie);
check(str_contains($upFake['body'], 'Format file tidak diizinkan'), "U3. Fake-MIME upload rejected (finfo detected non-image)");
check((int) $pdo->query('SELECT COUNT(*) FROM media')->fetchColumn() === $beforeFake, "U3. No media row created for fake-MIME upload");

// U4: oversized upload (rejected by our size limit OR earlier by nginx client_max_body_size)
$beforeBig = (int) $pdo->query('SELECT COUNT(*) FROM media')->fetchColumn();
$upBig = httpPostMultipart("{$baseUrl}/media.php", [
    'action' => 'upload',
    'title' => 'MEDIA-TEST Big',
    'csrf_token' => $csrf,
], 'image', $bigFile, 'media-test-big.png', $adminCookie);
$bigRejected = str_contains($upBig['body'], 'melebihi batas maksimum')
    || $upBig['status'] === 413
    || str_contains($upBig['body'], 'Request Entity Too Large');
check($bigRejected, "U4. Oversized upload rejected (app size limit or nginx 413; got HTTP {$upBig['status']})");
check((int) $pdo->query('SELECT COUNT(*) FROM media')->fetchColumn() === $beforeBig, "U4. No media row created for oversized upload");

echo "\n=================================================================\n";
echo "U5-U6: RBAC (RESELLER & GUEST CANNOT MANAGE MEDIA)\n";
echo "=================================================================\n";

$resellerCookie = "{$cookieDir}/media_reseller.txt";
@unlink($resellerCookie);
check(loginUser($baseUrl, 'media_reseller', $resellerPass, $resellerCookie), "U5. Reseller login succeeded");
$resMediaPage = httpGet("{$baseUrl}/media.php", $resellerCookie);
check($resMediaPage['status'] === 302 && str_contains($resMediaPage['headers'], 'unauthorized.php'), "U5. Reseller GET /media.php blocked (302 -> unauthorized.php)");
// Gunakan token CSRF dari sesi reseller sendiri agar yang teruji adalah lapisan RBAC
$resDashboard = httpGet("{$baseUrl}/reseller_dashboard.php", $resellerCookie);
$resellerCsrf = csrfFromBody($resDashboard);
check($resellerCsrf !== '', "U5. CSRF token extracted from reseller session");
$resUpload = httpPostMultipart("{$baseUrl}/media.php", [
    'action' => 'upload',
    'title' => 'MEDIA-TEST Reseller',
    'csrf_token' => $resellerCsrf,
], 'image', $validPng, 'media-test-reseller.png', $resellerCookie);
check($resUpload['status'] === 302 && str_contains($resUpload['headers'], 'unauthorized.php'), "U5. Reseller upload attempt blocked by RBAC (302 -> unauthorized.php, got {$resUpload['status']})");

$guestCookie = "{$cookieDir}/media_guest.txt";
@unlink($guestCookie);
$guestPage = httpGet("{$baseUrl}/login.php", $guestCookie);
$guestCsrf = csrfFromBody($guestPage);
$guestUpload = httpPostMultipart("{$baseUrl}/media.php", [
    'action' => 'upload',
    'title' => 'MEDIA-TEST Guest',
    'csrf_token' => $guestCsrf,
], 'image', $validPng, 'media-test-guest.png', $guestCookie);
check($guestUpload['status'] === 302 && str_contains($guestUpload['headers'], 'login.php'), "U6. Guest upload redirected to login (302)");

echo "\n=================================================================\n";
echo "U7-U10: PUBLICATION LIFECYCLE + PUBLIC QUERY + PUBLIC ENDPOINT\n";
echo "=================================================================\n";

if ($mediaRow) {
    $mediaId = (int)$mediaRow['id'];

    // U7: DRAFT not public
    check(count($service->getPublished()) === 0, "U7. DRAFT media NOT returned by public query");
    check($service->getPublishedById($mediaId) === null, "U7. DRAFT media NOT returned by getPublishedById");
    $draftStream = httpGet("{$baseUrl}/media_public.php?id={$mediaId}");
    check($draftStream['status'] === 404, "U9. Public endpoint returns 404 for DRAFT media");

    // U8: publish via HTTP
    $pub = httpPost("{$baseUrl}/media.php", [
        'action' => 'update',
        'id' => $mediaId,
        'title' => 'MEDIA-TEST Hero Valid',
        'description' => 'MEDIA-TEST deskripsi',
        'alt_text' => 'MEDIA-TEST alt',
        'sort_order' => 1,
        'status' => 'PUBLISHED',
        'csrf_token' => $csrf,
    ], $adminCookie);
    check((string) $pdo->query("SELECT status FROM media WHERE id = {$mediaId}")->fetchColumn() === 'PUBLISHED', "U8. Media status changed to PUBLISHED");
    $published = $service->getPublished();
    check(count($published) === 1 && (int)$published[0]['id'] === $mediaId, "U8. PUBLISHED media returned by public query");
    check($service->getPublishedById($mediaId) !== null, "U8. PUBLISHED media returned by getPublishedById");
    check((int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'Ubah Media' AND id > {$auditStartId}")->fetchColumn() >= 1, "U11. Audit log records Ubah Media (publish)");

    $stream = httpGet("{$baseUrl}/media_public.php?id={$mediaId}");
    check($stream['status'] === 200, "U9. Public endpoint serves PUBLISHED media (HTTP 200)");
    check(str_contains($stream['headers'], 'Content-Type: image/png'), "U9. Public endpoint returns correct Content-Type");
    $body = substr($stream['body'], strpos($stream['body'], "\r\n\r\n") === false ? 0 : strpos($stream['body'], "\r\n\r\n") + 4);
    check(str_starts_with($body, "\x89PNG"), "U9. Public endpoint streams the actual PNG bytes");

    // U9: endpoint hardening
    check(httpGet("{$baseUrl}/media_public.php?id=999999")['status'] === 404, "U9. Nonexistent id -> 404");
    check(httpGet("{$baseUrl}/media_public.php?id=abc")['status'] === 404, "U9. Non-numeric id -> 404");
    check(httpGet("{$baseUrl}/media_public.php?id=-1")['status'] === 404, "U9. Negative id -> 404");
    check(httpGet("{$baseUrl}/media_public.php")['status'] === 404, "U9. Missing id -> 404");
    $traversal = httpGet("{$baseUrl}/media_public.php?id=" . urlencode('../../config/config.php'));
    check($traversal['status'] === 404, "U9. Path-traversal-style id -> 404 (no arbitrary file read)");

    // U10: archive
    $arch = httpPost("{$baseUrl}/media.php", [
        'action' => 'update',
        'id' => $mediaId,
        'title' => 'MEDIA-TEST Hero Valid',
        'description' => 'MEDIA-TEST deskripsi',
        'alt_text' => 'MEDIA-TEST alt',
        'sort_order' => 1,
        'status' => 'ARCHIVED',
        'csrf_token' => $csrf,
    ], $adminCookie);
    check((string) $pdo->query("SELECT status FROM media WHERE id = {$mediaId}")->fetchColumn() === 'ARCHIVED', "U10. Media status changed to ARCHIVED");
    check(count($service->getPublished()) === 0, "U10. ARCHIVED media NOT returned by public query");
    check(httpGet("{$baseUrl}/media_public.php?id={$mediaId}")['status'] === 404, "U10. Public endpoint returns 404 for ARCHIVED media");

    // Re-publish for metadata update + delete tests
    httpPost("{$baseUrl}/media.php", [
        'action' => 'update',
        'id' => $mediaId,
        'title' => 'MEDIA-TEST Judul Baru',
        'description' => 'deskripsi baru',
        'alt_text' => 'alt baru',
        'sort_order' => 7,
        'status' => 'PUBLISHED',
        'csrf_token' => $csrf,
    ], $adminCookie);
    $row = $pdo->query("SELECT * FROM media WHERE id = {$mediaId}")->fetch(PDO::FETCH_ASSOC);
    check($row['title'] === 'MEDIA-TEST Judul Baru' && (int)$row['sort_order'] === 7, "U11. Metadata update (title, sort_order) persisted");
    check($row['status'] === 'PUBLISHED', "U11. Status update persisted");
}

echo "\n=================================================================\n";
echo "U12-U14: DELETE, CONSISTENCY, PATH CONTAINMENT\n";
echo "=================================================================\n";

// U14: containment — direct unit check on the service
check($service->absolutePath(['storage_path' => '../../config/config.php']) === null, "U14. absolutePath rejects path traversal (null)");
check($service->absolutePath(['storage_path' => 'does-not-exist/abc.jpg']) === null, "U14. absolutePath returns null for missing file");
check($service->isReferenced(999999) === false, "U12. isReferenced returns false (no referencing tables yet)");

if ($mediaRow) {
    $mediaId = (int)$mediaRow['id'];
    $before = $service->getById($mediaId);
    check($before !== null && is_file((string)$service->absolutePath($before)), "U13. Before delete: row + file consistent");
    $del = httpPost("{$baseUrl}/media.php", [
        'action' => 'delete',
        'id' => $mediaId,
        'csrf_token' => $csrf,
    ], $adminCookie);
    check($service->getById($mediaId) === null, "U12. Media row deleted from database");
    $removedPath = (string)$service->absolutePath($before);
    clearstatcache(true, $removedPath); // hindari stat cache PHP (file dihapus oleh proses HTTP lain)
    check(!is_file($removedPath), "U12. Media file removed from disk (no orphan)");
    check((int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'Hapus Media' AND id > {$auditStartId}")->fetchColumn() >= 1, "U12. Audit log records Hapus Media");
}

// U13: no test files left behind in storage beyond what cleanup handles
$leftoverCount = (int) $pdo->query("SELECT COUNT(*) FROM media WHERE title LIKE 'MEDIA-TEST%' OR original_filename LIKE 'media-test-%'")->fetchColumn();
check($leftoverCount === 0, "U13. No leftover MEDIA-TEST rows in database");

echo "\n=================================================================\n";
echo "CLEANUP\n";
echo "=================================================================\n";

try {
    // Remove any leftover test media files referenced by MEDIA-TEST rows (none expected)
    $leftovers = $pdo->query("SELECT * FROM media WHERE title LIKE 'MEDIA-TEST%' OR original_filename LIKE 'media-test-%'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($leftovers as $m) {
        $abs = $service->absolutePath($m);
        if ($abs !== null && is_file($abs)) {
            @unlink($abs);
        }
    }
    $pdo->exec("DELETE FROM media WHERE title LIKE 'MEDIA-TEST%' OR original_filename LIKE 'media-test-%'");
    $pdo->exec("DELETE FROM audit_logs WHERE id > {$auditStartId} AND action IN ('Upload Media','Upload Media Gagal','Ubah Media','Hapus Media')");
    $pdo->exec("DELETE FROM resellers WHERE user_id IN (SELECT id FROM users WHERE username IN ('media_admin','media_reseller'))");
    $pdo->exec("DELETE FROM users WHERE username IN ('media_admin','media_reseller')");
    @unlink($validPng);
    @unlink($phpFile);
    @unlink($fakePng);
    @unlink($bigFile);
    echo "  Cleanup completed.\n";
} catch (Throwable $e) {
    echo "  [WARN] Cleanup failed: {$e->getMessage()}\n";
}

echo "\n=================================================================\n";
echo "MEDIA MODULE TEST SUMMARY\n";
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
