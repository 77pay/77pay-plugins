<?php

defined( 'ABSPATH' ) || exit;

class Pay77_Webhook_Handler {

	public static function handle() {
		$gateway = pay77_gateway();
		if ( ! $gateway ) {
			self::respond( 503, 'Gateway unavailable' );
		}

		// Signatures cover the exact request bytes. Only use validated identifiers below.
		$raw = file_get_contents( 'php://input', false, null, 0, 1048577 );
		if ( false === $raw || '' === $raw || strlen( $raw ) > 1048576 ) {
			self::respond( 400, 'Invalid body' );
		}
		$public_key = trim( (string) $gateway->get_option( 'public_key' ) );
		if ( ! self::verify_signature( $raw, self::signature_from_request(), $public_key ) ) {
			self::respond( 403, 'Invalid signature' );
		}

		$payload = json_decode( $raw, true, 32 );
		if ( ! is_array( $payload ) ) {
			self::respond( 400, 'Invalid JSON' );
		}
		$uid = array_key_exists( 'uid', $payload ) ? $payload['uid'] : '';
		if ( array_key_exists( 'id', $payload ) ) {
			if ( ! is_string( $payload['id'] ) || ! preg_match( '/\AINV([a-zA-Z0-9_-]{1,128})\z/', $payload['id'], $matches )
				|| ( array_key_exists( 'uid', $payload ) && $uid !== $matches[1] ) ) {
				self::respond( 400, 'Invalid invoice id' );
			}
			$uid = $matches[1];
		}
		if ( ! is_string( $uid ) || ! preg_match( '/\A[a-zA-Z0-9_-]{1,128}\z/', $uid ) ) {
			self::respond( 400, 'Invalid invoice uid' );
		}
		$uid = sanitize_text_field( $uid );

		$result = Pay77_Order_Sync::sync_webhook( $uid, $gateway );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( 'pay77_identity' === $result->get_error_code() || 404 === ( $data['status'] ?? 0 ) ) {
				$gateway->log( 'Webhook for unknown invoice', 'warning' );
				self::respond( 404, 'Order not found' );
			}
			$gateway->log( 'Webhook sync failed', 'error' );
			self::respond( 500, 'Sync failed' );
		}

		Pay77_Connection::record_webhook( $gateway );
		self::respond( 200, 'OK' );
	}

	private static function clean_signature( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 2048 || ! preg_match( '~\A[A-Za-z0-9+/_-]+={0,2}\z~', $value ) ) {
			return '';
		}
		return sanitize_text_field( $value );
	}

	public static function signature_from_request() {
		$candidates = array( 'HTTP_HTTP_PAYLOAD_SIGNATURE', 'HTTP_PAYLOAD_SIGNATURE', 'HTTP_X_PAYLOAD_SIGNATURE' );
		foreach ( $candidates as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				if ( ! is_string( $_SERVER[ $key ] ) ) {
					return '';
				}
				$signature = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				// Reject changed input instead of accepting a repaired signature.
				if ( ! hash_equals( $signature, wp_unslash( $_SERVER[ $key ] ) ) ) {
					return '';
				}
				return self::clean_signature( $signature );
			}
		}

		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				$normalized = strtolower( str_replace( '-', '_', $name ) );
				if ( in_array( $normalized, array( 'payload_signature', 'http_payload_signature', 'x_payload_signature' ), true ) ) {
					return self::clean_signature( $value );
				}
			}
		}

		return '';
	}

	public static function verify_signature( $payload, $encoded_signature, $public_key_pem ) {
		if ( '' === $encoded_signature || '' === $public_key_pem || ! function_exists( 'openssl_verify' ) ) {
			return false;
		}

		$signature = self::base64url_decode( $encoded_signature );
		if ( false === $signature || '' === $signature ) {
			return false;
		}

		$key = openssl_pkey_get_public( $public_key_pem );
		if ( false === $key ) {
			return false;
		}

		return 1 === openssl_verify( $payload, $signature, $key, OPENSSL_ALGO_SHA256 );
	}

	private static function base64url_decode( $value ) {
		$value = strtr( $value, '-_', '+/' );
		$pad   = strlen( $value ) % 4;
		if ( $pad ) {
			$value .= str_repeat( '=', 4 - $pad );
		}

		return base64_decode( $value, true );
	}

	private static function respond( $code, $message ) {
		status_header( $code );
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $message );
		exit;
	}
}
