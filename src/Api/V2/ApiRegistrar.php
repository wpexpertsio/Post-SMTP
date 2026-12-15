<?php
/**
 * Registers post-smtp/v2 REST routes.
 *
 * @package PostSMTP\Api\V2
 */

namespace PostSMTP\Api\V2;

use PostSMTP\EmailLogs\EmailLogService;
use PostSMTP\Settings\SettingsEmailLogsService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ApiRegistrar {

	public static function init(): void {
		SettingsEmailLogsService::init();
		EmailLogService::init();
		self::bootstrapLegacyDashboardRest();

		add_action(
			'rest_api_init',
			static function () {
				( new ConnectionsController() )->register_routes();
				( new EmailLogsController() )->register_routes();
				( new MigrationController() )->register_routes();
				( new NotificationsController() )->register_routes();
				( new ToolsController() )->register_routes();
				( new MobileAppController() )->register_routes();
				( new SettingsController() )->register_routes();
				( new DashboardReportsTrackingController() )->register_routes();
				( new DashboardReportsEmailQuotaController() )->register_routes();
				( new SetupWizardController() )->register_routes();
				( new MainwpController() )->register_routes();
				if ( is_multisite() ) {
					( new MultisiteSyncController() )->register_routes();
				}
			}
		);
	}

	/**
	 * psd/v1 stats/logs routes (revamp dashboard) — load even when Vue dashboard is skipped.
	 */
	private static function bootstrapLegacyDashboardRest(): void {
		if ( class_exists( 'PSD_Rest_API', false ) ) {
			return;
		}

		$file = POST_SMTP_PATH . '/Postman/Dashboard/includes/rest-api/v1/class-psd-rest-api.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
