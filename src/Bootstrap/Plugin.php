<?php
/**
 * Modern plugin bootstrap.
 *
 * @package PostSMTP\Bootstrap
 */

namespace PostSMTP\Bootstrap;

use PostSMTP\Api\V2\ApiRegistrar;
use PostSMTP\Connections\ConnectionLegacySendBridge;
use PostSMTP\Connections\RevampProMailerSchemas;
use PostSMTP\Mail\Modern\Register as ModernMailRegister;
use PostSMTP\Connections\ConnectionOAuthGrantBridge;
use PostSMTP\Connections\ConnectionOAuthReturnBridge;
use PostSMTP\Connections\GmailConnectionTokens;
use PostSMTP\Connections\GmailRevampOAuth;
use PostSMTP\Dashboard\DashboardLegacyRestBootstrap;
use PostSMTP\Dashboard\DashboardReportsTrackingHooks;
use PostSMTP\Kernel\Libraries\LibraryLoader;
use PostSMTP\Notifications\FailureNotificationBridge;
use PostSMTP\Notifications\NotificationTeamsPanelHooks;
use PostSMTP\Notifications\NotificationTwilioPanelHooks;
use PostSMTP\Settings\SettingsEmailLogsPanelHooks;
use PostSMTP\Settings\SettingsEmailQueuePanelHooks;
use PostSMTP\Settings\SettingsEmailReportingPanelHooks;
use PostSMTP\MainWP\MainwpModule;
use PostSMTP\Multisite\MultisiteModule;
use PostSMTP\Rollout\CohortResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/**
	 * @param string $plugin_file Main plugin file path.
	 */
	public static function init( string $plugin_file ): void {
		LegacyBridge::init();
		LibraryLoader::init();
		CohortResolver::detectOnBootstrap();

		if ( CohortResolver::usesReactAdmin() ) {
			DashboardLegacyRestBootstrap::registerIfNeeded();
		}

		add_action(
			'plugins_loaded',
			static function () {
				if ( class_exists( GmailRevampOAuth::class ) ) {
					GmailRevampOAuth::boot();
				}
			},
			0
		);

		add_action(
			'plugins_loaded',
			static function () {
				ApiRegistrar::init();
				RevampProMailerSchemas::init();
				FailureNotificationBridge::init();
				ConnectionOAuthGrantBridge::init();
				ConnectionOAuthReturnBridge::init();
				ConnectionLegacySendBridge::initRevampSendHooks();
				ModernMailRegister::init();
				if ( class_exists( GmailConnectionTokens::class ) ) {
					GmailConnectionTokens::init();
					GmailConnectionTokens::restoreLegacyGlobalAuthFromConnections();
				}
				NotificationTeamsPanelHooks::init();
				NotificationTwilioPanelHooks::init();
				SettingsEmailReportingPanelHooks::init();
				SettingsEmailLogsPanelHooks::init();
				SettingsEmailQueuePanelHooks::init();
				DashboardReportsTrackingHooks::init();
				MultisiteModule::init();
				MainwpModule::init();
			},
			20
		);

		add_action(
			'init',
			static function () {
				Router::boot();
			},
			5
		);
	}
}
