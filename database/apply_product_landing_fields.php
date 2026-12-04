<?php
declare(strict_types=1);

/**
 * CLI applier for migration 0003 (product landing fields) on EXISTING databases.
 *
 * Partial-failure safe: checks information_schema per column and only runs
 * ALTER TABLE ADD COLUMN for columns that do not exist yet. Re-running is
 * always safe (missing columns applied, existing columns skipped).
 *
 * Usage (CLI only):
 *   DB_HOST=... DB_NAME=... DB_USER=... DB_PASS=... php database/apply_product_landing_fields.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$required = ['DB_HOST', 'DB_NAME', 'DB_USER'];
$environment = [];
foreach ($required as $key) {
    $value = getenv($key);
    if ($value === false || $value === '') {
        fwrite(STDERR, "Missing required environment variable: {$key}\n");
        exit(1);
    }
    $environment[$key] = $value;
}
$environment['DB_PASS'] = getenv('DB_PASS');
if ($environment['DB_PASS'] === false) {
    fwrite(STDERR, "Missing required environment variable: DB_PASS\n");
    exit(1);
}

$databaseName = $environment['DB_NAME'];
if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
    fwrite(STDERR, "DB_NAME may only contain letters, numbers, and underscores.\n");
    exit(1);
}

// Column definitions: name => DDL fragment (single source with 0003_product_landing_fields.sql)
$columns = [
    'image_path' => 'ADD COLUMN `image_path` varchar(255) DEFAULT NULL AFTER `deskripsi`',
    'kategori_aroma' => 'ADD COLUMN `kategori_aroma` varchar(100) DEFAULT NULL AFTER `image_path`',
    'karakter_aroma' => 'ADD COLUMN `karakter_aroma` text DEFAULT NULL AFTER `kategori_aroma`',
    'label_produk' => 'ADD COLUMN `label_produk` varchar(100) DEFAULT NULL AFTER `karakter_aroma`',
];

try {
    $pdo = new PDO(
        'mysql:host=' . $environment['DB_HOST'] . ';dbname=' . $databaseName . ';charset=utf8mb4',
        $environment['DB_USER'],
        $environment['DB_PASS'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $check = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = :schema AND TABLE_NAME = 'products' AND COLUMN_NAME = :column"
    );

    foreach ($columns as $name => $ddl) {
        $check->execute([':schema' => $databaseName, ':column' => $name]);
        $exists = (int) $check->fetchColumn() > 0;
        if ($exists) {
            fwrite(STDOUT, "Column products.{$name}: already exists, skipped.\n");
            continue;
        }
        $pdo->exec("ALTER TABLE `products` {$ddl}");
        fwrite(STDOUT, "Column products.{$name}: applied.\n");
    }

    fwrite(STDOUT, "Migration 0003 check complete (additive, idempotent).\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
