<?php
/**
 * Connection list, ordering, fallback toggles, and CRUD.
 *
 * @package PostSMTP\Connections
 */

namespace PostSMTP\Connections;

use PostSMTP\Kernel\Data\ConnectionRepositoryFactory;
use PostSMTP\Kernel\Data\ConnectionSchema;
use PostSMTP\Kernel\Data\SecretCodec;
use PostSMTP\Kernel\Data\SensitiveKeys;
use PostSMTP\Kernel\Providers\ProviderRegistry;
use PostSMTP\Multisite\MultisitePolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ConnectionService {

	/**
	 * @return array<string,mixed>
	 */
	public function listForAdmin(): array {
		$repo        = ConnectionRepositoryFactory::make();
		$connections = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );
		$limits      = ConnectionLimits::get();
		$enriched    = array();

		foreach ( $connections as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$masked     = ConnectionSchema::maskSecrets( self::mapRowForConfigureForm( $row ) );
			$role_meta  = self::deriveRole( (int) $index, $connections );
			$can_toggle = self::isFallbackSlotIndex( (int) $index, $limits );
			$enriched[] = array_merge(
				$masked,
				$role_meta,
				array(
					'id'                  => (int) $index,
					'can_toggle_fallback' => $can_toggle,
				)
			);
		}

		return array(
			'connections' => $enriched,
			'options'     => $repo->getOptions(),
			'is_legacy'   => ConnectionRepositoryFactory::isLegacyMode(),
			'limits'      => ConnectionLimits::get(),
		);
	}

	/**
	 * Ordered fallback connection indices (index > 0, fallback_enabled), after BC normalization.
	 *
	 * @param array<int,array<string,mixed>> $connections Raw rows.
	 * @param array<string,mixed>            $options     postman_options control plane.
	 * @return array<int,int>
	 */
	public static function getEnabledFallbackIndices( array $connections, array $options ): array {
		$service    = new self();
		$normalized = $service->normalizeOnRead( $connections, $options );
		$indices    = array();
		foreach ( $normalized as $index => $row ) {
			if ( (int) $index > 0 && ! empty( $row['fallback_enabled'] ) ) {
				$indices[] = (int) $index;
			}
		}
		return $indices;
	}

	/**
	 * @param array<int,array<string,mixed>> $connections Raw rows.
	 * @param array<string,mixed>            $options     postman_options control plane.
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * Map stored row keys to revamp configure form field names (Figma connections UI).
	 *
	 * @param array<string,mixed> $row Connection row.
	 * @return array<string,mixed>
	 */
	public static function mapRowForConfigureForm( array $row ): array {
		if ( ! empty( $row['title'] ) && empty( $row['connection_title'] ) ) {
			$row['connection_title'] = $row['title'];
		} elseif ( ! empty( $row['connection_title'] ) && empty( $row['title'] ) ) {
			$row['title'] = $row['connection_title'];
		}
		if ( ! empty( $row['sender_email'] ) && empty( $row['from_email'] ) ) {
			$row['from_email'] = $row['sender_email'];
		} elseif ( ! empty( $row['from_email'] ) && empty( $row['sender_email'] ) ) {
			$row['sender_email'] = $row['from_email'];
		}
		if ( ! empty( $row['sender_name'] ) && empty( $row['from_name'] ) ) {
			$row['from_name'] = $row['sender_name'];
		} elseif ( ! empty( $row['from_name'] ) && empty( $row['sender_name'] ) ) {
			$row['sender_name'] = $row['from_name'];
		}

		$provider = (string) ( $row['provider'] ?? '' );
		if ( 'office365_api' === $provider && class_exists( '\PostSMTP\Pro\Connections\Office365ConnectionTokens', false ) ) {
			$row['office365_oauth_connected'] = \PostSMTP\Pro\Connections\Office365ConnectionTokens::isConnectedStored( $row );
			$tokens                             = \PostSMTP\Pro\Connections\Office365ConnectionTokens::readTokensFromRow( $row );
			if ( '' !== $tokens['user_email'] ) {
				$row['office365_oauth_user_email'] = $tokens['user_email'];
			} elseif ( ! $row['office365_oauth_connected'] ) {
				$row['office365_oauth_user_email'] = '';
			}
		}

		if ( 'gmail_api' === $provider && class_exists( GmailConnectionTokens::class, false ) ) {
			$row['gmail_oauth_connected'] = GmailConnectionTokens::isConnectedStored( $row );
			$tokens                        = GmailConnectionTokens::readTokensFromRow( $row );
			if ( '' !== $tokens['user_email'] ) {
				$row['gmail_oauth_user_email'] = $tokens['user_email'];
			}
		}

		return $row;
	}

	public function normalizeOnRead( array $connections, array $options ): array {
		$legacy_fallback_on = ( $options['fallback_smtp_enabled'] ?? 'no' ) === 'yes';
		$selected_fallback  = isset( $options['selected_fallback'] ) ? (int) $options['selected_fallback'] : 1;

		foreach ( $connections as $index => &$row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( $index === 0 ) {
				unset( $row['fallback_enabled'] );
				continue;
			}
			if ( array_key_exists( 'fallback_enabled', $row ) ) {
				$row['fallback_enabled'] = self::toBool( $row['fallback_enabled'] );
				continue;
			}
			if ( (int) $index === $selected_fallback && $legacy_fallback_on ) {
				$row['fallback_enabled'] = true;
			} else {
				$row['fallback_enabled'] = false;
			}
		}
		unset( $row );

		return self::enforceFallbackSlots( $connections, ConnectionLimits::get() );
	}

	/**
	 * Enable fallback on connections sitting in a fallback slot (index 1..max), matching create() behavior.
	 *
	 * After reorder, a row moved out of the slot band may still have fallback_enabled set; clear that
	 * before counting so the mailer that moved into index 1 can claim the fallback slot.
	 *
	 * @param array<int,array<string,mixed>> $connections Rows in list order.
	 * @param array<string,mixed>            $limits      From ConnectionLimits::get().
	 * @return array<int,array<string,mixed>>
	 */
	private static function autoEnableFallbackInSlots( array $connections, array $limits ): array {
		$max_slot    = (int) ( $limits['max_fallback_slot_index'] ?? $limits['max_enabled_fallbacks'] ?? 1 );
		$max_enabled = (int) ( $limits['max_enabled_fallbacks'] ?? 1 );

		foreach ( $connections as $index => &$row ) {
			if ( ! is_array( $row ) || $index <= 0 ) {
				continue;
			}
			if ( $index > $max_slot ) {
				$row['fallback_enabled'] = false;
			}
		}
		unset( $row );

		$enabled = 0;
		foreach ( $connections as $index => $row ) {
			if (
				$index > 0
				&& $index <= $max_slot
				&& is_array( $row )
				&& ! empty( $row['fallback_enabled'] )
			) {
				++$enabled;
			}
		}

		for ( $index = 1; $index <= $max_slot; $index++ ) {
			if ( ! isset( $connections[ $index ] ) || ! is_array( $connections[ $index ] ) ) {
				continue;
			}
			if ( ! empty( $connections[ $index ]['fallback_enabled'] ) ) {
				continue;
			}
			if ( $enabled >= $max_enabled ) {
				break;
			}
			$connections[ $index ]['fallback_enabled'] = true;
			++$enabled;
		}

		return $connections;
	}

	/**
	 * Rows below the fallback slot band stay inactive until dragged up (Figma manage list).
	 *
	 * @param array<int,array<string,mixed>> $connections Rows.
	 * @param array<string,mixed>            $limits      From ConnectionLimits::get().
	 * @return array<int,array<string,mixed>>
	 */

	private static function enforceFallbackSlots( array $connections, array $limits ): array {
		$max_slot     = (int) ( $limits['max_fallback_slot_index'] ?? $limits['max_enabled_fallbacks'] ?? 1 );
		$max_enabled  = (int) ( $limits['max_enabled_fallbacks'] ?? 1 );
		$enabled_seen = 0;

		foreach ( $connections as $index => &$row ) {
			if ( ! is_array( $row ) || $index <= 0 ) {
				continue;
			}
			if ( $index > $max_slot ) {
				$row['fallback_enabled'] = false;
				continue;
			}
			if ( empty( $row['fallback_enabled'] ) ) {
				continue;
			}
			++$enabled_seen;
			if ( $enabled_seen > $max_enabled ) {
				$row['fallback_enabled'] = false;
			}
		}
		unset( $row );
		return $connections;
	}

	/**
	 * @param int $index Connection index.
	 */
	public static function isFallbackSlotIndex( int $index, ?array $limits = null ): bool {
		if ( $index <= 0 ) {
			return false;
		}
		$limits   = $limits ?? ConnectionLimits::get();
		$max_slot = (int) ( $limits['max_fallback_slot_index'] ?? $limits['max_enabled_fallbacks'] ?? 1 );
		return $index <= $max_slot;
	}

	/**
	 * @param array<int,int> $order Connection indices in new order.
	 * @return array{success:bool,message?:string,connections?:array}
	 */
	public function reorder( array $order ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $repo->getConnections();
		$count       = count( $connections );

		if ( count( $order ) !== $count ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid reorder: connection count mismatch.', 'post-smtp' ),
			);
		}

		$seen = array();
		$new  = array();
		foreach ( $order as $idx ) {
			$idx = (int) $idx;
			if ( $idx < 0 || $idx >= $count || isset( $seen[ $idx ] ) ) {
				return array(
					'success' => false,
					'message' => __( 'Invalid reorder: unknown connection index.', 'post-smtp' ),
				);
			}
			$seen[ $idx ] = true;
			$new[]        = $connections[ $idx ];
		}

		$limits = ConnectionLimits::get();
		$new    = self::autoEnableFallbackInSlots( $new, $limits );

		$options = $repo->getOptions();
		$options['primary_connection'] = 0;
		$options['selected_primary']   = 0;

		$repo->saveConnections( $this->normalizeOnRead( $new, $options ) );
		$repo->saveOptions( $options );

		return array(
			'success'     => true,
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	/**
	 * @return array{success:bool,message?:string,connections?:array}
	 */
	public function setFallbackEnabled( int $index, bool $enabled ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		if ( $index <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'Primary connection cannot be toggled as fallback.', 'post-smtp' ),
			);
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );

		if ( ! isset( $connections[ $index ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'post-smtp' ),
			);
		}

		if ( $enabled ) {
			$limits = ConnectionLimits::get();
			if ( ! self::isFallbackSlotIndex( $index, $limits ) ) {
				return array(
					'success' => false,
					'message' => __( 'Drag this connection up in the list before enabling it as a fallback.', 'post-smtp' ),
				);
			}
			$active = self::countEnabledFallbacks( $connections );
			if ( $active >= $limits['max_enabled_fallbacks'] ) {
				return array(
					'success' => false,
					'message' => __( 'Fallback limit reached for your plan.', 'post-smtp' ),
				);
			}
		}

		$connections[ $index ]['fallback_enabled'] = $enabled;
		$connections = self::enforceFallbackSlots( $connections, ConnectionLimits::get() );
		$repo->saveConnections( $connections );

		return array(
			'success'     => true,
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	/**
	 * Clear per-connection Microsoft manual OAuth tokens (revamp).
	 *
	 * @return array{success:bool,message?:string,connections?:array}
	 */
	public function disconnectGmailManualOAuth( int $index ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );

		if ( ! isset( $connections[ $index ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'post-smtp' ),
			);
		}

		$provider = isset( $connections[ $index ]['provider'] ) ? (string) $connections[ $index ]['provider'] : '';
		if ( 'gmail_api' !== $provider ) {
			return array(
				'success' => false,
				'message' => __( 'This connection is not Gmail.', 'post-smtp' ),
			);
		}

		if ( ! GmailConnectionTokens::clearOnConnection( $index ) ) {
			return array(
				'success' => false,
				'message' => __( 'Could not remove Gmail authorization.', 'post-smtp' ),
			);
		}

		return array(
			'success'     => true,
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	public function disconnectOffice365ManualOAuth( int $index ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );

		if ( ! isset( $connections[ $index ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'post-smtp' ),
			);
		}

		$provider = isset( $connections[ $index ]['provider'] ) ? (string) $connections[ $index ]['provider'] : '';
		if ( 'office365_api' !== $provider ) {
			return array(
				'success' => false,
				'message' => __( 'This connection is not Microsoft 365.', 'post-smtp' ),
			);
		}

		if ( ! class_exists( '\PostSMTP\Pro\Connections\Office365ConnectionTokens', false )
			|| ! \PostSMTP\Pro\Connections\Office365ConnectionTokens::clearOnConnection( $index ) ) {
			return array(
				'success' => false,
				'message' => __( 'Could not remove Microsoft connection.', 'post-smtp' ),
			);
		}

		return array(
			'success'     => true,
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	/**
	 * @param array<string,mixed> $row                        Connection payload.
	 * @param bool                $skip_provider_authenticate   True when the wizard already sent a test with this row.
	 * @return array{success:bool,message?:string,connections?:array,id?:int}
	 */
	public function create( array $row, bool $skip_provider_authenticate = false ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );
		$limits      = ConnectionLimits::get();

		if ( count( $connections ) >= $limits['max_connections'] ) {
			return array(
				'success' => false,
				'message' => __( 'Connection limit reached for your plan.', 'post-smtp' ),
			);
		}

		$sanitized = ConnectionSchema::sanitizeRow( $row );
		if ( '' === trim( (string) ( $sanitized['provider'] ?? '' ) ) && ! empty( $row['provider'] ) ) {
			$sanitized['provider'] = sanitize_key( (string) $row['provider'] );
		}
		$validate  = $this->validateRow( $sanitized, $connections, null );
		if ( ! $validate['success'] ) {
			return $validate;
		}

		if ( count( $connections ) > 0 ) {
			$new_index = count( $connections );
			$in_slot   = self::isFallbackSlotIndex( $new_index, $limits );
			$sanitized['fallback_enabled'] = $in_slot
				&& self::countEnabledFallbacks( $connections ) < $limits['max_enabled_fallbacks'];
		}

		$auth = $this->authenticateRow( $sanitized );
		if ( ! $auth['success'] ) {
			return $auth;
		}

		$stored = SecretCodec::encodeConnectionRow( self::stripAdminOnlyFields( $sanitized ) );
		$connections[] = $stored;
		$connections   = self::enforceFallbackSlots( $connections, $limits );
		$repo->saveConnections( $connections );

		if ( count( $connections ) === 1 ) {
			$options = $repo->getOptions();
			$options['primary_connection'] = 0;
			$options['selected_primary']   = 0;
			$repo->saveOptions( $options );
		}

		$new_index = count( $connections ) - 1;
		self::maybe_sync_primary_legacy_options( $new_index, $repo );

		return array(
			'success'     => true,
			'message'     => __( 'Connection saved.', 'post-smtp' ),
			'id'          => $new_index,
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	/**
	 * @param array<string,mixed> $row Connection payload.
	 * @return array{success:bool,message?:string,connections?:array}
	 */
	public function update( int $index, array $row, bool $skip_provider_authenticate = false ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );

		if ( ! isset( $connections[ $index ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'post-smtp' ),
			);
		}

		$merged = array_merge( $connections[ $index ], $row );
		$merged = $this->preserveMaskedSecrets( $connections[ $index ], $merged );
		if ( '' === trim( (string) ( $merged['provider'] ?? '' ) ) ) {
			$merged['provider'] = (string) ( $connections[ $index ]['provider'] ?? $connections[ $index ]['transport_type'] ?? '' );
		}
		$sanitized = ConnectionSchema::sanitizeRow( $merged );
		$validate  = $this->validateRow( $sanitized, $connections, $index );
		if ( ! $validate['success'] ) {
			return $validate;
		}

		if ( 0 === $index ) {
			unset( $sanitized['fallback_enabled'] );
		}

		if ( ! $skip_provider_authenticate ) {
			$auth = $this->authenticateRow( $sanitized );
			if ( ! $auth['success'] ) {
				return $auth;
			}
		}

		$connections[ $index ] = SecretCodec::encodeConnectionRow( self::stripAdminOnlyFields( $sanitized ) );
		$repo->saveConnections( $connections );
		self::maybe_sync_primary_legacy_options( $index, $repo );

		return array(
			'success'     => true,
			'message'     => __( 'Connection saved.', 'post-smtp' ),
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	/**
	 * Setup wizard: create or fully replace primary connection (index 0), never append.
	 *
	 * @param array<string,mixed> $row Decoded connection row including provider.
	 * @param bool                $skip_provider_authenticate Step 2 already validated credentials.
	 * @return array{success:bool,message?:string,connections?:array,id?:int}
	 */
	public function upsertWizardPrimary( array $row, bool $skip_provider_authenticate = false ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );

		if ( empty( $connections ) ) {
			return $this->create( $row, $skip_provider_authenticate );
		}

		$existing    = $connections[0];
		$sanitized   = ConnectionSchema::sanitizeRow( $row );
		$provider    = (string) ( $row['provider'] ?? $sanitized['provider'] ?? '' );
		if ( '' !== $provider ) {
			$sanitized['provider'] = sanitize_key( $provider );
		}

		$existing_provider = (string) ( $existing['provider'] ?? $existing['transport_type'] ?? '' );
		if ( $existing_provider !== $sanitized['provider'] ) {
			$sanitized = $this->preserveMaskedSecrets( $existing, $sanitized );
		} else {
			$sanitized = $this->preserveMaskedSecrets( $existing, array_merge( $existing, $sanitized ) );
		}

		$validate = $this->validateRow( $sanitized, $connections, 0 );
		if ( ! $validate['success'] ) {
			return $validate;
		}

		unset( $sanitized['fallback_enabled'] );

		if ( ! $skip_provider_authenticate ) {
			$auth = $this->authenticateRow( $sanitized );
			if ( ! $auth['success'] ) {
				return $auth;
			}
		}

		$connections[0] = SecretCodec::encodeConnectionRow( self::stripAdminOnlyFields( $sanitized ) );
		$connections    = self::enforceFallbackSlots( $connections, ConnectionLimits::get() );
		$repo->saveConnections( $connections );

		$options = $repo->getOptions();
		$options['primary_connection'] = 0;
		$options['selected_primary']   = 0;
		$repo->saveOptions( $options );

		self::maybe_sync_primary_legacy_options( 0, $repo );

		return array(
			'success'     => true,
			'message'     => __( 'Connection saved.', 'post-smtp' ),
			'id'          => 0,
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	/**
	 * @return array{success:bool,message?:string,connections?:array}
	 */
	public function delete( int $index ): array {
		$blocked = MultisitePolicy::blockedWriteResponse();
		if ( null !== $blocked ) {
			return $blocked;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $repo->getConnections();

		if ( ! isset( $connections[ $index ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'post-smtp' ),
			);
		}

		if ( 0 === $index ) {
			return array(
				'success' => false,
				'message' => __( 'The primary connection cannot be deleted. Add another connection and reorder if you need to remove this mailer.', 'post-smtp' ),
			);
		}

		array_splice( $connections, $index, 1 );
		$options = $repo->getOptions();
		$options['primary_connection'] = 0;
		$options['selected_primary']   = 0;

		$repo->saveConnections( $this->normalizeOnRead( $connections, $options ) );
		$repo->saveOptions( $options );

		return array(
			'success'     => true,
			'connections' => $this->listForAdmin()['connections'],
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $connections All rows.
	 * @return array{role:string,fallback_priority:?int,role_label:string}
	 */
	public static function deriveRole( int $index, array $connections ): array {
		if ( 0 === $index ) {
			return array(
				'role'              => 'primary',
				'fallback_priority' => null,
				'role_label'        => __( 'Primary', 'post-smtp' ),
			);
		}

		$row = $connections[ $index ] ?? array();
		if ( empty( $row['fallback_enabled'] ) ) {
			return array(
				'role'              => 'inactive',
				'fallback_priority' => null,
				'role_label'        => __( 'Inactive', 'post-smtp' ),
			);
		}

		$priority = 0;
		for ( $i = 1; $i <= $index; $i++ ) {
			$other = $connections[ $i ] ?? array();
			if ( ! empty( $other['fallback_enabled'] ) ) {
				++$priority;
			}
		}

		return array(
			'role'              => 'fallback',
			'fallback_priority' => $priority,
			'role_label'        => sprintf(
				/* translators: %d: fallback priority number */
				__( 'Fallback %d', 'post-smtp' ),
				$priority
			),
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $connections Rows.
	 */
	private static function countEnabledFallbacks( array $connections ): int {
		$count = 0;
		foreach ( $connections as $index => $row ) {
			if ( $index > 0 && ! empty( $row['fallback_enabled'] ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Validate and authenticate a wizard draft row (targets primary index 0).
	 *
	 * @param array<string,mixed> $row Raw form row.
	 * @return array{success:bool,message?:string,row?:array<string,mixed>}
	 */
	public function validateStagedRow( array $row, string $provider ): array {
		$row['provider'] = sanitize_key( $provider );
		$repo            = ConnectionRepositoryFactory::make();
		$connections     = $this->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );
		$sanitized       = ConnectionSchema::sanitizeRow( $row );
		$sanitized['provider'] = $row['provider'];
		$skip_index      = isset( $connections[0] ) ? 0 : null;

		if ( isset( $connections[0] ) && is_array( $connections[0] ) ) {
			$merged    = array_merge( $connections[0], $sanitized );
			$merged    = $this->preserveMaskedSecrets( $connections[0], $merged );
			$sanitized = ConnectionSchema::sanitizeRow( $merged );
			$sanitized['provider'] = $row['provider'];
		}

		$validate = $this->validateRow( $sanitized, $connections, $skip_index );
		if ( ! $validate['success'] ) {
			return $validate;
		}

		if ( ! $this->shouldSkipProviderAuthenticateForRow( $sanitized ) ) {
			$auth = $this->authenticateRow( $sanitized );
			if ( ! $auth['success'] ) {
				return $auth;
			}
		}

		return array(
			'success' => true,
			'row'     => $sanitized,
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $connections Existing.
	 * @param int|null                       $skip_index    Index being updated.
	 * @return array{success:bool,message?:string}
	 */
	private function validateRow( array $row, array $connections, ?int $skip_index ): array {
		$title = trim( (string) ( $row['title'] ?? $row['connection_title'] ?? '' ) );
		if ( '' === $title ) {
			return array(
				'success' => false,
				'message' => __( 'Connection title is required.', 'post-smtp' ),
			);
		}

		foreach ( $connections as $idx => $existing ) {
			if ( null !== $skip_index && (int) $idx === $skip_index ) {
				continue;
			}
			$existing_title = trim( (string) ( $existing['title'] ?? $existing['connection_title'] ?? '' ) );
			if ( $existing_title !== '' && strcasecmp( $existing_title, $title ) === 0 ) {
				return array(
					'success' => false,
					'message' => __( 'Connection title must be unique.', 'post-smtp' ),
				);
			}
		}

		$email = (string) ( $row['sender_email'] ?? $row['from_email'] ?? '' );
		if ( '' !== $email && ! is_email( $email ) ) {
			return array(
				'success' => false,
				'message' => __( 'From email address is invalid.', 'post-smtp' ),
			);
		}

		return array( 'success' => true );
	}

	/**
	 * @param array<string,mixed> $row Sanitized row.
	 * @return array{success:bool,message?:string}
	 */
	private function authenticateRow( array $row ): array {
		$row      = SecretCodec::decodeConnectionRow( $row );
		$slug     = (string) ( $row['provider'] ?? '' );
		$registry = new ProviderRegistry();
		$provider = $registry->create( $slug );
		$result   = $provider->authenticate( $row );
		if ( empty( $result['success'] ) ) {
			return array(
				'success' => false,
				'message' => $result['message'] ?? __( 'Provider validation failed.', 'post-smtp' ),
			);
		}
		return array( 'success' => true );
	}

	/**
	 * Wizard / staged save: OAuth-completed rows already have tokens — do not re-require API secrets in the form payload.
	 *
	 * @param array<string,mixed> $row Sanitized merged row.
	 */
	private function shouldSkipProviderAuthenticateForRow( array $row ): bool {
		$slug = sanitize_key( (string) ( $row['provider'] ?? '' ) );

		if ( 'gmail_api' === $slug && class_exists( GmailConnectionTokens::class, false ) ) {
			$decoded = SecretCodec::decodeConnectionRow( $row );
			if ( GmailConnectionTokens::isConnectedStored( $decoded ) ) {
				return true;
			}
		}

		if ( 'office365_api' === $slug
			&& class_exists( '\PostSMTP\Pro\Connections\Office365ConnectionTokens', false ) ) {
			$decoded = SecretCodec::decodeConnectionRow( $row );
			if ( \PostSMTP\Pro\Connections\Office365ConnectionTokens::isConnectedStored( $decoded ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string,mixed> $existing Stored row.
	 * @param array<string,mixed> $incoming   Request payload.
	 * @return array<string,mixed>
	 */
	private function preserveMaskedSecrets( array $existing, array $incoming ): array {
		$preserve_if_empty = array(
			'access_token',
			'refresh_token',
			'auth_token_expires',
			'user_email',
			'oauth_client_secret',
			'office365_app_password',
		);

		foreach ( $incoming as $key => $value ) {
			if ( is_string( $value ) && preg_match( '/^•+$/u', $value ) ) {
				$incoming[ $key ] = $existing[ $key ] ?? '';
				continue;
			}
			if ( in_array( $key, $preserve_if_empty, true ) && is_string( $value ) && '' === trim( $value ) ) {
				unset( $incoming[ $key ] );
			}
		}
		return $incoming;
	}

	/**
	 * @param mixed $value Raw value.
	 */
	private static function toBool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return (bool) $value;
	}

	/**
	 * @param int $index Saved connection index.
	 */
	private static function maybe_sync_primary_legacy_options( int $index, $repo ): void {
		if ( 0 !== $index ) {
			return;
		}
		$options = $repo->getOptions();
		$options['selected_primary']   = 0;
		$options['primary_connection'] = 0;
		$repo->saveOptions( $options );
		ConnectionLegacySendBridge::sync_primary_from_connection_index( 0 );
	}

	/**
	 * UI-only keys must not be persisted on connection rows.
	 *
	 * @param array<string,mixed> $row Connection row.
	 * @return array<string,mixed>
	 */
	private static function stripAdminOnlyFields( array $row ): array {
		unset(
			$row['role'],
			$row['role_label'],
			$row['fallback_priority'],
			$row['id'],
			$row['can_toggle_fallback'],
			$row['gmail_oauth_connected'],
			$row['gmail_oauth_user_email'],
			$row['office365_oauth_connected'],
			$row['office365_oauth_user_email']
		);
		return $row;
	}

	/**
	 * Decode a single sensitive connection field for admin reveal (POSTSMTP-615).
	 *
	 * @return array{success:bool,message?:string,value?:string}
	 */
	public function revealField( int $index, string $field ): array {
		$field = sanitize_key( $field );
		if ( ! in_array( $field, SensitiveKeys::maskKeys(), true ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid field.', 'post-smtp' ),
			);
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $repo->getConnections();
		if ( ! isset( $connections[ $index ] ) || ! is_array( $connections[ $index ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'post-smtp' ),
			);
		}

		$row = $connections[ $index ];
		if ( empty( $row[ $field ] ) ) {
			return array(
				'success' => true,
				'value'   => '',
			);
		}

		$decoded = SecretCodec::decodeConnectionRow( array( $field => $row[ $field ] ) );

		return array(
			'success' => true,
			'value'   => (string) ( $decoded[ $field ] ?? '' ),
		);
	}
}
