<?php
declare(strict_types=1);

putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME=irparfum_test_stabilization");
putenv("DB_USER=root");
putenv("DB_PASS=");

require_once __DIR__ . '/../config/config.php';

$pdo = (new Database())->getConnection();

$sqlFile = __DIR__ . '/../database/migrations/20261129_reseller_module.sql';
$sql = file_get_contents($sqlFile);

try {
    $pdo->exec($sql);
    echo "MIGRATION 20261129_reseller_module.sql APPLIED SUCCESSFULLY!\n";
} catch (Throwable $e) {
    echo "MIGRATION FAILED: " . $e->getMessage() . "\n";
    exit(1);
}

// Verify tables created
$tables = $pdo->query("SHOW TABLES LIKE 'reseller%'")->fetchAll(PDO::FETCH_COLUMN);
echo "Created Reseller Tables (" . count($tables) . "):\n";
foreach ($tables as $t) {
    echo " - {$t}\n";
}
