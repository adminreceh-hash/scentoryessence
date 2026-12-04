<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

// Load environment variables from .env if present and not set by environment
$envPath = dirname(__DIR__) . '/.env';
if (is_file($envPath) && is_readable($envPath)) {
    $envLines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($envLines !== false) {
        foreach ($envLines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (str_contains($line, '=')) {
                [$k, $v] = explode('=', $line, 2);
                $k = trim($k);
                $v = trim($v);
                if ((str_starts_with($v, '"') && str_ends_with($v, '"')) ||
                    (str_starts_with($v, "'") && str_ends_with($v, "'"))) {
                    $v = substr($v, 1, -1);
                }
                if (getenv($k) === false) {
                    putenv("{$k}={$v}");
                    $_ENV[$k] = $v;
                    $_SERVER[$k] = $v;
                }
            }
        }
    }
}

$appEnvironment = getenv('APP_ENV') ?: 'production';
if ($appEnvironment === 'production') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL);
}

set_exception_handler(static function (Throwable $exception): void {
    error_log('Unhandled application exception: ' . $exception->getMessage());
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        http_response_code(500);
    }
    if (PHP_SAPI !== 'cli') {
        exit('Terjadi gangguan pada layanan. Silakan coba kembali.');
    }
    throw $exception;
});

// Konfigurasi umum aplikasi IR Parfum (sistem operasional: IR COLLECTIONS)
if (!defined('APP_NAME')) {
    define('APP_NAME', 'IR Parfum');
}

if (!defined('BASE_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $baseUrl = rtrim($protocol . $host . $scriptDir, '/') . '/';
    define('BASE_URL', $baseUrl);
}

// ---------------------------------------------------------------------------
// Media (landing page images) configuration
// ---------------------------------------------------------------------------
if (!defined('MEDIA_STORAGE_DIR')) {
    define('MEDIA_STORAGE_DIR', dirname(__DIR__) . '/storage/media');
}
if (!defined('MEDIA_MAX_BYTES')) {
    define('MEDIA_MAX_BYTES', 5 * 1024 * 1024); // 5 MB per image
}
if (!defined('MEDIA_MAX_DIMENSION')) {
    define('MEDIA_MAX_DIMENSION', 8000); // max width/height in pixels
}
if (!defined('MEDIA_ALLOWED_MIME')) {
    // MIME => stored file extension (never derived from user input)
    define('MEDIA_ALLOWED_MIME', [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ]);
}

sendSecurityHeaders();
startSecureSession();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrfToken();
}

// Autoload classes
spl_autoload_register(function ($class_name) {
    $directories = [
        __DIR__ . '/../classes/',
        __DIR__ . '/../models/',
        __DIR__ . '/../controllers/'
    ];
    
    foreach ($directories as $directory) {
        $file = $directory . $class_name . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});

// Include database connection
require_once __DIR__ . '/database.php';

// Helper functions
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}

function requireRole($allowedRoles) {
    requireLogin();
    if (!in_array($_SESSION['user_role'], $allowedRoles)) {
        header('Location: unauthorized.php');
        exit();
    }
}

/**
 * Guard terpusat untuk seluruh halaman/endpoint reseller.
 * - Wajib login dan role reseller (RBAC).
 * - reseller_id diambil dari session tervalidasi server, BUKAN dari input request.
 * - Identitas dicocokkan dengan data aktual di database setiap request,
 *   sehingga reseller yang dinonaktifkan Owner langsung ditolak meskipun
 *   session-nya masih hidup (fail closed).
 * - Mengembalikan int reseller_id yang sudah diverifikasi dari database.
 */
function requireActiveReseller() {
    requireLogin();
    if (($_SESSION['user_role'] ?? '') !== 'reseller') {
        header('Location: unauthorized.php');
        exit();
    }

    $resellerId = (int)($_SESSION['reseller_id'] ?? 0);
    if ($resellerId <= 0) {
        clearAuthenticatedSession();
        header('Location: login.php');
        exit();
    }

    try {
        $database = new Database();
        $db = $database->getConnection();
        $stmt = $db->prepare("SELECT id, status FROM resellers WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $resellerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $exception) {
        error_log('requireActiveReseller: ' . $exception->getMessage());
        clearAuthenticatedSession();
        header('Location: login.php');
        exit();
    }

    if (!$row || $row['status'] !== 'active') {
        clearAuthenticatedSession();
        header('Location: login.php');
        exit();
    }

    return (int)$row['id'];
}

function sanitizeInput($data) {
    return $data === null ? '' : trim(strip_tags((string) $data));
}

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatCurrency($amount) {
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function formatQty($qty) {
    $float = (float)$qty;
    return (floor($float) == $float) ? number_format($float, 0, ',', '.') : number_format($float, 2, ',', '.');
}

/**
 * Public URL for a media record. The endpoint only accepts a numeric id and
 * streams PUBLISHED media only; it never reads arbitrary paths.
 */
function mediaPublicUrl(int $mediaId): string {
    return 'media_public.php?id=' . $mediaId;
}

/**
 * Validasi ketat nilai `products.image_path` untuk landing page.
 * HANYA dua bentuk yang diizinkan:
 *   1. Aset lokal `assets/...` (tanpa `..`, tanpa backslash/absolute) yang
 *      benar-benar ada di filesystem root project.
 *   2. `media_public.php?id=N` yang mengarah ke media berstatus PUBLISHED
 *      (diverifikasi server-side ke database).
 * Nilai lain (URL eksternal, javascript:, path traversal, media non-PUBLISHED)
 * ditolak dengan mengembalikan null.
 */
function validateProductImagePath(?string $raw, PDO $db): ?string {
    if ($raw === null) {
        return null;
    }
    $value = trim($raw);
    if ($value === '') {
        return null;
    }

    // Bentuk 1: aset lokal assets/...
    if (preg_match('/^assets\/[A-Za-z0-9_\-.\/]+$/', $value) === 1 && !str_contains($value, '..')) {
        $absolute = dirname(__DIR__) . '/' . str_replace('/', DIRECTORY_SEPARATOR, $value);
        return is_file($absolute) ? $value : null;
    }

    // Bentuk 2: URL media publik dengan id numerik + status PUBLISHED
    if (preg_match('/^media_public\.php\?id=(\d+)$/', $value, $matches) === 1) {
        $media = (new MediaService($db))->getPublishedById((int) $matches[1]);
        return $media !== null ? $value : null;
    }

    return null;
}

function logAction($action, $detail = '', $db = null) {
    if (!$db) {
        try {
            $database = new Database();
            $db = $database->getConnection();
        } catch (Exception $e) {
            return;
        }
    }
    if (!$db) return;
    
    $userEmail = $_SESSION['email'] ?? ($_SESSION['username'] ?? 'system');
    try {
        $stmt = $db->prepare("INSERT INTO audit_logs (action, detail, user_email) VALUES (:action, :detail, :email)");
        $stmt->execute([':action' => $action, ':detail' => $detail, ':email' => $userEmail]);
    } catch (Exception $e) {
        // silent fail on log
    }
}

function recordStockMovement(PDO $db, string $entityType, int $entityId, float $quantityDelta, string $unit, string $sourceType, ?int $sourceId = null, string $note = ''): void {
    $stmt = $db->prepare(
        'INSERT INTO stock_movements (entity_type, entity_id, quantity_delta, unit, source_type, source_id, user_id, note)
         VALUES (:entity_type, :entity_id, :quantity_delta, :unit, :source_type, :source_id, :user_id, :note)'
    );
    $stmt->execute([
        ':entity_type' => $entityType,
        ':entity_id' => $entityId,
        ':quantity_delta' => $quantityDelta,
        ':unit' => $unit,
        ':source_type' => $sourceType,
        ':source_id' => $sourceId,
        ':user_id' => $_SESSION['user_id'] ?? null,
        ':note' => $note,
    ]);
}
?>
