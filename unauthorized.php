<?php
// Bootstrap aplikasi agar konstanta APP_NAME, helper e()/csrfField(),
// session, dan header keamanan tersedia sebelum dirender.
// require_once menjamin tidak ada bootstrap ganda bila halaman ini
// pernah di-include dari konteks lain.
require_once 'config/config.php';

// Halaman ini adalah halaman penolakan akses: status HTTP harus 403.
http_response_code(403);

// Navigasi kembali disesuaikan dengan status sesi agar tidak terjadi
// redirect loop (mis. user tanpa izin diarahkan ke halaman yang ia bisa akses).
$isLoggedIn = isLoggedIn();
$role = $_SESSION['user_role'] ?? null;
if ($role === 'reseller') {
    $homeUrl = 'reseller_dashboard.php';
    $homeLabel = 'Kembali ke Dashboard Reseller';
} elseif (in_array($role, ['admin', 'kasir', 'gudang'], true)) {
    $homeUrl = 'dashboard.php';
    $homeLabel = 'Kembali ke Dashboard';
} else {
    $homeUrl = 'login.php';
    $homeLabel = 'Kembali ke Halaman Login';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Akses Ditolak - <?php echo e(APP_NAME); ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-box">
            <div class="login-header">
                <h1>Akses Ditolak</h1>
                <p>Anda tidak memiliki hak akses untuk halaman ini</p>
            </div>

            <div class="alert alert-error">
                <strong>Error 403:</strong> Akses ditolak. Silakan hubungi administrator untuk mendapatkan akses yang sesuai.
            </div>

            <div class="form-group">
                <a href="<?php echo e($homeUrl); ?>" class="btn btn-primary btn-full"><?php echo e($homeLabel); ?></a>
            </div>

            <?php if ($isLoggedIn): ?>
            <div class="form-group">
                <form method="POST" action="logout.php">
                    <?php echo csrfField(); ?>
                    <button type="submit" class="btn btn-secondary btn-full">Logout</button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
