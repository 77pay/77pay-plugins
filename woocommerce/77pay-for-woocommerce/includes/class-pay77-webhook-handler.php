<?php

defined( 'ABSPATH' ) || exit;

class Pay77_Webhook_Handler {

	public static function handle() {
		$gateway = pay77_gateway();
		if ( ! $gateway ) {
			self::respond( 503, 'Gateway unavailable' );
		}

		$raw     = file_get_contents( 'php://input' );
		$payload = json_decode( (string) $raw, true );

		$gateway->log( 'Webhook received' );

		if ( ! is_array( $payload ) ) {
			self::respond( 400, 'Invalid JSON' );
		}

		$uid = '';
		if ( ! empty( $payload['uid'] ) ) {
			$uid = (string) $payload['uid'];
		} elseif ( ! empty( $payload['id'] ) ) {
			$uid = Pay77_Order_Sync::uid_from_invoice_id( $payload['id'] );
		}

		if ( '' === $uid ) {
			self::respond( 400, 'Missing invoice uid' );
		}

		$order = Pay77_Order_Sync::find_order_by_uid( $uid );
		if ( ! $order ) {
			$gateway->log( 'Webhook for unknown invoice uid ' . $uid, 'warning' );
			self::respond( 404, 'Order not found' );
		}

		$verified=false; $public_key = trim( (string) $gateway->get_option( 'public_key' ) );
		if ( '' !== $public_key ) {
			$signature = self::signature_from_request();
			if ( self::verify_signature( (string) $raw, $signature, $public_key ) ) {
				$verified=true; $gateway->log( 'Webhook signature verified for order #' . $order->get_id() );
			} else {
				$gateway->log( 'Webhook signature could not be verified for order #' . $order->get_id() . '; falling back to the API lookup.', 'warning' );
			}
		}

		$result = Pay77_Order_Sync::sync_order( $order, $gateway, $verified );
		if ( is_wp_error( $result ) ) {
			$gateway->log( 'Webhook sync failed for order #' . $order->get_id() . ': ' . $result->get_error_message(), 'error' );
			self::respond( 500, 'Sync failed' );
		}

		self::respond( 200, 'OK' );
	}

	public static function signature_from_request() {
		$candidates = array( 'HTTP_HTTP_PAYLOAD_SIGNATURE', 'HTTP_PAYLOAD_SIGNATURE', 'HTTP_X_PAYLOAD_SIGNATURE' );
		foreach ( $candidates as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				return trim( wp_unslash( $_SERVER[ $key ] ) );
			}
		}

		if ( function_exists( 'getallheaders' ) ) {
			foreach ( (array) getallheaders() as $name => $value ) {
				$normalized = strtolower( str_replace( '-', '_', $name ) );
				if ( in_array( $normalized, array( 'payload_signature', 'http_payload_signature', 'x_payload_signature' ), true ) ) {
					return trim( (string) $value );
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
