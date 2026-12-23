<?php

defined( 'ABSPATH' ) || exit;

class Pay77_Order_Sync {

	const META_UID               = '_pay77_invoice_uid';
	const META_INVOICE_ID        = '_pay77_invoice_id';
	const META_PAYMENT_URL       = '_pay77_payment_url';
	const META_LAST_STATUS       = '_pay77_last_status';
	const META_EXPECTED_AMOUNT   = '_pay77_expected_amount';
	const META_EXPECTED_CURRENCY = '_pay77_expected_currency';

	const PENDING_STATUSES = array( 'created', 'trade_initiated', 'searching_transaction', 'awaiting_confirmation', 'awaiting_crypto_currency' );
	const FAILED_STATUSES  = array( 'offer_not_found', 'trade_cancelled', 'init_trade_error', 'aml_fired' );
	const EXPIRED_STATUSES = array( 'past_due' );

	public static function invoice_id_from_uid( $uid ) {
		return 'INV' . $uid;
	}

	public static function uid_from_invoice_id( $invoice_id ) {
		$invoice_id = (string) $invoice_id;

		return 0 === strpos( $invoice_id, 'INV' ) ? substr( $invoice_id, 3 ) : $invoice_id;
	}

	public static function find_order_by_uid( $uid ) {
		$uid = sanitize_text_field( (string) $uid );
		if ( '' === $uid ) {
			return null;
		}

		$order_id = self::hpos_enabled() ? self::order_id_from_hpos_meta( $uid ) : self::order_id_from_postmeta( $uid );
		if ( ! $order_id ) {
			return null;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || $order->get_payment_method() !== PAY77_GATEWAY_ID ) {
			return null;
		}

		return $order;
	}

	private static function hpos_enabled() {
		return class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	private static function order_id_from_hpos_meta( $uid ) {
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'return'     => 'ids',
				'meta_query' => array(
					array(
						'key'   => self::META_UID,
						'value' => $uid,
					),
				),
			)
		);

		return ! empty( $orders ) ? (int) $orders[0] : 0;
	}

	private static function order_id_from_postmeta( $uid ) {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s ORDER BY post_id DESC LIMIT 1",
				self::META_UID,
				$uid
			)
		);
	}

	public static function store_invoice( WC_Order $order, array $invoice, $expected_amount, $expected_currency ) {
		$uid = isset( $invoice['uid'] ) ? $invoice['uid'] : self::uid_from_invoice_id( $invoice['id'] );

		$order->update_meta_data( self::META_UID, $uid );
		$order->update_meta_data( self::META_INVOICE_ID, isset( $invoice['id'] ) ? $invoice['id'] : self::invoice_id_from_uid( $uid ) );
		$order->update_meta_data( self::META_PAYMENT_URL, isset( $invoice['payment_url'] ) ? $invoice['payment_url'] : '' );
		$order->update_meta_data( self::META_LAST_STATUS, isset( $invoice['status'] ) ? $invoice['status'] : 'created' );
		$order->update_meta_data( self::META_EXPECTED_AMOUNT, (string) $expected_amount );
		$order->update_meta_data( self::META_EXPECTED_CURRENCY, (string) $expected_currency );
		$order->save();
	}

	public static function sync_order( WC_Order $order, Pay77_Gateway $gateway ) {
		$uid = $order->get_meta( self::META_UID );
		if ( '' === (string) $uid ) {
			return new WP_Error( 'pay77_no_invoice', __( 'The order has no 77 Pay invoice attached.', '77pay-for-woocommerce' ) );
		}

		$result = $gateway->api_client()->get_invoice( self::invoice_id_from_uid( $uid ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['invoice'] ) || ! is_array( $result['invoice'] ) ) {
			return new WP_Error( 'pay77_bad_response', __( '77 Pay API returned an unexpected response.', '77pay-for-woocommerce' ) );
		}

		self::apply_invoice( $order, $result['invoice'], $gateway );

		return $result['invoice'];
	}

	public static function apply_invoice( WC_Order $order, array $invoice, Pay77_Gateway $gateway ) {
		$status     = isset( $invoice['status'] ) ? (string) $invoice['status'] : '';
		$invoice_id = isset( $invoice['id'] ) ? (string) $invoice['id'] : self::invoice_id_from_uid( $order->get_meta( self::META_UID ) );

		if ( '' === $status || $order->get_payment_method() !== PAY77_GATEWAY_ID ) {
			return;
		}

		if ( ! empty( $invoice['merchant_invoice_id'] ) && (string) $invoice['merchant_invoice_id'] !== (string) $order->get_id() ) {
			$gateway->log( sprintf( 'Invoice %s belongs to merchant_invoice_id %s, not to order #%d; skipped.', $invoice_id, $invoice['merchant_invoice_id'], $order->get_id() ), 'error' );
			return;
		}

		if ( $order->get_meta( self::META_LAST_STATUS ) === $status && ( 'paid' !== $status || $order->is_paid() ) ) {
			return;
		}

		if ( 'paid' === $status ) {
			self::complete_payment( $order, $invoice, $invoice_id, $gateway );
		} elseif ( in_array( $status, self::EXPIRED_STATUSES, true ) ) {
			if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
				$order->update_status( 'cancelled', sprintf( __( '77 Pay invoice %s expired before it was paid.', '77pay-for-woocommerce' ), $invoice_id ) );
			}
		} elseif ( in_array( $status, self::FAILED_STATUSES, true ) ) {
			if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
				$order->update_status( 'failed', sprintf( __( '77 Pay invoice %1$s failed with status "%2$s".', '77pay-for-woocommerce' ), $invoice_id, $status ) );
			}
		} elseif ( in_array( $status, self::PENDING_STATUSES, true ) ) {
			if ( 'created' !== $status ) {
				$order->add_order_note( sprintf( __( '77 Pay invoice %1$s status changed to "%2$s".', '77pay-for-woocommerce' ), $invoice_id, $status ) );
			}
		}

		$order->update_meta_data( self::META_LAST_STATUS, $status );
		$order->save();
	}

	private static function complete_payment( WC_Order $order, array $invoice, $invoice_id, Pay77_Gateway $gateway ) {
		if ( $order->is_paid() ) {
			return;
		}

		$mismatch = self::amount_mismatch( $order, $invoice );
		if ( $mismatch ) {
			$order->update_status( 'on-hold', $mismatch );
			return;
		}

		$paid_amount = isset( $invoice['amount'] ) ? (string) $invoice['amount'] : '';
		$paid_code   = isset( $invoice['currency_code'] ) ? (string) $invoice['currency_code'] : '';

		$order->payment_complete( $invoice_id );
		$order->add_order_note(
			sprintf( __( '77 Pay invoice %1$s paid: %2$s %3$s received.', '77pay-for-woocommerce' ), $invoice_id, $paid_amount, $paid_code )
		);

		if ( 'completed' === $gateway->get_option( 'paid_order_status' ) && $order->has_status( 'processing' ) ) {
			$order->update_status( 'completed' );
		}
	}

	private static function amount_mismatch( WC_Order $order, array $invoice ) {
		$expected_amount   = (string) $order->get_meta( self::META_EXPECTED_AMOUNT );
		$expected_currency = strtoupper( (string) $order->get_meta( self::META_EXPECTED_CURRENCY ) );

		if ( '' === $expected_amount || '' === $expected_currency ) {
			return '';
		}

		$fiat_currency = strtoupper( (string) ( isset( $invoice['fiat_currency_code'] ) ? $invoice['fiat_currency_code'] : '' ) );

		if ( $fiat_currency === $expected_currency && isset( $invoice['fiat_amount'] ) ) {
			$actual_amount   = $invoice['fiat_amount'];
			$actual_currency = $fiat_currency;
			$tolerance       = 0.01;
		} else {
			$actual_amount   = isset( $invoice['amount'] ) ? $invoice['amount'] : null;
			$actual_currency = strtoupper( (string) ( isset( $invoice['currency_code'] ) ? $invoice['currency_code'] : '' ) );
			$tolerance       = 0.00000001;
		}

		if ( null === $actual_amount ) {
			return '';
		}

		if ( $actual_currency === $expected_currency && abs( (float) $actual_amount - (float) $expected_amount ) <= $tolerance ) {
			return '';
		}

		return sprintf(
			__( '77 Pay invoice amount does not match the order: expected %1$s %2$s, invoice has %3$s %4$s. Review the payment manually.', '77pay-for-woocommerce' ),
			$expected_amount,
			$expected_currency,
			(string) $actual_amount,
			$actual_currency
		);
	}

	public static function sync_pending_orders() {
		$gateway = pay77_gateway();
		if ( ! $gateway || 'yes' !== $gateway->get_option( 'enabled' ) || '' === $gateway->get_option( 'api_key' ) ) {
			return;
		}

		$orders = wc_get_orders(
			array(
				'limit'          => 50,
				'status'         => array( 'pending' ),
				'payment_method' => PAY77_GATEWAY_ID,
				'date_created'   => '>' . ( time() - 2 * DAY_IN_SECONDS ),
			)
		);

		foreach ( $orders as $order ) {
			if ( '' === (string) $order->get_meta( self::META_UID ) ) {
				continue;
			}

			self::sync_order( $order, $gateway );
		}
	}
}
