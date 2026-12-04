<?php
declare(strict_types=1);

/**
 * INLINE EVENT HANDLER TEST — CSP HARDENING (Tahap 6)
 * Fails if any PHP file still contains inline event handler attributes
 * (onclick/onchange/onsubmit/oninput/...). The CSP policy forbids them.
 */

$root = dirname(__DIR__);
$patterns = ['onclick=', 'onchange=', 'onsubmit=', 'oninput=', 'onkeyup=', 'onkeydown=', 'onload=', 'onmouseover=', 'onfocus=', 'onblur='];

$violations = [];
$dirs = [$root, $root . '/config', $root . '/models', $root . '/classes', $root . '/assets', $root . '/database'];
foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        // Skip this test file itself (it contains the handler patterns as needles)
        if ($file->getFilename() === 'inline_handler_test.php') {
            continue;
        }
        $content = (string) file_get_contents($file->getPathname());
        foreach ($patterns as $pattern) {
            if (str_contains($content, $pattern)) {
                $violations[] = $file->getPathname() . ' -> ' . $pattern;
            }
        }
    }
}

if (!empty($violations)) {
    echo "[FAIL] Inline event handlers masih ada:\n";
    foreach ($violations as $v) {
        echo "  {$v}\n";
    }
    exit(1);
}

// CSP final check: no unsafe-inline in script-src, nonce present
$security = (string) file_get_contents($root . '/config/security.php');
if (preg_match("/script-src[^;]*'unsafe-inline'/", $security)) {
    echo "[FAIL] CSP script-src masih memuat 'unsafe-inline'.\n";
    exit(1);
}
if (!str_contains($security, "'nonce-")) {
    echo "[FAIL] CSP script-src tidak memuat nonce.\n";
    exit(1);
}

echo "[PASS] Tidak ada inline event handler; CSP script-src tanpa unsafe-inline + nonce aktif.\n";
exit(0);
