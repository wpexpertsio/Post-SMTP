<?php
/**
 * React SPA admin loader.
 *
 * @package PostSMTP\Admin
 */

namespace PostSMTP\Admin;

use PostSMTP\Connections\ConnectionOAuthReturnBridge;
use PostSMTP\Rollout\CohortResolver;
use PostSMTP\Rollout\ProMigrationGate;
use PostSMTP\SetupWizard\SetupWizardService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * React admin shell deep links read sanitized $_GET query args (no mutating actions).
 *
 * phpcs:disable WordPress.Security.NonceVerification.Recommended
 */

final class ReactAdminLoader {

	public const MIGRATION_PAGE_SLUG = 'post_smtp_v4_migration';

	public static function init(): void {
		if ( ! CohortResolver::usesReactAdmin() ) {
			return;
		}

		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'in_admin_header', array( self::class, 'renderRoot' ), 99 );
		add_filter( 'post_smtp__new_dashboard', '__return_true' );
		add_action( 'admin_head', array( self::class, 'hideLegacyChrome' ) );
		add_action( 'admin_head', array( self::class, 'syncPsRouteHashEarly' ), 1 );
	}

	/**
	 * Apply ?ps-route= to the hash before React boots (OAuth return, submenu deep links).
	 */
	public static function syncPsRouteHashEarly(): void {
		if ( ! self::isDashboardShellPage() ) {
			return;
		}

		$route = isset( $_GET['ps-route'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['ps-route'] ) ) : '';
		if ( '' === $route || ! preg_match( '#^[a-zA-Z0-9_\-/]+$#', $route ) ) {
			return;
		}

		$hash = '#/' . ltrim( $route, '/' );
		printf(
			"<script>(function(){var want=%s;var h=window.location.hash||'';if(h!==want){window.location.replace(window.location.pathname+window.location.search+want);}})();</script>\n",
			wp_json_encode( $hash )
		);
	}

	/**
	 * Legacy cohort: load React only on the hidden guided-migration page.
	 */
	public static function initMigrationWizard(): void {
		if ( ! \PostSMTP\Rollout\CohortResolver::needsMigration() ) {
			return;
		}

		add_action( 'admin_menu', array( self::class, 'registerMigrationPage' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueueMigrationWizard' ) );
		add_action( 'in_admin_header', array( self::class, 'renderMigrationRoot' ), 99 );
		add_action( 'admin_head', array( self::class, 'hideMigrationPageLegacyChrome' ) );
	}

	public static function registerMigrationPage(): void {
		$page_title = __( 'Post SMTP Migration', 'post-smtp' );

		$hook = add_submenu_page(
			'postman',
			$page_title,
			__( 'Migration', 'post-smtp' ),
			'manage_options',
			self::MIGRATION_PAGE_SLUG,
			array( self::class, 'renderMigrationPage' )
		);

		remove_submenu_page( 'postman', self::MIGRATION_PAGE_SLUG );

		if ( is_string( $hook ) && '' !== $hook ) {
			add_action(
				"load-{$hook}",
				static function () use ( $page_title ) {
					global $title;
					$title = $page_title;
				}
			);
		}
	}

	public static function renderMigrationPage(): void {
		// Root is rendered in in_admin_header (see renderMigrationRoot).
	}

	public static function renderMigrationRoot(): void {
		if ( ! self::isMigrationWizardPage() ) {
			return;
		}
		echo '<div id="post-smtp-admin-root"></div>';
	}

	public static function isMigrationWizardPage(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		return self::MIGRATION_PAGE_SLUG === $page;
	}

	public static function hideMigrationPageLegacyChrome(): void {
		if ( ! self::isMigrationWizardPage() ) {
			return;
		}
		echo '<style>
			#post-smtp-admin-root {
				min-height: calc(100vh - 32px);
				margin: -10px -20px 0 -2px;
			}
			#wpbody-content { padding-bottom: 0; }
			#wpbody-content > .wrap { display: none !important; }
		</style>';
	}

	public static function enqueueMigrationWizard( string $hook ): void {
		unset( $hook );

		if ( ! self::isMigrationWizardPage() ) {
			return;
		}

		self::enqueueAssets( true );
	}

	/**
	 * Main dashboard SPA only (not wizard, settings, or email log subpages).
	 */
	public static function isDashboardShellPage(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'postman' === $page ) {
			return true;
		}

		return in_array( $page, ReactAdminSubmenu::reactShellPageSlugs(), true );
	}

	private static function isReactAdminMenuHook( string $hook ): bool {
		if ( 'toplevel_page_postman' === $hook ) {
			return true;
		}

		foreach ( ReactAdminSubmenu::reactShellPageSlugs() as $slug ) {
			if ( 'postman' === $slug ) {
				continue;
			}
			if ( 'postman_page_' . $slug === $hook ) {
				return true;
			}
		}

		return false;
	}

	public static function hideLegacyChrome(): void {
		if ( ! self::isDashboardShellPage() ) {
			return;
		}
		echo '<style>
			#post-smtp-app,
			.wrap > .ps-main-container-wrap,
			.wrap > .post-smtp-welcome-panel,
			#wpbody-content > .wrap { display: none !important; }
			#post-smtp-admin-root {
				min-height: calc(100vh - 32px);
				margin: -10px -20px 0 -2px;
				max-width: 100%;
				overflow-x: clip;
				box-sizing: border-box;
			}
			#wpbody-content { padding-bottom: 0; overflow-x: clip; }
		</style>';
	}

	public static function getAdminConfig( bool $migration_wizard = false ): array {
		$configured = false;
		$transport  = 'default';
		$sender     = '';

		$is_multisite     = is_multisite();
		$multisite_global = $is_multisite && class_exists( '\PostSMTP\Multisite\MultisitePolicy' )
			&& \PostSMTP\Multisite\MultisitePolicy::isMultisiteGlobalSettingsEnabled();
		$multisite_mailer_locked = $is_multisite && class_exists( '\PostSMTP\Multisite\MultisitePolicy' )
			&& \PostSMTP\Multisite\MultisitePolicy::shouldBlockChildMailerWrites();
		$mainwp_child            = class_exists( '\PostSMTP\MainWP\MainwpPolicy' )
			&& \PostSMTP\MainWP\MainwpPolicy::isChildUsingParentMailer();
		$mainwp_mailer_locked    = class_exists( '\PostSMTP\MainWP\MainwpPolicy' )
			&& \PostSMTP\MainWP\MainwpPolicy::shouldBlockChildMailerWrites();
		$mainwp_parent_ok        = class_exists( '\PostSMTP\MainWP\MainwpPolicy' )
			&& \PostSMTP\MainWP\MainwpPolicy::isParentConfiguredForChild();
		$mainwp_dashboard        = class_exists( '\PostSMTP\MainWP\MainwpPolicy' )
			&& \PostSMTP\MainWP\MainwpPolicy::isMainwpDashboard();
		$mailer_locked           = $multisite_mailer_locked || $mainwp_mailer_locked;
		$synced_with_main = $is_multisite && class_exists( '\PostSMTP\Multisite\MultisitePolicy' )
			&& \PostSMTP\Multisite\MultisitePolicy::isChildSyncedWithMain();

		if (
			! \PostSMTP\Kernel\Data\ConnectionRepositoryFactory::isLegacyMode()
			&& class_exists( '\PostSMTP\Multisite\MultisiteSyncService', false )
		) {
			$configured = \PostSMTP\Multisite\MultisiteSyncService::isSiteMailerConfigured( get_current_blog_id() );
		} elseif ( class_exists( '\PostmanTransportRegistry' ) && class_exists( '\PostmanOptions' ) ) {
			$registry   = \PostmanTransportRegistry::getInstance();
			$active     = $registry->getActiveTransport();
			$configured = $active && $active->isConfiguredAndReady();
		}

		if ( class_exists( '\PostmanOptions' ) ) {
			$transport = \PostmanOptions::getInstance()->getTransportType();
			$sender    = \PostmanOptions::getInstance()->getMessageSenderEmail();
		}

		if ( ! $configured && $synced_with_main && class_exists( '\PostSMTP\Multisite\MultisiteSyncService' ) ) {
			$configured = \PostSMTP\Multisite\MultisiteSyncService::isSiteMailerConfigured( get_current_blog_id() );
		}

		if ( $mainwp_child && $mainwp_parent_ok ) {
			$configured = true;
		}

		$has_pro = defined( 'POST_SMTP_PRO_VERSION' )
			|| ( function_exists( 'pspro_fs' ) && pspro_fs()->is_registered() );

		$setup_wizard_complete  = ( new SetupWizardService() )->isWizardComplete();
		$stored_connections     = \PostSMTP\Kernel\Data\ConnectionRepositoryFactory::make()->getConnections();
		$has_primary_connection = self::hasPrimaryConnectionAtZero( $stored_connections );

		$config = array(
			'apiRoot'        => esc_url_raw( rest_url( 'post-smtp/v2/' ) ),
			'dashboardApi'   => esc_url_raw( rest_url( 'psd/v1/' ) ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'cohort'         => get_option( 'post_smtp_cohort', 'legacy' ),
			'usesReactAdmin' => CohortResolver::usesReactAdmin(),
			'isLegacy'       => \PostSMTP\Kernel\Data\ConnectionRepositoryFactory::isLegacyMode(),
			'isPro'          => (bool) $has_pro,
			'hasReportTracking' => is_plugin_active( 'report-and-tracking-addon-premium/post-smtp-report-and-tracking.php' ),
			'isConfigured'        => (bool) $configured,
			'isMultisite'         => (bool) $is_multisite,
			'multisiteGlobalSettings' => (bool) $multisite_global,
			'mailerConfigLocked'  => (bool) $mailer_locked,
			'mainwpChildUsesParent' => (bool) $mainwp_child,
			'mainwpParentConfigured' => (bool) $mainwp_parent_ok,
			'mainwpDashboard'       => (bool) $mainwp_dashboard,
			'syncedWithMain'      => (bool) $synced_with_main,
			'isNetworkMainSite'   => $is_multisite && class_exists( '\PostSMTP\Multisite\MultisitePolicy' )
				&& \PostSMTP\Multisite\MultisitePolicy::isNetworkMainSite(),
			'setupWizardComplete'    => $setup_wizard_complete,
			'hasPrimaryConnection'   => $has_primary_connection,
			'showSetupWizardPrompt'  => ! $has_primary_connection,
			'transport'      => sanitize_text_field( (string) $transport ),
			'senderEmail'    => sanitize_email( (string) $sender ),
			'siteName'       => sanitize_text_field( get_bloginfo( 'name' ) ),
			'siteUrl'        => esc_url_raw( home_url( '/' ) ),
			'version'        => defined( 'POST_SMTP_VER' ) ? POST_SMTP_VER : '5.0.0',
			'assetsUrl'      => esc_url_raw( POST_SMTP_URL . '/Postman/Dashboard/assets/images/' ),
			'migrationWizard' => $migration_wizard,
			'needsMigration'  => CohortResolver::needsMigration(),
			'migrationPro'    => ProMigrationGate::getSnapshot(),
			'canRevertLegacy' => \PostSMTP\Rollout\CohortResolver::current() === \PostSMTP\Rollout\CohortResolver::COHORT_MIGRATED,
			'migrationOnly'   => false,
			'gmailConfigure'     => GmailConfigureBootstrap::defaults(),
			'zohoConfigure'        => ZohoConfigureBootstrap::defaults(),
			'office365Configure'   => Office365ConfigureBootstrap::defaults(),
			'adminUrls'      => array(
				'dashboard'   => admin_url( 'admin.php?page=postman' ),
				'connections' => admin_url( 'admin.php?page=postman#/connections' ),
				'settings'    => ReactAdminSubmenu::settingsDashboardUrl(),
				'emailLog'    => admin_url( 'admin.php?page=postman#/email-logs' ),
				'reports'       => ReactAdminSubmenu::reportsDashboardUrl(),
				'reportsLegacy' => admin_url( 'admin.php?page=postman_email_log' ),
				'wizard'      => admin_url( 'admin.php?page=postman#/setup-wizard' ),
				'setupWizard' => admin_url( 'admin.php?page=postman#/setup-wizard' ),
				'portTest'    => admin_url( 'admin.php?page=postman/port_test' ),
				'diagnostics' => admin_url( 'admin.php?page=postman/diagnostics' ),
				'migration'   => admin_url( 'admin.php?page=' . self::MIGRATION_PAGE_SLUG ),
				'plugins'     => admin_url( 'plugins.php' ),
				'revertLegacy' => admin_url( 'admin.php?page=postman#/tools/revert-legacy' ),
				'legacyDashboard' => admin_url( 'admin.php?page=postman' ),
				'pro'         => 'https://postmansmtp.com/pricing/',
				'docs'        => 'https://postmansmtp.com/documentation/',
				'helpDocs'    => ReactAdminSubmenu::helpDocsDashboardUrl(),
				'mobileApp'   => ReactAdminSubmenu::mobileAppDashboardUrl(),
				'review'      => 'https://wordpress.org/support/plugin/post-smtp/reviews/#new-post',
			),
		);

		/**
		 * Filter localized admin bootstrap (React `postSmtpAdmin`).
		 *
		 * Pro plugins should extend `gmailConfigure.oneClick` and other keys here.
		 *
		 * @param array<string,mixed> $config Admin bootstrap config.
		 */
		return apply_filters( 'post_smtp_admin_config', $config );
	}

	public static function renderRoot(): void {
		if ( ! self::isDashboardShellPage() ) {
			return;
		}
		echo '<div id="post-smtp-admin-root"></div>';
	}

	public static function enqueue( string $hook ): void {
		if ( ! self::isReactAdminMenuHook( $hook ) ) {
			return;
		}

		if ( self::shouldSkipDashboardShell() ) {
			return;
		}

		self::enqueueAssets( false );
	}

	private static function shouldSkipDashboardShell(): bool {
		return class_exists( ConnectionOAuthReturnBridge::class, false )
			&& ConnectionOAuthReturnBridge::shouldDeferReactAdminBootstrap();
	}

	private static function enqueueAssets( bool $migration_wizard = false ): void {
		$asset_file = POST_SMTP_PATH . '/admin-app/build/index.asset.php';
		$script     = POST_SMTP_URL . '/admin-app/build/index.js';
		$style      = POST_SMTP_URL . '/admin-app/build/index.css';

		$asset = file_exists( $asset_file ) ? include $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ),
			'version'      => POST_SMTP_VER,
		);

		wp_enqueue_style(
			'post-smtp-admin-inter',
			'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap',
			array(),
			POST_SMTP_VER
		);
		wp_enqueue_style(
			'post-smtp-admin-satoshi',
			'https://api.fontshare.com/v2/css?f[]=satoshi@400,500,700,900&display=swap',
			array(),
			POST_SMTP_VER
		);
		wp_enqueue_style(
			'post-smtp-admin-app',
			$style,
			array( 'post-smtp-admin-inter', 'post-smtp-admin-satoshi' ),
			$asset['version'] ?? POST_SMTP_VER
		);
		wp_dequeue_script( 'post-smtp-dashboard' );
		wp_dequeue_style( 'post-smtp-dashboard' );
		wp_dequeue_style( 'post-smtp-dashboard-responsive' );

		wp_enqueue_script(
			'post-smtp-admin-app',
			$script,
			$asset['dependencies'] ?? array( 'wp-element', 'wp-api-fetch', 'wp-i18n' ),
			$asset['version'] ?? POST_SMTP_VER,
			true
		);

		wp_localize_script(
			'post-smtp-admin-app',
			'postSmtpAdmin',
			self::getAdminConfig( $migration_wizard )
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'post-smtp-admin-app', 'post-smtp', POST_SMTP_PATH . '/Postman/languages' );
		}

		if ( ! $migration_wizard && self::isDashboardShellPage() ) {
			/**
			 * Fires after the revamp dashboard SPA scripts are enqueued (Pro panels).
			 */
			do_action( 'post_smtp_admin_dashboard_enqueue' );
		}
	}

	/**
	 * True when postman_connections[0] holds a saved primary row (setup wizard step 2+).
	 *
	 * @param array<int,mixed> $connections Raw option rows.
	 */
	private static function hasPrimaryConnectionAtZero( array $connections ): bool {
		if ( ! isset( $connections[0] ) || ! is_array( $connections[0] ) ) {
			return false;
		}

		$row = $connections[0];
		if ( empty( $row ) ) {
			return false;
		}

		$provider = trim( (string) ( $row['provider'] ?? $row['transport_type'] ?? '' ) );

		return '' !== $provider;
	}
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended
