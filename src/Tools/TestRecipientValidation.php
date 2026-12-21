<?php
/**
 * Test-email recipient rules aligned with Settings → Security.
 *
 * @package PostSMTP\Tools
 */

namespace PostSMTP\Tools;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TestRecipientValidation {

	public static function isPluginValidationDisabled(): bool {
		if ( ! class_exists( '\PostmanOptions', false ) ) {
			if ( ! defined( 'POST_SMTP_PATH' ) ) {
				return false;
			}
			require_once POST_SMTP_PATH . '/Postman/PostmanOptions.php';
		}

		return ! empty( \PostmanOptions::getInstance()->isEmailValidationDisabled() );
	}

	public static function normalizeRecipient( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}

		if ( self::isPluginValidationDisabled() ) {
			return sanitize_text_field( $raw );
		}

		return sanitize_email( $raw );
	}

	public static function isValidRecipient( string $normalized ): bool {
		if ( '' === $normalized ) {
			return false;
		}

		if ( self::isPluginValidationDisabled() ) {
			return 1 === preg_match( '/^[^\s@]+@[^\s@]+$/', $normalized );
		}

		return (bool) is_email( $normalized );
	}

	/**
	 * @return array{valid:bool,recipient:string,message?:string}
	 */
	public static function validateSingle( string $raw ): array {
		$recipient = self::normalizeRecipient( $raw );
		if ( ! self::isValidRecipient( $recipient ) ) {
			return array(
				'valid'     => false,
				'recipient' => $recipient,
				'message'   => __( 'Enter a valid recipient email address.', 'post-smtp' ),
			);
		}

		return array(
			'valid'     => true,
			'recipient' => $recipient,
		);
	}
}