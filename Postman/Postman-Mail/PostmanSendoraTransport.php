<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

require_once 'PostmanModuleTransport.php';

/**
 * Postman Sendora Transport
 */
if ( ! class_exists( 'PostmanSendoraTransport' ) ) :
class PostmanSendoraTransport extends PostmanAbstractModuleTransport implements PostmanModuleTransport {

	const SLUG = 'sendora_api';
	const PORT = 443;
	const HOST = 'api.sendora.se';
	const PRIORITY = 48300;
	const SENDORA_AUTH_OPTIONS = 'postman_sendora_auth_options';
	const SENDORA_AUTH_SECTION = 'postman_sendora_auth_section';

	public function __construct( $rootPluginFilenameAndPath ) {
		parent::__construct( $rootPluginFilenameAndPath );
		add_action( 'admin_init', array( $this, 'on_admin_init' ) );
	}

	public function getProtocol() {
		return 'https';
	}

	public function getSlug() {
		return self::SLUG;
	}

	public function getName() {
		return __( 'Sendora', 'post-smtp' );
	}

	public function getHostname() {
		return self::HOST;
	}

	public function getPort() {
		return self::PORT;
	}

	public function getTransportType() {
		return self::SLUG;
	}

	public function getConfigurationBid( PostmanWizardSocket $hostData, $userAuthOverride, $originalSmtpServer ) {
		$recommendation              = array();
		$recommendation['priority']  = 0;
		$recommendation['transport'] = self::SLUG;
		$recommendation['hostname']  = null;
		$recommendation['label']     = $this->getName();
		$recommendation['logo_url']  = $this->getLogoURL();

		if ( $hostData->hostname == self::HOST && $hostData->port == self::PORT ) {
			$recommendation['priority'] = self::PRIORITY;
			$recommendation['message']  = sprintf(
				__( 'Postman recommends the %1$s to host %2$s on port %3$d.', 'post-smtp' ),
				$this->getName(),
				self::HOST,
				self::PORT
			);
		}

		return $recommendation;
	}

	public function createMailEngine() {
		$api_key = $this->options->getSendoraApiKey();
		require_once 'PostmanSendoraMailEngine.php';
		return new PostmanSendoraMailEngine( $api_key );
	}

	public function getDeliveryDetails() {
		return sprintf(
			__( 'Postman will send mail via the <b>%1$s %2$s</b>.', 'post-smtp' ),
			'🔐',
			$this->getName()
		);
	}

	public function populateConfiguration( $hostname ) {
		$response = parent::populateConfiguration( $hostname );
		$response[PostmanOptions::TRANSPORT_TYPE]      = $this->getSlug();
		$response[PostmanOptions::PORT]                = $this->getPort();
		$response[PostmanOptions::HOSTNAME]            = $this->getHostname();
		$response[PostmanOptions::SECURITY_TYPE]       = PostmanOptions::SECURITY_TYPE_SMTPS;
		$response[PostmanOptions::AUTHENTICATION_TYPE] = PostmanOptions::AUTHENTICATION_TYPE_OAUTH2;
		return $response;
	}

	public function on_admin_init() {
		if ( PostmanUtils::isAdmin() ) {
			$this->addSettings();
			$this->registerStylesAndScripts();
		}
	}

	public function addSettings() {
		add_settings_section(
			self::SENDORA_AUTH_SECTION,
			__( 'Authentication', 'post-smtp' ),
			array( $this, 'printSendoraAuthSectionInfo' ),
			self::SENDORA_AUTH_OPTIONS
		);

		add_settings_field(
			PostmanOptions::SENDORA_API_KEY,
			__( 'Server Key', 'post-smtp' ),
			array( $this, 'sendora_api_key_callback' ),
			self::SENDORA_AUTH_OPTIONS,
			self::SENDORA_AUTH_SECTION
		);
	}

	public function printSendoraAuthSectionInfo() {
		printf(
			'<p id="wizard_sendora_auth_help">%s</p>',
			sprintf(
				/* translators: %s: link to the servers in Sendora's dashboard */
				__( 'Create a server key on the API keys tab of your server at %s, and enter it below.', 'post-smtp' ),
				'<a href="https://app.sendora.se/servers" target="_blank" rel="noopener noreferrer">app.sendora.se</a>'
			)
		);
	}

	public function sendora_api_key_callback() {
		printf(
			'<input type="password" autocomplete="off" id="sendora_api_key" name="postman_options[sendora_api_key]" value="%s" size="60" class="required ps-input ps-w-75" placeholder="%s"/>',
			null !== $this->options->getSendoraApiKey() ? esc_attr( PostmanUtils::obfuscatePassword( $this->options->getSendoraApiKey() ) ) : '',
			__( 'Required', 'post-smtp' )
		);
		print ' <input type="button" id="toggleSendoraApiKey" value="Show Password" class="button button-secondary" style="visibility:hidden" />';
	}

	public function registerStylesAndScripts() {
		$pluginData = apply_filters( 'postman_get_plugin_metadata', null );
		wp_register_script(
			'postman-sendora',
			plugins_url( 'Postman/Postman-Mail/postman-sendora.js', $this->rootPluginFilenameAndPath ),
			array(
				PostmanViewController::JQUERY_SCRIPT,
				'jquery_validation',
				PostmanViewController::POSTMAN_SCRIPT,
			),
			$pluginData['version']
		);
	}

	public function enqueueScript() {
		wp_enqueue_script( 'postman-sendora' );
	}

	public function printWizardAuthenticationStep() {
		print '<section class="wizard_sendora">';
		$this->printSendoraAuthSectionInfo();
		printf( '<label for="sendora_api_key">%s</label>', __( 'Server Key', 'post-smtp' ) );
		print '<br />';
		print $this->sendora_api_key_callback();
		print '</section>';
	}

	public function getLogoURL() {
		return POST_SMTP_ASSETS . 'images/logos/sendora.svg';
	}

	public function has_granted() {
		return true;
	}

	protected function validateTransportConfiguration() {
		$messages = parent::validateTransportConfiguration();
		$apiKey   = $this->options->getSendoraApiKey();

		if ( empty( $apiKey ) ) {
			array_push( $messages, __( 'Server Key can not be empty', 'post-smtp' ) . '.' );
			$this->setNotConfiguredAndReady();
		}

		if ( ! $this->isSenderConfigured() ) {
			array_push( $messages, __( 'Message From Address can not be empty', 'post-smtp' ) . '.' );
			$this->setNotConfiguredAndReady();
		}

		return $messages;
	}

	public function prepareOptionsForExport( $data ) {
		$data = parent::prepareOptionsForExport( $data );
		$data[PostmanOptions::SENDORA_API_KEY] = PostmanOptions::getInstance()->getSendoraApiKey();
		return $data;
	}
}
endif;
