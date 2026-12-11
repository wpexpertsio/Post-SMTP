<?php

declare(strict_types=1);

/**
 * Atomic filesystem helpers for Google vendor deployment (testable / reusable).
 */

if ( 'cli' !== PHP_SAPI && ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param string $dir Directory path.
 */
function google_deploy_rrmdir( string $dir ): void {
	if ( ! is_dir( $dir ) ) {
		return;
	}
	$items = scandir( $dir );
	if ( false === $items ) {
		throw new RuntimeException( "Could not scan directory: {$dir}" );
	}
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$path = $dir . DIRECTORY_SEPARATOR . $item;
		if ( is_dir( $path ) ) {
			google_deploy_rrmdir( $path );
		} elseif ( ! unlink( $path ) ) {
			throw new RuntimeException( "Could not delete file: {$path}" );
		}
	}
	if ( ! rmdir( $dir ) ) {
		throw new RuntimeException( "Could not remove directory: {$dir}" );
	}
}

/**
 * @param string $src Source directory.
 * @param string $dst Destination directory.
 */
function google_deploy_copydir( string $src, string $dst ): void {
	if ( ! is_dir( $dst ) && ! mkdir( $dst, 0777, true ) && ! is_dir( $dst ) ) {
		throw new RuntimeException( "Could not create directory: {$dst}" );
	}
	$items = scandir( $src );
	if ( false === $items ) {
		throw new RuntimeException( "Could not scan directory: {$src}" );
	}
	foreach ( $items as $item ) {
		if ( '.' === $item || '..' === $item ) {
			continue;
		}
		$from = $src . DIRECTORY_SEPARATOR . $item;
		$to   = $dst . DIRECTORY_SEPARATOR . $item;
		if ( is_dir( $from ) ) {
			google_deploy_copydir( $from, $to );
		} elseif ( ! copy( $from, $to ) ) {
			throw new RuntimeException( "Could not copy {$from} to {$to}" );
		}
	}
}

/**
 * Promote a fully built staging tree to the live google vendor path.
 *
 * @param string $source    Scoped build output (build/vendor/google).
 * @param string $target    Live vendor_prefixed/google.
 */
function google_deploy_atomic_tree( string $source, string $target ): void {
	$parent  = dirname( $target );
	$staging = $parent . DIRECTORY_SEPARATOR . '.google-deploy-staging';
	$backup  = $parent . DIRECTORY_SEPARATOR . '.google-deploy-backup';

	google_deploy_rrmdir( $staging );
	google_deploy_copydir( $source, $staging );

	$had_live = is_dir( $target );

	try {
		if ( $had_live ) {
			google_deploy_rrmdir( $backup );
			if ( ! rename( $target, $backup ) ) {
				throw new RuntimeException( "Could not move live tree to backup: {$target}" );
			}
		}

		if ( ! rename( $staging, $target ) ) {
			if ( $had_live && is_dir( $backup ) && ! is_dir( $target ) ) {
				rename( $backup, $target );
			}
			throw new RuntimeException( "Could not promote staging tree to: {$target}" );
		}

		if ( is_dir( $backup ) ) {
			google_deploy_rrmdir( $backup );
		}
	} catch ( Throwable $e ) {
		if ( is_dir( $staging ) ) {
			google_deploy_rrmdir( $staging );
		}
		throw $e;
	}

	if ( is_dir( $staging ) ) {
		google_deploy_rrmdir( $staging );
	}
}