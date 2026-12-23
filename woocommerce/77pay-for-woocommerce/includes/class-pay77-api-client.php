<?php

defined( 'ABSPATH' ) || exit;

class Pay77_API_Client {

	const DEFAULT_BASE_URL = 'https://77.me/api';

	private $base_url;
	private $api_key;
	private $debug;

	public function __construct( $base_url, $api_key, $debug = false ) {
		$this->base_url = untrailingslashit( trim( (string) $base_url ) ?: self::DEFAULT_BASE_URL );
		$this->api_key  = trim( (string) $api_key );
		$this->debug    = (bool) $debug;
	}

	public function create_invoice( array $invoice ) {
		return $this->request( 'POST', '/v1/invoices/public', array( 'invoice' => $invoice ) );
	}

	public function get_invoice( $invoice_id ) {
		return $this->request( 'GET', '/v1/invoices/public/' . rawurlencode( $invoice_id ) );
	}

	public function delete_invoice( $invoice_id ) {
		return $this->request( 'DELETE', '/v1/invoices/public/' . rawurlencode( $invoice_id ) );
	}

	public function list_invoices( $limit = 1 ) {
		return $this->request( 'GET', '/v1/invoices/public?limit=' . absint( $limit ) );
	}

	public function get_crypto_currencies() {
		return $this->request( 'GET', '/v1/currencies/crypto', null, false );
	}

	private function request( $method, $path, $body = null, $authenticated = true ) {
		$url  = $this->base_url . $path;
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
				'User-Agent'   => 'Pay77-WooCommerce/' . PAY77_VERSION . ' WordPress/' . get_bloginfo( 'version' ),
			),
		);

		if ( $authenticated ) {
			$args['headers']['X-API-KEY'] = $this->api_key;
		}

		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$this->log( sprintf( '%s %s %s', $method, $url, null !== $body ? $args['body'] : '' ) );

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->log( 'Transport error: ' . $response->get_error_message(), 'error' );
			return $response;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		$this->log( sprintf( 'Response %d: %s', $code, $raw_body ) );

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'pay77_api_error',
				$this->error_message( $code, is_array( $data ) ? $data : array() ),
				array(
					'status' => $code,
					'body'   => $data,
				)
			);
		}

		return is_array( $data ) ? $data : array();
	}

	private function error_message( $code, array $data ) {
		if ( 401 === $code ) {
			return __( '77 Pay rejected the API key. Check the key in the gateway settings.', '77pay-for-woocommerce' );
		}

		if ( 404 === $code ) {
			return __( '77 Pay invoice was not found.', '77pay-for-woocommerce' );
		}

		$messages = array();

		if ( isset( $data['errors'] ) ) {
			$errors = $data['errors'];
			if ( is_string( $errors ) ) {
				$decoded = json_decode( $errors, true );
				$errors  = is_array( $decoded ) ? $decoded : array( $errors );
			}
			foreach ( (array) $errors as $key => $value ) {
				$value = is_array( $value ) ? implode( ', ', array_map( 'strval', $value ) ) : (string) $value;
				$messages[] = is_string( $key ) ? $key . ': ' . $value : $value;
			}
		} elseif ( isset( $data['message'] ) ) {
			$messages[] = (string) $data['message'];
		} elseif ( isset( $data['error'] ) ) {
			$messages[] = (string) $data['error'];
		}

		if ( empty( $messages ) ) {
			return sprintf( __( '77 Pay API responded with HTTP %d.', '77pay-for-woocommerce' ), $code );
		}

		return implode( '; ', $messages );
	}

	private function log( $message, $level = 'debug' ) {
		if ( ! $this->debug && 'error' !== $level ) {
			return;
		}

		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		wc_get_logger()->log( $level, $message, array( 'source' => 'pay77' ) );
	}
}
