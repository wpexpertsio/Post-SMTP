<?php
/**
 * Revert to Legacy tool (Tools module, migrated sites only).
 *
 * @package PostSMTP\Tools
 */

namespace PostSMTP\Tools;

use PostSMTP\Kernel\Migration\ConnectionMigrator;
use PostSMTP\Rollout\CohortResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RevertLegacyToolService {

	public const USER_META_ACKNOWLEDGED = 'post_smtp_revamp_migration_acknowledged';

	/**
	 * Only customers who completed guided migration from legacy storage.
	 */
	public function isAvailable(): bool {
		return CohortResolver::current() === CohortResolver::COHORT_MIGRATED;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getBootstrap(): array {
		if ( ! $this->isAvailable() ) {
			return array(
				'available' => false,
			);
		}

		$migrator = new ConnectionMigrator();
		$status   = $migrator->rollbackStatus();
		$user_id  = get_current_user_id();

		return array(
			'available'          => true,
			'acknowledged'       => $user_id > 0 && (bool) get_user_meta( $user_id, self::USER_META_ACKNOWLEDGED, true ),
			'rollback'           => $status,
			'copy'               => array(
				'title'                => __( 'Revert back to Legacy', 'post-smtp' ),
				'lead'                 => __( 'Switch back to the previous Post SMTP interface.', 'post-smtp' ),
				'banner'               => __( 'You are on the New Post SMTP Experience', 'post-smtp' ),
				'body'                 => __(
					'Your settings, Connection, and Email Logs were moved to the New Post SMTP Experience. If something isn\'t working for you, you can revert back to the Legacy interface — your migrated settings stay saved and you can return to the New Post SMTP Experience anytime. Please note that the Legacy Experience will no longer receive new updates or improvements, and the option to switch back may eventually be retired.',
					'post-smtp'
				),
				'revert_button'        => __( 'Revert', 'post-smtp' ),
				'acknowledge_button'   => __( 'Acknowledge the migration', 'post-smtp' ),
				'reverting'            => __( 'Reverting…', 'post-smtp' ),
				'acknowledging'          => __( 'Saving…', 'post-smtp' ),
				'acknowledged_message' => __( 'Thanks — you can reopen this tool anytime from Tools.', 'post-smtp' ),
				'confirm_ui_only'      => __( 'Switch to legacy admin without restoring credentials?', 'post-smtp' ),
				/* translators: %s: Backup expiry datetime in UTC. */
				'backup_until'         => __( 'A full settings backup is available until %s UTC.', 'post-smtp' ),
			),
		);
	}

	/**
	 * @return array{success:bool,acknowledged:bool,message?:string}
	 */
	public function acknowledgeMigration(): array {
		if ( ! $this->isAvailable() ) {
			return array(
				'success'      => false,
				'acknowledged' => false,
				'message'      => __( 'Revert to Legacy is only available after migration.', 'post-smtp' ),
			);
		}

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return array(
				'success'      => false,
				'acknowledged' => false,
				'message'      => __( 'You must be signed in to continue.', 'post-smtp' ),
			);
		}

		update_user_meta( $user_id, self::USER_META_ACKNOWLEDGED, 1 );

		return array(
			'success'      => true,
			'acknowledged' => true,
			'message'      => __( 'Acknowledged.', 'post-smtp' ),
		);
	}
}