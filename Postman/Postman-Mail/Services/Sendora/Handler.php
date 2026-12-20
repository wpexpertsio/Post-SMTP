<?php

class PostmanSendora extends PostmanServiceRequest {

	/**
	 * Success Code
	 */
	private $email_sent_code = 200;

	/**
	 * Server Key
	 */
	private $api_key = '';

	/**
	 * Base URL
	 */
	private $base_url = 'https://api.sendora.se';

	/**
	 * constructor PostmanSendora
	 *
	 * @param $api_key
	 */
	public function __construct( $api_key ) {
		$this->api_key = $api_key;
		parent::__construct( $this->base_url );
	}

	/**
	 * Prepares Header for Request
	 */
	private function get_headers() {
		return array(
			'Authorization' => 'Bearer ' . $this->api_key,
			'Content-Type'  => 'application/json',
			'Accept'        => 'application/json',
		);
	}

	/**
	 * Sends Email using Sendora's email endpoint
	 *
	 * @param $content
	 */
	public function send( $content ) {
		$content = wp_json_encode( $content );

		return $this->request(
			'POST',
			'/v1/email',
			$this->get_headers(),
			$content,
			$this->email_sent_code
		);
	}
}
