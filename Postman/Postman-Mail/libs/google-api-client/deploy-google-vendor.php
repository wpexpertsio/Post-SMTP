<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

declare(strict_types=1);

/**
 * Copy scoped google/* tree into ../vendor_prefixed/google and refresh composer classmaps.
 */

$baseDir   = __DIR__;
$source    = $baseDir . '/build/vendor/google';
$target    = dirname($baseDir) . '/vendor_prefixed/google';
$vendorDir = dirname($baseDir) . '/vendor';

if (!is_dir($source)) {
    fwrite(STDERR, "Missing scoped build at: {$source}\n");
    exit(1);
}

function rrmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            rrmdir($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

function copydir(string $src, string $dst): void
{
    if (!is_dir($dst)) {
        mkdir($dst, 0777, true);
    }
    $items = scandir($src);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $from = $src . DIRECTORY_SEPARATOR . $item;
        $to   = $dst . DIRECTORY_SEPARATOR . $item;
        if (is_dir($from)) {
            copydir($from, $to);
        } else {
            copy($from, $to);
        }
    }
}

if (is_dir($target)) {
    rrmdir($target);
}
copydir($source, $target);

$composerPhar = $baseDir . '/composer.phar';
if (!file_exists($composerPhar)) {
    fwrite(STDERR, "composer.phar not found; skip classmap regen.\n");
    exit(0);
}

$autoloadBootstrap = $vendorDir . '/composer/autoload_classmap.php';
if (!file_exists($autoloadBootstrap)) {
    fwrite(STDERR, "Vendor autoload not found at {$vendorDir}\n");
    exit(1);
}

$regenScript = $baseDir . '/regenerate-libs-classmap.php';
file_put_contents(
    $regenScript,
    <<<'PHP'
<?php
$vendorPrefixed = dirname(__DIR__) . '/vendor_prefixed';
$vendorDir = dirname(__DIR__) . '/vendor/composer';
$classMap = [];

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($vendorPrefixed, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $path = $file->getPathname();
  if (strpos($path, DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR) !== false
     || strpos($path, DIRECTORY_SEPARATOR . 'Tests' . DIRECTORY_SEPARATOR) !== false
     || strpos($path, DIRECTORY_SEPARATOR . 'vendor-bin' . DIRECTORY_SEPARATOR) !== false) {
      continue;
  }
  $contents = file_get_contents($path);
  if (!preg_match('/^\s*namespace\s+([^;]+);/m', $contents, $m)) {
      continue;
  }
    $namespace = trim($m[1]);
    if (!preg_match('/^\s*(?:abstract\s+|final\s+)?class\s+(\w+)/m', $contents, $c)
        && !preg_match('/^\s*interface\s+(\w+)/m', $contents, $c)
        && !preg_match('/^\s*trait\s+(\w+)/m', $contents, $c)) {
        continue;
    }
    $fqcn = $namespace . '\\' . $c[1];
    $relative = str_replace('\\', '/', substr($path, strlen(dirname(__DIR__)) + 1));
    $classMap[$fqcn] = '$baseDir . \'/..' . '/' . $relative . '\'';
}

ksort($classMap);

$export = function ($map) {
    $lines = [];
    foreach ($map as $class => $path) {
        $lines[] = '    ' . var_export($class, true) . ' => ' . $path . ',';
    }
    return implode("\n", $lines);
};

$baseDirVar = "__DIR__ . '/../..'";

foreach (['autoload_classmap.php', 'autoload_static.php'] as $file) {
    $targetFile = $vendorDir . '/' . $file;
    if ($file === 'autoload_classmap.php') {
        $body = "<?php\n\n// autoload_classmap.php @generated for Post SMTP libs\n\nreturn array(\n" . $export($classMap) . "\n);\n";
        file_put_contents($targetFile, $body);
        continue;
    }
    $static = file_get_contents($targetFile);
    if (!preg_match("/'classMap' => array\\(\\n(.*?)\\n        \\),/s", $static, $match)) {
        fwrite(STDERR, "Could not patch autoload_static.php classMap\n");
        exit(1);
    }
    $newMap = "        'classMap' => array(\n" . $export($classMap) . "\n        ),";
    $static = preg_replace("/'classMap' => array\\(\\n.*?\\n        \\),/s", $newMap, $static, 1);
    file_put_contents($targetFile, $static);
}

echo "Regenerated classmaps with " . count($classMap) . " classes.\n";
PHP
);

passthru(PHP_BINARY . ' ' . escapeshellarg($regenScript), $code);
unlink($regenScript);
exit($code);