<?php
/**
 * Mobile app pairing credentials (pst_sk_* and connection URL parsing).
 *
 * @package PostSMTP\Mobile
 */

namespace PostSMTP\Mobile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MobileAppAuthKey {

	public const PREFIX             = 'pst_sk_';
	public const AUTH_KEY_HEX_BYTES = 16;
	public const AUTH_KEY_HEX_LEN   = 32;
	public const LEGACY_SHORT_LEN   = 16;

	/**
	 * User-facing paste code for manual connect (full auth key, not truncated).
	 */
	public static function formatSecretKey( string $auth_key ): string {
		$hex = self::normalizeHexKey( $auth_key );
		if ( strlen( $hex ) !== self::AUTH_KEY_HEX_LEN ) {
			return '';
		}

		return self::PREFIX . $hex;
	}

	/**
	 * Parse client input: pst_sk_* code, raw hex, or a full connection URL.
	 */
	public static function extractAuthKey( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}

		if ( preg_match( '#^https?://#i', $raw ) ) {
			$query = parse_url( $raw, PHP_URL_QUERY );
			if ( is_string( $query ) && '' !== $query ) {
				parse_str( $query, $params );
				if ( ! empty( $params['authkey'] ) ) {
					return self::normalizeHexKey( (string) $params['authkey'] );
				}
			}
		}

		if ( 0 === strpos( strtolower( $raw ), self::PREFIX ) ) {
			return self::normalizeHexKey( substr( $raw, strlen( self::PREFIX ) ) );
		}

		return self::normalizeHexKey( $raw );
	}

	/**
	 * Whether the extracted key matches the pending connect transient.
	 */
	public static function matchesTransient( string $extracted, string $transient ): bool {
		if ( '' === $transient || '' === $extracted ) {
			return false;
		}

		$transient = self::normalizeHexKey( $transient );
		$extracted = self::normalizeHexKey( $extracted );

		if ( hash_equals( $transient, $extracted ) ) {
			return true;
		}

		if (
			self::LEGACY_SHORT_LEN === strlen( $extracted )
			&& self::AUTH_KEY_HEX_LEN === strlen( $transient )
		) {
			return hash_equals( substr( $transient, 0, self::LEGACY_SHORT_LEN ), $extracted );
		}

		return false;
	}

	private static function normalizeHexKey( string $key ): string {
		return strtolower( preg_replace( '/\s+/', '', $key ) );
	}
}