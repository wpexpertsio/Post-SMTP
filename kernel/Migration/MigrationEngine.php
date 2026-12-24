<?php
/**
 * Handles the migration for fallback support.
 *
 * This class handles the logging and migration process
 * for fallback email settings in the Post SMTP plugin.
 *
 * @package PostSMTP
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'PostmanFallbackMigration' ) ) :
	/**
	 * Class PostmanFallbackMigration
	 *
	 * Handles the migration process for the fallback email settings.
	 *
	 * @package PostSMTP
	 * @version 1.0.0
	 */
	class PostmanFallbackMigration {

		/**
		 * Indicates if logging is enabled.
		 *
		 * @var bool
		 */
		private $existing_logging = false;

		/**
		 * Indicates if migration is in progress.
		 *
		 * @var bool
		 */
		private $migrating = false;

		/**
		 * Indicates if there are existing logs.
		 *
		 * @var bool
		 */
		private $have_old_logs = false;

		/**
		 * Path to the logging file.
		 *
		 * @var string
		 */
		private $logging_file = '';

		/**
		 * URL of the logging file.
		 *
		 * @var string
		 */
		private $logging_file_url = '';

		/**
		 * Time (in seconds) for which deleted settings can be recovered.
		 *
		 * @var int
		 */
		private $recover_settings = 5 * DAY_IN_SECONDS;

		/**
		 * Constructor PostmanFallbackMigration
		 *
		 * @since 2.4.0
		 * @version 1.0.0
		 */
		public function __construct() {

			if ( is_multisite() ) {

				$this->logging_file     = WP_CONTENT_DIR . '/post-smtp-migration-' . get_current_blog_id() . '.log';
				$this->logging_file_url = WP_CONTENT_URL . '/post-smtp-migration-' . get_current_blog_id() . '.log';

			} else {

				$this->logging_file     = WP_CONTENT_DIR . '/post-smtp-migration.log';
				$this->logging_file_url = WP_CONTENT_URL . '/post-smtp-migration.log';

			}

			// Custom option-based transient replacement.
			$hide_notice               = $this->get_expiring_option( 'ps_dismiss_fallback_update_notice' );
			$deleted_email_settings    = $this->get_expiring_option( 'deleted_email_settings' );
			
			// Show DB Update Notice.
			if ( $this->has_migrated() && ( Postman_Connection_Resolver::is_legacy_mode() || false !== $deleted_email_settings ) ) {
				add_action( 'admin_notices', array( $this, 'notice' ) );
			}

			add_action( 'wp_ajax_ps-db-update-notice-dismiss', array( $this, 'ps_dismiss_fallback_update_notice' ) );
			// Register the action to handle the form submission.
			add_action( 'admin_post_ps_fallback_update_action', array( $this, 'handle_fallback_update' ) );
			add_action( 'admin_post_restore_email_settings', array( $this, 'restore_email_settings' ) );
		}

		/**
		 *  Shows DB Update Notice | Action call-back
		 *
		 * @since 2.4.0
		 * @version 1.0.0
		 */
		public function notice() {
			$security               = wp_create_nonce( 'ps-migrate-fallback-db' );
			$migration_url          = admin_url( 'admin.php?page=postman' ) . '&security=' . $security . '&action=ps-migrate-logs';
			$this->migrating        = get_option( 'ps_migrate_fallback' );
			// Admin notice context only; forms below use nonces.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$current_page           = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			$new_logging            = get_option( 'postman_db_version' );
			$dismissible            = ( ! $this->has_migrated() && ! $this->migrating ) ? 'is-dismissible' : '';
			$revert_url             = admin_url( 'admin.php?page=postman_email_log' ) . '&security=' . $security . '&action=ps-revert-migration';
			$deleted_email_settings = $this->get_expiring_option( 'deleted_email_settings' );

			if ( isset( $_GET['fallback_update'] ) && 'success' === sanitize_text_field( wp_unslash( $_GET['fallback_update'] ) ) ) {
				?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Fallback support has been updated successfully!', 'post-smtp' ); ?></p>
			</div>
				<?php
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			?>
		<div class="notice ps-db-update-notice <?php echo esc_attr( $dismissible ); ?>" style="border: 1px solid #2271b1; border-left-width: 4px;">
			<input type="hidden" value="<?php echo esc_attr( $security ); ?>" class="ps-security">
			<p><b><?php esc_html_e( 'Post SMTP database update required', 'post-smtp' ); ?></b></p>
			<?php if ( Postman_Connection_Resolver::is_legacy_mode() && $deleted_email_settings === false ) : ?>
				<p><?php esc_html_e( 'Additional Socket support will be now available in our fallback module.', 'post-smtp' ); ?></p>
				<?php 
				// Check if Pro version meets requirements
				$can_update_fallback = $this->can_update_fallback();
				$pro_version_error = $this->get_pro_version_error();
				?>
				<?php if ( !$can_update_fallback && $pro_version_error ) : ?>
					<div class="notice notice-error inline" style="margin: 10px 0; padding: 10px;">
						<p><strong><?php esc_html_e( 'Fallback Update Blocked:', 'post-smtp' ); ?></strong> <?php echo esc_html( $pro_version_error ); ?></p>
					</div>
				<?php endif; ?>
				<form method="post" class="fallback_migration_form" style="" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="ps_fallback_update_action">
					<input type="hidden" name="security" value="<?php echo esc_attr( $security ); ?>">
					<button type="submit" class="button button-primary" <?php echo $can_update_fallback ? '' : 'disabled'; ?>>
						<?php esc_html_e( 'Update for Fallback Support', 'post-smtp' ); ?>
					</button>
					<?php if ( !$can_update_fallback ) : ?>
						<p class="description" style="margin-top: 5px; color: #d63638;">
							<?php
							printf(
								/* translators: %s: Minimum Post SMTP Pro version required for migration. */
								esc_html__( 'Please update Post SMTP Pro to version %s or higher, or remove the older Pro plugin, before migrating.', 'post-smtp' ),
								esc_html(
									class_exists( '\PostSMTP\Rollout\ProMigrationGate' )
										? \PostSMTP\Rollout\ProMigrationGate::getRequiredVersion()
										: '2.0.0'
								)
							);
							?>
						</p>
					<?php endif; ?>
				</form>
			<?php endif; ?>
			<?php if ( $deleted_email_settings !== false ) : ?>
				<form method="post" class="fallback_migration_form" style="" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="restore_email_settings">
					<input type="hidden" name="security" value="<?php echo esc_attr( $security ); ?>">
					<button type="submit" class="button button-primary">Restore Settings</button>
				</form>
			<?php endif; ?>
			<a href="<?php echo esc_url( 'https://postmansmtp.com/docs/advance-functionality/fallback-extension/' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Learn about migration', 'post-smtp' ); ?></a>
			<div style="float: right"></div>
			<div style="clear: both;"></div>
			<div style="margin: 10px 0;"></div>
		</div>
			<?php
		}


		/**
		 * Checks if logs migrated or not | Same as is_migrated() but used custom query
		 *
		 * @since 2.5.2
		 * @version 1.0.0
		 */
		public function has_migrated() {

			global $wpdb;

			$response = $wpdb->get_results(
				"SELECT 
            count(*) AS count
            FROM 
            {$wpdb->posts}
            WHERE 
            post_type = 'postman_sent_mail'"
			);

			$total_old_logs = empty( $response ) ? 0 : (int) $response[0]->count;

			return true;
		}


		/**
		 * Dismiss update notice | AJAX call-back
		 *
		 * @since 2.5.2
		 * @version 1.0.0
		 */
		public function dismiss_update_notice() {

			if (
				isset( $_POST['action'], $_POST['security'] )
				&& 'ps-db-update-notice-dismiss' === sanitize_text_field( wp_unslash( $_POST['action'] ) )
				&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'ps-migrate-logs' )
			) {

				set_transient( 'ps_dismiss_update_notice', 1, WEEK_IN_SECONDS );

			}
		}

		/**
		 *  Handles the fallback update action
		 *
		 * @since 3.0.1
		 * @version 1.0.0
		 */
		public function handle_fallback_update() {
			// Check security nonce
			if (
				! isset( $_POST['security'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'ps-migrate-fallback-db' )
			) {
				wp_die( esc_html__( 'Security check failed.', 'post-smtp' ) );
			}

			// Check Pro version requirements before proceeding
			if ( ! $this->can_update_fallback() ) {
				$error_message = $this->get_pro_version_error();
				wp_die(
					esc_html(
						sprintf(
							/* translators: %s: Error detail from Pro version check. */
							__( 'Fallback update blocked: %s', 'post-smtp' ),
							$error_message ?: __( 'Pro version requirements not met.', 'post-smtp' )
						)
					)
				);
			}

			// Gather mail settings and save connections if security passes.
			$this->save_mail_connections();

			// Update the Postman DB version if necessary.
			$this->update_db_version();

			// Save the Postman Details In Transient.
			$this->store_email_settings();

			wp_safe_redirect( admin_url( 'admin.php?page=postman&fallback_update=success' ) );

			exit;
		}

		/**
		 * Gathers mail settings from 'postman_options', saves them in 'postman_connections',
		 * placing the current transport type options at index 0 and fallback settings at index 1 if enabled.
		 *
		 * The active `transport_type` always becomes connection `0` and `primary_connection`.
		 * Other providers still present in `postman_options` (not the active transport) are
		 * appended next. Finally, every remaining wizard row in the pre-migration
		 * `postman_connections` snapshot that has usable credentials and a distinct
		 * fingerprint is appended — including inactive OAuth accounts and extra API mailers.
		 *
		 * @since 3.0.1
		 * @version 1.0.0
		 *
		 * @param bool $primary_and_fallback_only When true (revamp wizard), only index 0 + optional fallback SMTP — no extra mailers.
		 */
		private function save_mail_connections( $primary_and_fallback_only = false ) {
			$primary_and_fallback_only = (bool) $primary_and_fallback_only;
			$postman_options = get_option( 'postman_options', array() );
			if ( class_exists( 'PostmanOptions' ) ) {
				PostmanOptions::getInstance()->reload();
			}
			$current_transport_type = isset( $postman_options['transport_type'] ) && '' !== (string) $postman_options['transport_type']
				? (string) $postman_options['transport_type']
				: 'default';

			// Snapshot before this run replaces the option (multi-connection / Pro wizard data).
			$legacy_connections_snapshot = get_option( 'postman_connections', array() );
			if ( ! is_array( $legacy_connections_snapshot ) ) {
				$legacy_connections_snapshot = array();
			}

			/*
			 * Wizard often leaves `transport_type` as `default` while the real mailer exists
			 * only on `postman_connections` or flat API key fields (Maileroo, Mailtrap, etc.).
			 */
			$inferred_transport = $this->infer_current_transport_type( $postman_options, $legacy_connections_snapshot, $current_transport_type );
			if ( $inferred_transport !== $current_transport_type ) {
				$postman_options['transport_type'] = $inferred_transport;
				$current_transport_type            = $inferred_transport;
			}

			$mail_connections = array();

			// Sender details - only for primary
			$sender_details = array(
				'sender_email'    => sanitize_email( $postman_options['sender_email'] ?? '' ),
				'envelope_sender' => sanitize_email( $postman_options['envelope_sender'] ?? '' ),
				'sender_name'     => sanitize_text_field( $postman_options['sender_name'] ?? '' ),
			);

			// All API providers data
			$api_keys = $this->get_api_keys( $postman_options );
			if ( ! $primary_and_fallback_only ) {
				$this->ensure_oauth_connections_exist( $api_keys, $postman_options, $current_transport_type );
			}
			$this->ensure_primary_transport_api_keys( $api_keys, $current_transport_type, $postman_options );

			// Sensitive keys to decode before saving — single canonical list.
			$sensitive_keys = Postman_Connection_Resolver::get_sensitive_keys();

			// Decode sensitive keys if present (unwrap multi-layer base64 from legacy postman_options).
			foreach ( $api_keys as $provider => &$connection ) {
				foreach ( $sensitive_keys as $key ) {
					if ( isset( $connection[ $key ] ) && '' !== (string) $connection[ $key ] ) {
						$connection[ $key ] = Postman_Connection_Resolver::decode_stored_option_secret( $connection[ $key ] );
					}
				}
			}
			unset( $connection );

			// HTTP API mailers (Maileroo, SendPulse, …) must use PostmanOptions getters so keys are not over-decoded.
			$this->supplement_api_keys_from_legacy_getters( $api_keys, $current_transport_type, $postman_options );

			/*
			 * Gmail / Microsoft / Zoho one-click often persist OAuth tokens only on
			 * `postman_connections` (wizard save) while `postman_auth_token` or
			 * `postman_office365_oauth` is empty. Merge those plaintext fields *after*
			 * the base64 pass so we never double-decode secrets that already live on a row.
			 */
			$this->hydrate_api_keys_from_saved_connections(
				$api_keys,
				$current_transport_type,
				$postman_options,
				$legacy_connections_snapshot
			);

			if ( isset( $api_keys['office365_api'] ) && is_array( $api_keys['office365_api'] ) ) {
				$this->finalize_office365_api_connection_row( $api_keys['office365_api'], $postman_options );
			}

			$this->assign_primary_mail_connection(
				$mail_connections,
				$postman_options,
				$api_keys,
				$current_transport_type,
				$sender_details
			);

			$connection_index = 1;
			// Optional fallback SMTP (only when fallback is enabled or has credentials).
			if ( $this->should_migrate_fallback_smtp_connection( $postman_options ) ) {
				/*
				 * Fallback SMTP credentials live single-base64-encoded in
				 * `postman_options` (some historical installs are even double-
				 * encoded, which is why PostmanOptions::getFallbackPassword()
				 * carries a smart double-decode rescue). The new schema in
				 * `postman_connections` expects plaintext credentials, so we
				 * resolve them through the legacy getters here instead of
				 * copying the raw option value through unchanged.
				 */
				$legacy_options       = PostmanOptions::getInstance();
				$fallback_username    = $legacy_options->getFallbackUsername();
				$fallback_password    = $legacy_options->getFallbackPassword();
				// Gather all fallback-related settings except 'fallback_smtp_enabled'.
				$mail_connections[ $connection_index ] = array(
					'enc_type'            => sanitize_text_field( $postman_options['fallback_smtp_security'] ?? '' ),
					'hostname'            => sanitize_text_field( $postman_options['fallback_smtp_hostname'] ?? '' ),
					'port'                => sanitize_text_field( $postman_options['fallback_smtp_port'] ?? '' ),
					'auth_type'           => sanitize_text_field( $postman_options['fallback_smtp_use_auth'] ?? '' ),
					'sender_name'         => sanitize_text_field( $postman_options['sender_name'] ?? '' ),
					'sender_email'        => sanitize_email( $postman_options['fallback_from_email'] ?? '' ),
					'envelope_sender'     => sanitize_text_field( $postman_options['fallback_from_email'] ?? '' ),
					'basic_auth_username' => sanitize_text_field( $fallback_username ?? '' ),
					'basic_auth_password' => sanitize_text_field( $fallback_password ?? '' ),
					'provider'            => 'smtp',
					'title'               => 'SMTP',
				);
				 // Save fallback settings into mail_connections[1]
				$postman_options['selected_fallback'] = $connection_index;
				$connection_index++;
			}

			if ( ! $primary_and_fallback_only ) {
				foreach ( $api_keys as $provider_key => $connection_data  ) {
					if (
						$provider_key === $current_transport_type ||
						empty( $connection_data )
					) {
						continue;
					}
					// Leftover flat `hostname` / SMTP fields are not a second mailer when primary is an API provider.
					if ( 'smtp' === $provider_key && ! $this->transport_uses_primary_smtp( $current_transport_type ) ) {
						continue;
					}
					$credential_row = array_merge( $connection_data, array( 'provider' => $provider_key ) );
					if ( ! $this->saved_connection_row_has_credentials( $credential_row ) ) {
						continue;
					}
					$mail_connections[ $connection_index ] = array_merge(
						$connection_data,
						array_filter( $sender_details )
					);
					$connection_index++;
				}

				$this->append_additional_saved_connections(
					$mail_connections,
					$legacy_connections_snapshot,
					$sender_details,
					$current_transport_type,
					$postman_options
				);
			}

			$this->ensure_connection_zero_is_primary( $mail_connections, $current_transport_type );

			foreach ( $mail_connections as $idx => $row ) {
				if ( is_array( $row ) && ( $row['provider'] ?? '' ) === 'office365_api' ) {
					$this->finalize_office365_api_connection_row( $mail_connections[ $idx ], $postman_options );
				}
			}

			// Save the new mail connections to the 'postman_connections' option.
			update_option( 'postman_connections', $mail_connections );
			update_option( 'postman_options', $postman_options );
		}

		/**
		 * Appends wizard-saved rows from the legacy `postman_connections` snapshot that are
		 * not already represented (same provider + same identity / token fingerprint).
		 *
		 * @param array  $mail_connections           Built connections (modified by reference).
		 * @param array  $legacy_connections_snapshot Option value read at migration start.
		 * @param array  $sender_details              Default sender fields for empty cells only.
		 * @param string $current_transport_type    Active transport slug.
		 * @param array  $postman_options             Legacy options snapshot.
		 */
		private function append_additional_saved_connections(
			array &$mail_connections,
			array $legacy_connections_snapshot,
			array $sender_details,
			$current_transport_type = '',
			array $postman_options = array()
		) {
			$signatures = array();
			foreach ( $mail_connections as $row ) {
				if ( is_array( $row ) ) {
					$sig = $this->migration_row_fingerprint( $row );
					if ( '' !== $sig ) {
						$signatures[ $sig ] = true;
					}
				}
			}

			foreach ( $legacy_connections_snapshot as $row ) {
				if ( ! is_array( $row ) || empty( $row['provider'] ) ) {
					continue;
				}
				if (
					'smtp' === (string) $row['provider']
					&& ! $this->transport_uses_primary_smtp( $current_transport_type )
					&& ! $this->should_migrate_fallback_smtp_connection( $postman_options )
				) {
					continue;
				}
				if ( ! $this->saved_connection_row_has_credentials( $row ) ) {
					continue;
				}
				$normalized = $row;
				foreach ( Postman_Connection_Resolver::get_sensitive_keys() as $key ) {
					if ( isset( $normalized[ $key ] ) && '' !== (string) $normalized[ $key ] ) {
						$normalized[ $key ] = base64_decode( (string) $normalized[ $key ] );
					}
				}
				$sig = $this->migration_row_fingerprint( $normalized );
				if ( '' === $sig || isset( $signatures[ $sig ] ) ) {
					continue;
				}

				$merged = $normalized;
				foreach ( array_filter( $sender_details ) as $key => $value ) {
					if ( ! isset( $merged[ $key ] ) || '' === (string) $merged[ $key ] ) {
						$merged[ $key ] = $value;
					}
				}

				$mail_connections[] = $merged;
				$signatures[ $sig ] = true;
			}
		}

		/**
		 * Whether a saved connection row still carries enough data to keep after migration.
		 *
		 * @param array $row Connection row.
		 * @return bool
		 */
		/**
		 * Whether a legacy OAuth mailer was actually in use (not merely present as empty keys in flat options).
		 *
		 * @param string $provider               Provider slug (`gmail_api`, `office365_api`, `zohomail_api`).
		 * @param array  $postman_options        Legacy `postman_options` snapshot.
		 * @param string $current_transport_type Active transport slug.
		 * @param array  $api_keys               Gathered provider map so far.
		 * @return bool
		 */
		private function legacy_oauth_provider_was_configured( $provider, array $postman_options, $current_transport_type, array $api_keys ) {
			if ( (string) $current_transport_type === (string) $provider ) {
				return true;
			}

			if ( isset( $api_keys[ $provider ] ) && is_array( $api_keys[ $provider ] ) ) {
				$check = array_merge( $api_keys[ $provider ], array( 'provider' => $provider ) );
				if ( $this->saved_connection_row_has_credentials( $check ) ) {
					return true;
				}
			}

			switch ( $provider ) {
				case 'gmail_api':
					return ! empty( $postman_options['oauth_client_id'] ) || ! empty( $postman_options['oauth_client_secret'] );
				case 'office365_api':
					if ( ! empty( $postman_options['office365_app_id'] ) || ! empty( $postman_options['office365_app_password'] ) ) {
						return true;
					}
					$office_oauth = get_option( 'postman_office365_oauth', array() );
					return is_array( $office_oauth ) && (
						! empty( $office_oauth['access_token'] ) || ! empty( $office_oauth['refresh_token'] )
					);
				case 'zohomail_api':
					return ! empty( $postman_options['zohomail_client_id'] ) || ! empty( $postman_options['zohomail_client_secret'] );
				default:
					return false;
			}
		}

		/**
		 * Whether the active transport is legacy Other SMTP (not an HTTP API mailer).
		 *
		 * @param string $transport_type Active transport slug.
		 * @return bool
		 */
		protected function transport_uses_primary_smtp( $transport_type ) {
			$transport_type = (string) $transport_type;

			return '' === $transport_type || 'default' === $transport_type || 'smtp' === $transport_type;
		}

		/**
		 * Whether a fallback SMTP row should be added beside the primary mailer.
		 *
		 * @param array $postman_options Legacy `postman_options` snapshot.
		 * @return bool
		 */
		protected function should_migrate_fallback_smtp_connection( array $postman_options ) {
			$hostname = trim( (string) ( $postman_options['fallback_smtp_hostname'] ?? '' ) );
			if ( '' === $hostname ) {
				return false;
			}

			if ( 'yes' === ( $postman_options['fallback_smtp_enabled'] ?? 'no' ) ) {
				return true;
			}

			if ( ! class_exists( 'PostmanOptions', false ) ) {
				return false;
			}

			$legacy   = PostmanOptions::getInstance();
			$username = trim( (string) $legacy->getFallbackUsername() );
			$password = trim( (string) $legacy->getFallbackPassword() );

			return '' !== $username || '' !== $password;
		}

		private function saved_connection_row_has_credentials( array $row ) {
			$provider = isset( $row['provider'] ) ? (string) $row['provider'] : '';
			if ( '' === $provider ) {
				return false;
			}

			switch ( $provider ) {
				case 'gmail_api':
					return ! empty( $row['access_token'] ) || ! empty( $row['refresh_token'] )
						|| ! empty( $row['oauth_client_id'] ) || ! empty( $row['oauth_client_secret'] );
				case 'office365_api':
					return ! empty( $row['access_token'] ) || ! empty( $row['refresh_token'] )
						|| ! empty( $row['office365_app_id'] ) || ! empty( $row['office365_app_password'] );
				case 'zohomail_api':
					return ! empty( $row['access_token'] ) || ! empty( $row['refresh_token'] )
						|| ! empty( $row['zohomail_client_id'] ) || ! empty( $row['zohomail_client_secret'] );
				case 'smtp':
					return ! empty( $row['hostname'] );
				default:
					$skip = array(
						'provider',
						'title',
						'provider_name',
						'sender_email',
						'sender_name',
						'envelope_sender',
						'prevent_sender_name_override',
						'prevent_sender_email_override',
					);
					foreach ( $row as $key => $value ) {
						if ( in_array( $key, $skip, true ) ) {
							continue;
						}
						if ( is_string( $value ) && '' !== $value ) {
							return true;
						}
						if ( is_numeric( $value ) && (string) $value !== '' ) {
							return true;
						}
					}
					return false;
			}
		}

		/**
		 * Fingerprint for one saved connection: used when appending legacy rows so we skip
		 * only true duplicates. OAuth rows without tokens used to share the same short key;
		 * in that case a hash of credential-like fields is appended so inactive accounts
		 * are not dropped.
		 *
		 * @param array $row Connection row (same shape as stored in `postman_connections`).
		 * @return string Empty when the row cannot be fingerprinted.
		 */
		private function migration_row_fingerprint( array $row ) {
			if ( empty( $row['provider'] ) ) {
				return '';
			}

			$provider = (string) $row['provider'];
			$base     = '';

			switch ( $provider ) {
				case 'gmail_api':
					$identity = ! empty( $row['account_key'] ) ? (string) $row['account_key'] : (string) ( $row['user_email'] ?? '' );
					$app      = (string) ( $row['oauth_client_id'] ?? '' );
					$tok      = ! empty( $row['refresh_token'] )
						? md5( (string) $row['refresh_token'] )
						: ( ! empty( $row['access_token'] ) ? md5( (string) $row['access_token'] ) : '' );
					$base     = $provider . "\x1e" . $identity . "\x1e" . $app . "\x1e" . $tok;
					break;

				case 'office365_api':
					$identity = (string) ( $row['user_email'] ?? '' );
					$app      = (string) ( $row['office365_app_id'] ?? '' );
					$tok      = ! empty( $row['refresh_token'] )
						? md5( (string) $row['refresh_token'] )
						: ( ! empty( $row['access_token'] ) ? md5( (string) $row['access_token'] ) : '' );
					$base     = $provider . "\x1e" . $identity . "\x1e" . $app . "\x1e" . $tok;
					break;

				case 'zohomail_api':
					$tok  = ! empty( $row['refresh_token'] )
						? md5( (string) $row['refresh_token'] )
						: ( ! empty( $row['access_token'] ) ? md5( (string) $row['access_token'] ) : '' );
					$base = $provider . "\x1e" . (string) ( $row['zohomail_client_id'] ?? '' ) . "\x1e" . (string) ( $row['user_email'] ?? '' ) . "\x1e" . $tok;
					break;

				case 'smtp':
					$base = $provider . "\x1e" . (string) ( $row['hostname'] ?? '' ) . "\x1e" . (string) ( $row['port'] ?? '' )
						. "\x1e" . (string) ( $row['basic_auth_username'] ?? '' ) . "\x1e" . md5( (string) ( $row['basic_auth_password'] ?? '' ) );
					break;

				case 'aws_ses_api':
					$base = $provider . "\x1e" . (string) ( $row['ses_access_key_id'] ?? '' ) . "\x1e" . (string) ( $row['ses_region'] ?? '' );
					break;

				default:
					$credential_keys = array(
						'mandrill_api_key', 'sendgrid_api_key', 'sendinblue_api_key', 'mailjet_api_key', 'mailjet_secret_key',
						'sendpulse_api_key', 'sendpulse_secret_key', 'postmark_api_key', 'sparkpost_api_key',
						'mailgun_api_key', 'mailgun_domain_name', 'elasticemail_api_key', 'smtp2go_api_key',
						'mailersend_api_key', 'emailit_api_key', 'resend_api_key', 'maileroo_api_key', 'sweego_api_key',
						'mailtrap_api_key',
					);
					$parts = array( $provider );
					foreach ( $credential_keys as $key ) {
						if ( ! empty( $row[ $key ] ) ) {
							$parts[] = $key . '=' . md5( (string) $row[ $key ] );
						}
					}
					if ( count( $parts ) === 1 ) {
						$base = $provider . "\x1e" . md5( wp_json_encode( $row ) );
					} else {
						$base = implode( "\x1e", $parts );
					}
					break;
			}

			if ( '' === $base ) {
				return '';
			}

			if ( in_array( $provider, array( 'gmail_api', 'office365_api', 'zohomail_api' ), true )
				&& empty( $row['refresh_token'] ) && empty( $row['access_token'] ) ) {
				$skip_material = array(
					'title',
					'provider_name',
					'prevent_sender_name_override',
					'prevent_sender_email_override',
					'timestamp',
				);
				$material = array();
				foreach ( $row as $k => $v ) {
					if ( 'provider' === $k || in_array( $k, $skip_material, true ) ) {
						continue;
					}
					if ( is_scalar( $v ) && '' !== (string) $v ) {
						$material[ (string) $k ] = (string) $v;
					}
				}
				ksort( $material );
				$base .= "\x1e" . md5( (string) wp_json_encode( $material ) );
			}

			return $base;
		}

		/**
		 * Retrieves the API keys and their parent categories from the postman_options.
		 *
		 * @param array $postman_options The options array from the database.
		 * @return array The array of API keys organized by parent categories.
		 * @since 3.0.1
		 * @version 1.0.0
		 */
		private function get_api_keys( $postman_options ) {
			// Define the keys we want to extract for each API type.
			$api_keys_definitions = array(
				'smtp'             => array(
					'enc_type',
					'hostname',
					'port',
					'sender_email',
					'envelope_sender',
					'basic_auth_username',
					'basic_auth_password',
				),
				'mandrill'         => array( 'mandrill_api_key' ),
				'sendgrid_api'     => array( 'sendgrid_api_key' ),
				'sendinblue_api'   => array( 'sendinblue_api_key' ),
				'mailjet_api'      => array(
					'mailjet_api_key',
					'mailjet_secret_key',
				),
				'sendpulse_api'    => array(
					'sendpulse_api_key',
					'sendpulse_secret_key',
				),
				'postmark_api'     => array( 'postmark_api_key' ),
				'sparkpost_api'    => array( 'sparkpost_api_key' ),
				'mailgun_api'      => array(
					'mailgun_api_key',
					'mailgun_domain_name',
				),
				'elasticemail_api' => array( 'elasticemail_api_key' ),
				'smtp2go_api'      => array( 'smtp2go_api_key' ),
				'gmail_api'        => array(
					'oauth_client_id',
					'oauth_client_secret',
				),
				'office365_api'    => array(
					'office365_app_id',
					'office365_app_password',
				),
				'zohomail_api'     => array(
					'zohomail_client_id',
					'zohomail_client_secret',
					'zohomail_region',
				),
				'aws_ses_api'      => array(
					'ses_access_key_id',
					'ses_secret_access_key',
					'ses_region',
				),
				'mailersend_api'   => array( 'mailersend_api_key'),
				'emailit_api'      => array( 'emailit_api_key'),
				'resend_api'       => array( 'resend_api_key'),	
				'maileroo_api'     => array( 'maileroo_api_key' ),
				'mailtrap_api'     => array( 'mailtrap_api_key' ),
				'sweego_api'       => array( 'sweego_api_key' ),
			);

			// Initialize the API keys array.
			$api_keys    = array();
			$http_api_map = $this->get_http_api_legacy_credential_map();

			// Helper function to sanitize and get values.
			$get_value = function ( $key ) use ( $postman_options ) {
				return isset( $postman_options[ $key ] ) ? sanitize_text_field( $postman_options[ $key ] ) : '';
			};

			// Build the api_keys array based on definitions.
			foreach ( $api_keys_definitions as $key => $fields ) {
				$values = array_map( $get_value, $fields );

				// Special check: Ensure 'hostname' is not empty for SMTP.
				if ( 'smtp' === $key && empty( $values[ array_search( 'hostname', $fields, true ) ] ) ) {
					continue; // Skip this entry if hostname is empty.
				}
				// Do not gather primary SMTP flat fields when the active mailer is an API provider.
				if ( 'smtp' === $key ) {
					$transport = isset( $postman_options['transport_type'] ) ? (string) $postman_options['transport_type'] : 'default';
					if ( ! $this->transport_uses_primary_smtp( $transport ) ) {
						continue;
					}
				}

				// Skip SES when access key is empty (region alone is not a usable connection).
				if ( 'aws_ses_api' === $key ) {
					$access_idx = array_search( 'ses_access_key_id', $fields, true );
					if ( false === $access_idx || empty( $values[ $access_idx ] ) ) {
						continue;
					}
				}

				// Gmail / Office 365 manual or One-Click may keep empty app fields when that transport is active.
				if ( 'gmail_api' === $key || 'office365_api' === $key ) {
					$include = (bool) array_filter( $values );
					if ( ! $include && isset( $postman_options['transport_type'] ) && $key === $postman_options['transport_type'] ) {
						$include = true;
					}
					if ( $include ) {
						$api_keys[ $key ]             = array_combine( $fields, $values );
						$api_keys[ $key ]['provider'] = $key;
						$api_keys[ $key ]['title']    = $this->format_provider_title( $key );
					}
					continue;
				}

				// HTTP API mailers (SendPulse, Mailjet, Maileroo, …): include when active even if decode-ready values look empty.
				if ( isset( $http_api_map[ $key ] ) ) {
					$include = (bool) array_filter( $values );
					if ( ! $include && isset( $postman_options['transport_type'] ) && $key === $postman_options['transport_type'] ) {
						$include = true;
					}
					if ( ! $include ) {
						foreach ( $fields as $field ) {
							if ( ! empty( $postman_options[ $field ] ) ) {
								$include = true;
								break;
							}
						}
					}
					if ( $include ) {
						$api_keys[ $key ]             = array_combine( $fields, $values );
						$api_keys[ $key ]['provider'] = $key;
						$api_keys[ $key ]['title']    = $this->format_provider_title( $key );
					}
					continue;
				}

				// Check if any values are non-empty before adding to the api_keys array.
				if ( array_filter( $values ) ) {
					$api_keys[ $key ]             = array_filter( array_combine( $fields, $values ) );
					$api_keys[ $key ]['provider'] = $key;
					$api_keys[ $key ]['title']    = $this->format_provider_title( $key );
				}
			}

			return $api_keys;
		}

		/**
		 * Pulls OAuth token data from global options into `api_keys` for every provider that
		 * has tokens stored outside `postman_options`, even when that mailer is not the active
		 * `transport_type` (so inactive Gmail / Microsoft / Zoho accounts still migrate).
		 *
		 * @param array  $api_keys               Map keyed by provider slug (by reference).
		 * @param array  $postman_options        Legacy flat options snapshot.
		 * @param string $current_transport_type Active transport slug.
		 */
		private function ensure_oauth_connections_exist( array &$api_keys, array $postman_options = array(), $current_transport_type = '' ) {
			$gmail_tokens = get_option( 'postman_auth_token', array() );
			if (
				$this->legacy_oauth_provider_was_configured( 'gmail_api', $postman_options, $current_transport_type, $api_keys )
				&& is_array( $gmail_tokens )
				&& ( ! empty( $gmail_tokens['access_token'] ) || ! empty( $gmail_tokens['refresh_token'] ) )
			) {
				if ( ! isset( $api_keys['gmail_api'] ) ) {
					$api_keys['gmail_api'] = array(
						'provider' => 'gmail_api',
						'title'    => $this->format_provider_title( 'gmail_api' ),
					);
				}
				foreach ( $gmail_tokens as $token_key => $token_value ) {
					if ( null !== $token_value && '' !== (string) $token_value ) {
						$api_keys['gmail_api'][ $token_key ] = $token_value;
					}
				}
			}

			$office365 = get_option( 'postman_office365_oauth', array() );
			if (
				$this->legacy_oauth_provider_was_configured( 'office365_api', $postman_options, $current_transport_type, $api_keys )
				&& is_array( $office365 )
				&& ( ! empty( $office365['access_token'] ) || ! empty( $office365['refresh_token'] ) )
			) {
				if ( ! isset( $api_keys['office365_api'] ) ) {
					$api_keys['office365_api'] = array(
						'provider' => 'office365_api',
						'title'    => $this->format_provider_title( 'office365_api' ),
					);
				}
				foreach ( $office365 as $key => $value ) {
					if ( null === $value || ! is_scalar( $value ) || '' === (string) $value ) {
						continue;
					}
					$api_keys['office365_api'][ (string) $key ] = $value;
				}
			}

			// Pro Zoho extension (`PostSMTP_ZohoMail::OAUTH_OPTIONS`).
			$zoho = get_option( 'postman_zohomail_oauth', array() );
			if (
				$this->legacy_oauth_provider_was_configured( 'zohomail_api', $postman_options, $current_transport_type, $api_keys )
				&& is_array( $zoho )
				&& ( ! empty( $zoho['access_token'] ) || ! empty( $zoho['refresh_token'] ) )
			) {
				if ( ! isset( $api_keys['zohomail_api'] ) ) {
					$api_keys['zohomail_api'] = array(
						'provider' => 'zohomail_api',
						'title'    => $this->format_provider_title( 'zohomail_api' ),
					);
				}
				foreach ( $zoho as $key => $value ) {
					if ( null === $value || ! is_scalar( $value ) || '' === (string) $value ) {
						continue;
					}
					$api_keys['zohomail_api'][ $key ] = $value;
				}
			}
		}

		/**
		 * Ensures the active transport exists in the gathered API map when credentials live
		 * only in `postman_options` (OAuth app id/secret or Microsoft app password). Global
		 * OAuth tokens are merged separately in `ensure_oauth_connections_exist()`.
		 *
		 * @param array  $api_keys               API map keyed by provider (by reference).
		 * @param string $current_transport_type Active transport slug from options.
		 * @param array  $postman_options        Raw `postman_options` array.
		 */
		private function ensure_primary_transport_api_keys( array &$api_keys, $current_transport_type, array $postman_options ) {

			if ( 'gmail_api' === $current_transport_type ) {
				$gmail_tokens = get_option( 'postman_auth_token', array() );
				$has_tokens   = is_array( $gmail_tokens ) && (
					! empty( $gmail_tokens['access_token'] ) || ! empty( $gmail_tokens['refresh_token'] )
				);
				$has_oauth_app = ! empty( $postman_options['oauth_client_id'] ) || ! empty( $postman_options['oauth_client_secret'] );

				if ( ! isset( $api_keys['gmail_api'] ) && ( $has_oauth_app || $has_tokens ) ) {
					$api_keys['gmail_api'] = array(
						'provider' => 'gmail_api',
						'title'    => $this->format_provider_title( 'gmail_api' ),
					);
				}

				if ( isset( $api_keys['gmail_api'] ) ) {
					if ( array_key_exists( 'oauth_client_id', $postman_options ) && ! array_key_exists( 'oauth_client_id', $api_keys['gmail_api'] ) ) {
						$api_keys['gmail_api']['oauth_client_id'] = sanitize_text_field( (string) $postman_options['oauth_client_id'] );
					}
					if ( array_key_exists( 'oauth_client_secret', $postman_options ) && ! array_key_exists( 'oauth_client_secret', $api_keys['gmail_api'] ) ) {
						$api_keys['gmail_api']['oauth_client_secret'] = Postman_Connection_Resolver::decode_stored_option_secret(
							$postman_options['oauth_client_secret']
						);
					}
				}
			}

			if ( 'office365_api' === $current_transport_type ) {
				$oauth     = get_option( 'postman_office365_oauth', array() );
				$has_app   = ! empty( $postman_options['office365_app_id'] ) || ! empty( $postman_options['office365_app_password'] );
				$has_oauth = is_array( $oauth ) && (
					! empty( $oauth['access_token'] ) || ! empty( $oauth['refresh_token'] )
				);

				if ( ! isset( $api_keys['office365_api'] ) && ( $has_app || $has_oauth ) ) {
					$api_keys['office365_api'] = array(
						'provider' => 'office365_api',
						'title'    => $this->format_provider_title( 'office365_api' ),
					);
				}
			}

			$http_api_map = $this->get_http_api_legacy_credential_map();
			if ( isset( $http_api_map[ $current_transport_type ] ) ) {
				$has_flat_credentials = false;
				foreach ( $http_api_map[ $current_transport_type ]['fields'] as $pair ) {
					if ( ! empty( $postman_options[ $pair[0] ] ) ) {
						$has_flat_credentials = true;
						break;
					}
				}
				if ( ! isset( $api_keys[ $current_transport_type ] ) && $has_flat_credentials ) {
					$api_keys[ $current_transport_type ] = array(
						'provider' => $current_transport_type,
						'title'    => $this->format_provider_title( $current_transport_type ),
					);
				}
				if ( isset( $api_keys[ $current_transport_type ] ) ) {
					foreach ( $http_api_map[ $current_transport_type ]['fields'] as $pair ) {
						$field = $pair[0];
						if ( ! empty( $postman_options[ $field ] ) && empty( $api_keys[ $current_transport_type ][ $field ] ) ) {
							$api_keys[ $current_transport_type ][ $field ] = sanitize_text_field( (string) $postman_options[ $field ] );
						}
					}
				}
			}

			$this->supplement_api_keys_from_legacy_getters( $api_keys, $current_transport_type, $postman_options );
		}

		/**
		 * Office 365 One-Click expects `timestamp` on the connection row (wizard sets it on save).
		 * Legacy OAuth lived in `postman_office365_oauth` with `token_expires` only — copy both after migration.
		 *
		 * @param array $connection    Connection row (by reference).
		 * @param array $postman_options Legacy flat options snapshot.
		 */
		private function finalize_office365_api_connection_row( array &$connection, array $postman_options = array() ) {
			if ( empty( $connection['provider'] ) ) {
				$connection['provider'] = 'office365_api';
			} elseif ( 'office365_api' !== $connection['provider'] ) {
				return;
			}

			$oauth = get_option( 'postman_office365_oauth', array() );
			if ( is_array( $oauth ) ) {
				foreach ( $oauth as $key => $value ) {
					if ( null === $value || ! is_scalar( $value ) || '' === (string) $value ) {
						continue;
					}
					$field = (string) $key;
					if ( ! isset( $connection[ $field ] ) || '' === (string) $connection[ $field ] ) {
						$connection[ $field ] = $value;
					}
				}
			}

			$expires = isset( $connection['token_expires'] ) ? absint( $connection['token_expires'] ) : 0;
			if ( $expires > 0 ) {
				$connection['timestamp'] = $expires;
			}

			if ( empty( $connection['sender_email'] ) && ! empty( $connection['user_email'] ) ) {
				$connection['sender_email'] = sanitize_email( (string) $connection['user_email'] );
			}

			$has_manual_app = ! empty( $connection['office365_app_id'] ) || ! empty( $connection['office365_app_password'] );
			if ( ! $has_manual_app ) {
				$pro_options = get_option( 'post_smtp_pro', array() );
				$extensions  = isset( $pro_options['extensions'] ) && is_array( $pro_options['extensions'] )
					? $pro_options['extensions']
					: array();
				if ( in_array( 'microsoft-one-click', $extensions, true ) && empty( $connection['provider_name'] ) ) {
					$connection['provider_name'] = 'office_one_click';
				}
			}

			$this->normalize_office365_revamp_token_fields( $connection );

			if ( $has_manual_app && empty( $connection['office365_connect_tab'] ) ) {
				$connection['office365_connect_tab'] = 'manual';
			}
		}

		/**
		 * Map legacy wizard OAuth field names onto revamp per-connection keys.
		 *
		 * @param array<string,mixed> $connection Connection row (by reference).
		 */
		private function normalize_office365_revamp_token_fields( array &$connection ) {
			$map = array(
				'access_token'  => 'office365_access_token',
				'refresh_token' => 'office365_refresh_token',
				'token_expires' => 'office365_token_expires',
				'user_email'    => 'office365_oauth_user_email',
			);

			foreach ( $map as $legacy_key => $revamp_key ) {
				if ( isset( $connection[ $revamp_key ] ) && '' !== (string) $connection[ $revamp_key ] ) {
					continue;
				}
				if ( ! isset( $connection[ $legacy_key ] ) || '' === (string) $connection[ $legacy_key ] ) {
					continue;
				}
				$connection[ $revamp_key ] = $connection[ $legacy_key ];
			}
		}

		/**
		 * Builds `postman_connections[0]` from the active transport entry in `$api_keys`.
		 *
		 * @param array  $mail_connections     Built connections (by reference).
		 * @param array  $postman_options      Options snapshot (by reference).
		 * @param array  $api_keys             Provider map from migration gather step.
		 * @param string $transport_type       Active transport slug.
		 * @param array  $sender_details       Sender fields for the primary row.
		 */
		private function assign_primary_mail_connection( array &$mail_connections, array &$postman_options, array $api_keys, $transport_type, array $sender_details ) {
			if ( ! isset( $api_keys[ $transport_type ] ) || ! is_array( $api_keys[ $transport_type ] ) ) {
				return;
			}

			$row             = $api_keys[ $transport_type ];
			$credential_row  = $row;
			$credential_row['provider'] = $transport_type;

			if ( ! $this->saved_connection_row_has_credentials( $credential_row ) ) {
				return;
			}

			$postman_options['primary_connection'] = 0;
			$mail_connections[0]                   = array_merge(
				$row,
				array_filter( $sender_details )
			);
		}

		/**
		 * Moves the active transport row to index 0 when it was appended at a higher index.
		 *
		 * @param array  $mail_connections Built connections (by reference).
		 * @param string $transport_type   Active transport slug.
		 */
		private function ensure_connection_zero_is_primary( array &$mail_connections, $transport_type ) {
			if ( '' === (string) $transport_type || 'default' === $transport_type ) {
				return;
			}

			if ( isset( $mail_connections[0] ) && is_array( $mail_connections[0] ) && ( $mail_connections[0]['provider'] ?? '' ) === $transport_type ) {
				return;
			}

			$primary = null;
			$others  = array();

			foreach ( $mail_connections as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( ( $row['provider'] ?? '' ) === $transport_type ) {
					if ( null === $primary ) {
						$primary = $row;
						continue;
					}
				}
				$others[] = $row;
			}

			if ( null !== $primary ) {
				$mail_connections = array_merge( array( $primary ), $others );
			}
		}

		/**
		 * Whether `store_email_settings()` may strip flat credentials from `postman_options`.
		 *
		 * @param array  $primary_connection Connection row at index 0.
		 * @param string $transport_type     Active transport slug from options.
		 * @return bool
		 */
		private function migration_primary_connection_is_usable( array $primary_connection, $transport_type ) {
			if ( array() === $primary_connection ) {
				return false;
			}

			$check = $primary_connection;
			if ( '' !== (string) $transport_type && 'default' !== $transport_type && empty( $check['provider'] ) ) {
				$check['provider'] = $transport_type;
			}

			return $this->saved_connection_row_has_credentials( $check );
		}

		/**
		 * Copies plaintext credential fields from the pre-migration `postman_connections`
		 * row for the active transport (when present).
		 *
		 * @param array  $api_keys               API map keyed by provider (by reference).
		 * @param string $current_transport_type Active transport slug.
		 * @param array  $postman_options        Options before this migration run (may include `primary_connection`).
		 * @param array  $existing_connections   Pre-migration `postman_connections` snapshot (same source as append step).
		 */
		private function hydrate_api_keys_from_saved_connections( array &$api_keys, $current_transport_type, array $postman_options, ?array $existing_connections = null ) {
			$fields = $this->get_connection_hydration_fields( $current_transport_type );
			if ( empty( $fields ) ) {
				return;
			}

			$existing = null !== $existing_connections && is_array( $existing_connections )
				? $existing_connections
				: (array) get_option( 'postman_connections', array() );
			if ( ! is_array( $existing ) || array() === $existing ) {
				return;
			}

			$row = $this->pick_saved_connection_row_for_transport( $existing, $current_transport_type, $postman_options );
			if ( ! is_array( $row ) ) {
				return;
			}

			$has_payload = false;
			foreach ( $fields as $field ) {
				if ( isset( $row[ $field ] ) && '' !== (string) $row[ $field ] ) {
					$has_payload = true;
					break;
				}
			}
			if ( ! $has_payload ) {
				return;
			}

			if ( ! isset( $api_keys[ $current_transport_type ] ) ) {
				$api_keys[ $current_transport_type ] = array(
					'provider' => $current_transport_type,
					'title'    => $this->format_provider_title( $current_transport_type ),
				);
			}

			foreach ( $fields as $field ) {
				if ( isset( $row[ $field ] ) && '' !== (string) $row[ $field ] ) {
					$api_keys[ $current_transport_type ][ $field ] = $row[ $field ];
				}
			}
		}

		/**
		 * @param array  $existing        Current `postman_connections` option.
		 * @param string $transport_type  Provider slug to match.
		 * @param array  $postman_options Options snapshot (uses `primary_connection` when set).
		 * @return array|null
		 */
		private function pick_saved_connection_row_for_transport( array $existing, $transport_type, array $postman_options ) {
			$primary_idx = isset( $postman_options['primary_connection'] ) ? $postman_options['primary_connection'] : null;
			if ( null !== $primary_idx && '' !== (string) $primary_idx && isset( $existing[ $primary_idx ] ) ) {
				$candidate = $existing[ $primary_idx ];
				if ( is_array( $candidate ) && ( $candidate['provider'] ?? '' ) === $transport_type ) {
					return $candidate;
				}
			}
			foreach ( $existing as $candidate ) {
				if ( is_array( $candidate ) && ( $candidate['provider'] ?? '' ) === $transport_type ) {
					return $candidate;
				}
			}
			return null;
		}

		/**
		 * Fields stored as plaintext on wizard-built connection rows (safe to overlay after option decode).
		 *
		 * @param string $transport_type Transport slug.
		 * @return string[]
		 */
		private function get_connection_hydration_fields( $transport_type ) {
			switch ( $transport_type ) {
				case 'gmail_api':
					return array(
						'oauth_client_id',
						'oauth_client_secret',
						'access_token',
						'refresh_token',
						'auth_token_expires',
						'token_expires',
						'user_email',
						'account_key',
						'provider_name',
						'timestamp',
					);
				case 'office365_api':
					return array(
						'office365_app_id',
						'office365_app_password',
						'access_token',
						'refresh_token',
						'token_expires',
						'user_email',
						'provider_name',
						'timestamp',
					);
				case 'zohomail_api':
					return array(
						'zohomail_client_id',
						'zohomail_client_secret',
						'zohomail_region',
						'access_token',
						'refresh_token',
						'token_expires',
						'user_email',
						'provider_name',
						'timestamp',
					);
				case 'mailtrap_api':
					return array( 'mailtrap_api_key' );
				case 'maileroo_api':
					return array( 'maileroo_api_key' );
				case 'resend_api':
					return array( 'resend_api_key' );
				case 'sweego_api':
					return array( 'sweego_api_key' );
				case 'mailersend_api':
					return array( 'mailersend_api_key' );
				case 'emailit_api':
					return array( 'emailit_api_key' );
				case 'mandrill':
					return array( 'mandrill_api_key' );
				case 'sendgrid_api':
					return array( 'sendgrid_api_key' );
				case 'sendinblue_api':
					return array( 'sendinblue_api_key' );
				case 'postmark_api':
					return array( 'postmark_api_key' );
				case 'sparkpost_api':
					return array( 'sparkpost_api_key' );
				case 'elasticemail_api':
					return array( 'elasticemail_api_key' );
				case 'smtp2go_api':
					return array( 'smtp2go_api_key' );
				case 'mailjet_api':
					return array( 'mailjet_api_key', 'mailjet_secret_key' );
				case 'sendpulse_api':
					return array( 'sendpulse_api_key', 'sendpulse_secret_key' );
				case 'mailgun_api':
					return array( 'mailgun_api_key', 'mailgun_domain_name' );
				default:
					$map = $this->get_http_api_legacy_credential_map();
					if ( isset( $map[ $transport_type ]['fields'] ) ) {
						$fields = array();
						foreach ( $map[ $transport_type ]['fields'] as $pair ) {
							$fields[] = $pair[0];
						}
						return $fields;
					}
					return array();
			}
		}

		/**
		 * Provider slug => credential fields resolved via {@see PostmanOptions} getters (legacy read path).
		 *
		 * @return array<string, array{fields: array<int, array{0: string, 1: string}>}>
		 */
		private function get_http_api_legacy_credential_map() {
			return array(
				'mandrill'         => array(
					'fields' => array(
						array( 'mandrill_api_key', 'getMandrillApiKey' ),
					),
				),
				'sendgrid_api'     => array(
					'fields' => array(
						array( 'sendgrid_api_key', 'getSendGridApiKey' ),
					),
				),
				'sendinblue_api'   => array(
					'fields' => array(
						array( 'sendinblue_api_key', 'getSendinblueApiKey' ),
					),
				),
				'mailjet_api'      => array(
					'fields' => array(
						array( 'mailjet_api_key', 'getMailjetApiKey' ),
						array( 'mailjet_secret_key', 'getMailjetSecretKey' ),
					),
				),
				'sendpulse_api'    => array(
					'fields' => array(
						array( 'sendpulse_api_key', 'getSendpulseApiKey' ),
						array( 'sendpulse_secret_key', 'getSendpulseSecretKey' ),
					),
				),
				'postmark_api'     => array(
					'fields' => array(
						array( 'postmark_api_key', 'getPostmarkApiKey' ),
					),
				),
				'sparkpost_api'    => array(
					'fields' => array(
						array( 'sparkpost_api_key', 'getSparkPostApiKey' ),
					),
				),
				'mailgun_api'      => array(
					'fields' => array(
						array( 'mailgun_api_key', 'getMailgunApiKey' ),
						array( 'mailgun_domain_name', 'getMailgunDomainName' ),
					),
				),
				'elasticemail_api' => array(
					'fields' => array(
						array( 'elasticemail_api_key', 'getElasticEmailApiKey' ),
					),
				),
				'smtp2go_api'      => array(
					'fields' => array(
						array( 'smtp2go_api_key', 'getSmtp2GoApiKey' ),
					),
				),
				'mailersend_api'   => array(
					'fields' => array(
						array( 'mailersend_api_key', 'getMailerSendApiKey' ),
					),
				),
				'emailit_api'      => array(
					'fields' => array(
						array( 'emailit_api_key', 'getEmailitApiKey' ),
					),
				),
				'resend_api'       => array(
					'fields' => array(
						array( 'resend_api_key', 'getResendApiKey' ),
					),
				),
				'maileroo_api'     => array(
					'fields' => array(
						array( 'maileroo_api_key', 'getMailerooApiKey' ),
					),
				),
				'mailtrap_api'     => array(
					'fields' => array(
						array( 'mailtrap_api_key', 'getMailtrapApiKey' ),
					),
				),
				'sweego_api'       => array(
					'fields' => array(
						array( 'sweego_api_key', 'getSweegoApiKey' ),
					),
				),
			);
		}

		/**
		 * Overlays plaintext API secrets from legacy getters (avoids corrupting Maileroo-style keys during base64 unwrap).
		 *
		 * @param array  $api_keys            Provider map (by reference).
		 * @param string $preferred_transport Active transport slug; when set, that provider is always attempted first.
		 * @param array  $postman_options     Legacy flat options snapshot for getter fallback.
		 */
		private function supplement_api_keys_from_legacy_getters( array &$api_keys, $preferred_transport = '', array $postman_options = array() ) {
			$options_instance = class_exists( 'PostmanOptions' ) ? PostmanOptions::getInstance() : null;
			$map              = $this->get_http_api_legacy_credential_map();
			$order            = array_keys( $map );

			if ( '' !== (string) $preferred_transport && isset( $map[ $preferred_transport ] ) ) {
				$order = array_merge(
					array( $preferred_transport ),
					array_diff( $order, array( $preferred_transport ) )
				);
			}

			foreach ( $order as $provider ) {
				if ( ! isset( $map[ $provider ] ) ) {
					continue;
				}

				$resolved = array();
				foreach ( $map[ $provider ]['fields'] as $pair ) {
					$field  = $pair[0];
					$getter = $pair[1];
					$value  = null;

					if ( null !== $options_instance && method_exists( $options_instance, $getter ) ) {
						$value = $options_instance->$getter();
					}
					if ( ( null === $value || '' === trim( (string) $value ) ) && ! empty( $postman_options[ $field ] ) ) {
						$value = $this->resolve_migration_http_api_secret( $postman_options[ $field ] );
					}
					if ( null !== $value && '' !== trim( (string) $value ) ) {
						$resolved[ $field ] = trim( (string) $value );
					}
				}

				if ( array() === $resolved ) {
					continue;
				}

				if ( ! isset( $api_keys[ $provider ] ) ) {
					$api_keys[ $provider ] = array(
						'provider' => $provider,
						'title'    => $this->format_provider_title( $provider ),
					);
				}

				foreach ( $resolved as $field => $value ) {
					$api_keys[ $provider ][ $field ] = $value;
				}
			}
		}

		/**
		 * Safe read for HTTP API secrets during migration (single base64 layer, then chain decode).
		 *
		 * @param mixed $stored Raw option value.
		 * @return string
		 */
		private function resolve_migration_http_api_secret( $stored ) {
			if ( null === $stored || '' === (string) $stored ) {
				return '';
			}

			$plain = trim( (string) $stored );
			$once  = base64_decode( $plain, true );
			if ( false !== $once && $this->migration_http_api_secret_is_plausible( $once ) ) {
				return trim( (string) $once );
			}

			$from_chain = Postman_Connection_Resolver::decode_stored_option_secret( $stored );
			if ( $this->migration_http_api_secret_is_plausible( $from_chain ) ) {
				return trim( (string) $from_chain );
			}

			if ( $this->migration_http_api_secret_is_plausible( $plain ) ) {
				return $plain;
			}

			return trim( (string) $from_chain );
		}

		/**
		 * @param mixed $key Candidate secret.
		 * @return bool
		 */
		private function migration_http_api_secret_is_plausible( $key ) {
			$key = trim( (string) $key );
			if ( '' === $key || strlen( $key ) > 2048 ) {
				return false;
			}

			return (bool) preg_match( '/\A[\x20-\x7E]+\z/', $key );
		}

		/**
		 * Resolves the active transport when legacy installs still have `default` or an empty slug.
		 *
		 * @param array  $postman_options           Legacy flat options.
		 * @param array  $legacy_connections_snapshot Pre-migration connections option.
		 * @param string $stored_transport_type     Value from `postman_options['transport_type']`.
		 * @return string
		 */
		private function infer_current_transport_type( array $postman_options, array $legacy_connections_snapshot, $stored_transport_type ) {
			$stored = (string) $stored_transport_type;
			if ( '' !== $stored && 'default' !== $stored ) {
				return $stored;
			}

			$oauth_slugs = array( 'gmail_api', 'office365_api', 'zohomail_api' );
			$primary_idx = isset( $postman_options['primary_connection'] ) ? $postman_options['primary_connection'] : 0;
			if ( null === $primary_idx || '' === (string) $primary_idx ) {
				$primary_idx = 0;
			}

			if ( isset( $legacy_connections_snapshot[ $primary_idx ] ) && is_array( $legacy_connections_snapshot[ $primary_idx ] ) ) {
				$cand = $legacy_connections_snapshot[ $primary_idx ];
				if ( $this->saved_connection_row_has_credentials( $cand ) && ! empty( $cand['provider'] ) ) {
					return (string) $cand['provider'];
				}
			}

			foreach ( $legacy_connections_snapshot as $cand ) {
				if ( ! is_array( $cand ) || empty( $cand['provider'] ) ) {
					continue;
				}
				if ( $this->saved_connection_row_has_credentials( $cand ) ) {
					return (string) $cand['provider'];
				}
			}

			if ( class_exists( 'PostmanOptions' ) ) {
				$options_instance = PostmanOptions::getInstance();
				foreach ( $this->get_http_api_legacy_credential_map() as $provider => $config ) {
					foreach ( $config['fields'] as $pair ) {
						$getter = $pair[1];
						if ( ! method_exists( $options_instance, $getter ) ) {
							continue;
						}
						$value = $options_instance->$getter();
						if ( null !== $value && '' !== trim( (string) $value ) ) {
							return $provider;
						}
					}
				}
			}

			$flat_key_map = array(
				'maileroo_api_key'     => 'maileroo_api',
				'mailtrap_api_key'     => 'mailtrap_api',
				'mandrill_api_key'     => 'mandrill',
				'sendgrid_api_key'     => 'sendgrid_api',
				'sendinblue_api_key'   => 'sendinblue_api',
				'sendpulse_api_key'    => 'sendpulse_api',
				'sendpulse_secret_key' => 'sendpulse_api',
				'mailjet_api_key'      => 'mailjet_api',
				'mailjet_secret_key'   => 'mailjet_api',
				'postmark_api_key'     => 'postmark_api',
				'resend_api_key'       => 'resend_api',
				'sweego_api_key'       => 'sweego_api',
				'mailersend_api_key'   => 'mailersend_api',
				'emailit_api_key'      => 'emailit_api',
				'elasticemail_api_key' => 'elasticemail_api',
				'smtp2go_api_key'      => 'smtp2go_api',
				'sparkpost_api_key'    => 'sparkpost_api',
				'mailgun_api_key'      => 'mailgun_api',
				'hostname'             => 'smtp',
			);
			foreach ( $flat_key_map as $option_key => $provider ) {
				if ( ! empty( $postman_options[ $option_key ] ) ) {
					return $provider;
				}
			}

			return 'default' === $stored || '' === $stored ? 'default' : $stored;
		}

		/**
		 * Updates the 'postman_db_version' from 1.0.1 to 1.0.2 if necessary.
		 *
		 * @since 3.0.1
		 * @version 1.0.0
		 */
		private function update_db_version() {
			// Get the current DB version.
			$current_db_version = get_option( 'postman_db_version', '1.0.1' ); // Fallback to 1.0.0 if not set.

			// Only update if the current version is 1.0.1.
			if ( $current_db_version === '1.0.1' ) {
				update_option( 'postman_db_version', POST_SMTP_DB_VERSION );
			}
		}

		/**
		 * Deletes email settings keys from postman_options and stores them in transients for 2 days.
		 *
		 * @since 3.0.1
		 * @version 1.0.0
		 */
		private function store_email_settings() {
			// Get the 'postman_options' array from the database.
			$postman_options = get_option( 'postman_options', array() );

			// Get the 'postman_connections' array and retrieve the primary connection.
			$mail_connections   = get_option( 'postman_connections', array() );
			$primary_connection = isset( $mail_connections[0] ) && is_array( $mail_connections[0] ) ? $mail_connections[0] : array();
			$transport_type     = isset( $postman_options['transport_type'] ) ? (string) $postman_options['transport_type'] : '';

			// Never strip flat credentials when migration failed to build a usable primary row.
			if ( ! $this->migration_primary_connection_is_usable( $primary_connection, $transport_type ) ) {
				return;
			}

			/*
			 * Back up legacy options for restore. Office 365 app id/secret are stored plaintext in
			 * legacy `postman_options`; unwrap any accidental multi-base64 layers in the snapshot.
			 */
			$legacy_restore_snapshot = $postman_options;
			Postman_Connection_Resolver::prepare_postman_options_for_legacy_restore( $legacy_restore_snapshot );
			$this->set_expiring_option( 'deleted_email_settings', $legacy_restore_snapshot, $this->recover_settings );

			// Define all keys to be deleted from postman_options.
			$email_keys = array(
				'enc_type', 'hostname', 'port', 'envelope_sender',
				'basic_auth_username', 'basic_auth_password',
				'fallback_smtp_security', 'fallback_smtp_hostname',
				'fallback_smtp_port', 'fallback_smtp_use_auth', 'fallback_from_email',
				'fallback_smtp_username', 'fallback_smtp_password',
				'mandrill_api_key', 'sendgrid_api_key', 'sendinblue_api_key',
				'mailjet_api_key', 'mailjet_secret_key',
				'mailersend_api_key', 'sendpulse_api_key', 'sendpulse_secret_key',
				'postmark_api_key', 'sparkpost_api_key', 'mailgun_api_key',
				'mailgun_domain_name', 'elasticemail_api_key', 'smtp2go_api_key',
				'oauth_client_id', 'oauth_client_secret','emailit_api_key',
				'resend_api_key','maileroo_api_key', 'mailtrap_api_key', 'sweego_api_key',
				'office365_app_id', 'office365_app_password',
				'zohomail_client_id', 'zohomail_client_secret', 'zohomail_region',
				'ses_access_key_id', 'ses_secret_access_key', 'ses_region',
			);

			// Loop through the defined email keys.
			foreach ( $email_keys as $key ) {
				if ( array_key_exists( $key, $postman_options ) ) {
					// Remove the key from postman_options.
					unset( $postman_options[ $key ] );
				}
			}

			// If there is a primary connection, overwrite the values in $postman_options.
			if ( ! empty( $primary_connection ) ) {
				foreach ( $primary_connection as $key => $value ) {
					$postman_options[ $key ] = $value;
				}
			}

			Postman_Connection_Resolver::repair_postman_options_secret_encoding( $postman_options );

			// Update the postman_options in the database.
			update_option( 'postman_options', $postman_options );
		}

		/**
		 * Restores the email settings from the transient.
		 *
		 * @since 3.0.1
		 * @version 1.0.0
		 */
		public function restore_email_settings() {

			if (
				! isset( $_POST['security'] )
				|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'ps-migrate-fallback-db' )
			) {
				wp_die( esc_html__( 'Security check failed.', 'post-smtp' ) );
			}

			$deleted_email_settings = $this->get_expiring_option( 'deleted_email_settings' );

			if ( false !== $deleted_email_settings ) {
				if ( is_array( $deleted_email_settings ) ) {
					Postman_Connection_Resolver::prepare_postman_options_for_legacy_restore( $deleted_email_settings );
				}
				// Save the restored settings
				update_option( 'postman_options', $deleted_email_settings );

				// Clear fallback connections (if needed)
				delete_option( 'postman_connections' );
				delete_option( 'deleted_email_settings' );
				update_option( 'postman_db_version', '1.0.1' );

				// Redirect with success notice
				wp_safe_redirect( admin_url( 'admin.php?page=postman&settings_restored=1' ) );
				exit;
			}

		}

		/**
		 * Format provider name to title case, removing underscores and 'api'.
		 *
		 * @param string $key The provider key.
		 * @return string The formatted provider name.
		 *
		 * @since 3.0.1
		 * @version 1.0.0
		 */
		private function format_provider_title( $key ) {
			// Remove 'api' from the key and replace underscores with spaces.
			$formatted = str_replace( array( 'api', '_' ), '', $key );

			// Convert the formatted string to title case.
			return ucwords( $formatted );
		}
		
		
		/**
		 * Custom function to mimic transient with options and expiration.
		 */
		private function get_expiring_option( $option_name ) {
			$value = get_option( $option_name );
			
			if ( empty( $value ) || ! is_array( $value ) ) {
				return false;
			}

			// Check if expired.
			if ( isset( $value['expires'] ) && time() > $value['expires'] ) {
				delete_option( $option_name );
				return false;
			}

			return isset( $value['data'] ) ? $value['data'] : false;
		}

		/**
		 * Set an option with expiration (replacement for set_transient).
		 */
		private function set_expiring_option( $option_name, $data, $expiration ) {
			
			$option_value = array(
				'data'    => $data,
				'expires' => time() + $expiration,
			);

			update_option( $option_name, $option_value );
		}

		/**
		 * Check if fallback update is allowed based on Pro version requirements
		 * 
		 * @since 3.0.1
		 * @version 1.0.0
		 * @return bool True if update is allowed, false otherwise
		 */
		private function can_update_fallback() {
			if ( class_exists( '\PostSMTP\Rollout\ProMigrationGate' ) ) {
				return \PostSMTP\Rollout\ProMigrationGate::allowsMigration();
			}

			return true;
		}

		/**
		 * Get Pro version error message if any
		 * 
		 * @since 3.0.1
		 * @version 1.0.0
		 * @return string|null Error message or null if no error
		 */
		private function get_pro_version_error() {
			if ( class_exists( '\PostSMTP\Rollout\ProMigrationGate' ) ) {
				return \PostSMTP\Rollout\ProMigrationGate::getBlockingMessage();
			}

			return null;
		}
	}

	new PostmanFallbackMigration();

endif;
