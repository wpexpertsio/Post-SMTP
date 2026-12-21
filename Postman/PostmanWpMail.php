<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}
if ( ! class_exists( 'PostmanWpMail' ) ) {

	/**
	 * Moved this code into a class so it could be used by both wp_mail() and PostmanSendTestEmailController
	 *
	 * @author jasonhendriks
	 */
	class PostmanWpMail {
		private $exception;
		private $transcript;
		private $totalTime;
		private $logger;

		/**
		 * Load the dependencies
		 */
		public function init() {
			$this->logger = new PostmanLogger( get_class( $this ) );
			require_once 'Postman-Mail/PostmanMessage.php';
			require_once 'Postman-Email-Log/PostmanEmailLogService.php';
			require_once 'Postman-Mail/PostmanMailEngine.php';
			require_once 'Postman-Auth/PostmanAuthenticationManagerFactory.php';
			require_once 'PostmanState.php';

			PostmanEmailLogService::getInstance();
		}

		/**
		 * This methods follows the wp_mail function interface, but implements it Postman-style.
		 * Exceptions are held for later inspection.
		 * An instance of PostmanState updates the success/fail tally.
		 *
		 * @param mixed $to
		 * @param mixed $subject
		 * @param mixed $body
		 * @param mixed $headers
		 * @param mixed $attachments
		 * @return boolean
		 */
		public function send( $to, $subject, $message, $headers = '', $attachments = array() ) {

			// initialize for sending
			$this->init();

			// build the message
			$postmanMessage = $this->processWpMailCall( $to, $subject, $message, $headers, $attachments );

			/*
			 * Build the email log entry from the *final* message, after all wp_mail
			 * filters and header parsing have been applied.
			 *
			 * This makes the log reflect what was actually sent to the recipient
			 * (subject, body, headers, recipients), instead of the raw wp_mail()
			 * arguments.
			 */
			$log = new PostmanEmailLog();
			$log->originalTo      = $this->format_recipients_for_log( $postmanMessage->getToRecipients() );
			$log->originalSubject = $postmanMessage->getSubject();
			$log->originalMessage = $postmanMessage->getBody();
			$log->originalHeaders = $this->flatten_headers_for_log( $postmanMessage );

			// send the message and return the result
			return $this->sendMessage( $postmanMessage, $log );
		}

		/**
		 * Convert PostmanEmailAddress recipients to a string suitable for logging
		 * and for passing back into wp_mail() when resending.
		 *
		 * @param array $recipients Array of PostmanEmailAddress objects.
		 *
		 * @return string Comma separated list of recipients in "Name <email>" format.
		 */
		private function format_recipients_for_log( $recipients ) {
			if ( empty( $recipients ) || ! is_array( $recipients ) ) {
				return '';
			}

			$emails = array();

			foreach ( $recipients as $recipient ) {
				if ( $recipient instanceof PostmanEmailAddress ) {
					$emails[] = $recipient->format();
				}
			}

			return implode( ', ', $emails );
		}

		/**
		 * Build a wp_mail()-compatible headers string from the PostmanMessage.
		 *
		 * Historically we stored the original $headers argument exactly as it was
		 * passed into wp_mail(). To keep resend behaviour working while still
		 * reflecting the final email, we reconstruct the headers from the parsed
		 * PostmanMessage structure.
		 *
		 * @param PostmanMessage $message
		 *
		 * @return string Header lines separated by "\r\n".
		 */
		private function flatten_headers_for_log( PostmanMessage $message ) {
			$lines = array();

			// Generic headers collected during parsing (X-*, custom headers, etc).
			foreach ( (array) $message->getHeaders() as $header ) {
				if ( isset( $header['name'], $header['content'] ) && '' !== trim( $header['content'] ) ) {
					$lines[] = trim( $header['name'] ) . ': ' . trim( $header['content'] );
				}
			}

			// Explicit Reply-To header if present.
			if ( $message->getReplyTo() instanceof PostmanEmailAddress ) {
				$lines[] = 'Reply-To: ' . $message->getReplyTo()->format();
			}

			// Content-Type + charset.
			if ( $message->getContentType() ) {
				$header = 'Content-Type: ' . $message->getContentType();
				if ( $message->getCharset() ) {
					$header .= '; charset=' . $message->getCharset();
				}
				$lines[] = $header;
			}

			return implode( "\r\n", array_unique( $lines ) );
		}

        /**
         * @param PostmanMessage $message
         * @return PostmanMessage
         */
		private function apply_default_headers( $message ) {
			$headers[] = 'Message-ID: ' . $this->createMessageId();
			$message->addHeaders($headers);
		}

		/**
		 * Creates the Message-ID
		 *
		 * @return string
		 */
		public function createMessageId() {

			$id = md5(uniqid(time()));

			if (isset($_SERVER["SERVER_NAME"])) {
				$hostName = sanitize_text_field($_SERVER["SERVER_NAME"]);
			} else {
				$hostName = php_uname('n');
			}

			return $id . '@' . str_replace('www.', '', $hostName);

		}

		/**
		 * Builds a PostmanMessage based on the WordPress wp_mail parameters
		 *
		 * @param mixed $to
		 * @param mixed $subject
		 * @param mixed $message
		 * @param mixed $headers
		 * @param mixed $attachments
		 */
		public function processWpMailCall( $to, $subject, $message, $headers, $attachments ) {
			$this->logger->trace( 'wp_mail parameters before applying WordPress wp_mail filter:' );
			$this->traceParameters( $to, $subject, $message, $headers, $attachments );

			/**
			 * Filter the wp_mail() arguments.
			 *
			 * @since 1.5.4
			 *
			 * @param array $args
			 *        	A compacted array of wp_mail() arguments, including the "to" email,
			 *        	subject, message, headers, and attachments values.
			 */
			$atts = apply_filters( 'wp_mail', compact( 'to', 'subject', 'message', 'headers', 'attachments' ) );

			if ( isset( $atts ['to'] ) ) {
				$to = $atts ['to'];
			}

			if ( isset( $atts ['subject'] ) ) {
				$subject = $atts ['subject'];
			}

			if ( isset( $atts ['message'] ) ) {
				$message = $atts ['message'];
			}

			if ( isset( $atts ['headers'] ) ) {
				$headers = $atts ['headers'];
			}

			if ( isset( $atts ['attachments'] ) ) {
				$attachments = $atts ['attachments'];
			}

			if ( ! is_array( $attachments ) ) {
				$attachments = explode( "\n", str_replace( "\r\n", "\n", $attachments ) );
			}

			$this->logger->trace( 'wp_mail parameters after applying WordPress wp_mail filter:' );
			$this->traceParameters( $to, $subject, $message, $headers, $attachments );

			// Postman API: register the response hook
			add_filter( 'postman_wp_mail_result', array(
					$this,
					'postman_wp_mail_result',
			) );

			// create the message
			$postmanMessage = $this->createNewMessage();
			$this->populateMessageFromWpMailParams( $postmanMessage, $to, $subject, $message, $headers, $attachments );

			// return the message
			return $postmanMessage;
		}

		/**
		 * Creates a new instance of PostmanMessage with a pre-set From and Reply-To
		 *
		 * @return PostmanMessage
		 */
		public function createNewMessage() {
			$message = new PostmanMessage();
			$options = PostmanOptions::getInstance();
			// the From is set now so that it can be overridden
			$transport = apply_filters( 'post_smtp_wp_mail_transport', null );
			if ( ! $transport instanceof PostmanModuleTransport ) {
				$transport = PostmanTransportRegistry::getInstance()->getActiveTransport();
			}
			if ( $transport !== null ) {
				$fromEmail = $transport->getFromEmailAddress();
				$fromName = $transport->getFromName();
			} else {
				// fallback to options or defaults if transport is null
				$fromEmail = $options->getMessageSenderEmail();
				$fromName = $options->getMessageSenderName();
			}
			$message->setFrom( $fromEmail, $fromName );
			// the Reply-To is set now so that it can be overridden
			$message->setReplyTo( $options->getReplyTo() );
			$message->setCharset( get_bloginfo( 'charset' ) );
			return $message;
		}

		/**
		 * A convenient place for any code to inject a constructed PostmanMessage
		 * (for example, from MyMail)
		 *
		 * The body parts may be set already at this time.
		 *
		 * @param PostmanMessage $message
		 * @return boolean
		 */
		public function sendMessage( PostmanMessage $message, PostmanEmailLog $log ) {

			$this->apply_default_headers( $message );

			// get the Options and AuthToken
			$options = PostmanOptions::getInstance();
			$authorizationToken = PostmanOAuthToken::getInstance();

			/**
			 * Hydrate legacy postman_options from the revamp connection row (primary or fallback).
			 */
			do_action( 'post_smtp_prepare_legacy_mail_send', (bool) $options->is_fallback );

			// get the transport and create the transportConfig and engine
			$transport = apply_filters( 'post_smtp_wp_mail_transport', null );
			if ( ! $transport instanceof PostmanModuleTransport ) {
				$transport = PostmanTransportRegistry::getInstance()->getActiveTransport();
			}

			// create the Mail Engine
			$engine = $transport->createMailEngine();

			$testMode = apply_filters( 'postman_test_email', false );

			// add plugin-specific attributes to PostmanMessage
			$message->addHeaders( $options->getAdditionalHeaders() );
			// Forced To/Cc/Bcc break trial mailers (e.g. Elastic Email allows only the account email on test plans).
			if ( ! $testMode ) {
				$message->addTo( $options->getForcedToRecipients() );
				$message->addCc( $options->getForcedCcRecipients() );
				$message->addBcc( $options->getForcedBccRecipients() );
			}

			// Ensure originalTo reflects the final list of all \"To\" recipients,
			// including any global \"To Recipient(s)\" configured in Settings.
			$log->originalTo = $this->format_recipients_for_log( $message->getToRecipients() );

			// apply the WordPress filters
			// may impact the from address, from email, charset and content-type
			$message->applyFilters();

			// create the body parts (if they are both missing)
			if ( $message->isBodyPartsEmpty() ) {
				$message->createBodyParts();
			}

			if ( $this->logger->isDebug() ) {
				$this->logger->debug( 'testMode=' . $testMode );
			}

			// start the clock
			$startTime = microtime( true ) * 1000;

			try {

				// prepare the message
				$message->validate( $transport );

				// send the message
				if ( $options->getRunMode() == PostmanOptions::RUN_MODE_PRODUCTION ) {
					if ( $transport->isLockingRequired() ) {
						PostmanUtils::lock();
						// may throw an exception attempting to contact the OAuth2 provider
						$this->ensureAuthtokenIsUpdated( $transport, $options, $authorizationToken );
					}

					$this->logger->debug( 'Sending mail' );

					// may throw an exception attempting to contact the SMTP server
					/**
					 * Filters to send email or not
					 * 
					 * @param bool $send_email
					 * @since 2.5.0
					 * @version 1.0.0
					 */
					if ( $send_email = apply_filters( 'post_smtp_do_send_email', true ) && apply_filters( 'post_smtp_send_email', true ) ) {

						$engine->send( $message );

					} else {
						$this->transcript = 'Bypassed By MailControl For Post SMTP';
					}

					// increment the success counter, unless we are just tesitng
					if ( ! $testMode ) {
						PostmanState::getInstance()->incrementSuccessfulDelivery();
					}
				}

				// clean up
				$this->postSend( $engine, $startTime, $options, $transport );

				   /**
					* Do stuff after successful delivery
					*/
				   if ($transport !== null) {
					   do_action( 'post_smtp_on_success', $log, $message, $engine->getTranscript(), $transport );
				   } else {
					   if ($this->logger) {
						   $this->logger->warning('Transport is null, skipping post_smtp_on_success action to avoid fatal error.');
					   }
				   }
				   // return successful
				   return true;
			} catch ( Exception $e ) {
				// save the error for later
				$this->exception = $e;

				// write the error to the PHP log
				$this->logger->error( get_class( $e ) . ' code=' . $e->getCode() . ' message=' . trim( $e->getMessage() ) );

				// increment the failure counter, unless we are just tesitng
				if ( ! $testMode && $options->getRunMode() == PostmanOptions::RUN_MODE_PRODUCTION ) {
					PostmanState::getInstance()->incrementFailedDelivery();
				}

				// clean up
				$this->postSend( $engine, $startTime, $options, $transport );


				   /**
					* Do stuff after failed delivery
					*/
				   if ($transport !== null) {
					   do_action( 'post_smtp_on_failed', $log, $message, $engine->getTranscript(), $transport, $e->getMessage() );
				   } else {
					   if ($this->logger) {
						   $this->logger->warning('Transport is null, skipping post_smtp_on_failed action to avoid fatal error.');
					   }
				   }

				   // Fallback
				   if ( $this->fallback( $log, $message, $options ) ) {

					   return true;

				}

				$mail_error_data = array(
					'to' => $message->getToRecipients(),
					'subject' => $message->getSubject(),
					'message' => $message->getBody(),
					'headers' => $message->getHeaders(),
					'attachments' => $message->getAttachments()
				);
				$mail_error_data['phpmailer_exception_code'] = $e->getCode();

				do_action( 'wp_mail_failed', new WP_Error( 'wp_mail_failed', $e->getMessage(), $mail_error_data ) );

				// return failure
				if ( PostmanOptions::getInstance()->getSmtpMailer() == 'phpmailer' ) {
					throw new phpmailerException($e->getMessage(), $e->getCode());
				}
				return false;

			}
		}

		private function fallback( $log, $postMessage, $options ) {

			if ( apply_filters( 'post_smtp_test_email_skip_fallback', false ) ) {
				return false;
			}

			if ( $options->is_fallback ) {
				return false;
			}

			$legacy_global_on = ( $options->getFallbackIsEnabled() && $options->getFallbackIsEnabled() == 'yes' );

			$indices = Postman_Connection_Resolver::get_enabled_fallback_indices();
			if ( ! empty( $indices ) ) {
				foreach ( $indices as $index ) {
					Postman_Connection_Resolver::set_fallback_index_override( $index );
					$options->is_fallback = true;
					/**
					 * Fires before a fallback connection attempt (primary failure is already logged).
					 * Extensions that force log updates via post_smtp_update_email_log_id should detach
					 * so the fallback attempt inserts a new row instead of overwriting the failed primary log.
					 *
					 * @param PostmanEmailLog  $log
					 * @param PostmanMessage   $postMessage
					 */
					do_action( 'post_smtp_before_fallback_delivery', $log, $postMessage );
					if ( $this->sendMessage( $postMessage, $log ) ) {
						$options->is_fallback = false;
						Postman_Connection_Resolver::set_fallback_index_override( null );
						return true;
					}
				}
				$options->is_fallback = false;
				Postman_Connection_Resolver::set_fallback_index_override( null );
				return false;
			}

			if ( $legacy_global_on ) {
				$options->is_fallback = true;
				do_action( 'post_smtp_before_fallback_delivery', $log, $postMessage );
				$status               = $this->sendMessage( $postMessage, $log );
				$options->is_fallback = false;
				return $status;
			}

			$options->is_fallback = false;
			return false;
		}

		/**
		 * Clean up after sending the mail
		 *
		 * @param PostmanZendMailEngine $engine
		 * @param mixed               $startTime
		 */
		private function postSend( PostmanMailEngine $engine, $startTime, PostmanOptions $options, PostmanModuleTransport $transport ) {
			// save the transcript
			$this->transcript = $engine->getTranscript();

			// log the transcript
			if ( $this->logger->isTrace() ) {
				$this->logger->trace( 'Transcript:' );
				$this->logger->trace( $this->transcript );
			}

			// delete the semaphore
			if ( $transport->isLockingRequired() ) {
				PostmanUtils::unlock();
			}

			// stop the clock
			$endTime = microtime( true ) * 1000;
			$this->totalTime = $endTime - $startTime;
		}

		/**
		 * Returns the result of the last call to send()
		 *
		 * @return multitype:Exception NULL
		 */
		function postman_wp_mail_result() {
			$result = array(
					'time' => $this->totalTime,
					'exception' => $this->exception,
					'transcript' => $this->transcript,
			);
			return $result;
		}

		/**
		 */
		private function ensureAuthtokenIsUpdated( PostmanModuleTransport $transport, PostmanOptions $options, PostmanOAuthToken $authorizationToken ) {
			assert( ! empty( $transport ) );
			assert( ! empty( $options ) );
			assert( ! empty( $authorizationToken ) );
			if ( apply_filters( 'post_smtp_skip_oauth_token_refresh', false, $transport, $options, $authorizationToken ) ) {
				return;
			}
			$client_id     = trim( (string) $options->getClientId() );
			$client_secret = trim( (string) $options->getClientSecret() );
			if ( $transport->isOAuthUsed( $options->getAuthenticationType() )
				&& $transport->isServiceProviderGoogle( $options->getHostname() )
				&& ( '' === $client_id || '' === $client_secret ) ) {
				$this->logger->debug( 'Skipping OAuth token refresh: Gmail without local client credentials (one-click).' );
				return;
			}
			// ensure the token is up-to-date
			$this->logger->debug( 'Ensuring Access Token is up-to-date' );
			// interact with the Authentication Manager
			$wpMailAuthManager = PostmanAuthenticationManagerFactory::getInstance()->createAuthenticationManager();
			if ( $wpMailAuthManager->isAccessTokenExpired() ) {
				$this->logger->debug( 'Access Token has expired, attempting refresh' );
				$wpMailAuthManager->refreshToken();
				$authorizationToken->save();
			}
		}

		/**
		 * Aggregates all the content into a Message to be sent to the MailEngine
		 *
		 * @param mixed $to
		 * @param mixed $subject
		 * @param mixed $body
		 * @param mixed $headers
		 * @param mixed $attachments
		 */
		private function populateMessageFromWpMailParams( PostmanMessage $message, $to, $subject, $body, $headers, $attachments ) {
			$message->addHeaders( $headers );
			$message->setBody( $body );
			$message->setSubject( $subject );
			$message->addTo( $to );
			$message->setAttachments( $attachments );
			return $message;
		}

		/**
		 * Trace the parameters to aid in debugging
		 *
		 * @param mixed $to
		 * @param mixed $subject
		 * @param mixed $body
		 * @param mixed $headers
		 * @param mixed $attachments
		 */
		private function traceParameters( $to, $subject, $message, $headers, $attachments ) {
			$this->logger->trace( 'to:' );
			$this->logger->trace( $to );
			$this->logger->trace( 'subject:' );
			$this->logger->trace( $subject );
			$this->logger->trace( 'headers:' );
			$this->logger->trace( $headers );
			$this->logger->trace( 'attachments:' );
			$this->logger->trace( $attachments );
			$this->logger->trace( 'message:' );
			$this->logger->trace( $message );
		}
	}
}