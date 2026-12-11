<?php
/**
 * CLI checks for atomic Google vendor deploy helpers (temp dirs only).
 *
 * Usage: php tests/google-vendor-deploy-atomic.php
 */

declare(strict_types=1);

$lib = dirname( __DIR__ ) . '/Postman/Postman-Mail/libs/google-api-client/google-vendor-deploy-lib.php';
if ( ! is_file( $lib ) ) {
	fwrite( STDERR, "Missing google-vendor-deploy-lib.php\n" );
	exit( 1 );
}

require $lib;

$root   = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ps-google-deploy-test-' . getmypid();
$source = $root . DIRECTORY_SEPARATOR . 'source';
$target = $root . DIRECTORY_SEPARATOR . 'vendor_prefixed' . DIRECTORY_SEPARATOR . 'google';

/**
 * @param string               $dir   Base directory.
 * @param array<string,string> $files Relative path => contents.
 */
function test_mk_tree( string $dir, array $files ): void {
	if ( ! is_dir( $dir ) && ! mkdir( $dir, 0777, true ) && ! is_dir( $dir ) ) {
		throw new RuntimeException( "mkdir failed: {$dir}" );
	}
	foreach ( $files as $rel => $body ) {
		$path   = $dir . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $rel );
		$parent = dirname( $path );
		if ( ! is_dir( $parent ) ) {
			mkdir( $parent, 0777, true );
		}
		file_put_contents( $path, $body );
	}
}

try {
	test_mk_tree(
		$source,
		array(
			'apiclient/new.txt' => 'new-version',
		)
	);
	test_mk_tree(
		$target,
		array(
			'apiclient/old.txt' => 'old-version',
		)
	);

	google_deploy_atomic_tree( $source, $target );

	assert( is_file( $target . DIRECTORY_SEPARATOR . 'apiclient' . DIRECTORY_SEPARATOR . 'new.txt' ), 'New file present after deploy' );
	assert( ! is_file( $target . DIRECTORY_SEPARATOR . 'apiclient' . DIRECTORY_SEPARATOR . 'old.txt' ), 'Old file removed after deploy' );
	assert( ! is_dir( dirname( $target ) . DIRECTORY_SEPARATOR . '.google-deploy-staging' ), 'Staging cleaned up' );
	assert( ! is_dir( dirname( $target ) . DIRECTORY_SEPARATOR . '.google-deploy-backup' ), 'Backup cleaned up' );

	google_deploy_rrmdir( $root );
	echo "google-vendor-deploy-atomic: OK\n";
	exit( 0 );
} catch ( Throwable $e ) {
	if ( is_dir( $root ) ) {
		google_deploy_rrmdir( $root );
	}
	fwrite( STDERR, $e->getMessage() . "\n" );
	exit( 1 );
}