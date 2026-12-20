<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! class_exists( 'PostmanSendoraMailEngine' ) ) :

require_once 'Services/Sendora/Handler.php';

class PostmanSendoraMailEngine implements PostmanMailEngine {

	/**
	 * Headers that Sendora writes itself. Its API refuses an email that sets one of them.
	 */
	const RESERVED_HEADERS = array(
		'from',
		'sender',
		'to',
		'cc',
		'bcc',
		'subject',
		'date',
		'message-id',
		'mime-version',
		'return-path',
		'received',
		'delivered-to',
		'dkim-signature',
		'domainkey-signature',
		'authentication-results',
		'received-spf',
	);

	const RESERVED_HEADER_PREFIXES = array( 'content-', 'resent-', 'arc-', 'x-kumo' );

	protected $logger;
	private $transcript;
	private $api_key;

	public function __construct( $api_key ) {
		assert( ! empty( $api_key ) );

		$this->api_key = $api_key;
		$this->logger  = new PostmanLogger( get_class( $this ) );
	}

	public function getTranscript() {
		return $this->transcript;
	}

	private function addAttachmentsToMail( PostmanMessage $message ) {
		$attachments = $message->getAttachments();
		$attArray    = is_array( $attachments ) ? $attachments : explode( PHP_EOL, $attachments );
		$result      = array();

		foreach ( $attArray as $name => $file ) {
			if ( ! empty( $file ) ) {
				$this->logger->debug( 'Adding attachment: ' . $file );
				$file_type = wp_check_filetype( $file );
				$result[]  = array(
					// wp_mail() takes a file name as the array key.
					'name'        => is_string( $name ) && '' !== $name ? $name : basename( $file ),
					'content'     => base64_encode( file_get_contents( $file ) ),
					'contentType' => ! empty( $file_type['type'] ) ? $file_type['type'] : 'application/octet-stream',
				);
			}
		}

		return $result;
	}

	private function formatRecipient( PostmanEmailAddress $recipient ) {
		$formatted = array(
			'email' => $recipient->getEmail(),
		);

		$name = trim( (string) $recipient->getName() );
		if ( '' !== $name ) {
			$formatted['name'] = $name;
		}

		return $formatted;
	}

	private function formatRecipients( $recipients, $desc ) {
		$formatted  = array();
		$duplicates = array();

		foreach ( (array) $recipients as $recipient ) {
			if ( ! in_array( $recipient->getEmail(), $duplicates, true ) ) {
				$recipient->log( $this->logger, $desc );
				$formatted[]  = $this->formatRecipient( $recipient );
				$duplicates[] = $recipient->getEmail();
			}
		}

		return $formatted;
	}

	private function isReservedHeader( $name ) {
		$name = strtolower( $name );

		if ( in_array( $name, self::RESERVED_HEADERS, true ) ) {
			return true;
		}

		foreach ( self::RESERVED_HEADER_PREFIXES as $prefix ) {
			if ( 0 === strpos( $name, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	private function addHeadersToMail( PostmanMessage $message ) {
		$options = PostmanOptions::getInstance();
		$headers = array();

		if ( ! $options->isStealthModeEnabled() ) {
			$pluginData          = apply_filters( 'postman_get_plugin_metadata', null );
			$headers['x-mailer'] = array( 'X-Mailer', sprintf( 'Postman SMTP %s for WordPress (%s)', $pluginData['version'], 'https://wordpress.org/plugins/post-smtp/' ) );
		}

		foreach ( (array) $message->getHeaders() as $header ) {
			$name    = $header['name'];
			$content = $header['content'];

			if ( $this->isReservedHeader( $name ) ) {
				$this->logger->debug( sprintf( 'Leaving out header %s, which Sendora sets itself', $name ) );
			} elseif ( ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9-]{0,63}$/', $name ) || ! preg_match( '/^[^\p{Cc}]{1,998}$/u', $content ) ) {
				$this->logger->debug( sprintf( 'Leaving out header %s, which Sendora would refuse', $name ) );
			} else {
				$this->logger->debug( sprintf( 'Adding user header %s', $name ) );
				$headers[ strtolower( $name ) ] = array( $name, $content );
			}
		}

		$replyTo = $message->getReplyTo();
		if ( isset( $replyTo ) ) {
			$headers['reply-to'] = array( 'Reply-To', $replyTo->format() );
		}

		$result = array();
		foreach ( $headers as $header ) {
			$result[ $header[0] ] = $header[1];
		}

		return $result;
	}

	public function send( PostmanMessage $message ) {
		$options = PostmanOptions::getInstance();

		$sendora     = new PostmanSendora( $this->api_key );
		$sender      = $message->getFromAddress();
		$senderEmail = ! empty( $sender->getEmail() ) ? $sender->getEmail() : $options->getMessageSenderEmail();
		$senderName  = ! empty( $sender->getName() ) ? $sender->getName() : $options->getMessageSenderName();
		$sender->log( $this->logger, 'From' );

		$sendEmail = array(
			'from'    => $this->formatRecipient( new PostmanEmailAddress( $senderEmail, $senderName ) ),
			'to'      => $this->formatRecipients( $message->getToRecipients(), 'To' ),
			'subject' => $message->getSubject(),
		);

		$cc = $this->formatRecipients( $message->getCcRecipients(), 'Cc' );
		if ( ! empty( $cc ) ) {
			$sendEmail['cc'] = $cc;
		}

		$bcc = $this->formatRecipients( $message->getBccRecipients(), 'Bcc' );
		if ( ! empty( $bcc ) ) {
			$sendEmail['bcc'] = $bcc;
		}

		$textPart = $message->getBodyTextPart();
		if ( ! empty( $textPart ) ) {
			$this->logger->debug( 'Adding body as text' );
			$sendEmail['text'] = $textPart;
		}

		$htmlPart = $message->getBodyHtmlPart();
		if ( ! empty( $htmlPart ) ) {
			$this->logger->debug( 'Adding body as html' );
			$sendEmail['html'] = $htmlPart;
		}

		$headers = $this->addHeadersToMail( $message );
		if ( ! empty( $headers ) ) {
			$sendEmail['headers'] = $headers;
		}

		$this->logger->debug( 'Adding attachments' );
		$attachments = $this->addAttachmentsToMail( $message );
		if ( ! empty( $attachments ) ) {
			$sendEmail['attachments'] = $attachments;
		}

		try {
			if ( $this->logger->isDebug() ) {
				$this->logger->debug( 'Sending mail' );
			}

			$response = $sendora->send( $sendEmail );

			$this->transcript  = PostmanUtils::format_for_transcript( $response );
			$this->transcript .= PostmanModuleTransport::RAW_MESSAGE_FOLLOWS;
			$this->transcript .= PostmanUtils::format_for_transcript( $sendEmail );
			$this->logger->debug( 'Transcript=' . $this->transcript );
		} catch ( Exception $e ) {
			$this->transcript  = $e->getMessage();
			$this->transcript .= PostmanModuleTransport::RAW_MESSAGE_FOLLOWS;
			$this->transcript .= PostmanUtils::format_for_transcript( $sendEmail );
			$this->logger->debug( 'Transcript=' . $this->transcript );

			throw $e;
		}
	}
}
endif;
