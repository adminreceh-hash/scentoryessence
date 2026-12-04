<?php
require_once 'config/config.php';
requireRole(['admin']);

require_once 'models/User.php';

$database = new Database();
$db = $database->getConnection();

$user = new User($db);

$role = $_SESSION['user_role'] ?? 'admin';
$user_name = $_SESSION['nama_lengkap'] ?? ($_SESSION['username'] ?? 'User');

$message = '';
$message_type = '';
$allowedRoles = ['admin', 'kasir', 'gudang'];

function isStrongPassword(string $password): bool {
    return strlen($password) >= 12
        && preg_match('/[A-Z]/', $password) === 1
        && preg_match('/[a-z]/', $password) === 1
        && preg_match('/[0-9]/', $password) === 1;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'create':
            $user->username = sanitizeInput($_POST['username']);
            $user->password = $_POST['password'];
            $user->nama_lengkap = sanitizeInput($_POST['nama_lengkap']);
            $user->email = sanitizeInput($_POST['email']);
            $user->role = sanitizeInput($_POST['role']);

            if (!in_array($user->role, $allowedRoles, true)) {
                $message = 'Role pengguna tidak valid.';
                $message_type = 'error';
            } elseif (!filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Alamat email tidak valid.';
                $message_type = 'error';
            } elseif (!isStrongPassword($user->password)) {
                $message = 'Password minimal 12 karakter dan harus memuat huruf besar, huruf kecil, serta angka.';
                $message_type = 'error';
            } elseif ($user->create()) {
                logAction('Tambah Staf', "Akun dibuat: {$user->username} ({$user->role})", $db);
                $message = 'User staf berhasil ditambahkan!';
                $message_type = 'success';
            } else {
                $message = 'Gagal menambahkan user!';
                $message_type = 'error';
            }
            break;

        case 'update':
            $user->id = sanitizeInput($_POST['id']);
            $user->username = sanitizeInput($_POST['username']);
            $user->nama_lengkap = sanitizeInput($_POST['nama_lengkap']);
            $user->email = sanitizeInput($_POST['email']);
            $user->role = sanitizeInput($_POST['role']);

            if (!in_array($user->role, $allowedRoles, true) || !filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                $message = 'Data role atau email tidak valid.';
                $message_type = 'error';
            } elseif ((int) $user->id === (int) $_SESSION['user_id'] && $user->role !== 'admin') {
                $message = 'Anda tidak dapat menghapus hak admin dari akun sendiri.';
                $message_type = 'error';
            } elseif ($user->update()) {
                if ((int) $user->id === (int) $_SESSION['user_id']) {
                    $_SESSION['user_role'] = $user->role;
                    session_regenerate_id(true);
                }
                logAction('Ubah Staf', "Akun diubah: {$user->username} ({$user->role})", $db);
                $message = 'Data staf berhasil diperbarui!';
                $message_type = 'success';
            } else {
                $message = 'Gagal memperbarui user!';
                $message_type = 'error';
            }
            break;

        case 'delete':
            $user->id = sanitizeInput($_POST['id']);
            if ($user->id == $_SESSION['user_id']) {
                $message = 'Anda tidak dapat menghapus akun Anda sendiri!';
                $message_type = 'error';
            } else {
                $adminCount = (int) $db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
                $target = new User($db);
                $target->id = $user->id;
                $target->readOne();
                if ($target->role === 'admin' && $adminCount <= 1) {
                    $message = 'Aplikasi harus memiliki minimal satu administrator.';
                    $message_type = 'error';
                } elseif ($user->delete()) {
                logAction('Hapus Staf', "ID user dihapus: #{$user->id}", $db);
                $message = 'User berhasil dihapus!';
                $message_type = 'success';
                } else {
                $message = 'Gagal menghapus user!';
                $message_type = 'error';
                }
            }
            break;

        case 'change_password':
            $user->id = sanitizeInput($_POST['id']);
            $new_password = $_POST['new_password'];
            
            if (!isStrongPassword($new_password)) {
                $message = 'Password minimal 12 karakter dan harus memuat huruf besar, huruf kecil, serta angka.';
                $message_type = 'error';
            } elseif ($user->changePassword($new_password)) {
                logAction('Ubah Password Staf', "Password diubah untuk user ID #{$user->id}", $db);
                $message = 'Password staf berhasil diubah!';
                $message_type = 'success';
            } else {
                $message = 'Gagal mengubah password!';
                $message_type = 'error';
            }
            break;
    }
}

// Get all users
$stmt = $user->readAll();
$usersList = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staf & Pengguna — <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo time(); ?>">
</head>
<body>
    <div class="main-container">
        <?php require_once 'sidebar.php'; ?>

        <main class="main-content">
            <header class="top-nav">
                <div class="top-nav-left">
                    <button class="sidebar-toggle-btn" id="sidebarToggle" aria-label="Toggle Navigation">☰</button>
                    <div class="page-title-box">
                        <h1>Manajemen Staf & Pengguna</h1>
                        <p>Hak akses staf toko, formulator gudang, dan administrator</p>
                    </div>
                </div>
                <div class="user-info">
                    <div class="user-avatar"><?php echo strtoupper(substr($user_name, 0, 1)); ?></div>
                    <div class="user-details">
                        <span class="user-name"><?php echo htmlspecialchars($user_name); ?></span>
                        <span class="user-role"><?php echo ucfirst($role); ?></span>
                    </div>
                </div>
            </header>

            <div class="content">
                <?php if ($message): ?>
                    <div class="alert alert-<?php echo ($message_type === 'success') ? 'success' : 'error'; ?>">
                        <?php echo htmlspecialchars($message); ?>
                    </div>
                <?php endif; ?>

                <div class="card" style="margin-bottom: 24px;">
                    <div class="card-body" style="padding: 16px 20px; display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                        <div>
                            <h3 style="font-size: 15px; font-weight: 700; margin: 0;">Daftar Akun Pengguna</h3>
                            <p style="font-size: 12px; color: var(--text-secondary); margin-top: 2px;">Role Admin (akses penuh), Kasir (penjualan & kasir), Gudang (produksi & bahan baku).</p>
                        </div>
                        <button type="button" class="btn btn-primary" data-action="open-add">
                            <i>+</i> Tambah Staf Baru
                        </button>
                    </div>
                </div>

                <div class="table-container">
                    <div class="table-header">
                        <span class="table-title">Daftar Akun Staf (<?php echo count($usersList); ?>)</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Username</th>
                                    <th>Nama Lengkap</th>
                                    <th>Email</th>
                                    <th>Role / Hak Akses</th>
                                    <th style="text-align: right;">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($usersList as $u): ?>
                                <tr>
                                    <td style="font-weight: 700; color: var(--text-primary); font-family: monospace;">
                                        <?php echo htmlspecialchars($u['username']); ?>
                                        <?php if ($u['id'] == $_SESSION['user_id']): ?>
                                            <span style="font-size: 10px; color: var(--primary-accent); margin-left: 4px;">(Anda)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($u['nama_lengkap']); ?></td>
                                    <td style="color: var(--text-secondary);"><?php echo htmlspecialchars($u['email'] ?: '—'); ?></td>
                                    <td>
                                        <span class="badge badge-info" style="font-size: 11px;">
                                            <?php echo ucfirst($u['role']); ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right;">
                                        <div style="display: inline-flex; gap: 6px;">
                                            <button type="button" class="btn btn-secondary btn-sm" data-action="open-edit" data-item='<?php echo json_encode($u, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>'>
                                                Edit
                                            </button>
                                            <button type="button" class="btn btn-secondary btn-sm" data-action="open-password" data-item='<?php echo json_encode($u, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>'>
                                                🔑 Password
                                            </button>
                                            <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                            <form method="POST" action="users.php" style="display: inline;" data-confirm="Hapus staf <?php echo htmlspecialchars($u['username']); ?>?">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo $u['id']; ?>">
                                                <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                            </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </main>
    </div>

    <!-- Modal Form User -->
    <div class="modal-overlay" id="userModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="uModalTitle">Tambah Staf Baru</h3>
                <button type="button" class="modal-close" data-action="close-user-modal">&times;</button>
            </div>
            <form method="POST" action="users.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" id="uAction" value="create">
                <input type="hidden" name="id" id="uId" value="">

                <div class="modal-body">
                    <div class="form-group">
                        <label for="uUsername">Username *</label>
                        <input type="text" id="uUsername" name="username" required>
                    </div>

                    <div class="form-group" id="passField">
                        <label for="uPassword">Password *</label>
                        <input type="password" id="uPassword" name="password" placeholder="Minimal 6 karakter">
                    </div>

                    <div class="form-group">
                        <label for="uNama">Nama Lengkap *</label>
                        <input type="text" id="uNama" name="nama_lengkap" required>
                    </div>

                    <div class="form-group">
                        <label for="uEmail">Email</label>
                        <input type="email" id="uEmail" name="email" placeholder="nama@irparfum.com">
                    </div>

                    <div class="form-group">
                        <label for="uRole">Role Akses *</label>
                        <select id="uRole" name="role" required>
                            <option value="admin">Administrator (Akses Penuh)</option>
                            <option value="kasir">Kasir (Penjualan, POS, & Produk)</option>
                            <option value="gudang">Gudang & Lab (Produksi, Pembelian, Bahan)</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-user-modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Staf</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Ganti Password -->
    <div class="modal-overlay" id="pwdModal">
        <div class="modal-content" style="max-width: 420px;">
            <div class="modal-header">
                <h3 id="pwdTitle">Ganti Password Staf</h3>
                <button type="button" class="modal-close" data-action="close-pwd-modal">&times;</button>
            </div>
            <form method="POST" action="users.php">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="change_password">
                <input type="hidden" name="id" id="pwdUserId" value="">

                <div class="modal-body">
                    <div class="form-group">
                        <label for="newPass">Password Baru *</label>
                        <input type="password" id="newPass" name="new_password" required placeholder="Masukkan password baru">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-action="close-pwd-modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Ubah Password</button>
                </div>
            </form>
        </div>
    </div>

    <script nonce="<?php echo cspNonce(); ?>">
    const uModal = document.getElementById('userModal');
    const pModal = document.getElementById('pwdModal');

    document.querySelectorAll('[data-action="open-add"]').forEach(function(btn) {
        btn.addEventListener('click', openAddUserModal);
    });
    document.querySelectorAll('[data-action="open-edit"]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            openEditUserModal(JSON.parse(btn.getAttribute('data-item')));
        });
    });
    document.querySelectorAll('[data-action="open-password"]').forEach(function(btn) {
        btn.addEventListener('click', function() {
            openPasswordModal(JSON.parse(btn.getAttribute('data-item')));
        });
    });
    document.querySelectorAll('[data-action="close-user-modal"]').forEach(function(btn) {
        btn.addEventListener('click', closeUserModal);
    });
    document.querySelectorAll('[data-action="close-pwd-modal"]').forEach(function(btn) {
        btn.addEventListener('click', closePwdModal);
    });

    function openAddUserModal() {
        document.getElementById('uModalTitle').textContent = 'Tambah Staf Baru';
        document.getElementById('uAction').value = 'create';
        document.getElementById('uId').value = '';
        document.getElementById('uUsername').value = '';
        document.getElementById('uPassword').value = '';
        document.getElementById('uPassword').required = true;
        document.getElementById('passField').style.display = 'block';
        document.getElementById('uNama').value = '';
        document.getElementById('uEmail').value = '';
        document.getElementById('uRole').value = 'kasir';
        uModal.classList.add('active');
    }

    function openEditUserModal(u) {
        document.getElementById('uModalTitle').textContent = 'Ubah Staf: ' + u.username;
        document.getElementById('uAction').value = 'update';
        document.getElementById('uId').value = u.id;
        document.getElementById('uUsername').value = u.username;
        document.getElementById('uPassword').required = false;
        document.getElementById('passField').style.display = 'none';
        document.getElementById('uNama').value = u.nama_lengkap;
        document.getElementById('uEmail').value = u.email || '';
        document.getElementById('uRole').value = u.role;
        uModal.classList.add('active');
    }

    function closeUserModal() {
        uModal.classList.remove('active');
    }

    function openPasswordModal(u) {
        document.getElementById('pwdTitle').textContent = 'Ganti Password: ' + u.username;
        document.getElementById('pwdUserId').value = u.id;
        document.getElementById('newPass').value = '';
        pModal.classList.add('active');
    }

    function closePwdModal() {
        pModal.classList.remove('active');
    }

    window.addEventListener('click', function(e) {
        if (e.target === uModal) closeUserModal();
        if (e.target === pModal) closePwdModal();
    });
    </script>
</body>
</html>
