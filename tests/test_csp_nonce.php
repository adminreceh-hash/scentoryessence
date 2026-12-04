<?php
declare(strict_types=1);

/**
 * CSP HEADER VERIFICATION (Tahap 6 — CSP hardening)
 * Final policy:
 *   - script-src 'self' 'nonce-...' (NO unsafe-inline)
 *   - all inline scripts carry the nonce attribute
 *   - style/font/img sources allow the app's own assets + Google Fonts
 *   - object-src 'none', frame-ancestors 'none', form-action 'self'
 */

require_once __DIR__ . '/../config/security.php';

// Unit: nonce helper returns a stable 16-byte value
$nonce1 = cspNonce();
$nonce2 = cspNonce();
if ($nonce1 !== $nonce2) {
    fwrite(STDERR, "Nonce changed within same request lifecycle!\n");
    exit(1);
}
if (strlen(base64_decode($nonce1, true) ?: '') !== 16) {
    fwrite(STDERR, "Nonce helper is not 16 random bytes base64 encoded!\n");
    exit(1);
}

// Live HTTP request to test the actual CSP header
$context = stream_context_create([
    'http' => [
        'header' => "Host: irparfum2.test\r\n",
        'follow_location' => 0,
        'ignore_errors' => true,
    ],
]);

$response = file_get_contents('http://127.0.0.1/login.php', false, $context);
$responseHeaders = $http_response_header ?? [];

$cspHeader = '';
foreach ($responseHeaders as $h) {
    if (stripos($h, 'Content-Security-Policy:') === 0) {
        $cspHeader = $h;
        break;
    }
}

if (empty($cspHeader)) {
    fwrite(STDERR, "FAIL: Content-Security-Policy header was not returned by web server!\n");
    exit(1);
}

$checks = [
    "'self'" => str_contains($cspHeader, "'self'"),
    "script-src memuat nonce" => (bool) preg_match("/script-src\s+'self'\s+'nonce-([A-Za-z0-9+\/=]+)'/", $cspHeader),
    "script-src TANPA unsafe-inline" => !preg_match("/script-src[^;]*'unsafe-inline'/", $cspHeader),
    "style-src allows fonts.googleapis.com" => str_contains($cspHeader, 'fonts.googleapis.com'),
    "font-src allows fonts.gstatic.com" => str_contains($cspHeader, 'fonts.gstatic.com'),
    "img-src data: allowed" => str_contains($cspHeader, "img-src 'self' data:"),
    "form-action 'self'" => str_contains($cspHeader, "form-action 'self'"),
    "frame-ancestors 'none'" => str_contains($cspHeader, "frame-ancestors 'none'"),
    "object-src 'none'" => str_contains($cspHeader, "object-src 'none'"),
];

foreach ($checks as $label => $ok) {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label} — Header: {$cspHeader}\n");
        exit(1);
    }
}

echo "CSP HEADER VERIFICATION PASSED:\n";
echo "  Header: {$cspHeader}\n";
exit(0);
