<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

declare(strict_types=1);

/**
 * PHP 8.4 explicit nullable types for bundled Google libraries (FluentSMTP pattern).
 */

$googleDir = dirname(__DIR__) . '/vendor_prefixed/google';
if (!is_dir($googleDir)) {
    fwrite(STDERR, "Missing {$googleDir}\n");
    exit(1);
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($googleDir, FilesystemIterator::SKIP_DOTS)
);

$typePattern = '(?:callable|array|\\\\PostSMTP\\\\Vendor\\\\[A-Za-z0-9_\\\\]+|\\\\[A-Za-z_][A-Za-z0-9_\\\\]*)';
$pattern     = '/(?<!\?)(?P<type>' . $typePattern . ')\s+(?P<var>\$[a-zA-Z_][\w]*)\s*=\s*null\b/';

$changed = 0;
$total   = 0;

foreach ($iterator as $file) {
    /** @var SplFileInfo $file */
    if ($file->getExtension() !== 'php') {
        continue;
    }
    ++$total;
    $path     = $file->getPathname();
    $original = file_get_contents($path);
    $updated  = preg_replace_callback(
        $pattern,
        static function (array $matches): string {
            return '?' . $matches['type'] . ' ' . $matches['var'] . ' = null';
        },
        $original
    ) ?? $original;
    if ($updated !== $original) {
        file_put_contents($path, $updated);
        ++$changed;
    }
}

echo "Scanned {$total} files, updated {$changed}.\n";