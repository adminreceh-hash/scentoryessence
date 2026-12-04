<?php
declare(strict_types=1);

/**
 * REBRAND CONSISTENCY TEST — IR PARFUM
 * Fails if any runtime PHP file still contains the old brand, if APP_NAME is
 * wrong, if the new logos are missing, or if the final database still holds
 * old-brand identity values in `pengaturan`.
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

// Bootstrap aplikasi SEBELUM output apa pun (session/header functions)
putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME=irparfum_test_stabilization");
putenv("DB_USER=root");
putenv("DB_PASS=");
require_once $root . '/config/config.php';

// 1. Scan PHP files for old brand strings
$forbidden = ['Scentory Essence', 'scentory2', 'scentory.id', 'Scentory Operations', 'ScentoryEssence'];
$dirs = [
    $root,                      // root *.php only
    $root . '/config',
    $root . '/models',
    $root . '/classes',
    $root . '/assets',
    $root . '/database',        // applier script
];
$violations = [];
foreach ($dirs as $dir) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        // Pengecualian terdokumentasi:
        // - test ini sendiri memuat string larangan sebagai daftar pencarian.
        // - index.php lama diganti total di Task 6; brand-nya dicek oleh landing_page_test.
        // - landing_page_test.php memuat "Scentory Essence" sebagai needle asersi negatif.
        if (in_array($file->getFilename(), ['rebrand_consistency_test.php', 'index.php', 'landing_page_test.php'], true)) {
            continue;
        }
        $content = (string) file_get_contents($file->getPathname());
        foreach ($forbidden as $needle) {
            if (str_contains($content, $needle)) {
                $violations[] = $file->getPathname() . ' -> ' . $needle;
            }
        }
    }
}
check(empty($violations), '1. Tidak ada string brand lama di file PHP runtime' . (empty($violations) ? '' : "\n      " . implode("\n      ", $violations)));

// 2. APP_NAME
check(APP_NAME === 'IR Parfum', '2. APP_NAME = "IR Parfum" (got "' . APP_NAME . '")');

// 3. Logos
check(is_file($root . '/assets/irparfum.png'), '3. Logo publik assets/irparfum.png ada');
check(is_file($root . '/assets/irparfum_ops.png'), '3. Logo operasional assets/irparfum_ops.png ada');

// 4. Final database pengaturan identity (verifikasi khusus database final)
$finalHost = getenv('REBRAND_FINAL_DB_HOST') ?: '127.0.0.1';
$finalPdo = new PDO(
    'mysql:host=' . $finalHost . ';dbname=ir_collections_fix;charset=utf8mb4',
    'ir_collections_app',
    getenv('REBRAND_FINAL_DB_PASS') ?: '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$identity = [];
$stmt = $finalPdo->query("SELECT kunci, nilai FROM pengaturan WHERE kunci IN ('nama_toko','deskripsi_toko','alamat_toko','telepon_toko','email_toko','catatan_struk')");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $identity[$row['kunci']] = $row['nilai'];
}
check(($identity['nama_toko'] ?? '') === 'IR Parfum', '4. pengaturan.nama_toko = IR Parfum');
check(($identity['email_toko'] ?? '') === 'ircollections025@gmail.com', '4. pengaturan.email_toko = ircollections025@gmail.com');
check(($identity['telepon_toko'] ?? '') === '089675680364', '4. pengaturan.telepon_toko = 089675680364');
check(($identity['alamat_toko'] ?? '') === 'Karawang, Jawa Barat', '4. pengaturan.alamat_toko = Karawang, Jawa Barat');
$totalRows = (int) $finalPdo->query('SELECT COUNT(*) FROM pengaturan')->fetchColumn();
check($totalRows === 16, '4. Jumlah baris pengaturan tetap 16 (hanya 6 nilai identitas berubah)');
$untouched = $finalPdo->query("SELECT COUNT(*) FROM pengaturan WHERE kunci NOT IN ('nama_toko','deskripsi_toko','alamat_toko','telepon_toko','email_toko','catatan_struk') AND nilai LIKE '%Scentory%'")->fetchColumn();
check((int) $untouched === 0, '4. Kunci pengaturan lain tidak memuat nama brand lama');

echo "\nREBRAND CONSISTENCY SUMMARY\n";
echo "Total Passed: {$passCount}\n";
echo "Total Failed: {$failCount}\n";
if ($failCount > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}
echo "ALL CHECKS PASSED.\n";
exit(0);
