<?php
declare(strict_types=1);

/**
 * VERIFICATION — FINAL DATABASE ir_collections_fix
 * Memverifikasi hasil installer: tabel, FK, migration tracking,
 * bootstrap Owner (bcrypt), kolasi konsisten, dan ketiadaan seed kredensial.
 * Read-only terhadap database final.
 */

$host = getenv('DB_HOST') ?: '127.0.0.1';
$name = getenv('DB_NAME') ?: 'ir_collections_fix';
$user = getenv('DB_USER') ?: 'ir_collections_app';
$pass = getenv('DB_PASS') ?: '';

// Load application bootstrap BEFORE any output so session/header functions
// run cleanly (avoids CLI warnings about headers already sent).
putenv("DB_HOST={$host}");
putenv("DB_NAME={$name}");
putenv("DB_USER={$user}");
putenv("DB_PASS={$pass}");
require_once __DIR__ . '/../config/config.php';

$pdo = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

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

$expectedTables = [
    // core (22)
    'assets', 'audit_logs', 'barang', 'bulk_liquids', 'bulk_productions', 'customer',
    'detail_pembelian', 'detail_penjualan', 'formula_items', 'formulas', 'kategori_barang',
    'materials', 'pembelian', 'pengaturan', 'penjualan', 'products', 'purchases',
    'repacks', 'sales_items', 'sales_orders', 'users', 'vendor',
    // security/inventory (2)
    'login_attempts', 'stock_movements',
    // reseller (11)
    'resellers', 'reseller_products', 'reseller_stocks', 'reseller_price_proposals',
    'reseller_purchase_orders', 'reseller_po_items', 'reseller_sales', 'reseller_sale_items',
    'reseller_invoices', 'reseller_payments', 'reseller_payment_allocations',
    // tracking + media (2)
    'schema_migrations', 'media',
];

echo "VERIFY: DATABASE {$name}\n";

// 1. Tables
$actualTables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")
    ->fetchAll(PDO::FETCH_COLUMN);
$missing = array_diff($expectedTables, $actualTables);
$extra = array_diff($actualTables, $expectedTables);
check(count($actualTables) === 37, '1. Total tabel = 37 (got ' . count($actualTables) . ')');
check(empty($missing), '1. Semua tabel yang diharapkan ada (missing: ' . (empty($missing) ? 'none' : implode(',', $missing)) . ')');
check(empty($extra), '1. Tidak ada tabel tak terduga (extra: ' . (empty($extra) ? 'none' : implode(',', $extra)) . ')');

// 2. Foreign keys
$fkCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE
     WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL"
)->fetchColumn();
check($fkCount === 40, '2. Jumlah foreign key = 40 (got ' . $fkCount . ')');

// 3. schema_migrations
$migrations = $pdo->query('SELECT migration FROM schema_migrations ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN);
$expectedMigrations = ['0001_core_schema.sql', '20261129_security_inventory.sql', '20261129_reseller_module.sql', '0002_media.sql', '0003_product_landing_fields.sql'];
check($migrations === $expectedMigrations, '3. schema_migrations berisi 5 migration sesuai urutan');

// 4. Bootstrap Owner
$users = $pdo->query('SELECT id, username, password, role, email FROM users')->fetchAll(PDO::FETCH_ASSOC);
check(count($users) === 1, '4. Hanya 1 akun Owner (got ' . count($users) . ')');
$owner = $users[0] ?? null;
check($owner !== null && $owner['role'] === 'admin', '4. Akun Owner ber-role admin');
check($owner !== null && str_starts_with($owner['password'], '$2y$'), '4. Password Owner di-hash bcrypt (PASSWORD_DEFAULT)');
check($owner !== null && $owner['username'] === getenv('BOOTSTRAP_ADMIN_USERNAME'), '4. Username Owner sesuai environment bootstrap');
check($owner !== null && password_verify((string) getenv('BOOTSTRAP_ADMIN_PASSWORD'), $owner['password']), '4. password_verify() Owner berhasil (hash valid)');
$seededCreds = $pdo->query("SELECT COUNT(*) FROM users WHERE username = 'scentoryessence@98'")->fetchColumn();
check((int) $seededCreds === 0, '4. Tidak ada kredensial admin default hardcoded (scentoryessence@98)');

// 5. Seed master data
check((int) $pdo->query('SELECT COUNT(*) FROM materials')->fetchColumn() === 11, '5. Seed master material = 11 item');
check((int) $pdo->query('SELECT COUNT(*) FROM pengaturan')->fetchColumn() === 16, '5. Seed pengaturan = 16 kunci');

// 6. Collation consistency
$badCollation = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_COLLATION != 'utf8mb4_unicode_ci'"
)->fetchAll(PDO::FETCH_COLUMN);
check(empty($badCollation), '6. Semua tabel memakai kolasi utf8mb4_unicode_ci (bad: ' . (empty($badCollation) ? 'none' : implode(',', $badCollation)) . ')');

// 7. media table structure
$mediaCols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'media' ORDER BY ORDINAL_POSITION")
    ->fetchAll(PDO::FETCH_COLUMN);
$expectedMediaCols = ['id','title','description','alt_text','original_filename','stored_filename','storage_path','mime_type','file_size','width','height','status','sort_order','uploaded_by','created_at','updated_at'];
check($mediaCols === $expectedMediaCols, '7. Struktur tabel media sesuai rancangan');
$mediaStatusEnum = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'media' AND COLUMN_NAME = 'status'")->fetchColumn();
check(str_contains((string) $mediaStatusEnum, 'DRAFT') && str_contains((string) $mediaStatusEnum, 'PUBLISHED') && str_contains((string) $mediaStatusEnum, 'ARCHIVED'), '7. Enum status media mendukung DRAFT/PUBLISHED/ARCHIVED');

// 8. users.role includes reseller (reseller migration applied)
$roleEnum = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'")->fetchColumn();
check(str_contains((string) $roleEnum, 'reseller'), '8. Enum users.role mencakup reseller');

// 8b. products landing fields (migration 0003)
$landingCols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME IN ('image_path','kategori_aroma','karakter_aroma','label_produk')")->fetchAll(PDO::FETCH_COLUMN);
sort($landingCols);
check($landingCols === ['image_path', 'karakter_aroma', 'kategori_aroma', 'label_produk'], '8b. Keempat kolom landing products ada (migration 0003)');

// 9. Test DB remains separate
$serverPdo = new PDO("mysql:host={$host};charset=utf8mb4", 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$allDbs = $serverPdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
check(in_array('ir_collections_fix', $allDbs, true), '9. Database ir_collections_fix ada');
check(in_array('irparfum_test_stabilization', $allDbs, true), '9. Database pengujian irparfum_test_stabilization tetap terpisah');

// 10. Login works against final DB via application Database class + User model
$appDb = (new Database())->getConnection();
$userModel = new User($appDb);
check($userModel->login((string) getenv('BOOTSTRAP_ADMIN_USERNAME'), (string) getenv('BOOTSTRAP_ADMIN_PASSWORD')) === true, '10. Login Owner melalui kelas User aplikasi berhasil (konfigurasi DB final OK)');

echo "\nINSTALLER VERIFICATION SUMMARY\n";
echo "Total Passed: {$passCount}\n";
echo "Total Failed: {$failCount}\n";
if ($failCount > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}
echo "ALL VERIFICATIONS PASSED.\n";
exit(0);
