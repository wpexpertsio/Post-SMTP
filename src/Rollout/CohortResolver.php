<?php
/**
 * Resolves which customer cohort the current site belongs to.
 *
 * @package PostSMTP\Rollout
 */

namespace PostSMTP\Rollout;

use PostSMTP\Kernel\Data\ConnectionRepositoryFactory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CohortResolver {

	public const COHORT_LEGACY      = 'legacy';
	public const COHORT_NEW_INSTALL = 'new_install';
	public const COHORT_MIGRATED    = 'migrated';

	public const OPTION_REVAMP_MIGRATION_COMPLETE = 'post_smtp_revamp_migration_complete';

	/**
	 * Detect cohort on first bootstrap.
	 */
	public static function detectOnBootstrap(): void {
		if ( false === get_option( 'post_smtp_cohort', false ) ) {
			if ( false === get_option( 'postman_db_version', false ) ) {
				ConnectionRepositoryFactory::bootstrapNewInstall();
				update_option( 'post_smtp_cohort', self::COHORT_NEW_INSTALL );
				return;
			}

			update_option( 'post_smtp_cohort', self::COHORT_LEGACY );
		}

		self::reconcileRevampCohort();
		self::syncCohortFromStorage();
	}

	/**
	 * Undo auto-promotion to migrated when guided revamp was never completed.
	 */
	public static function reconcileRevampCohort(): void {
		if ( ConnectionRepositoryFactory::isLegacyMode() && self::current() === self::COHORT_MIGRATED ) {
			self::revertToLegacyExperience();
			return;
		}

		if ( self::hasCompletedRevampMigration() ) {
			return;
		}

		if ( self::current() === self::COHORT_MIGRATED ) {
			update_option( 'post_smtp_cohort', self::COHORT_LEGACY );
		}
	}

	/**
	 * Only promote legacy → migrated when revamp migration was explicitly completed and storage is modern.
	 */
	public static function syncCohortFromStorage(): void {
		if ( self::current() !== self::COHORT_LEGACY ) {
			return;
		}

		if ( ! self::hasCompletedRevampMigration() ) {
			return;
		}

		if ( ConnectionRepositoryFactory::isLegacyMode() ) {
			delete_option( self::OPTION_REVAMP_MIGRATION_COMPLETE );
			return;
		}

		self::markMigrated();
	}

	/**
	 * User chose Tools → Revert: legacy PHP admin and clear revamp completion.
	 */
	public static function revertToLegacyExperience(): void {
		update_option( 'post_smtp_cohort', self::COHORT_LEGACY );
		delete_option( self::OPTION_REVAMP_MIGRATION_COMPLETE );
	}

	public static function markMigrated(): void {
		update_option( 'post_smtp_cohort', self::COHORT_MIGRATED );
		update_option( self::OPTION_REVAMP_MIGRATION_COMPLETE, '1', false );
	}

	public static function hasCompletedRevampMigration(): bool {
		return (bool) get_option( self::OPTION_REVAMP_MIGRATION_COMPLETE, false );
	}

	public static function current(): string {
		$cohort = get_option( 'post_smtp_cohort', self::COHORT_LEGACY );
		return is_string( $cohort ) ? $cohort : self::COHORT_LEGACY;
	}

	public static function usesReactAdmin(): bool {
		return in_array(
			self::current(),
			array( self::COHORT_NEW_INSTALL, self::COHORT_MIGRATED ),
			true
		);
	}

	/**
	 * Existing customers must finish guided revamp (and Pro checks) before the new admin.
	 */
	public static function needsMigration(): bool {
		return self::current() === self::COHORT_LEGACY;
	}

	public static function usesLegacyAdmin(): bool {
		return ! self::usesReactAdmin();
	}

	/**
	 * Revamp sites send through ProviderInterface + DeliveryOrchestrator (not PostmanMailEngine).
	 */
	public static function usesRevampMailPipeline(): bool {
		// Legacy admin stays on PostmanWpMail. postman_db_version 1.0.2 is also the
		// email-log version, so isLegacyMode() is false on almost every existing site.
		if ( self::usesLegacyAdmin() ) {
			return false;
		}

		if ( ConnectionRepositoryFactory::isLegacyMode() ) {
			return false;
		}

		return (bool) apply_filters( 'post_smtp_use_revamp_mail_pipeline', true );
	}
}