<?php
/**
 * Registers legacy psd/v1 REST routes for the React dashboard.
 *
 * The Vue dashboard used the same API; revamp admin must not depend solely on
 * Postman/Postman.php loading order (e.g. after WP Reset or partial bootstrap).
 *
 * @package PostSMTP\Dashboard
 */

namespace PostSMTP\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DashboardLegacyRestBootstrap {

	/**
	 * Load PSD_Rest_API so psd/v1 routes register on rest_api_init.
	 */
	public static function registerIfNeeded(): void {
		if ( class_exists( 'PSD_Rest_API', false ) ) {
			return;
		}

		if ( ! defined( 'POST_SMTP_PATH' ) ) {
			return;
		}

		$file = POST_SMTP_PATH . '/Postman/Dashboard/includes/rest-api/v1/class-psd-rest-api.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}