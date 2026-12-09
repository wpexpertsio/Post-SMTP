<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

use \PostSMTP\Vendor\Google_Client;
use \PostSMTP\Vendor\Google\Service\Gmail;

require_once 'PostmanModuleTransport.php';

/**
 * This class integrates Postman with the Gmail API
 * http://ctrlq.org/code/19860-gmail-api-send-emails
 *
 * @author jasonhendriks
 *        
 */
class PostmanGmailApiModuleTransport extends PostmanAbstractZendModuleTransport implements PostmanZendModuleTransport {
	const SLUG = 'gmail_api';
	const PORT = 443;
	const HOST = 'www.googleapis.com';
	const ENCRYPTION_TYPE = 'ssl';
	const PRIORITY = 49000;
    private $gmail_oneclick_enabled = false;
	public function __construct($rootPluginFilenameAndPath) {
		parent::__construct ( $rootPluginFilenameAndPath );
		$this->gmail_oneclick_enabled = in_array( 'gmail-oneclick', get_option( 'post_smtp_pro', [] )['extensions'] ?? [] );

		// add a hook on the plugins_loaded event
		add_action ( 'admin_init', array (
				$this,
				'on_admin_init' 
		) );
	}
	public function getProtocol() {
		return 'https';
	}
	
	/**
	 * (non-PHPdoc)
	 *
	 * @see PostmanAbstractModuleTransport::isServiceProviderGoogle()
	 */
	public function isServiceProviderGoogle($hostname) {
		return true;
	}
	
	/**
	 * (non-PHPdoc)
	 *
	 * @see PostmanModuleTransport::createMailEngine()
	 */
	public function createMailEngine() {
		require_once 'PostmanZendMailEngine.php';
		return new PostmanZendMailEngine ( $this );
	}

	
	/**
	 * Middleware send when one-click is on or the active connection has no local Google OAuth app.
	 *
	 * @param mixed $fakeConfig Fallback transport flag.
	 */
	private function shouldDeliverViaOneClickMiddleware( $fakeConfig ) {
		if ( $this->gmail_oneclick_enabled ) {
			return true;
		}

		if ( class_exists( 'Postman_Connection_Resolver', false ) ) {
			$is_fallback = (bool) $fakeConfig;
			$conn_id     = (int) Postman_Connection_Resolver::get_active_connection_id( $is_fallback );
			$row         = Postman_Connection_Resolver::get_connection( $conn_id );
			if ( is_array( $row ) && class_exists( '\PostSMTP\Connections\GmailConnectionTokens', false ) ) {
				if ( class_exists( '\PostSMTP\Kernel\Data\SecretCodec', false ) ) {
					$row = \PostSMTP\Kernel\Data\SecretCodec::decodeConnectionRow( $row );
				}
				return \PostSMTP\Connections\GmailConnectionTokens::shouldSkipLegacyOAuthTokenRefreshForConnection( $row );
			}
		}

		$client_id     = trim( (string) $this->options->getClientId() );
		$client_secret = trim( (string) $this->options->getClientSecret() );
		if ( '' === $client_id && '' === $client_secret ) {
			if ( class_exists( 'Postman_Connection_Resolver', false )
				&& Postman_Connection_Resolver::is_gmail_oneclick_enabled() ) {
				return true;
			}
			$auth_token = PostmanOAuthToken::getInstance();
			return '' !== trim( (string) $auth_token->getRefreshToken() );
		}

		return false;
	}

	/**
	 * (non-PHPdoc)
	 *
	 * @see PostmanZendModuleTransport::createZendMailTransport()
	 */
	public function createZendMailTransport($fakeHostname, $fakeConfig) {
		if (PostmanOptions::AUTHENTICATION_TYPE_OAUTH2 == $this->getAuthenticationType ()) {
			$config = PostmanOAuth2ConfigurationFactory::createConfig ( $this );
		} else {
			$config = PostmanBasicAuthConfigurationFactory::createConfig ( $this );
		}
		
		// Google's autoloader will try and load this so we list it first
		require_once 'PostmanGmailApiModuleZendMailTransport.php';

		// Google API client: LibraryLoader registers Composer; autoload must be allowed (not class_exists ... false).
		if ( ! class_exists( Google_Client::class ) ) {
			if ( class_exists( '\PostSMTP\Kernel\Libraries\LibraryLoader' ) ) {
				\PostSMTP\Kernel\Libraries\LibraryLoader::init();
			}
			if (
				! class_exists( Google_Client::class )
				&& ! (
					class_exists( '\PostSMTP\Kernel\Libraries\LibraryLoader' )
					&& \PostSMTP\Kernel\Libraries\LibraryLoader::isVendorLoaded()
				)
			) {
				require_once __DIR__ . '/libs/vendor/autoload.php';
			}
		}
		
		// build the Gmail Client
		$authToken = PostmanOAuthToken::getInstance ();
		$client = new Google_Client(
            array(
                'client_id'     => $this->options->getClientId(),
                'client_secret' => $this->options->getClientSecret(),
                'redirect_uris' => array(
                    $this->getScribe()->getCallbackUrl(),
                ),
            )
        );
		
		// rebuild the google access token
		$token = new stdClass ();
        $client->setApplicationName( 'Post SMTP ' . POST_SMTP_VER );
        $client->setAccessType( 'offline' );
        $client->setApprovalPrompt( 'force' );
        $client->setIncludeGrantedScopes( true );
        $client->setScopes( array( Gmail::MAIL_GOOGLE_COM ) );
        $client->setRedirectUri( $this->getScribe()->getCallbackUrl() );
        
        if ( $this->shouldDeliverViaOneClickMiddleware( $fakeConfig ) ) {
			$config = array(
				'use_middleware' => true,
			);
			if ( class_exists( 'Postman_Connection_Resolver', false ) ) {
				$is_fallback = (bool) $fakeConfig;
				$conn_id     = (int) Postman_Connection_Resolver::get_active_connection_id( $is_fallback );
				$config['connection_id'] = $conn_id;
				$config['revamp']        = true;

				$conn_row = Postman_Connection_Resolver::get_connection( $conn_id );
				$gmail_email = '';
				if ( is_array( $conn_row ) ) {
					if ( ! empty( $conn_row['user_email'] ) ) {
						$gmail_email = sanitize_email( (string) $conn_row['user_email'] );
					} elseif ( ! empty( $conn_row['sender_email'] ) ) {
						$gmail_email = sanitize_email( (string) $conn_row['sender_email'] );
					} elseif ( ! empty( $conn_row['from_email'] ) ) {
						$gmail_email = sanitize_email( (string) $conn_row['from_email'] );
					}
				}
				if ( is_email( $gmail_email ) ) {
					$config['gmail_email'] = $gmail_email;
				}
			}
			return new PostmanGmailApiModuleZendMailTransport ( self::HOST, $config );
		}
		try {
			
			//If Access Token Expired, get new one
			if( $client->isAccessTokenExpired() ) {
				$client->fetchAccessTokenWithRefreshToken( $authToken->getRefreshToken() );
				
			}
			//Lets go with the old one
			else {
				$client->setAccessToken( $authToken->getAccessToken() );
				$client->setRefreshToken( $authToken->getRefreshToken() );
				
			}
			
			
		} catch( Exception $e ) {
			
			print_r( $e );
			die;
			
		}
		
		$token->access_token = $client->getAccessToken();
		$token->refresh_token = $client->getRefreshToken();
		$token->token_type = 'Bearer';
		$token->expires_in = 3600;
		$token->id_token = null;
		$token->created = 0;
		$service = new Gmail( $client );
     
		$config [PostmanGmailApiModuleZendMailTransport::SERVICE_OPTION] = $service;
		
		return new PostmanGmailApiModuleZendMailTransport ( self::HOST, $config );
	}
	
	/**
	 * Determines whether Mail Engine locking is needed
	 *
	 * @see PostmanModuleTransport::requiresLocking()
	 */
	public function isLockingRequired() {
		return PostmanOptions::AUTHENTICATION_TYPE_OAUTH2 == $this->getAuthenticationType ();
	}
	public function getSlug() {
		return self::SLUG;
	}
	public function getName() {
		return __ ( 'Gmail API', 'post-smtp' );
	}
	public function isEnvelopeFromValidationSupported() {
		return false;
	}
	public function getHostname() {
		return self::HOST;
	}
	public function getPort() {
		return self::PORT;
	}
	public function getAuthenticationType() {
		return $this->options->getAuthenticationType ();
	}
	public function getSecurityType() {
		return null;
	}
	public function getCredentialsId() {
		$this->options = $this->options;
		if ($this->options->isAuthTypeOAuth2 ()) {
			return $this->options->getClientId ();
		} else {
			return $this->options->getUsername ();
		}
	}
	public function getCredentialsSecret() {
		$this->options = $this->options;
		if ($this->options->isAuthTypeOAuth2 ()) {
			return $this->options->getClientSecret ();
		} else {
			return $this->options->getPassword ();
		}
	}
	public function isServiceProviderMicrosoft($hostname) {
		return false;
	}
	public function isServiceProviderYahoo($hostname) {
		return false;
	}
	public function isOAuthUsed($authType) {
		return true;
	}
	
	/**
	 * (non-PHPdoc)
	 *
	 * @see PostmanAbstractModuleTransport::getDeliveryDetails()
	 */
	public function getDeliveryDetails() {
		/* translators: where (1) is the secure icon and (2) is the transport name */
		return sprintf ( __ ( 'Postman will send mail via the <b>%1$s %2$s</b>.', 'post-smtp' ), '🔐', $this->getName () );
	}
	
	/**
	 * (non-PHPdoc)
	 *
	 * @see PostmanAbstractZendModuleTransport::validateTransportConfiguration()
	 */
	protected function validateTransportConfiguration() {
		$messages = parent::validateTransportConfiguration ();
		if (empty ( $messages )) {
			$this->setReadyForOAuthGrant ();
			if ($this->isPermissionNeeded ()) {
				/* translators: %1$s is the Client ID label, and %2$s is the Client Secret label */
				$message = sprintf ( __ ( 'You have configured OAuth 2.0 authentication, but have not received permission to use it.', 'post-smtp' ), $this->getScribe ()->getClientIdLabel (), $this->getScribe ()->getClientSecretLabel () );
				$message .= sprintf ( ' <a href="%s">%s</a>.', PostmanUtils::getGrantOAuthPermissionUrl (), $this->getScribe ()->getRequestPermissionLinkText () );
				array_push ( $messages, $message );
				$this->setNotConfiguredAndReady ();
			}
		}
		return $messages;
	}
	
	/**
	 * Given a hostname, what ports should we test?
	 *
	 * May return an array of several combinations.
	 */
	public function getSocketsForSetupWizardToProbe($hostname, $smtpServerGuess) {
		$hosts = array ();
		if ($smtpServerGuess == null || PostmanUtils::isGoogle ( $smtpServerGuess )) {
			array_push ( $hosts, parent::createSocketDefinition ( $this->getHostname (), $this->getPort () ) );
		}
		return $hosts;
	}
	
	/**
	 * Postman Gmail API supports delivering mail with these parameters:
	 *
	 * 70 gmail api on port 465 to www.googleapis.com
	 *
	 * @param mixed $hostData        	
	 */
	public function getConfigurationBid(PostmanWizardSocket $hostData, $userAuthOverride, $originalSmtpServer) {
		$recommendation = array ();
		$recommendation ['priority'] = 0;
		$recommendation ['transport'] = self::SLUG;
		$recommendation ['enc'] = PostmanOptions::SECURITY_TYPE_NONE;
		$recommendation ['auth'] = PostmanOptions::AUTHENTICATION_TYPE_OAUTH2;
		$recommendation ['hostname'] = null; // scribe looks this
		$recommendation ['label'] = $this->getName ();
		$recommendation ['display_auth'] = 'oauth2';
		$recommendation['logo_url'] = $this->getLogoURL();
		
		if ($hostData->hostname == self::HOST && $hostData->port == self::PORT) {
			/* translators: where variables are (1) transport name (2) host and (3) port */
			$recommendation ['message'] = sprintf ( __ ( 'Postman recommends the %1$s to host %2$s on port %3$d.', 'post-smtp' ), $this->getName (), self::HOST, self::PORT );
			$recommendation ['priority'] = self::PRIORITY;
		}
		
		return $recommendation;
	}
	
	/**
	 */
	public function createOverrideMenu(PostmanWizardSocket $socket, $winningRecommendation, $userSocketOverride, $userAuthOverride) {
		$overrideItem = parent::createOverrideMenu ( $socket, $winningRecommendation, $userSocketOverride, $userAuthOverride );
		// push the authentication options into the $overrideItem structure
		$overrideItem ['auth_items'] = array (
				array (
						'selected' => true,
						'name' => __ ( 'OAuth 2.0 (requires Client ID and Client Secret)', 'post-smtp' ),
						'value' => 'oauth2' 
				) 
		);
		return $overrideItem;
	}
	
	/**
	 * Functions to execute on the admin_init event
	 *
	 * "Runs at the beginning of every admin page before the page is rendered."
	 * ref: http://codex.wordpress.org/Plugin_API/Action_Reference#Actions_Run_During_an_Admin_Page_Request
	 */
	public function on_admin_init() {
		// only administrators should be able to trigger this
		if (PostmanUtils::isAdmin ()) {
			$this->registerStylesAndScripts ();
		}
	}
	
	/**
	 */
	public function registerStylesAndScripts() {
		// register the stylesheet and javascript external resources
		$pluginData = apply_filters ( 'postman_get_plugin_metadata', null );
		wp_register_script ( 'postman_gmail_script', plugins_url ( 'Postman/Postman-Mail/postman_gmail.js', $this->rootPluginFilenameAndPath ), array (
				PostmanViewController::JQUERY_SCRIPT,
				'jquery_validation',
				PostmanViewController::POSTMAN_SCRIPT 
		), $pluginData ['version'] );
	}
	
	/**
	 */
	public function enqueueScript() {
		wp_enqueue_script ( 'postman_gmail_script' );
	}

	/**
	 * Get Socket's logo
	 * 
	 * @since 2.1
	 * @version 1.0
	 */
	public function getLogoURL() {

		return POST_SMTP_ASSETS . "images/logos/gmail.png";

	}

	/**
	 * Checks is granted or not
	 * 
	 * @since 2.1.4
	 * @version 1.0
	 */
	public function has_granted() {

		if( $this->isPermissionNeeded() ) {
			return false;
		}

		return true;

	}

	/**
	 * Returns the HTML of not granted
	 * 
	 * @since 2.1.4
	 * @version 1.0
	 */
	public function get_not_granted_notice() {

		return array(
			'message'	=> __( ' You are just a step away to get started', 'post-smtp' ),
			'url_text'	=> $this->getScribe()->getRequestPermissionLinkText(),
			'url'		=> PostmanUtils::getGrantOAuthPermissionUrl() 
		);

	}
}