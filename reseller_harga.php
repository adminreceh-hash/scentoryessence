<?php
declare(strict_types=1);

require_once 'config/config.php';
requireRole(['admin']);

$database = new Database();
$db = $database->getConnection();

$rpModel = new ResellerProduct($db);
$resellerModel = new Reseller($db);

$message = '';
$message_type = '';

$userId = (int)($_SESSION['user_id'] ?? 1);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = sanitizeInput($_POST['action']);

    if ($action === 'approve_proposal') {
        $proposalId = (int)($_POST['proposal_id'] ?? 0);
        $notes = sanitizeInput($_POST['owner_notes'] ?? 'Disetujui oleh Owner');
        if ($proposalId > 0 && $rpModel->reviewPriceProposal($proposalId, true, $userId, $notes)) {
            logAction('Approve Proposal Harga Reseller', "Proposal ID {$proposalId} disetujui", $db);
            $message = 'Pengajuan perubahan harga berhasil disetujui dan harga jual telah diperbarui!';
            $message_type = 'success';
        } else {
            $message = 'Gagal memproses persetujuan harga.';
            $message_type = 'danger';
        }
    } elseif ($action === 'reject_proposal') {
        $proposalId = (int)($_POST['proposal_id'] ?? 0);
        $notes = sanitizeInput($_POST['owner_notes'] ?? 'Ditolak oleh Owner');
        if ($proposalId > 0 && $rpModel->reviewPriceProposal($proposalId, false, $userId, $notes)) {
            logAction('Reject Proposal Harga Reseller', "Proposal ID {$proposalId} ditolak: {$notes}", $db);
            $message = 'Pengajuan perubahan harga telah ditolak.';
            $message_type = 'info';
        } else {
            $message = 'Gagal menolak pengajuan harga.';
            $message_type = 'danger';
        }
    } elseif ($action === 'quick_update_price') {
        $resellerId = (int)($_POST['reseller_id'] ?? 0);
        $productId = (int)($_POST['product_id'] ?? 0);
        $hargaDasar = (float)($_POST['harga_dasar'] ?? 0);
        $hargaJual = (float)($_POST['harga_jual'] ?? 0);

        if ($resellerId > 0 && $productId > 0 && $hargaDasar > 0 && $hargaJual >= $hargaDasar) {
            $rpModel->updateBasePrice($resellerId, $productId, $hargaDasar);
            $rpModel->updateSellingPrice($resellerId, $productId, $hargaJual);
            logAction('Update Harga Reseller', "Harga reseller {$resellerId} produk {$productId} diubah (Dasar: {$hargaDasar}, Jual: {$hargaJual})", $db);
            $message = 'Harga dasar dan harga jual reseller berhasil diperbarui!';
            $message_type = 'success';
        } else {
            $message = 'Harga tidak valid! Harga jual harus lebih besar atau sama dengan harga dasar.';
            $message_type = 'danger';
        }
    }
}

// Fetch pending proposals
$pendingProposals = $rpModel->getPendingProposals();

// Fetch price matrix across resellers
$sqlMatrix = "
    SELECT rp.*, r.nama_reseller, r.kode_reseller, p.name as product_name, p.size_ml,
           (rp.harga_jual - rp.harga_dasar) as margin
    FROM reseller_products rp
    JOIN resellers r ON rp.reseller_id = r.id
    JOIN products p ON rp.product_id = p.id
    ORDER BY r.nama_reseller ASC, p.name ASC
";
$priceMatrix = $db->query($sqlMatrix)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Harga & Proposal Reseller — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="assets/css/dynamic.php">
</head>
<body class="dashboard-body">
    <div class="dashboard-container">
        <?php include 'sidebar.php'; ?>

        <main class="main-content">
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" id="sidebarToggle" aria-label="Toggle Menu">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                    </button>
                    <h1>Sistem Harga & Persetujuan Reseller</h1>
                </div>
                <div class="topbar-right">
                    <div class="user-profile">
                        <span class="user-name"><?php echo e($_SESSION['nama_lengkap'] ?? 'Administrator'); ?></span>
                        <span class="user-role badge badge-primary">Owner / Admin</span>
                    </div>
                </div>
            </header>

            <div class="content-wrapper">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo e($message_type); ?> mb-4">
                        <?php echo e($message); ?>
                    </div>
                <?php endif; ?>

                <!-- PENDING PRICE PROPOSALS SECTION -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h2>Pengajuan Perubahan Harga Dari Reseller (Pending)</h2>
                        <span class="badge badge-warning"><?php echo count($pendingProposals); ?> Pengajuan</span>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pendingProposals)): ?>
                            <div class="alert alert-info">Tidak ada pengajuan perubahan harga yang menunggu persetujuan.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Tanggal</th>
                                            <th>Reseller</th>
                                            <th>Produk</th>
                                            <th>Harga Dasar Owner</th>
                                            <th>Harga Saat Ini</th>
                                            <th>Harga Diajukan</th>
                                            <th>Margin Reseller Baru</th>
                                            <th>Alasan</th>
                                            <th>Aksi Persetujuan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pendingProposals as $pr): ?>
                                            <tr>
                                                <td><?php echo date('d/m/Y H:i', strtotime($pr['created_at'])); ?></td>
                                                <td>
                                                    <strong><?php echo e($pr['nama_reseller']); ?></strong>
                                                    <span class="text-muted small">(<?php echo e($pr['kode_reseller']); ?>)</span>
                                                </td>
                                                <td><strong><?php echo e($pr['product_name']); ?></strong></td>
                                                <td><?php echo formatCurrency((float)$pr['harga_dasar']); ?></td>
                                                <td><?php echo formatCurrency((float)$pr['harga_lama']); ?></td>
                                                <td class="text-primary font-weight-bold"><?php echo formatCurrency((float)$pr['harga_diajukan']); ?></td>
                                                <td class="text-success font-weight-bold">+<?php echo formatCurrency((float)$pr['proposed_margin']); ?></td>
                                                <td class="small"><?php echo e($pr['alasan'] ?: '-'); ?></td>
                                                <td>
                                                    <div class="d-flex gap-1">
                                                        <form method="POST" style="display:inline;">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="approve_proposal">
                                                            <input type="hidden" name="proposal_id" value="<?php echo (int)$pr['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-success">✓ Setujui</button>
                                                        </form>
                                                        <form method="POST" style="display:inline;">
                                                            <?php echo csrfField(); ?>
                                                            <input type="hidden" name="action" value="reject_proposal">
                                                            <input type="hidden" name="proposal_id" value="<?php echo (int)$pr['id']; ?>">
                                                            <button type="submit" class="btn btn-sm btn-danger">✗ Tolak</button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- PRICE MATRIX SECTION -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h2>Matriks Harga Dasar & Harga Jual Reseller</h2>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Reseller</th>
                                        <th>Produk</th>
                                        <th>Harga Dasar Owner</th>
                                        <th>Harga Jual Reseller</th>
                                        <th>Margin Reseller</th>
                                        <th>Ubah Langsung (Owner)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($priceMatrix)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">Belum ada produk yang diotorisasikan ke reseller.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($priceMatrix as $m): ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo e($m['nama_reseller']); ?></strong>
                                                    <span class="text-muted small">(<?php echo e($m['kode_reseller']); ?>)</span>
                                                </td>
                                                <td><strong><?php echo e($m['product_name']); ?></strong> (<?php echo e((string)$m['size_ml']); ?>ml)</td>
                                                <td><?php echo formatCurrency((float)$m['harga_dasar']); ?></td>
                                                <td><?php echo formatCurrency((float)$m['harga_jual']); ?></td>
                                                <td class="text-success">+<?php echo formatCurrency((float)$m['margin']); ?></td>
                                                <td>
                                                    <form method="POST" class="d-flex gap-1 align-items-center">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="quick_update_price">
                                                        <input type="hidden" name="reseller_id" value="<?php echo (int)$m['reseller_id']; ?>">
                                                        <input type="hidden" name="product_id" value="<?php echo (int)$m['product_id']; ?>">
                                                        <input type="number" step="0.01" name="harga_dasar" value="<?php echo (float)$m['harga_dasar']; ?>" title="Harga Dasar" style="width:120px;" required>
                                                        <input type="number" step="0.01" name="harga_jual" value="<?php echo (float)$m['harga_jual']; ?>" title="Harga Jual" style="width:120px;" required>
                                                        <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
