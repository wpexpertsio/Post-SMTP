<?php
/**
 * Loads consolidated kernel libraries (vendor, Zend SMTP, HTMLPurifier).
 *
 * @package PostSMTP\Kernel\Libraries
 */

namespace PostSMTP\Kernel\Libraries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LibraryLoader {

	private static bool $loaded = false;

	public static function isVendorLoaded(): bool {
		return self::$loaded;
	}

	public static function init(): void {
		if ( self::$loaded ) {
			return;
		}

		$kernel = defined( 'POST_SMTP_PATH' ) ? POST_SMTP_PATH : dirname( __DIR__, 2 );

		$paths = array(
			$kernel . '/kernel/Libraries/vendor/autoload.php',
			$kernel . '/kernel/Libraries/vendor/vendor/autoload.php',
			$kernel . '/Postman/Postman-Mail/libs/vendor/autoload.php',
		);

		foreach ( $paths as $path ) {
			if ( file_exists( $path ) ) {
				require_once $path;
				break;
			}
		}

		if ( ! class_exists( 'HTMLPurifier_Bootstrap', false ) ) {
			$htmlpurifier = $kernel . '/kernel/Libraries/htmlpurifier/HTMLPurifier.auto.php';

			if ( is_readable( $htmlpurifier ) ) {
				require_once $htmlpurifier;
			}
		}

		self::$loaded = true;
	}

	/**
	 * Writable directory for HTMLPurifier serializer cache (not inside the plugin package).
	 */
	public static function htmlpurifierSerializerPath(): string {
		if ( function_exists( 'wp_upload_dir' ) ) {
			$upload = wp_upload_dir( null, false );
			if ( empty( $upload['error'] ) && ! empty( $upload['basedir'] ) ) {
				$dir = trailingslashit( $upload['basedir'] ) . 'post-smtp/htmlpurifier';
				if ( function_exists( 'wp_mkdir_p' ) ) {
					wp_mkdir_p( $dir );
				}
				if ( is_dir( $dir ) && is_writable( $dir ) ) {
					return $dir;
				}
			}
		}

		$kernel = defined( 'POST_SMTP_PATH' ) ? POST_SMTP_PATH : dirname( __DIR__, 2 );
		$fallback = $kernel . '/kernel/Libraries/htmlpurifier/HTMLPurifier/DefinitionCache/Serializer';
		if ( function_exists( 'wp_mkdir_p' ) ) {
			wp_mkdir_p( $fallback );
		}

		return $fallback;
	}

	/**
	 * Path to Zend mail library used by legacy SMTP transport.
	 */
	public static function zendPath(): string {
		$kernel = defined( 'POST_SMTP_PATH' ) ? POST_SMTP_PATH : dirname( __DIR__, 2 );
		$modern = $kernel . '/kernel/Libraries/zend-smtp';
		if ( is_dir( $modern ) ) {
			return $modern;
		}
		return $kernel . '/Postman/Postman-Mail/Zend-1.12.10';
	}
}
