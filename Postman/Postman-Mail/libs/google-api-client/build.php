<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

declare(strict_types=1);

$baseDir = __DIR__;
$composer = PHP_BINARY . ' ' . escapeshellarg($baseDir . '/composer.phar');

if (!file_exists($baseDir . '/composer.phar')) {
    fwrite(STDERR, "Download composer.phar into libs/google-api-client first.\n");
    exit(1);
}

$steps = array(
    'composer install' => $composer . ' install --no-interaction --no-progress 2>&1',
);

foreach ($steps as $label => $cmd) {
    echo "==> {$label}\n";
    passthru($cmd, $code);
    if ($code !== 0) {
        exit($code);
    }
}

$scoperDir = $baseDir . '/php-scoper';
if (!is_dir($scoperDir)) {
    mkdir($scoperDir, 0777, true);
}
file_put_contents(
    $scoperDir . '/composer.json',
    json_encode(
        array(
            'require' => array('humbug/php-scoper' => '^0.17.0'),
            'config' => array(
                'platform' => array('php' => '7.4'),
                'allow-plugins' => array('composer/package-versions-deprecated' => true),
            ),
            'minimum-stability' => 'dev',
            'prefer-stable' => true,
        ),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
    )
);

echo "==> php-scoper install\n";
passthru($composer . ' install --no-interaction --working-dir=' . escapeshellarg($scoperDir) . ' 2>&1', $code);
if ($code !== 0) {
    exit($code);
}

$scoperBin = $scoperDir . '/vendor/bin/php-scoper';
if (DIRECTORY_SEPARATOR === '\\') {
    $scoperBin .= '.bat';
}
$buildDir = $baseDir . '/build/vendor';
if (is_dir($buildDir)) {
    rrmdir($buildDir);
}

echo "==> php-scoper add\n";
passthru(
    PHP_BINARY . ' -dxdebug.mode=off ' . escapeshellarg($scoperBin)
    . ' add --config=' . escapeshellarg($baseDir . '/scoper.inc.php')
    . ' --output-dir=' . escapeshellarg($buildDir)
    . ' --force 2>&1',
    $code
);
if ($code !== 0) {
    exit($code);
}

rrmdir($scoperDir);

echo "==> deploy to vendor_prefixed\n";
passthru(PHP_BINARY . ' ' . escapeshellarg($baseDir . '/deploy-google-vendor.php') . ' 2>&1', $code);
exit($code);

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        is_dir($path) ? rrmdir($path) : unlink($path);
    }
    rmdir($dir);
}