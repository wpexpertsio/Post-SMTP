<?php
/**
 * Shared markup/styles for the legacy migration promo (Figma 950:13393).
 *
 * @package PostSMTP\Admin
 */

namespace PostSMTP\Admin;

use PostSMTP\Kernel\Data\ConnectionRepositoryFactory;
use PostSMTP\Rollout\CohortResolver;
use PostSMTP\Rollout\ProMigrationGate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Banner visibility only.

final class MigrationPromoBanner {

	public static function shouldShow(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( ! ConnectionRepositoryFactory::isLegacyMode() ) {
			return false;
		}

		if ( CohortResolver::current() === CohortResolver::COHORT_MIGRATED ) {
			return false;
		}

		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		if ( ReactAdminLoader::MIGRATION_PAGE_SLUG === $page ) {
			return false;
		}

		if ( ProMigrationGate::isBlocked() ) {
			return false;
		}

		return true;
	}

	public static function shouldShowProGate(): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		if ( ! ConnectionRepositoryFactory::isLegacyMode() ) {
			return false;
		}

		if ( CohortResolver::current() === CohortResolver::COHORT_MIGRATED ) {
			return false;
		}

		if ( ! ProMigrationGate::isBlocked() ) {
			return false;
		}

		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		return ReactAdminLoader::MIGRATION_PAGE_SLUG !== $page;
	}

	public static function migrationUrl(): string {
		return admin_url( 'admin.php?page=' . ReactAdminLoader::MIGRATION_PAGE_SLUG );
	}

	/**
	 * Main legacy dashboard: inject above Month / Week / Day tabs inside .app-wrapper.
	 */
	public static function renderLegacyDashboardPlacement(): void {
		if ( self::shouldShowProGate() ) {
			self::printStylesOnce();
			self::printProGateMountScript( 'ps-migration-pro-gate-mount' );
			return;
		}

		if ( ! self::shouldShow() ) {
			return;
		}

		self::printStylesOnce();
		$migration_url = self::migrationUrl();
		?>
		<div id="ps-migration-promo-mount" class="ps-migration-promo-wrap ps-migration-promo-wrap--legacy-dashboard" hidden>
			<?php self::renderMarkup( $migration_url ); ?>
		</div>
		<script>
		(function(){
			function placeMigrationBanner(){
				var mount = document.getElementById('ps-migration-promo-mount');
				var wrapper = document.querySelector('#post-smtp-app .app-wrapper');
				if(!mount || !wrapper || wrapper.querySelector('[data-post-smtp-migration-banner]')){
					return;
				}
				mount.hidden = false;
				wrapper.insertBefore(mount, wrapper.firstChild);
			}
			if(document.readyState === 'loading'){
				document.addEventListener('DOMContentLoaded', placeMigrationBanner);
			} else {
				placeMigrationBanner();
			}
			setTimeout(placeMigrationBanner, 100);
			setTimeout(placeMigrationBanner, 600);
		})();
		</script>
		<?php
	}

	/**
	 * Other legacy Post SMTP admin screens (not the main dashboard).
	 */
	public static function renderAdminNotice(): void {
		if ( self::shouldShowProGate() ) {
			if ( self::isMainLegacyDashboard() ) {
				return;
			}

			self::printStylesOnce();
			echo '<div class="ps-migration-promo-wrap">';
			self::renderProGateMarkup();
			echo '</div>';
			return;
		}

		if ( ! self::shouldShow() ) {
			return;
		}

		if ( self::isMainLegacyDashboard() ) {
			return;
		}

		self::printStylesOnce();
		echo '<div class="ps-migration-promo-wrap">';
		self::renderMarkup( self::migrationUrl() );
		echo '</div>';
	}

	private static function isMainLegacyDashboard(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		return 'postman' === $page;
	}

	private static function printProGateMountScript( string $mount_id ): void {
		?>
		<div id="<?php echo esc_attr( $mount_id ); ?>" class="ps-migration-promo-wrap ps-migration-promo-wrap--legacy-dashboard" hidden>
			<?php self::renderProGateMarkup(); ?>
		</div>
		<script>
		(function(){
			function placeProGateBanner(){
				var mount = document.getElementById(<?php echo wp_json_encode( $mount_id ); ?>);
				var wrapper = document.querySelector('#post-smtp-app .app-wrapper');
				if(!mount || !wrapper || wrapper.querySelector('[data-post-smtp-migration-pro-gate]')){
					return;
				}
				mount.hidden = false;
				wrapper.insertBefore(mount, wrapper.firstChild);
			}
			if(document.readyState === 'loading'){
				document.addEventListener('DOMContentLoaded', placeProGateBanner);
			} else {
				placeProGateBanner();
			}
			setTimeout(placeProGateBanner, 100);
			setTimeout(placeProGateBanner, 600);
		})();
		</script>
		<?php
	}

	private static function renderProGateMarkup(): void {
		$snapshot     = ProMigrationGate::getSnapshot();
		$plugins_url  = admin_url( 'plugins.php' );
		$required     = $snapshot['pro_required_version'];
		$detected     = $snapshot['pro_detected_version'] ?? __( 'unknown', 'post-smtp' );
		$message      = $snapshot['pro_error'] ?? '';
		?>
		<div class="ps-migration-pro-gate" data-post-smtp-migration-pro-gate="1">
			<div class="ps-migration-pro-gate__copy">
				<p class="ps-migration-pro-gate__title">
					<?php esc_html_e( 'Update Post SMTP Pro before migrating', 'post-smtp' ); ?>
				</p>
				<p class="ps-migration-pro-gate__text">
					<?php echo esc_html( $message ); ?>
				</p>
				<p class="ps-migration-pro-gate__meta">
					<?php
					printf(
						/* translators: 1: detected Pro version. 2: required Pro version. */
						esc_html__( 'Detected: %1$s — Required: %2$s or higher.', 'post-smtp' ),
						esc_html( (string) $detected ),
						esc_html( (string) $required )
					);
					?>
				</p>
			</div>
			<a class="ps-migration-pro-gate__cta" href="<?php echo esc_url( $plugins_url ); ?>">
				<?php esc_html_e( 'Manage plugins', 'post-smtp' ); ?>
			</a>
		</div>
		<?php
	}

	private static function renderMarkup( string $migration_url ): void {
		?>
		<?php
		$star_url = POST_SMTP_ASSETS . 'migration/promo-star.svg';
		$arrow_url = POST_SMTP_ASSETS . 'migration/cta-arrow.svg';
		?>
		<div class="ps-migration-promo" data-post-smtp-migration-banner="1">
			<div class="ps-migration-promo__copy">
				<img class="ps-migration-promo__icon" src="<?php echo esc_url( $star_url ); ?>" width="42" height="42" alt="" />
				<div class="ps-migration-promo__text-block">
					<p class="ps-migration-promo__title">
						<?php esc_html_e( 'Introducing the New Post SMTP Experience', 'post-smtp' ); ?>
					</p>
					<p class="ps-migration-promo__text">
						<?php esc_html_e( 'Your Post SMTP dashboard has a new look! Switch to the updated experience with simpler setup, improved navigation, and advanced settings.', 'post-smtp' ); ?>
					</p>
				</div>
			</div>
			<a class="ps-migration-promo__cta" href="<?php echo esc_url( $migration_url ); ?>">
				<?php esc_html_e( 'Migrate Now', 'post-smtp' ); ?>
				<img class="ps-migration-promo__cta-arrow" src="<?php echo esc_url( $arrow_url ); ?>" width="13" height="10" alt="" />
			</a>
		</div>
		<?php
	}

	public static function printStylesOnce(): void {
		static $printed = false;
		if ( $printed ) {
			return;
		}
		$printed = true;
		?>
		<style>
			.ps-migration-promo-wrap {
				margin: 0;
				padding: 0;
				box-sizing: border-box;
			}
			.ps-migration-promo-wrap--legacy-dashboard {
				width: 100%;
				margin: 0 0 20px;
			}
			.ps-migration-promo {
				background: #fff;
				border-left: 4px solid #fbb21f;
				border-radius: 4px;
				box-shadow: 0 0 10px rgba(0, 0, 0, 0.15);
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 16px;
				padding: 10px 14px;
				min-height: 54px;
				width: 100%;
				max-width: none;
				box-sizing: border-box;
				font-family: Poppins, Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
			}
			.ps-migration-promo-wrap:not(.ps-migration-promo-wrap--legacy-dashboard) .ps-migration-promo {
				margin: 12px 0 16px;
				width: 100%;
				max-width: none;
			}
			.ps-migration-promo__copy {
				display: flex;
				align-items: center;
				gap: 10px;
				flex: 1;
				min-width: 0;
			}
			.ps-migration-promo__icon {
				flex-shrink: 0;
				width: 42px;
				height: 42px;
				display: block;
			}
			.ps-migration-promo__text-block {
				display: flex;
				flex-direction: column;
				gap: 4px;
				min-width: 0;
			}
			.ps-migration-promo__title {
				margin: 0;
				font-size: 14px;
				font-weight: 600;
				line-height: 18px;
				color: #263e30;
			}
			.ps-migration-promo__text {
				margin: 0;
				font-size: 12px;
				font-weight: 400;
				line-height: 16px;
				color: #263e30;
			}
			.ps-migration-promo__cta {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				gap: 8px;
				flex-shrink: 0;
				padding: 8px 16px;
				background: #000;
				border: none;
				border-radius: 4px;
				color: #fff !important;
				font-size: 14px;
				font-weight: 600;
				line-height: 18px;
				text-decoration: none;
				cursor: pointer;
			}
			.ps-migration-promo__cta:hover,
			.ps-migration-promo__cta:focus {
				background: #1a1a1a;
				color: #fff !important;
			}
			.ps-migration-promo__cta-arrow {
				width: 13px;
				height: 10px;
			}
			.ps-migration-pro-gate {
				background: #fff;
				border-left: 4px solid #d63638;
				border-radius: 4px;
				box-shadow: 0 0 10px rgba(0, 0, 0, 0.15);
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 16px;
				padding: 12px 14px;
				width: 100%;
				box-sizing: border-box;
				font-family: Poppins, Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
			}
			.ps-migration-pro-gate__title {
				margin: 0 0 4px;
				font-size: 14px;
				font-weight: 600;
				line-height: 18px;
				color: #263e30;
			}
			.ps-migration-pro-gate__text,
			.ps-migration-pro-gate__meta {
				margin: 0;
				font-size: 12px;
				line-height: 16px;
				color: #263e30;
			}
			.ps-migration-pro-gate__meta {
				margin-top: 6px;
				color: #5d646f;
			}
			.ps-migration-pro-gate__cta {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				flex-shrink: 0;
				padding: 8px 16px;
				background: #5279cc;
				border-radius: 4px;
				color: #fff !important;
				font-size: 14px;
				font-weight: 600;
				text-decoration: none;
			}
			.ps-migration-pro-gate__cta:hover,
			.ps-migration-pro-gate__cta:focus {
				background: #4568b5;
				color: #fff !important;
			}
		</style>
		<?php
	}
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended
