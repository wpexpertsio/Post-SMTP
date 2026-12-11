<?php

declare(strict_types=1);

/**
 * Copy scoped google/* tree into ../vendor_prefixed/google (atomic) and refresh composer classmaps.
 */

if ( 'cli' !== PHP_SAPI && ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/google-vendor-deploy-lib.php';

$baseDir   = __DIR__;
$source    = $baseDir . '/build/vendor/google';
$target    = dirname( $baseDir ) . '/vendor_prefixed/google';
$vendorDir = dirname( $baseDir ) . '/vendor';

if ( ! is_dir( $source ) ) {
	fwrite( STDERR, "Missing scoped build at: {$source}\n" );
	exit( 1 );
}

try {
	google_deploy_atomic_tree( $source, $target );
	fwrite( STDOUT, "Deployed Google vendor tree to {$target}\n" );
} catch ( Throwable $e ) {
	fwrite( STDERR, 'Google vendor deploy failed: ' . $e->getMessage() . "\n" );
	exit( 1 );
}

$composer_phar = $baseDir . '/composer.phar';
if ( ! file_exists( $composer_phar ) ) {
	fwrite( STDERR, "composer.phar not found; skip classmap regen.\n" );
	exit( 0 );
}

$autoload_bootstrap = $vendorDir . '/composer/autoload_classmap.php';
if ( ! file_exists( $autoload_bootstrap ) ) {
	fwrite( STDERR, "Vendor autoload not found at {$vendorDir}\n" );
	exit( 1 );
}

$regen_script = $baseDir . '/regenerate-libs-classmap.php';
if ( ! is_file( $regen_script ) ) {
	fwrite( STDERR, "Missing {$regen_script}\n" );
	exit( 1 );
}

passthru( PHP_BINARY . ' ' . escapeshellarg( $regen_script ), $code );
exit( (int) $code );