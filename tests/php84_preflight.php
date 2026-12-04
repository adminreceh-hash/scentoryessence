<?php
declare(strict_types=1);

$failures = [];
if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 80500) {
    $failures[] = 'Expected PHP 8.4.x; found ' . PHP_VERSION;
}

foreach (['pdo', 'pdo_mysql', 'openssl', 'mbstring', 'fileinfo'] as $extension) {
    if (!extension_loaded($extension)) {
        $failures[] = 'Missing PHP extension: ' . $extension;
    }
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "PHP 8.4 preflight passed.\n");
