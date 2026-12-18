<?php
/**
 * Connections REST endpoints.
 *
 * @package PostSMTP\Api\V2
 */

namespace PostSMTP\Api\V2;

use PostSMTP\Connections\ConnectionService;
use PostSMTP\Connections\GmailRevampOAuth;
use PostSMTP\Pro\Connections\Office365RevampOAuth;
use PostSMTP\Connections\MailerCatalog;
use PostSMTP\Kernel\Data\ConnectionRepositoryFactory;
use PostSMTP\Kernel\Data\ConnectionSchema;
use PostSMTP\Kernel\Providers\CatalogProviderSchema;
use PostSMTP\Kernel\Providers\ProviderRegistry;
use PostSMTP\Rollout\CohortResolver;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ConnectionsController extends BaseController {

	private ConnectionService $service;

	public function __construct() {
		$this->service = new ConnectionService();
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/connections',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getConnections' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createConnection' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/connections/order',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'reorderConnections' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/connections/(?P<index>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'updateConnection' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'deleteConnection' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/connections/(?P<index>\d+)/office365-oauth',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'disconnectOffice365OAuth' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/connections/(?P<index>\d+)/gmail-oauth',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'disconnectGmailOAuth' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/connections/(?P<index>\d+)/reveal-secret',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'revealConnectionSecret' ),
					'permission_callback' => array( $this, 'checkPermission' ),
					'args'                => array(
						'field' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/connections/(?P<index>\d+)/fallback',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'patchFallback' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/connections/bulk',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'saveConnectionsBulk' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/mailer-catalog',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getMailerCatalog' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/providers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getProviders' ),
					'permission_callback' => array( $this, 'checkPermission' ),
				),
			)
		);
	}

	public function getConnections() {
		return rest_ensure_response( $this->service->listForAdmin() );
	}

	public function revealConnectionSecret( WP_REST_Request $request ) {
		$index = (int) $request['index'];
		$field = (string) $request->get_param( 'field' );
		$result = $this->service->revealField( $index, $field );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error(
				'connection_reveal_failed',
				$result['message'] ?? __( 'Could not reveal field.', 'post-smtp' ),
				array( 'status' => 400 )
			);
		}
		return rest_ensure_response( $result );
	}

	public function getMailerCatalog() {
		return rest_ensure_response(
			array(
				'items'  => MailerCatalog::all(),
				'limits' => \PostSMTP\Connections\ConnectionLimits::get(),
			)
		);
	}

	public function createConnection( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		$row = $request->get_json_params();
		if ( ! is_array( $row ) ) {
			$row = array();
		}
		$result = $this->service->create( $row );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error( 'connection_create_failed', $result['message'] ?? '', array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	public function updateConnection( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		$index = (int) $request['index'];
		$row   = $request->get_json_params();
		if ( ! is_array( $row ) ) {
			$row = array();
		}
		$result = $this->service->update( $index, $row );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error( 'connection_update_failed', $result['message'] ?? '', array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	public function deleteConnection( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		$index  = (int) $request['index'];
		$result = $this->service->delete( $index );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error( 'connection_delete_failed', $result['message'] ?? '', array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	public function reorderConnections( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		$body  = $request->get_json_params();
		$order = isset( $body['order'] ) && is_array( $body['order'] ) ? $body['order'] : array();
		$result = $this->service->reorder( $order );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error( 'connection_reorder_failed', $result['message'] ?? '', array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	public function disconnectGmailOAuth( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		if ( ! GmailRevampOAuth::usesReactConnectionsAdmin() ) {
			return new \WP_Error( 'gmail_revamp_inactive', __( 'Not available in legacy mode.', 'post-smtp' ), array( 'status' => 400 ) );
		}

		$index  = (int) $request['index'];
		$result = $this->service->disconnectGmailManualOAuth( $index );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error( 'gmail_oauth_disconnect_failed', $result['message'] ?? '', array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	public function disconnectOffice365OAuth( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		if ( ! class_exists( Office365RevampOAuth::class, true ) || ! Office365RevampOAuth::isActive() ) {
			return new \WP_Error( 'office365_revamp_inactive', __( 'Not available in legacy mode.', 'post-smtp' ), array( 'status' => 400 ) );
		}

		$index  = (int) $request['index'];
		$result = $this->service->disconnectOffice365ManualOAuth( $index );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error( 'office365_disconnect_failed', $result['message'] ?? '', array( 'status' => 400 ) );
		}

		return rest_ensure_response( $result );
	}

	public function patchFallback( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		$index   = (int) $request['index'];
		$body    = $request->get_json_params();
		$enabled = ! empty( $body['enabled'] );
		$result  = $this->service->setFallbackEnabled( $index, $enabled );
		if ( empty( $result['success'] ) ) {
			return new \WP_Error( 'connection_fallback_failed', $result['message'] ?? '', array( 'status' => 400 ) );
		}
		return rest_ensure_response( $result );
	}

	/** @deprecated Bulk save — prefer granular endpoints. */
	public function saveConnectionsBulk( WP_REST_Request $request ) {
		$nonce_check = $this->requireRestNonce( $request );
		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}

		$write_check = $this->requireMailerWritePermission();
		if ( is_wp_error( $write_check ) ) {
			return $write_check;
		}

		$repo        = ConnectionRepositoryFactory::make();
		$connections = $request->get_param( 'connections' );

		if ( ! is_array( $connections ) ) {
			return new \WP_Error( 'invalid_connections', __( 'Invalid connections payload.', 'post-smtp' ), array( 'status' => 400 ) );
		}

		$sanitized = array_map(
			static function ( $row ) {
				return ConnectionSchema::sanitizeRow( (array) $row );
			},
			$connections
		);

		$registry = new ProviderRegistry();
		foreach ( $sanitized as $row ) {
			$slug     = (string) ( $row['provider'] ?? '' );
			$provider = $registry->create( $slug );
			$result   = $provider->authenticate( $row );
			if ( empty( $result['success'] ) ) {
				return new \WP_Error(
					'provider_auth_failed',
					$result['message'] ?? __( 'Provider authentication failed.', 'post-smtp' ),
					array( 'status' => 400 )
				);
			}
		}

		$repo->saveConnections( $sanitized );

		return rest_ensure_response( $this->service->listForAdmin() );
	}

	public function getProviders() {
		$registry = new ProviderRegistry();
		$schemas  = $registry->schemas();
		foreach ( MailerCatalog::all() as $item ) {
			$slug = (string) ( $item['slug'] ?? '' );
			if ( $slug && ! isset( $schemas[ $slug ] ) ) {
				$schemas[ $slug ] = CatalogProviderSchema::forSlug( $slug );
			}
		}
		if ( CohortResolver::usesReactAdmin() ) {
			foreach ( $schemas as $slug => $schema ) {
				/**
				 * Revamp Connections configure UI only (not legacy wizard/settings).
				 *
				 * @param array<string,mixed> $schema Provider schema.
				 * @param string              $slug   Provider slug.
				 */
				$schemas[ $slug ] = apply_filters( 'post_smtp_provider_schema', $schema, $slug );
			}
		}
		return rest_ensure_response( $schemas );
	}
}
