<?php
declare(strict_types=1);

/**
 * SIDEBAR NAVIGATION REGRESSION TEST (Tahap 7 — perbaikan bug scroll sidebar)
 * Pins:
 *  1. Setiap href menu sidebar menunjuk ke file PHP yang benar-benar ada.
 *  2. Tidak ada scrollIntoView/scrollTo di sidebar (tidak boleh scroll paksa).
 *  3. Logika restorasi posisi scroll (sessionStorage) ada.
 *  4. Logika reveal menu aktif (koreksi minimal) ada.
 */

$root = dirname(__DIR__);
$sidebar = (string) file_get_contents($root . '/sidebar.php');

$pass = 0;
$fail = 0;
$failures = [];

function check(bool $cond, string $desc): void
{
    global $pass, $fail, $failures;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$desc}\n";
    } else {
        $fail++;
        $failures[] = $desc;
        echo "  [FAIL] {$desc}\n";
    }
}

// 1. Semua href menu sidebar menunjuk ke file yang ada
preg_match_all('/href="([a-z_]+\.php)/', $sidebar, $matches);
$targets = array_unique($matches[1]);
$missing = [];
foreach ($targets as $target) {
    if (!is_file($root . '/' . $target)) {
        $missing[] = $target;
    }
}
check(empty($missing), '1. Semua ' . count($targets) . ' target menu sidebar ada sebagai file PHP' . (empty($missing) ? '' : ' — HILANG: ' . implode(', ', $missing)));

// 2. Tidak ada paksa-scroll di sidebar
check(!str_contains($sidebar, 'scrollIntoView') && !str_contains($sidebar, 'scrollTo('), '2. Sidebar tidak memuat scrollIntoView/scrollTo paksa');

// 3. Restorasi posisi scroll antar navigasi ada
check(
    str_contains($sidebar, 'irparfum_sidebar_scroll')
    && str_contains($sidebar, 'sessionStorage.getItem')
    && str_contains($sidebar, 'sessionStorage.setItem'),
    '3. Restorasi posisi scroll sidebar (sessionStorage) ada'
);

// 4. Reveal menu aktif dengan koreksi minimal ada
check(
    str_contains($sidebar, "sidebar.querySelector('.nav-link.active')")
    && str_contains($sidebar, 'aRect.top < sbRect.top')
    && str_contains($sidebar, 'aRect.bottom > sbRect.bottom'),
    '4. Reveal menu aktif (koreksi minimal) ada'
);

// 5. Toggle mobile tetap dipertahankan
check(str_contains($sidebar, "sidebar.classList.toggle('open')"), '5. Toggle buka/tutup sidebar mobile tetap ada');

echo "\nSIDEBAR NAVIGATION SUMMARY\n";
echo "Total Passed: {$pass}\n";
echo "Total Failed: {$fail}\n";
if ($fail > 0) {
    echo "Failures:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}
echo "ALL CHECKS PASSED.\n";
exit(0);
