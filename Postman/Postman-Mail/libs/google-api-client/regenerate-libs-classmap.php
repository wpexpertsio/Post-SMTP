<?php

declare(strict_types=1);

/**
 * Regenerate libs/vendor/composer classmaps from vendor_prefixed (CLI / deploy helper).
 */

if ( 'cli' !== PHP_SAPI && ! defined( 'ABSPATH' ) ) {
	exit;
}

$libsRoot      = dirname( __DIR__ );
$vendorPrefixed = $libsRoot . '/vendor_prefixed';
$composerDir   = $libsRoot . '/vendor/composer';

/**
 * @param string $path    Final file path.
 * @param string $content File body.
 */
function google_deploy_write_atomic( string $path, string $content ): void {
	$tmp = $path . '.tmp-' . (string) getmypid();
	if ( false === file_put_contents( $tmp, $content ) ) {
		throw new RuntimeException( "Could not write temp file: {$tmp}" );
	}
	if ( ! rename( $tmp, $path ) ) {
		@unlink( $tmp );
		throw new RuntimeException( "Could not promote temp file to: {$path}" );
	}
}

/**
 * @param string[] $paths Absolute paths.
 */
function google_deploy_backup_files( array $paths ): array {
	$backups = array();
	foreach ( $paths as $path ) {
		if ( ! is_file( $path ) ) {
			continue;
		}
		$bak = $path . '.deploy-backup';
		if ( ! copy( $path, $bak ) ) {
			throw new RuntimeException( "Could not backup: {$path}" );
		}
		$backups[] = array( 'live' => $path, 'bak' => $bak );
	}
	return $backups;
}

/**
 * @param array<int,array{live:string,bak:string}> $backups From google_deploy_backup_files().
 */
function google_deploy_restore_file_backups( array $backups ): void {
	foreach ( $backups as $pair ) {
		if ( is_file( $pair['bak'] ) ) {
			copy( $pair['bak'], $pair['live'] );
			unlink( $pair['bak'] );
		}
	}
}

/**
 * @param array<int,array{live:string,bak:string}> $backups From google_deploy_backup_files().
 */
function google_deploy_discard_file_backups( array $backups ): void {
	foreach ( $backups as $pair ) {
		if ( is_file( $pair['bak'] ) ) {
			unlink( $pair['bak'] );
		}
	}
}

if ( ! is_dir( $vendorPrefixed ) ) {
	fwrite( STDERR, "Missing vendor_prefixed at: {$vendorPrefixed}\n" );
	exit( 1 );
}

$class_map = array();

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $vendorPrefixed, FilesystemIterator::SKIP_DOTS )
);

foreach ( $iterator as $file ) {
	/** @var SplFileInfo $file */
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}
	$path = $file->getPathname();
	if ( false !== strpos( $path, DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR )
		|| false !== strpos( $path, DIRECTORY_SEPARATOR . 'Tests' . DIRECTORY_SEPARATOR )
		|| false !== strpos( $path, DIRECTORY_SEPARATOR . 'vendor-bin' . DIRECTORY_SEPARATOR )
		|| false !== strpos( $path, DIRECTORY_SEPARATOR . '.google-deploy-' )
	) {
		continue;
	}
	$contents = file_get_contents( $path );
	if ( false === $contents || ! preg_match( '/^\s*namespace\s+([^;]+);/m', $contents, $m ) ) {
		continue;
	}
	$namespace = trim( $m[1] );
	if ( ! preg_match( '/^\s*(?:abstract\s+|final\s+)?class\s+(\w+)/m', $contents, $c )
		&& ! preg_match( '/^\s*interface\s+(\w+)/m', $contents, $c )
		&& ! preg_match( '/^\s*trait\s+(\w+)/m', $contents, $c ) ) {
		continue;
	}
	$fqcn     = $namespace . '\\' . $c[1];
	$relative = str_replace( '\\', '/', substr( $path, strlen( $libsRoot ) + 1 ) );
	$class_map[ $fqcn ] = '$baseDir . \'/../' . $relative . '\'';
}

ksort( $class_map );

$export = static function ( array $map ): string {
	$lines = array();
	foreach ( $map as $class => $path ) {
		$lines[] = '    ' . var_export( $class, true ) . ' => ' . $path . ',';
	}
	return implode( "\n", $lines );
};

$autoload_files = array(
	$composerDir . '/autoload_classmap.php',
	$composerDir . '/autoload_static.php',
);

$backups = google_deploy_backup_files( $autoload_files );

try {
	$classmap_path = $composerDir . '/autoload_classmap.php';
	$classmap_body = "<?php\n\n// autoload_classmap.php @generated for Post SMTP libs\n\nreturn array(\n"
		. $export( $class_map ) . "\n);\n";
	google_deploy_write_atomic( $classmap_path, $classmap_body );

	$static_path = $composerDir . '/autoload_static.php';
	$static      = file_get_contents( $static_path );
	if ( false === $static || ! preg_match( "/'classMap' => array\\(\\n(.*?)\\n        \\),/s", $static ) ) {
		throw new RuntimeException( 'Could not patch autoload_static.php classMap' );
	}
	$new_map = "        'classMap' => array(\n" . $export( $class_map ) . "\n        ),";
	$static  = preg_replace( "/'classMap' => array\\(\\n.*?\\n        \\),/s", $new_map, $static, 1 );
	if ( ! is_string( $static ) ) {
		throw new RuntimeException( 'Could not build autoload_static.php' );
	}
	google_deploy_write_atomic( $static_path, $static );

	google_deploy_discard_file_backups( $backups );
} catch ( Throwable $e ) {
	google_deploy_restore_file_backups( $backups );
	fwrite( STDERR, $e->getMessage() . "\n" );
	exit( 1 );
}

fwrite( STDOUT, 'Regenerated classmaps with ' . count( $class_map ) . " classes.\n" );
exit( 0 );