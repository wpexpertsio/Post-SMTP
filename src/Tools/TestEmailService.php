<?php
/**
 * Send Test Email tool (Tools module).
 *
 * @package PostSMTP\Tools
 */

namespace PostSMTP\Tools;

use PostSMTP\Connections\ConnectionLegacySendBridge;
use PostSMTP\Connections\ConnectionService;
use PostSMTP\Connections\GmailConnectionTokens;
use PostSMTP\Connections\MailerCatalog;
use PostSMTP\Pro\Connections\Office365ConnectionTokens;
use PostSMTP\Kernel\Data\ConnectionRepositoryFactory;
use PostSMTP\Kernel\Data\SecretCodec;
use PostSMTP\Kernel\Providers\ProviderRegistry;
use PostSMTP\Mail\Modern\EmailLog\Events;
use PostSMTP\Mail\Modern\Envelope\EnvelopeFactory;
use PostSMTP\Mail\Modern\Legacy\RevampLegacyPostmanSend;
use PostSMTP\Rollout\CohortResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TestEmailService {

	/**
	 * @return array<string,mixed>
	 */
	public function getBootstrap(): array {
		$connections = $this->listTestableConnections();
		$primary_id  = 0;

		if ( ! ConnectionRepositoryFactory::isLegacyMode() ) {
			$repo       = ConnectionRepositoryFactory::make();
			$options    = $repo->getOptions();
			$primary_id = (int) ( $options['selected_primary'] ?? $options['primary_connection'] ?? 0 );
		}

		$has_usable = false;
		foreach ( $connections as $row ) {
			if ( ! empty( $row['is_usable'] ) ) {
				$has_usable = true;
				break;
			}
		}

		$user              = wp_get_current_user();
		$global_recipients = $this->getGeneralForcedCcBcc();

		return array(
			'connections'           => $connections,
			'default_connection_id' => $primary_id,
			'has_usable_connection' => $has_usable,
			'defaults'              => array(
				'subject' => TestEmailMessageBuilder::defaultSubject(),
			),
			'global_recipients'     => $global_recipients,
			'copy'                  => array(
				'success' => __( 'Test email sent successfully. Check your recipient inbox.', 'post-smtp' ),
			),
			'links'                 => array(
				'connections'       => admin_url( 'admin.php?page=postman#/connections' ),
				'general_settings'  => admin_url( 'admin.php?page=postman#/settings/general' ),
				'docs'              => 'https://postmansmtp.com/documentation/',
			),
			'current_user_email'         => $user instanceof \WP_User ? sanitize_email( (string) $user->user_email ) : '',
			'disable_email_validation'   => TestRecipientValidation::isPluginValidationDisabled(),
		);
	}

	/**
	 * @param array<string,mixed> $payload Request body.
	 * @return array{success:bool,message:string,transcript?:string,time_ms?:int}
	 */
	public function send( array $payload ): array {
		$connection_id = isset( $payload['connection_id'] ) ? (int) $payload['connection_id'] : 0;
		$recipient_raw = (string) ( $payload['recipient'] ?? $payload['email'] ?? '' );
		$recipient_check = TestRecipientValidation::validateSingle( $recipient_raw );
		$recipient       = $recipient_check['recipient'];
		$subject         = trim( (string) ( $payload['subject'] ?? '' ) );
		$message         = (string) ( $payload['message'] ?? '' );

		if ( ! $recipient_check['valid'] ) {
			return array(
				'success' => false,
				'message' => $recipient_check['message'] ?? __( 'Enter a valid recipient email address.', 'post-smtp' ),
			);
		}

		if ( '' === $subject ) {
			return array(
				'success' => false,
				'message' => __( 'Subject cannot be empty.', 'post-smtp' ),
			);
		}

		$connection = $this->resolveConnection( $connection_id );
		if ( empty( $connection ) ) {
			return array(
				'success' => false,
				'message' => __( 'Select a configured connection before sending a test email.', 'post-smtp' ),
			);
		}

		$validate = $this->validateConnectionRow( $connection );
		if ( ! $validate['success'] ) {
			return $validate;
		}

		$forced  = $this->getGeneralForcedCcBcc();
		$cc_raw  = $forced['forced_cc'];
		$bcc_raw = $forced['forced_bcc'];

		$cc_list = $this->sanitizeOptionalRecipientList( $cc_raw );
		if ( is_wp_error( $cc_list ) ) {
			return array(
				'success' => false,
				'message' => $cc_list->get_error_message(),
			);
		}

		$bcc_list = $this->sanitizeOptionalRecipientList( $bcc_raw );
		if ( is_wp_error( $bcc_list ) ) {
			return array(
				'success' => false,
				'message' => $bcc_list->get_error_message(),
			);
		}

		$header = 'Content-Type: text/html; charset=UTF-8';
		$body   = TestEmailMessageBuilder::buildHtmlEmail( $message );

		$skip_fallback = static function () {
			return true;
		};
		$test_mode = static function () {
			return true;
		};
		$block_revamp_fallback = static function ( $try_fallback ) {
			return false;
		};

		add_filter( 'post_smtp_test_email_skip_fallback', $skip_fallback );
		add_filter( 'postman_test_email', $test_mode );
		add_filter( 'post_smtp_should_try_fallback', $block_revamp_fallback );

		if ( class_exists( 'Postman_Connection_Resolver' ) && ! empty( \Postman_Connection_Resolver::get_connections() ) ) {
			set_transient( \Postman_Connection_Resolver::ROUTE_TRANSIENT, $connection_id, 120 );
			if ( class_exists( ConnectionLegacySendBridge::class ) ) {
				$route_row = \Postman_Connection_Resolver::get_connection( $connection_id );
				if ( ! empty( $route_row ) ) {
					ConnectionLegacySendBridge::apply_runtime_patch_for_connection( $route_row, false );
				}
			}
		}

		$provider = (string) ( $connection['provider'] ?? $connection['transport_type'] ?? '' );

		$email_args = apply_filters(
			'postman_test_email_args',
			array(
				'email'               => $recipient,
				'subject'             => $subject,
				'message'             => $body,
				'header'              => $header,
				'cc'                  => $cc_list,
				'bcc'                 => $bcc_list,
				'connection_provider' => $provider,
				'connection_id'       => $connection_id,
			)
		);

		$mail_headers = $this->buildTestMailHeaders(
			$email_args['header'] ?? $header,
			(string) ( $email_args['cc'] ?? $cc_list ),
			(string) ( $email_args['bcc'] ?? $bcc_list )
		);

		$wp_mail_failed_message = '';
		$capture_wp_mail_failed = static function ( $error ) use ( &$wp_mail_failed_message ) {
			if ( $error instanceof \WP_Error && '' === $wp_mail_failed_message ) {
				$wp_mail_failed_message = sanitize_text_field( (string) $error->get_error_message() );
			}
		};
		add_action( 'wp_mail_failed', $capture_wp_mail_failed, 10, 1 );

		$captured_log_id = 0;
		$on_log_saved    = static function ( $log_id ) use ( &$captured_log_id ) {
			$log_id = (int) $log_id;
			if ( $log_id > 0 ) {
				$captured_log_id = $log_id;
			}
		};
		add_action( 'post_smtp_after_email_log_saved', $on_log_saved, 10, 1 );

		$success = wp_mail(
			(string) ( $email_args['email'] ?? $recipient ),
			(string) ( $email_args['subject'] ?? $subject ),
			(string) ( $email_args['message'] ?? $body ),
			$mail_headers
		);

		remove_action( 'post_smtp_after_email_log_saved', $on_log_saved, 10 );
		remove_action( 'wp_mail_failed', $capture_wp_mail_failed, 10 );
		remove_filter( 'post_smtp_test_email_skip_fallback', $skip_fallback );
		remove_filter( 'postman_test_email', $test_mode );
		remove_filter( 'post_smtp_should_try_fallback', $block_revamp_fallback );

		if ( class_exists( 'Postman_Connection_Resolver' ) ) {
			delete_transient( \Postman_Connection_Resolver::ROUTE_TRANSIENT );
		}

		$result = apply_filters( 'postman_wp_mail_result', null );
		if ( ! is_array( $result ) ) {
			$result = array();
		}
		if ( $captured_log_id > 0 ) {
			$result['email_log_id'] = $captured_log_id;
		}

		if ( $success ) {
			return $this->formatSuccessfulSend( $result );
		}

		$error_message = __( 'The test email could not be sent. Check your connection settings and try again.', 'post-smtp' );
		if ( isset( $result['exception'] ) && $result['exception'] instanceof \Exception ) {
			$error_message = sanitize_text_field( $result['exception']->getMessage() );
		} elseif ( '' !== $wp_mail_failed_message ) {
			$error_message = $wp_mail_failed_message;
		}

		return array(
			'success'    => false,
			'message'    => $error_message,
			'transcript' => isset( $result['transcript'] ) ? (string) $result['transcript'] : '',
		);
	}

	/**
	 * Send a test email using a staged connection row (setup wizard draft).
	 *
	 * @param array<string,mixed> $connection_row Decoded connection row.
	 * @param array<string,mixed> $payload        recipient, subject, message.
	 * @return array{success:bool,message:string,transcript?:string,time_ms?:int}
	 */
	public function sendWithDraftRow( array $connection_row, array $payload ): array {
		$recipient_raw   = (string) ( $payload['recipient'] ?? $payload['email'] ?? '' );
		$recipient_check = TestRecipientValidation::validateSingle( $recipient_raw );
		$recipient       = $recipient_check['recipient'];
		$subject         = trim( (string) ( $payload['subject'] ?? '' ) );
		$message         = (string) ( $payload['message'] ?? '' );

		if ( ! $recipient_check['valid'] ) {
			return array(
				'success' => false,
				'message' => $recipient_check['message'] ?? __( 'Enter a valid recipient email address.', 'post-smtp' ),
			);
		}

		if ( '' === $subject ) {
			return array(
				'success' => false,
				'message' => __( 'Subject cannot be empty.', 'post-smtp' ),
			);
		}

		$row = SecretCodec::decodeConnectionRow( $connection_row );
		$validate = $this->validateConnectionRow( $row );
		if ( ! $validate['success'] ) {
			return $validate;
		}

		$header = 'Content-Type: text/html; charset=UTF-8';
		$body   = TestEmailMessageBuilder::buildHtmlEmail( $message );

		$skip_fallback = static function () {
			return true;
		};
		$test_mode = static function () {
			return true;
		};
		$block_revamp_fallback = static function ( $try_fallback ) {
			return false;
		};

		add_filter( 'post_smtp_test_email_skip_fallback', $skip_fallback );
		add_filter( 'postman_test_email', $test_mode );
		add_filter( 'post_smtp_should_try_fallback', $block_revamp_fallback );

		ConnectionLegacySendBridge::apply_runtime_patch_for_connection( $row, false );
		if ( class_exists( 'Postman_Connection_Resolver' ) ) {
			set_transient( \Postman_Connection_Resolver::ROUTE_TRANSIENT, 0, 120 );
		}

		$provider = (string) ( $row['provider'] ?? $row['transport_type'] ?? '' );

		$email_args = apply_filters(
			'postman_test_email_args',
			array(
				'email'               => $recipient,
				'subject'             => $subject,
				'message'             => $body,
				'header'              => $header,
				'connection_provider' => $provider,
				'connection_id'       => 0,
			)
		);

		$mail_headers = $email_args['header'] ?? $header;
		if ( is_array( $mail_headers ) ) {
			$mail_headers = array_values(
				array_filter(
					array_map( 'trim', $mail_headers ),
					static function ( $line ) {
						return is_string( $line ) && '' !== $line;
					}
				)
			);
		} else {
			$mail_headers = (string) $mail_headers;
		}

		$wp_mail_failed_message = '';
		$capture_wp_mail_failed = static function ( $error ) use ( &$wp_mail_failed_message ) {
			if ( $error instanceof \WP_Error && '' === $wp_mail_failed_message ) {
				$wp_mail_failed_message = sanitize_text_field( (string) $error->get_error_message() );
			}
		};

		$slug            = sanitize_key( $provider );
		$registry        = new ProviderRegistry();
		$has_native      = isset( $registry->all()[ $slug ] );
		$use_revamp      = CohortResolver::usesRevampMailPipeline();
		$failure_default = __( 'The test email could not be sent. Check your connection settings and try again.', 'post-smtp' );

		$wp_atts = array(
			'to'          => (string) ( $email_args['email'] ?? $recipient ),
			'subject'     => (string) ( $email_args['subject'] ?? $subject ),
			'message'     => (string) ( $email_args['message'] ?? $body ),
			'headers'     => $mail_headers,
			'attachments' => array(),
		);

		if ( $use_revamp && $has_native ) {
			do_action( 'post_smtp_revamp_before_provider_send', $row, false, 0 );
			$envelope    = EnvelopeFactory::fromWpMailArgs( $wp_atts );
			try {
				$send_result = $registry->create( $slug )->send(
					$envelope->atts,
					null,
					$row,
					$envelope->processed
				);
			} catch ( \Throwable $exception ) {
				$send_result = array(
					'success'    => false,
					'message'    => $exception->getMessage(),
					'send'       => false,
					'transcript' => $exception->getMessage(),
				);
			}
			if ( empty( $send_result['success'] ) ) {
				Events::dispatchOnFailedAction(
					$envelope->atts,
					$row,
					is_array( $send_result ) ? $send_result : array(),
					$envelope->processed
				);
			}
		} elseif ( $use_revamp ) {
			$send_result = RevampLegacyPostmanSend::send( $wp_atts, $failure_default );
		} else {
			add_action( 'wp_mail_failed', $capture_wp_mail_failed, 10, 1 );

			$legacy_success = wp_mail(
				$wp_atts['to'],
				$wp_atts['subject'],
				$wp_atts['message'],
				$wp_atts['headers']
			);

			remove_action( 'wp_mail_failed', $capture_wp_mail_failed, 10 );

			$result = apply_filters( 'postman_wp_mail_result', null );
			if ( ! is_array( $result ) ) {
				$result = array();
			}

			$error_message = $failure_default;
			if ( isset( $result['exception'] ) && $result['exception'] instanceof \Exception ) {
				$error_message = sanitize_text_field( $result['exception']->getMessage() );
			} elseif ( '' !== $wp_mail_failed_message ) {
				$error_message = $wp_mail_failed_message;
			}

			$send_result = array(
				'success'    => (bool) $legacy_success,
				'message'    => $legacy_success ? __( 'Test email sent successfully. Check your recipient inbox.', 'post-smtp' ) : $error_message,
				'transcript' => isset( $result['transcript'] ) ? (string) $result['transcript'] : '',
			);
		}

		remove_filter( 'post_smtp_test_email_skip_fallback', $skip_fallback );
		remove_filter( 'postman_test_email', $test_mode );
		remove_filter( 'post_smtp_should_try_fallback', $block_revamp_fallback );

		if ( class_exists( 'Postman_Connection_Resolver' ) ) {
			delete_transient( \Postman_Connection_Resolver::ROUTE_TRANSIENT );
		}

		if ( ! empty( $send_result['success'] ) ) {
			$postman = apply_filters( 'postman_wp_mail_result', null );
			if ( is_array( $postman ) && empty( $send_result['transcript'] ) && ! empty( $postman['transcript'] ) ) {
				$send_result['transcript'] = (string) $postman['transcript'];
			}
			if ( is_array( $postman ) && ! isset( $send_result['time'] ) && isset( $postman['time'] ) ) {
				$send_result['time'] = (int) $postman['time'];
			}

			return $this->formatSuccessfulSend( is_array( $send_result ) ? $send_result : array() );
		}

		return array(
			'success'    => false,
			'message'    => (string) ( $send_result['message'] ?? $failure_default ),
			'transcript' => isset( $send_result['transcript'] ) ? (string) $send_result['transcript'] : '',
		);
	}

	/**
	 * @return array{success:bool,preview?:array<string,string>,message?:string}
	 */
	public function preview( array $payload ): array {
		$subject = trim( (string) ( $payload['subject'] ?? '' ) );
		$message = (string) ( $payload['message'] ?? '' );

		if ( '' === $subject ) {
			$subject = TestEmailMessageBuilder::defaultSubject();
		}

		return array(
			'success' => true,
			'preview' => TestEmailMessageBuilder::previewParts( $subject, $message ),
		);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function listTestableConnections(): array {
		if ( ConnectionRepositoryFactory::isLegacyMode() ) {
			return $this->legacyConnectionOptions();
		}

		$service     = new ConnectionService();
		$repo        = ConnectionRepositoryFactory::make();
		$connections = $service->normalizeOnRead( $repo->getConnections(), $repo->getOptions() );
		$catalog     = MailerCatalog::all();
		$labels      = array();
		foreach ( $catalog as $item ) {
			if ( ! empty( $item['slug'] ) ) {
				$labels[ (string) $item['slug'] ] = (string) ( $item['label'] ?? $item['slug'] );
			}
		}

		$out = array();
		foreach ( $connections as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$role_meta = ConnectionService::deriveRole( (int) $index, $connections );
			$provider = (string) ( $row['provider'] ?? $row['transport_type'] ?? '' );
			$title    = trim( (string) ( $row['title'] ?? $row['connection_title'] ?? '' ) );
			$mailer   = $labels[ $provider ] ?? ucwords( str_replace( '_', ' ', $provider ) );
			$label    = $title !== '' ? $title : $mailer;

			$out[] = array(
				'id'           => (int) $index,
				'provider'     => $provider,
				'label'        => $label,
				'mailer_label' => $mailer,
				'role'         => (string) ( $role_meta['role'] ?? 'inactive' ),
				'role_label'   => (string) ( $role_meta['role_label'] ?? '' ),
				'is_primary'   => 0 === (int) $index,
				'is_usable'    => $this->validateConnectionRow( $row )['success'],
			);
		}

		return $out;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function legacyConnectionOptions(): array {
		$configured = false;
		$transport  = 'default';
		$label      = __( 'Primary connection', 'post-smtp' );

		if ( class_exists( '\PostmanTransportRegistry' ) && class_exists( '\PostmanOptions' ) ) {
			$active     = \PostmanTransportRegistry::getInstance()->getActiveTransport();
			$configured = $active && $active->isConfiguredAndReady();
			$transport  = (string) \PostmanOptions::getInstance()->getTransportType();
			$label      = ucwords( str_replace( '_', ' ', $transport ) );
		}

		return array(
			array(
				'id'           => 0,
				'provider'     => $transport,
				'label'        => $label,
				'mailer_label' => $label,
				'role'         => 'primary',
				'role_label'   => __( 'Primary', 'post-smtp' ),
				'is_primary'   => true,
				'is_usable'    => (bool) $configured,
			),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function resolveConnection( int $connection_id ): array {
		if ( ConnectionRepositoryFactory::isLegacyMode() ) {
			if ( class_exists( 'Postman_Connection_Resolver' ) && ! empty( \Postman_Connection_Resolver::get_connections() ) ) {
				$row = \Postman_Connection_Resolver::get_connection( $connection_id );
				if ( ! empty( $row ) ) {
					return $row;
				}
			}
			if ( 0 === $connection_id ) {
				return array( 'provider' => 'legacy', 'id' => 0 );
			}
			return array();
		}

		if ( class_exists( 'Postman_Connection_Resolver' ) ) {
			$row = \Postman_Connection_Resolver::get_connection( $connection_id );
			if ( ! empty( $row ) ) {
				return $row;
			}
		}

		$repo = ConnectionRepositoryFactory::make();
		$row  = $repo->getConnection( $connection_id );
		if ( is_array( $row ) && ! empty( $row ) ) {
			return SecretCodec::decodeConnectionRow( $row );
		}

		return array();
	}

	/**
	 * @param array<string,mixed> $row Connection row.
	 * @return array{success:bool,message:string}
	 */
	private function validateConnectionRow( array $row ): array {
		if ( ConnectionRepositoryFactory::isLegacyMode() || ( isset( $row['provider'] ) && 'legacy' === $row['provider'] ) ) {
			if ( class_exists( '\PostmanTransportRegistry' ) ) {
				$active = \PostmanTransportRegistry::getInstance()->getActiveTransport();
				if ( $active && $active->isConfiguredAndReady() ) {
					return array( 'success' => true, 'message' => '' );
				}
			}
			return array(
				'success' => false,
				'message' => __( 'Configure a mailer connection before sending a test email.', 'post-smtp' ),
			);
		}

		$slug = (string) ( $row['provider'] ?? '' );
		if ( '' === $slug ) {
			return array(
				'success' => false,
				'message' => __( 'This connection is missing a mailer type.', 'post-smtp' ),
			);
		}

		$registry = new ProviderRegistry();
		$provider = $registry->create( $slug );
		$result   = $provider->authenticate( $row );
		if ( empty( $result['success'] ) ) {
			return array(
				'success' => false,
				'message' => $result['message'] ?? __( 'This connection is not ready to send.', 'post-smtp' ),
			);
		}

		if ( 'office365_api' === $slug && class_exists( Office365ConnectionTokens::class ) ) {
			$decoded   = SecretCodec::decodeConnectionRow( $row );
			$has_oauth = Office365ConnectionTokens::isConnectedStored( $decoded );
			if ( ! $has_oauth && ! Office365ConnectionTokens::usesPerConnectionTokenStore() ) {
				$oauth = get_option( 'postman_office365_oauth', array() );
				$has_oauth = is_array( $oauth ) && '' !== (string) ( $oauth['refresh_token'] ?? '' );
			}
			if ( ! $has_oauth ) {
				return array(
					'success' => false,
					'message' => __( 'Connect to Microsoft API on this connection before sending a test email.', 'post-smtp' ),
				);
			}
		}

		if ( 'gmail_api' === $slug && class_exists( GmailConnectionTokens::class, false ) ) {
			$tab = isset( $row['gmail_connect_tab'] )
				? sanitize_key( (string) $row['gmail_connect_tab'] )
				: '';
			if ( 'one_click' === $tab || GmailConnectionTokens::isConnectedStored( SecretCodec::decodeConnectionRow( $row ) ) ) {
				$decoded   = SecretCodec::decodeConnectionRow( $row );
				$has_oauth = GmailConnectionTokens::isConnectedStored( $decoded );
				if ( ! $has_oauth ) {
					return array(
						'success' => false,
						'message' => __( 'Sign in with Google on this connection before sending a test email.', 'post-smtp' ),
					);
				}
			}
		}

		return array( 'success' => true, 'message' => '' );
	}

	/**
	 * @param array<string,mixed> $result postman_wp_mail_result or send payload.
	 * @return array{success:bool,message:string,transcript?:string,server_response?:string,time_ms?:int,email_log_id?:int}
	 */
	private function formatSuccessfulSend( array $result ): array {
		$transcript = isset( $result['transcript'] ) ? (string) $result['transcript'] : '';
		$log_id     = isset( $result['email_log_id'] ) ? (int) $result['email_log_id'] : 0;
		if ( $log_id <= 0 ) {
			$log_id = $this->getLastEmailLogId();
		}

		if ( '' === trim( $transcript ) && $log_id > 0 ) {
			$transcript = $this->getTranscriptForLogId( $log_id );
		}

		return array(
			'success'          => true,
			'message'          => __( 'Test email sent successfully. Check your recipient inbox.', 'post-smtp' ),
			'transcript'       => $transcript,
			'server_response'  => $this->extractServerResponse( $transcript ),
			'time_ms'          => isset( $result['time'] ) ? (int) $result['time'] : 0,
			'email_log_id'     => $log_id,
		);
	}

	private function ensureEmailLogQueryClass(): void {
		if ( class_exists( '\PostmanEmailQueryLog', false ) ) {
			return;
		}

		if ( ! defined( 'POST_SMTP_PATH' ) ) {
			return;
		}

		$path = POST_SMTP_PATH . '/Postman/Postman-Email-Log/PostmanEmailQueryLog.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}

	private function getTranscriptForLogId( int $log_id ): string {
		if ( $log_id <= 0 ) {
			return '';
		}

		$this->ensureEmailLogQueryClass();

		if ( class_exists( '\PostmanEmailQueryLog', false ) ) {
			$query = new \PostmanEmailQueryLog();
			$row   = $query->get_log( $log_id, array( 'session_transcript' ) );
			if ( is_array( $row ) && ! empty( $row['session_transcript'] ) ) {
				return (string) $row['session_transcript'];
			}
		}

		if ( ! function_exists( 'postman_get_log_meta' ) && defined( 'POST_SMTP_PATH' ) ) {
			$functions = POST_SMTP_PATH . '/includes/postman-functions.php';
			if ( is_readable( $functions ) ) {
				require_once $functions;
			}
		}

		if ( function_exists( 'postman_get_log_meta' ) ) {
			$meta = postman_get_log_meta( $log_id, 'session_transcript' );
			if ( is_string( $meta ) && '' !== trim( $meta ) ) {
				return $meta;
			}
		}

		return '';
	}

	/**
	 * CC/BCC from Settings → General (forced recipients on every email).
	 *
	 * @return array{forced_cc:string,forced_bcc:string}
	 */
	private function getGeneralForcedCcBcc(): array {
		if ( ! class_exists( '\PostmanOptions', false ) ) {
			require_once POST_SMTP_PATH . '/Postman/PostmanOptions.php';
		}

		$options = \PostmanOptions::getInstance();

		return array(
			'forced_cc'  => trim( (string) ( $options->getForcedCcRecipients() ?? '' ) ),
			'forced_bcc' => trim( (string) ( $options->getForcedBccRecipients() ?? '' ) ),
		);
	}

	/**
	 * @return string|\WP_Error Comma-separated emails, or empty string when input is empty.
	 */
	private function sanitizeOptionalRecipientList( string $raw ) {
		if ( '' === $raw ) {
			return '';
		}

		$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
		if ( empty( $parts ) ) {
			return '';
		}

		$valid = array();
		foreach ( $parts as $part ) {
			$check = TestRecipientValidation::validateSingle( (string) $part );
			if ( ! $check['valid'] ) {
				return new \WP_Error(
					'post_smtp_invalid_test_recipient',
					sprintf(
						/* translators: %s: invalid email address */
						__( 'Invalid email address in recipient list: %s', 'post-smtp' ),
						sanitize_text_field( $part )
					)
				);
			}
			$valid[] = $check['recipient'];
		}

		return implode( ', ', array_unique( $valid ) );
	}

	/**
	 * @param string|array<int,string> $base_headers Content-Type and other base lines.
	 * @return array<int,string>|string
	 */
	private function buildTestMailHeaders( $base_headers, string $cc, string $bcc ) {
		if ( is_string( $base_headers ) ) {
			$lines = array_filter( array_map( 'trim', explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $base_headers ) ) ) );
		} elseif ( is_array( $base_headers ) ) {
			$lines = array_values(
				array_filter(
					array_map( 'trim', $base_headers ),
					static function ( $line ) {
						return is_string( $line ) && '' !== $line;
					}
				)
			);
		} else {
			$lines = array();
		}

		$lines = $this->mergeRecipientHeaderLine( $lines, 'cc', $cc );
		$lines = $this->mergeRecipientHeaderLine( $lines, 'bcc', $bcc );

		return $lines;
	}

	/**
	 * @param list<string> $lines Existing header lines.
	 * @return list<string>
	 */
	private function mergeRecipientHeaderLine( array $lines, string $name, string $addresses ): array {
		if ( '' === $addresses ) {
			return $lines;
		}

		$lower = strtolower( $name );
		$lines = array_values(
			array_filter(
				$lines,
				static function ( $line ) use ( $lower ) {
					if ( ! is_string( $line ) || false === strpos( $line, ':' ) ) {
						return true;
					}
					list( $header_name ) = explode( ':', $line, 2 );
					return strtolower( trim( $header_name ) ) !== $lower;
				}
			)
		);

		$lines[] = ucfirst( $lower ) . ': ' . $addresses;
		return $lines;
	}

	private function extractServerResponse( string $transcript ): string {
		$transcript = trim( $transcript );
		if ( '' === $transcript ) {
			return '';
		}

		$lines = preg_split( '/\r\n|\r|\n/', $transcript );
		if ( ! is_array( $lines ) ) {
			return '';
		}

		$candidate = '';
		foreach ( array_reverse( $lines ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/\b2\d{2}\b/', $line ) || stripos( $line, ' OK' ) !== false ) {
				$candidate = $line;
				break;
			}
			if ( '' === $candidate ) {
				$candidate = $line;
			}
		}

		return sanitize_text_field( $candidate );
	}

	private function getLastEmailLogId(): int {
		$this->ensureEmailLogQueryClass();

		if ( ! class_exists( '\PostmanEmailQueryLog', false ) ) {
			return 0;
		}

		$log = new \PostmanEmailQueryLog();
		$id  = $log->get_last_log_id();

		return $id ? (int) $id : 0;
	}
}
