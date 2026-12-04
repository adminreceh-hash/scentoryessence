<?php
declare(strict_types=1);

/**
 * UI CONSISTENCY CSS REGRESSION TEST
 * Pins the CSS foundation that keeps ops/reseller pages styled and the
 * layout stable (dark theme). Fails if any of these rules disappears.
 */

$css = (string) file_get_contents(dirname(__DIR__) . '/assets/css/style.css');

$pass = 0;
$fail = 0;
$failures = [];

function check(bool $cond, string $desc): void {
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

// Layout
check(str_contains($css, '.dashboard-container'), '1. .dashboard-container ada');
check(str_contains($css, '.content-wrapper'), '1. .content-wrapper ada');
check(str_contains($css, '.topbar'), '1. .topbar ada');
check(str_contains($css, '.menu-toggle'), '1. .menu-toggle ada');
check(str_contains($css, '.user-profile'), '1. .user-profile ada');
check(str_contains($css, '.main-content') && substr_count($css, 'min-width: 0') >= 1, '1. Fix overflow flex (.main-content min-width:0) ada');

// Components
check(str_contains($css, '.stats-grid'), '2. .stats-grid ada');
check(str_contains($css, '.stat-card'), '2. .stat-card ada');
check(str_contains($css, '.data-table'), '2. .data-table ada');
check(str_contains($css, '.filter-form'), '2. .filter-form ada');
check(str_contains($css, '.btn-group'), '2. .btn-group ada');
check(str_contains($css, '.btn-outline-primary'), '2. .btn-outline-primary ada');
check(str_contains($css, '.badge-warning'), '2. .badge-warning ada');
check(str_contains($css, '.alert-warning'), '2. .alert-warning ada');
check(str_contains($css, '.modal.active'), '2. Modal reseller (.modal.active) ada');

// Utilities
foreach (['d-flex', 'gap-2', 'mb-4', 'text-center', 'justify-content-between', 'align-items-center', 'flex-wrap'] as $u) {
    check(str_contains($css, '.' . $u), "3. Utility .{$u} ada");
}

// Sidebar logo: symbol-only artwork, centered, no effects
$logoPos = strpos($css, '.sidebar-brand-logo {');
check($logoPos !== false, '4. .sidebar-brand-logo ada');
if ($logoPos !== false) {
    $logoBlock = substr($css, $logoPos, 400);
    check(str_contains($logoBlock, 'width: auto') && str_contains($logoBlock, 'height: 60px'), '4. Logo sidebar symbol-only (width auto, height 60px)');
    check(!str_contains($logoBlock, 'drop-shadow') && !str_contains($logoBlock, 'filter:'), '4. Logo sidebar tanpa shadow/filter');
}
$headerPos = strpos($css, '.sidebar-header {');
check($headerPos !== false && str_contains(substr($css, $headerPos, 400), 'justify-content: center'), '4. Logo terpusat di area branding sidebar');
check(is_file(dirname(__DIR__) . '/assets/irparfum_symbol.png'), '4. Aset simbol assets/irparfum_symbol.png ada');

// CSP: nonce aktif, tanpa unsafe-inline di script-src (Tahap 6)
$security = (string) file_get_contents(dirname(__DIR__) . '/config/security.php');
check(str_contains($security, "'nonce-"), '5. CSP script-src memakai nonce');
check(!str_contains($security, "script-src 'self' 'unsafe-inline'"), '5. CSP script-src tanpa unsafe-inline');

echo "\nUI CONSISTENCY SUMMARY\n";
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
