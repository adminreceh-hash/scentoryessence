<?php
declare(strict_types=1);

/**
 * Public media streaming endpoint for the IR Collections landing page.
 *
 * - Accepts ONLY a numeric media id (no paths, no filenames).
 * - Serves ONLY media with status PUBLISHED.
 * - DRAFT and ARCHIVED media always return 404.
 * - The filesystem path is derived from the database record and validated
 *   with a realpath containment check, so arbitrary files can never be read.
 */

require_once 'config/config.php';

$mediaId = (int)($_GET['id'] ?? 0);
if ($mediaId <= 0) {
    http_response_code(404);
    exit('Media tidak ditemukan.');
}

$database = new Database();
$db = $database->getConnection();
$service = new MediaService($db);

$media = $service->getPublishedById($mediaId);
if ($media === null) {
    http_response_code(404);
    exit('Media tidak ditemukan.');
}

$absolutePath = $service->absolutePath($media);
if ($absolutePath === null || !is_file($absolutePath)) {
    http_response_code(404);
    exit('Media tidak ditemukan.');
}

header('Content-Type: ' . $media['mime_type']);
header('Content-Length: ' . (string) filesize($absolutePath));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');

readfile($absolutePath);
exit;
