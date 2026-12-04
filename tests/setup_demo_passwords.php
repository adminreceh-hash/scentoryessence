<?php
putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME=irparfum_test_stabilization");
putenv("DB_USER=root");
putenv("DB_PASS=");

require_once __DIR__ . '/../config/config.php';
$pdo = (new Database())->getConnection();

$hash = password_hash('password', PASSWORD_DEFAULT);

$users = [
    'admin' => ['nama' => 'Administrator Owner', 'role' => 'admin'],
    'kasir' => ['nama' => 'Kasir Operasional', 'role' => 'kasir'],
    'gudang' => ['nama' => 'Staf Gudang', 'role' => 'gudang'],
    'reseller_a_user' => ['nama' => 'Mitra Reseller A', 'role' => 'reseller'],
    'reseller_b_user' => ['nama' => 'Mitra Reseller B', 'role' => 'reseller']
];

foreach ($users as $u => $d) {
    $stmt = $pdo->prepare("UPDATE users SET password = :p, nama_lengkap = :n, role = :r WHERE username = :u");
    $stmt->execute([':p' => $hash, ':n' => $d['nama'], ':r' => $d['role'], ':u' => $u]);
}

echo "Standard credentials updated: password for all test accounts is 'password'\n";
