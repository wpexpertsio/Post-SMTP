<?php
/**
 * Modern migration API — wraps legacy MigrationEngine without admin UI hooks.
 *
 * @package PostSMTP\Kernel\Migration
 */

namespace PostSMTP\Kernel\Migration;

use PostSMTP\Kernel\Data\ConnectionRepositoryFactory;
use PostSMTP\Kernel\Data\ConnectionSchema;
use PostSMTP\Kernel\Data\SecretCodec;
use PostSMTP\Kernel\Data\SensitiveKeys;
use PostSMTP\Rollout\CohortResolver;
use PostSMTP\Rollout\ProMigrationGate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/MigrationEngine.php';

/**
 * Service subclass that exposes migration operations for REST v2.
 */
final class ConnectionMigratorService extends \PostmanFallbackMigration {

	public function __construct() {
		// Skip admin hooks from parent constructor.
	}

	/**
	 * Build a masked preview of connections that migration would create.
	 *
	 * @return array<string,mixed>
	 */
	public function preview(): array {
		$pro_gate = ProMigrationGate::getSnapshot();

		if ( ! ConnectionRepositoryFactory::isLegacyMode() ) {
			if ( CohortResolver::current() === CohortResolver::COHORT_LEGACY ) {
				return array_merge(
					array(
						'already_migrated' => false,
						'revamp_only'      => true,
						'connections'      => ConnectionSchema::maskSecrets(
							(array) get_option( ConnectionSchema::OPTION_CONNECTIONS, array() )
						),
						'can_migrate'      => (bool) $this->invokePrivateGetter( 'can_update_fallback', array() ),
						'pro_error'        => $pro_gate['pro_error'],
					),
					$pro_gate
				);
			}

			return array_merge(
				array(
					'already_migrated' => true,
					'connections'      => ConnectionSchema::maskSecrets(
						(array) get_option( ConnectionSchema::OPTION_CONNECTIONS, array() )
					),
				),
				$pro_gate
			);
		}

		$options = get_option( ConnectionSchema::OPTION_OPTIONS, array() );
		if ( ! is_array( $options ) ) {
			$options = array();
		}

		$transport = $options['transport_type'] ?? 'default';

		$preview   = array(
			'already_migrated' => false,
			'transport_type'   => $transport,
			'connections'      => array(),
			'can_migrate'        => (bool) $this->invokePrivateGetter( 'can_update_fallback', array() ),
			'pro_error'          => $pro_gate['pro_error'],
		);

		$preview = array_merge( $preview, $pro_gate );

		$primary = array(
			'provider'     => $transport,
			'title'        => ucwords( str_replace( '_', ' ', (string) $transport ) ),
			'sender_email' => $options['sender_email'] ?? '',
			'sender_name'  => $options['sender_name'] ?? '',
		);

		foreach ( SensitiveKeys::all() as $key ) {
			if ( ! empty( $options[ $key ] ) ) {
				$primary[ $key ] = ConnectionSchema::maskSecretValue(
					SecretCodec::decode( $options[ $key ] )
				);
			}
		}

		$preview['connections'][] = $primary;

		if ( $this->should_migrate_fallback_smtp_connection( $options ) ) {
			$preview['connections'][] = array(
				'provider' => 'smtp',
				'title'    => 'Fallback SMTP',
				'hostname' => $options['fallback_smtp_hostname'] ?? '',
				'port'     => $options['fallback_smtp_port'] ?? '',
			);
		}

		return $preview;
	}

	/**
	 * Execute schema migration: options → connections.
	 *
	 * @return array<string,mixed>
	 */
	public function migrate(): array {
		if ( ! $this->invokePrivateGetter( 'can_update_fallback', array() ) ) {
			return array(
				'success' => false,
				'message' => $this->invokePrivateGetter( 'get_pro_version_error', array() ) ?: __( 'Migration requirements not met.', 'post-smtp' ),
			);
		}

		if ( ! ConnectionRepositoryFactory::isLegacyMode() ) {
			if ( CohortResolver::current() === CohortResolver::COHORT_LEGACY ) {
				$this->completeRevampWizardMigration();
				CohortResolver::markMigrated();

				return array(
					'success'     => true,
					'message'     => __( 'Welcome to the new Post SMTP experience.', 'post-smtp' ),
					'connections' => get_option( ConnectionSchema::OPTION_CONNECTIONS, array() ),
				);
			}

			return array(
				'success' => true,
				'message' => __( 'Already on modern storage.', 'post-smtp' ),
			);
		}

		$this->invokePrivate( 'save_mail_connections', array( true ) );
		$this->invokePrivate( 'update_db_version' );
		$this->invokePrivate( 'store_email_settings' );

		if ( class_exists( '\PostmanOptions' ) ) {
			\PostmanOptions::getInstance()->reload();
		}

		CohortResolver::markMigrated();

		return array(
			'success'     => true,
			'message'     => __( 'Migration completed successfully.', 'post-smtp' ),
			'connections' => get_option( ConnectionSchema::OPTION_CONNECTIONS, array() ),
		);
	}

	/**
	 * Roll back migration within the recovery window.
	 *
	 * @return array<string,mixed>
	 */
	public function rollback(): array {
		return $this->restoreFromBackup();
	}

	/**
	 * Whether a post-migration rollback snapshot is still available.
	 *
	 * @return array<string,mixed>
	 */
	public function rollbackStatus(): array {
		$raw = get_option( ConnectionSchema::OPTION_ROLLBACK, false );

		if ( ! is_array( $raw ) || empty( $raw['data'] ) ) {
			return array(
				'has_backup'       => false,
				'expires_at'       => null,
				'can_full_revert'  => false,
				'cohort'           => CohortResolver::current(),
				'is_legacy_storage' => ConnectionRepositoryFactory::isLegacyMode(),
			);
		}

		$expires = isset( $raw['expires'] ) ? (int) $raw['expires'] : 0;
		$valid   = $expires > time();

		return array(
			'has_backup'        => $valid,
			'expires_at'        => $valid ? gmdate( 'Y-m-d H:i:s', $expires ) : null,
			'can_full_revert'   => $valid,
			'cohort'            => CohortResolver::current(),
			'is_legacy_storage' => ConnectionRepositoryFactory::isLegacyMode(),
		);
	}

	/**
	 * Return to legacy admin. Restores settings when backup exists.
	 *
	 * @param bool $force_ui_only Revert UI/storage even without a backup snapshot.
	 * @return array<string,mixed>
	 */
	public function revertToLegacy( bool $force_ui_only = false ): array {
		$status = $this->rollbackStatus();

		if ( $status['can_full_revert'] ) {
			$this->restoreGmailGlobalAuthFromConnections();
			return $this->restoreFromBackup();
		}

		if ( ! $force_ui_only ) {
			return array(
				'success' => false,
				'message' => __(
					'No rollback snapshot is available. Confirm UI-only revert to switch back without restoring deleted credentials.',
					'post-smtp'
				),
				'code'    => 'no_backup',
			);
		}

		$this->restoreGmailGlobalAuthFromConnections();
		delete_option( ConnectionSchema::OPTION_CONNECTIONS );
		update_option( ConnectionSchema::OPTION_DB_VERSION, ConnectionSchema::LEGACY_DB_VERSION );
		CohortResolver::revertToLegacyExperience();

		if ( class_exists( '\PostmanOptions' ) ) {
			\PostmanOptions::getInstance()->reload();
		}

		return array(
			'success' => true,
			'message' => __(
				'Switched back to the legacy admin. Re-check your mailer settings in the setup wizard if email stops working.',
				'post-smtp'
			),
			'mode'    => 'ui_only',
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function restoreGmailGlobalAuthFromConnections(): void {
		if ( class_exists( '\PostSMTP\Connections\GmailConnectionTokens' ) ) {
			\PostSMTP\Connections\GmailConnectionTokens::copyConnectionTokensToGlobalAuthOption();
		}
	}

	private function restoreFromBackup(): array {
		$backup = $this->invokePrivateGetter( 'get_expiring_option', array( ConnectionSchema::OPTION_ROLLBACK ) );

		if ( false === $backup || ! is_array( $backup ) ) {
			return array(
				'success' => false,
				'message' => __( 'No rollback snapshot available.', 'post-smtp' ),
				'code'    => 'no_backup',
			);
		}

		if ( class_exists( '\Postman_Connection_Resolver' ) ) {
			\Postman_Connection_Resolver::prepare_postman_options_for_legacy_restore( $backup );
		} else {
			SecretCodec::repairOptionsEncoding( $backup );
		}

		update_option( ConnectionSchema::OPTION_OPTIONS, $backup );
		$this->restoreGmailGlobalAuthFromConnections();
		delete_option( ConnectionSchema::OPTION_CONNECTIONS );
		delete_option( ConnectionSchema::OPTION_ROLLBACK );
		update_option( ConnectionSchema::OPTION_DB_VERSION, ConnectionSchema::LEGACY_DB_VERSION );
		CohortResolver::revertToLegacyExperience();

		if ( class_exists( '\PostmanOptions' ) ) {
			\PostmanOptions::getInstance()->reload();
		}

		return array(
			'success' => true,
			'message' => __( 'Settings restored to legacy storage.', 'post-smtp' ),
			'mode'    => 'full',
		);
	}

	/**
	 * Revamp wizard: primary transport + optional fallback SMTP only (no inactive / multi-mailer rows).
	 */
	private function completeRevampWizardMigration(): void {
		if ( $this->revampConnectionsLookComplete() ) {
			return;
		}

		$this->restoreLegacyOptionsForConnectionMigrationIfNeeded();

		$this->invokePrivate( 'save_mail_connections', array( true ) );

		if ( class_exists( '\PostmanOptions' ) ) {
			\PostmanOptions::getInstance()->reload();
		}

		if ( $this->legacyOptionsStillHoldFlatMailCredentials() ) {
			$this->invokePrivate( 'store_email_settings' );
			if ( class_exists( '\PostmanOptions' ) ) {
				\PostmanOptions::getInstance()->reload();
			}
		}
	}

	/**
	 * @return bool True when `postman_connections` already has a usable primary (and fallback when configured).
	 */
	private function revampConnectionsLookComplete(): bool {
		$connections = get_option( ConnectionSchema::OPTION_CONNECTIONS, array() );
		if ( ! is_array( $connections ) || array() === $connections ) {
			return false;
		}

		$options   = get_option( ConnectionSchema::OPTION_OPTIONS, array() );
		$options   = is_array( $options ) ? $options : array();
		$transport = isset( $options['transport_type'] ) ? (string) $options['transport_type'] : '';

		$primary = isset( $connections[0] ) && is_array( $connections[0] ) ? $connections[0] : array();
		$usable  = (bool) $this->invokePrivateGetter(
			'migration_primary_connection_is_usable',
			array( $primary, $transport )
		);
		if ( ! $usable ) {
			return false;
		}

		if ( ! $this->should_migrate_fallback_smtp_connection( $options ) ) {
			return true;
		}

		foreach ( $connections as $row ) {
			if ( ! is_array( $row ) || 'smtp' !== (string) ( $row['provider'] ?? '' ) ) {
				continue;
			}
			if ( ! empty( $row['hostname'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Rehydrate flat legacy credentials from the rollback snapshot when modern storage stripped `postman_options`.
	 */
	private function restoreLegacyOptionsForConnectionMigrationIfNeeded(): void {
		if ( $this->legacyOptionsStillHoldFlatMailCredentials() ) {
			return;
		}

		$backup = $this->invokePrivateGetter( 'get_expiring_option', array( ConnectionSchema::OPTION_ROLLBACK ) );
		if ( ! is_array( $backup ) || array() === $backup ) {
			return;
		}

		if ( class_exists( '\Postman_Connection_Resolver' ) ) {
			\Postman_Connection_Resolver::prepare_postman_options_for_legacy_restore( $backup );
		} else {
			SecretCodec::repairOptionsEncoding( $backup );
		}

		update_option( ConnectionSchema::OPTION_OPTIONS, $backup );

		if ( class_exists( '\PostmanOptions' ) ) {
			\PostmanOptions::getInstance()->reload();
		}
	}

	/**
	 * Whether `postman_options` still contains flat mailer credentials worth migrating.
	 */
	private function legacyOptionsStillHoldFlatMailCredentials(): bool {
		$options = get_option( ConnectionSchema::OPTION_OPTIONS, array() );
		if ( ! is_array( $options ) ) {
			return false;
		}

		if ( $this->should_migrate_fallback_smtp_connection( $options ) ) {
			return true;
		}

		foreach ( SensitiveKeys::all() as $key ) {
			if ( ! empty( $options[ $key ] ) ) {
				return true;
			}
		}

		if ( ! empty( $options['hostname'] ) || ! empty( $options['oauth_client_id'] ) ) {
			return true;
		}

		$oauth_globals = array(
			'postman_auth_token',
			'postman_office365_oauth',
			'postman_zohomail_oauth',
		);
		foreach ( $oauth_globals as $option_name ) {
			$payload = get_option( $option_name, array() );
			if ( ! is_array( $payload ) ) {
				continue;
			}
			if ( ! empty( $payload['access_token'] ) || ! empty( $payload['refresh_token'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string               $method Method name.
	 * @param array<int,mixed>     $args   Optional arguments.
	 */
	private function invokePrivate( string $method, array $args = array() ): void {
		$ref = new \ReflectionMethod( \PostmanFallbackMigration::class, $method );
		$ref->setAccessible( true );
		$ref->invoke( $this, ...$args );
	}

	/**
	 * @param string        $method Method name.
	 * @param array<int,mixed> $args  Arguments.
	 * @return mixed
	 */
	private function invokePrivateGetter( string $method, array $args ) {
		$ref = new \ReflectionMethod( \PostmanFallbackMigration::class, $method );
		$ref->setAccessible( true );
		return $ref->invoke( $this, ...$args );
	}
}

/**
 * Facade for REST controllers.
 */
final class ConnectionMigrator {

	private ConnectionMigratorService $service;

	public function __construct() {
		$this->service = new ConnectionMigratorService();
	}

	public function preview(): array {
		return $this->service->preview();
	}

	public function migrate(): array {
		return $this->service->migrate();
	}

	public function rollback(): array {
		return $this->service->rollback();
	}

	public function rollbackStatus(): array {
		return $this->service->rollbackStatus();
	}

	public function revertToLegacy( bool $force_ui_only = false ): array {
		return $this->service->revertToLegacy( $force_ui_only );
	}
}
