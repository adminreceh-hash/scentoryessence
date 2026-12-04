<?php
declare(strict_types=1);

putenv("DB_HOST=127.0.0.1");
putenv("DB_NAME=irparfum_test_stabilization");
putenv("DB_USER=root");
putenv("DB_PASS=");

require_once __DIR__ . '/../config/config.php';

$pdo = (new Database())->getConnection();

$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo "=== EXISTING TABLES (" . count($tables) . ") ===\n";
foreach ($tables as $t) {
    echo "- {$t}\n";
}

echo "\n=== SCHEMA DETAILS FOR KEY TABLES ===\n";
$keyTables = ['users', 'products', 'materials', 'formulas', 'sales_orders', 'sales_items', 'stock_movements', 'audit_logs', 'login_attempts', 'pengaturan'];
foreach ($keyTables as $t) {
    if (!in_array($t, $tables, true)) {
        echo "Table {$t} does not exist!\n";
        continue;
    }
    echo "\n--- TABLE: {$t} ---\n";
    $cols = $pdo->query("DESCRIBE `{$t}`")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $c) {
        echo "  {$c['Field']} | {$c['Type']} | Null: {$c['Null']} | Key: {$c['Key']} | Default: {$c['Default']}\n";
    }
}
