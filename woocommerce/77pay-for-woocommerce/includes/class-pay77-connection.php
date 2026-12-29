<?php
defined( 'ABSPATH' ) || exit;

final class Pay77_Connection {
	const TEST = 'pay77_production_test';
	const SIGNED = 'pay77_webhook_receipt';

	private static function fingerprint( $gateway ) {
		$parts = array( Pay77_API_Client::DEFAULT_BASE_URL, trim( $gateway->get_option( 'api_key' ) ),
			preg_replace( '/\s+/', '', (string) $gateway->get_option( 'public_key' ) ), self::callback() );
		return hash_hmac( 'sha256', wp_json_encode( $parts ), wp_salt() );
	}

	private static function callback() {
		return (string) apply_filters( 'pay77_webhook_url', WC()->api_request_url( PAY77_GATEWAY_ID ) );
	}

	private static function public_callback() {
		$url = self::callback();
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && strpos( $host, '.' ) !== false
			&& ! preg_match( '/\.(local|localhost|test|invalid)$/', $host )
			&& ( ! filter_var( $host, FILTER_VALIDATE_IP ) || filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) );
	}

	public static function record_webhook( $gateway ) {
		update_option( self::SIGNED, array( 'key' => self::fingerprint( $gateway ), 'at' => time() ), false );
	}

	private static function probe( $gateway, $force = false ) {
		$key = 'pay77_check_' . self::fingerprint( $gateway );
		$cached = get_transient( $key );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}
		$result = $gateway->api_client()->list_invoices( 1 );
		$check = array( 'ok' => ! is_wp_error( $result ) && is_array( $result['invoices'] ?? null ), 'at' => time() );
		set_transient( $key, $check, MINUTE_IN_SECONDS );
		return $check;
	}

	private static function nonce_action( $gateway ) {
		return 'pay77_test_' . self::fingerprint( $gateway ) . '_' . (int) get_option( self::TEST );
	}

	public static function panel( $gateway ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}
		$api = '' !== trim( (string) $gateway->get_option( 'api_key' ) );
		$pem = trim( (string) $gateway->get_option( 'public_key' ) );
		$valid = Pay77_API_Client::validPublicKey( $pem );
		$bits = $valid ? openssl_pkey_get_details( openssl_pkey_get_public( $pem ) )['bits'] : 0;
		$check = $api ? self::probe( $gateway ) : null;
		$receipt = get_option( self::SIGNED, array() );
		$signed = ( $receipt['key'] ?? '' ) === self::fingerprint( $gateway );
		$public = self::public_callback();
		$id = (int) get_option( self::TEST );
		$order = $id ? wc_get_order( $id ) : false;
		$matches = $order && $order->get_meta( '_pay77_test' ) === self::fingerprint( $gateway );
		$paid = $matches && $order->is_paid();
		$link = $matches && $order->has_status( 'pending' ) && ! $paid && 'pay77' === $order->get_payment_method()
			&& 'USD' === $order->get_currency() && 1.0 === (float) $order->get_total()
			? esc_url( $order->get_meta( Pay77_Order_Sync::META_PAYMENT_URL ), array( 'https' ) ) : '';
		$nonce = wp_create_nonce( self::nonce_action( $gateway ) );
		// Keep the test separate from the WooCommerce settings form and its secrets.
		add_action( 'admin_footer', static function () use ( $nonce ) {
			printf(
				'<form id="pay77-test-form" method="post" action="%s"><input type="hidden" name="action" value="pay77_check_connection"><input type="hidden" name="nonce" value="%s"></form>',
				esc_url( admin_url( 'admin-post.php' ) ), esc_attr( $nonce )
			);
		} );
		$notice_key = 'pay77_test_notice_' . get_current_user_id();
		$notice = get_transient( $notice_key );
		if ( $notice ) {
			delete_transient( $notice_key );
		}
		wp_enqueue_style( 'pay77-settings', PAY77_PLUGIN_URL . 'assets/settings.css', array(), PAY77_VERSION );
		wp_enqueue_script( 'pay77-settings', PAY77_PLUGIN_URL . 'assets/js/settings.js', array(), PAY77_VERSION, true );
		ob_start();
		require __DIR__ . '/connection-panel.php';
		return ob_get_clean();
	}

	public static function check() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_shop_orders' ) || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
			self::finish_test( false, __( 'Refresh the settings page and check the last order before retrying.', '77pay-for-woocommerce' ), 403 );
		}
		$gateway = pay77_gateway();
		if ( ! $gateway || ! check_ajax_referer( self::nonce_action( $gateway ), 'nonce', false ) ) {
			self::finish_test( false, __( 'Refresh the settings page and check the last order before retrying.', '77pay-for-woocommerce' ), 403 );
		}
		if ( ! $gateway->get_option( 'api_key' ) || ! Pay77_API_Client::validPublicKey( $gateway->get_option( 'public_key' ) )
			|| ! self::probe( $gateway, true )['ok'] ) {
			self::finish_test( false, __( 'Check the saved API key and RSA public key.', '77pay-for-woocommerce' ) );
		}
		if ( ! self::public_callback() ) {
			self::finish_test( true, __( 'Keys checked. No invoice created. A public HTTPS webhook URL is required for the 1 USD test.', '77pay-for-woocommerce' ) );
		}
		if ( 'yes' !== $gateway->get_option( 'enabled' ) ) {
			self::finish_test( true, __( 'Keys checked. No invoice created. Enable 77 Pay and save changes first.', '77pay-for-woocommerce' ) );
		}
		try {
			require_once __DIR__ . '/Wait110.php';
			$lock = Pay77Wait110_WooCommerce::guard( 'admin_test_' . get_current_blog_id() );
			$result = self::ensure_order( $gateway );
		} catch ( Throwable $error ) {
			$result = false;
		}
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			$status = is_array( $data ) ? absint( $data['status'] ?? 0 ) : 0;
			$reason = $status ? 'HTTP ' . $status : sanitize_key( $result->get_error_code() );
			/* translators: 1: Order ID, 2: HTTP status or error code. */
			self::finish_test( false, sprintf( __( 'Order #%1$d has no payment link (%2$s). Check 77 Pay before retrying. No automatic retry.', '77pay-for-woocommerce' ), (int) get_option( self::TEST ), $reason ) );
		}
		if ( ! $result ) {
			self::finish_test( false, __( 'Check the last test order in WooCommerce and 77 Pay before retrying. No automatic retry will be made.', '77pay-for-woocommerce' ) );
		}
		self::finish_test( true );
	}

	private static function finish_test( $success, $message = null, $status = 200 ) {
		if ( wp_doing_ajax() ) {
			if ( $success ) {
				wp_send_json_success( $message );
			}
			wp_send_json_error( $message, $status );
		}
		if ( 403 === $status ) {
			wp_die( esc_html( $message ), '', array( 'response' => 403 ) );
		}
		if ( $message ) {
			set_transient( 'pay77_test_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=pay77#pay77-panel' ), 303 );
		exit;
	}

	private static function ensure_order( $gateway ) {
		$id = (int) get_option( self::TEST );
		if ( $id ) {
			$previous = wc_get_order( $id );
			if ( ! $previous || ! $previous->get_meta( '_pay77_test' ) ) {
				return false;
			}
			if ( ! $previous->is_paid() && ! in_array( $previous->get_meta( Pay77_Order_Sync::META_LAST_STATUS ), Pay77_Order_Sync::EXPIRED_STATUSES, true ) ) {
				if ( $previous->get_meta( '_pay77_test' ) !== self::fingerprint( $gateway ) || ! $previous->has_status( 'pending' ) ) {
					return false;
				}
				if ( $previous->get_meta( Pay77_Order_Sync::META_PAYMENT_URL ) ) {
					return true;
				}
				// A missing response does not prove that the invoice was never created.
				if ( $previous->get_meta( Pay77_Order_Sync::META_UID ) || $previous->get_meta( Pay77_Order_Sync::META_INVOICE_ID )
					|| 'pay77' !== $previous->get_payment_method() || 'USD' !== $previous->get_currency() || 1.0 !== (float) $previous->get_total()
					|| true !== apply_filters( 'pay77_reconciled_test_retry', false, $previous ) ) {
					return false;
				}
				return self::issue_test( $gateway, $previous );
			}
		}
		$order = wc_create_order( array( 'created_via' => 'pay77_test', 'status' => 'pending' ) );
		if ( is_wp_error( $order ) ) {
			return false;
		}
		$order->set_currency( 'USD' );
		$order->set_payment_method( $gateway );
		$order->update_meta_data( '_pay77_test', self::fingerprint( $gateway ) );
		$fee = new WC_Order_Item_Fee();
		$fee->set_name( '77 Pay integration test' );
		$fee->set_tax_status( 'none' );
		$fee->set_amount( 1 );
		$fee->set_total( 1 );
		$order->add_item( $fee );
		$order->calculate_totals( false );
		$order->save();
		// Record the order before the remote POST, including ambiguous timeouts.
		if ( 1.0 !== (float) $order->get_total() || 'USD' !== $order->get_currency()
			|| ! update_option( self::TEST, $order->get_id(), false ) ) {
			return false;
		}
		return self::issue_test( $gateway, $order );
	}

	private static function issue_test( $gateway, $order ) {
		$invoice = $gateway->create_invoice( $order );
		return is_wp_error( $invoice ) ? $invoice : ! empty( $invoice['payment_url'] );
	}
}
