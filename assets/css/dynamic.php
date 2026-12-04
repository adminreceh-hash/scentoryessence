<?php
// Dynamic CSS Generator based on IR Parfum Settings
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/models/Pengaturan.php';

$warna_primary = '#C6A64B';
$warna_secondary = '#9E8235';
$warna_sidebar = '#111111';
$warna_sidebar_header = '#0B0B0B';
$warna_success = '#22c55e';
$warna_danger = '#ef4444';
$warna_warning = '#f59e0b';
$warna_info = '#3b82f6';

try {
    $database = new Database();
    $db = $database->getConnection();
    if ($db) {
        $pengaturan = new Pengaturan($db);
        $warna_primary = $pengaturan->get('warna_primary') ?: $warna_primary;
        $warna_secondary = $pengaturan->get('warna_secondary') ?: $warna_secondary;
        $warna_sidebar = $pengaturan->get('warna_sidebar') ?: $warna_sidebar;
        $warna_sidebar_header = $pengaturan->get('warna_sidebar_header') ?: $warna_sidebar_header;
        $warna_success = $pengaturan->get('warna_success') ?: $warna_success;
        $warna_danger = $pengaturan->get('warna_danger') ?: $warna_danger;
        $warna_warning = $pengaturan->get('warna_warning') ?: $warna_warning;
        $warna_info = $pengaturan->get('warna_info') ?: $warna_info;
    }
} catch (Throwable $e) {
    // Fallback to default palette if database is offline or unconfigured
    error_log('dynamic.php: DB fallback used: ' . $e->getMessage());
}

header('Content-Type: text/css; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
?>
:root {
    --primary-accent: <?php echo htmlspecialchars($warna_primary, ENT_QUOTES, 'UTF-8'); ?>;
    --primary-accent-hover: <?php echo htmlspecialchars($warna_secondary, ENT_QUOTES, 'UTF-8'); ?>;
    --bg-sidebar: <?php echo htmlspecialchars($warna_sidebar, ENT_QUOTES, 'UTF-8'); ?>;
    --bg-main: #0B0B0B;
    --bg-card: #171717;
    --border-color: #292929;
    --text-primary: #F5F5F5;
    --text-secondary: #999999;
}
