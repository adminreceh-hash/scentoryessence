<?php
declare(strict_types=1);

/**
 * IR PARFUM / IR COLLECTIONS — CLI INSTALLER
 * Creates (if missing) and provisions the application database.
 *
 * Security rules:
 * - CLI only; HTTP requests receive HTTP 404.
 * - PHP 8.4.x only.
 * - Refuses to touch a non-empty database (no destructive installs).
 * - Bootstrap Owner account is created exclusively from environment variables
 *   (BOOTSTRAP_ADMIN_*); no default/hardcoded credentials exist.
 * - Every applied migration is recorded in schema_migrations.
 *
 * Canonical migration source: database/migrations/*.sql
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$required = [
    'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS',
    'BOOTSTRAP_ADMIN_USERNAME', 'BOOTSTRAP_ADMIN_PASSWORD', 'BOOTSTRAP_ADMIN_EMAIL',
];
$environment = [];
foreach ($required as $key) {
    $value = getenv($key);
    if ($value === false || $value === '') {
        fwrite(STDERR, "Missing required environment variable: {$key}\n");
        exit(1);
    }
    $environment[$key] = $value;
}

if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 80500) {
    fwrite(STDERR, "IR PARFUM requires PHP 8.4.x. Current version: " . PHP_VERSION . "\n");
    exit(1);
}

if (strlen($environment['BOOTSTRAP_ADMIN_PASSWORD']) < 12) {
    fwrite(STDERR, "BOOTSTRAP_ADMIN_PASSWORD must contain at least 12 characters.\n");
    exit(1);
}

foreach (['pdo', 'pdo_mysql', 'openssl', 'mbstring', 'fileinfo'] as $extension) {
    if (!extension_loaded($extension)) {
        fwrite(STDERR, "Required PHP extension is unavailable: {$extension}\n");
        exit(1);
    }
}

$databaseName = $environment['DB_NAME'];
if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
    fwrite(STDERR, "DB_NAME may only contain letters, numbers, and underscores.\n");
    exit(1);
}

// Canonical migration set, applied in this exact order.
$migrations = [
    '0001_core_schema.sql',
    '20261129_security_inventory.sql',
    '20261129_reseller_module.sql',
    '0002_media.sql',
    '0003_product_landing_fields.sql',
];

/**
 * Migration 0003 is applied per column with an information_schema existence
 * check so a partial failure never corrupts existing structure and the step
 * can be re-run safely. Column list mirrors
 * database/migrations/0003_product_landing_fields.sql.
 */
function applyProductLandingFields(PDO $pdo): void
{
    $columns = [
        'image_path' => 'ADD COLUMN `image_path` varchar(255) DEFAULT NULL AFTER `deskripsi`',
        'kategori_aroma' => 'ADD COLUMN `kategori_aroma` varchar(100) DEFAULT NULL AFTER `image_path`',
        'karakter_aroma' => 'ADD COLUMN `karakter_aroma` text DEFAULT NULL AFTER `kategori_aroma`',
        'label_produk' => 'ADD COLUMN `label_produk` varchar(100) DEFAULT NULL AFTER `karakter_aroma`',
    ];
    $check = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = :column"
    );
    foreach ($columns as $name => $ddl) {
        $check->execute([':column' => $name]);
        if ((int) $check->fetchColumn() > 0) {
            continue;
        }
        $pdo->exec("ALTER TABLE `products` {$ddl}");
    }
}

try {
    // 1. Connect to the MySQL server (no default database yet)
    $pdo = new PDO(
        'mysql:host=' . $environment['DB_HOST'] . ';charset=utf8mb4',
        $environment['DB_USER'],
        $environment['DB_PASS'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    // 2. Create the target database when it does not exist yet
    $stmtExists = $pdo->prepare(
        "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = :name"
    );
    $stmtExists->execute([':name' => $databaseName]);
    if ($stmtExists->fetchColumn() === false) {
        $pdo->exec(
            "CREATE DATABASE `{$databaseName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        fwrite(STDOUT, "Database `{$databaseName}` created (utf8mb4 / utf8mb4_unicode_ci).\n");
    }
    $pdo->exec("USE `{$databaseName}`");

    // 3. Safety: refuse to provision a non-empty database
    $tableCount = (int) $pdo->query(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()'
    )->fetchColumn();
    if ($tableCount > 0) {
        throw new RuntimeException(
            'Installation stopped because the database is not empty. Use the documented migration process instead.'
        );
    }

    // 4. Migration tracking table
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `schema_migrations` (
            `id` int NOT NULL AUTO_INCREMENT,
            `migration` varchar(255) NOT NULL,
            `applied_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `migration` (`migration`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // 5. Apply each migration once, recording it in schema_migrations
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        foreach ($migrations as $migrationFile) {
            $path = __DIR__ . '/database/migrations/' . $migrationFile;
            if ($migrationFile === '0003_product_landing_fields.sql') {
                // Partial-failure-safe application (per-column existence check)
                applyProductLandingFields($pdo);
            } else {
                $schema = file_get_contents($path);
                if ($schema === false) {
                    throw new RuntimeException("Migration file not found: {$migrationFile}");
                }
                foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
                    $statement = trim((string) preg_replace('/^--.*$/m', '', $statement));
                    if ($statement === '' || str_starts_with($statement, '/*!')) {
                        continue;
                    }
                    $pdo->exec($statement);
                }
            }
            $stmtLog = $pdo->prepare("INSERT INTO schema_migrations (migration) VALUES (:migration)");
            $stmtLog->execute([':migration' => $migrationFile]);
            fwrite(STDOUT, "Migration applied: {$migrationFile}\n");
        }
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    // 6. Bootstrap Owner account (bcrypt, environment-driven, no defaults)
    $stmtAdmin = $pdo->prepare(
        'INSERT INTO users (username, password, nama_lengkap, email, role) VALUES (:username, :password, :name, :email, :role)'
    );
    $stmtAdmin->execute([
        ':username' => $environment['BOOTSTRAP_ADMIN_USERNAME'],
        ':password' => password_hash($environment['BOOTSTRAP_ADMIN_PASSWORD'], PASSWORD_DEFAULT),
        ':name' => getenv('BOOTSTRAP_ADMIN_NAME') ?: 'Administrator',
        ':email' => $environment['BOOTSTRAP_ADMIN_EMAIL'],
        ':role' => 'admin',
    ]);

    fwrite(STDOUT, "Installation complete. Bootstrap Owner created. Store bootstrap credentials securely.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Installation failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
