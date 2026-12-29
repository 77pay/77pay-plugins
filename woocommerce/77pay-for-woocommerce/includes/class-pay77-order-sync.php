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
	const EXPIRED_STATUSES = array( 'past_due', 'expired' );

	public static function invoice_id_from_uid( $uid ) {
		return 'INV' . $uid;
	}

	public static function uid_from_invoice_id( $invoice_id ) {
		$invoice_id = (string) $invoice_id;

		return 0 === strpos( $invoice_id, 'INV' ) ? substr( $invoice_id, 3 ) : $invoice_id;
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

	public static function sync_order( WC_Order $order, Pay77_Gateway $gateway, $force = false ) {
		return self::sync_invoice( (string) $order->get_meta( self::META_UID ), $gateway, $force, $order->get_id() );
	}

	public static function sync_webhook( $uid, Pay77_Gateway $gateway ) {
		return self::sync_invoice( $uid, $gateway, true, 0 );
	}

	private static function sync_invoice( $uid, Pay77_Gateway $gateway, $force, $order_id ) {
		if ( '' === $uid ) {
			return new WP_Error( 'pay77_no_invoice', __( 'The order has no 77 Pay invoice attached.', '77pay-for-woocommerce' ) );
		}
		require_once __DIR__ . '/Wait110.php';
		$guard = Pay77Wait110_WooCommerce::guard( $uid );
		$last  = '';
		if ( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order || $order->get_meta( self::META_UID ) !== $uid || 'pay77' !== $order->get_payment_method() ) {
				return new WP_Error( 'pay77_changed', 'Order changed' );
			}
			$last = (string) $order->get_meta( self::META_LAST_STATUS );
			if ( $order->is_paid() || ( ! $force && Pay77Wait110_WooCommerce::terminal( $last ) ) ) {
				Pay77Wait110_WooCommerce::$delay = 0;
				return array( 'status' => $last );
			}
		}

		$scope = hash( 'sha256', (string) $gateway->get_option( 'api_key' ) );
		if ( ! Pay77Wait110_WooCommerce::begin( $uid, $last, $scope, $force ) ) {
			return $force ? new WP_Error( 'pay77_pause', 'Retry later' ) : array( 'status' => $last );
		}
		try {
			$result = $gateway->api_client()->get_invoice( self::invoice_id_from_uid( $uid ) );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			// Resolve the order by its primary key from the authenticated API, never from webhook data.
			$invoice = $result['invoice'] ?? null;
			$ref     = $invoice['merchant_invoice_id'] ?? null;
			if ( ! is_array( $invoice ) || ( $invoice['id'] ?? '' ) !== self::invoice_id_from_uid( $uid )
				|| ( $invoice['uid'] ?? $uid ) !== $uid || ( ! is_string( $ref ) && ! is_int( $ref ) )
				|| ! preg_match( '/^[1-9][0-9]*$/D', (string) $ref ) || (string) (int) $ref !== (string) $ref
				|| ( $order_id && (int) $ref !== $order_id ) ) {
				return new WP_Error( 'pay77_identity', 'Invoice identity mismatch' );
			}
			$order = wc_get_order( (int) $ref );
			if ( ! $order instanceof WC_Order || $order->get_meta( self::META_UID ) !== $uid
				|| $order->get_payment_method() !== PAY77_GATEWAY_ID ) {
				return new WP_Error( 'pay77_identity', 'Order not found' );
			}
			self::apply_invoice( $order, $invoice, $gateway );
			Pay77Wait110_WooCommerce::finish( $invoice['status'] ?? null );
			return $invoice;
		} finally {
			Pay77Wait110_WooCommerce::finish();
		}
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
				/* translators: %s: Invoice ID. */
				$order->update_status( 'cancelled', sprintf( __( '77 Pay invoice %s expired before it was paid.', '77pay-for-woocommerce' ), $invoice_id ) );
			}
		} elseif ( in_array( $status, self::FAILED_STATUSES, true ) ) {
			if ( $order->has_status( array( 'pending', 'on-hold' ) ) ) {
				/* translators: 1: Invoice ID, 2: Failure status. */
				$order->update_status( 'failed', sprintf( __( '77 Pay invoice %1$s failed with status "%2$s".', '77pay-for-woocommerce' ), $invoice_id, $status ) );
			}
		} elseif ( in_array( $status, self::PENDING_STATUSES, true ) ) {
			if ( 'created' !== $status ) {
				/* translators: 1: Invoice ID, 2: New status. */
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
			/* translators: 1: Invoice ID, 2: Amount received, 3: Currency code. */
			sprintf( __( '77 Pay invoice %1$s paid: %2$s %3$s received.', '77pay-for-woocommerce' ), $invoice_id, $paid_amount, $paid_code )
		);

		if ( 'completed' === $gateway->get_option( 'paid_order_status' ) && $order->has_status( 'processing' ) ) {
			$order->update_status( 'completed' );
		}
	}

	private static function amount_mismatch( WC_Order $order, array $invoice ) {
		$expected_amount = $order->get_meta( self::META_EXPECTED_AMOUNT );
		$expected_currency = $order->get_meta( self::META_EXPECTED_CURRENCY );
		// Compare decimal values without allowing a whole cent or atomic unit of drift.
		$decimal = static function ($value) {
			if (is_float($value) && is_finite($value) && $value > 0) {
				$value = strpos((string) $value, 'E') === false ? (string) $value : rtrim(rtrim(number_format($value, 18, '.', ''), '0'), '.');
			}
			if ((!is_string($value) && !is_int($value)) || !preg_match('/^[0-9]+(?:[.][0-9]+)?$/D', (string) $value)) {
				return null;
			}
			$parts = explode('.', (string) $value, 2);
			$digits = ltrim($parts[0], '0') . '.' . rtrim($parts[1] ?? '', '0');
			return $digits === '.' ? null : $digits;
		};
		$expected = $decimal($expected_amount);
		if ( null === $expected || $decimal( $order->get_total() ) !== $expected || $order->get_currency() !== $expected_currency ) {
			return __( '77 Pay order total or currency changed. Review the payment manually.', '77pay-for-woocommerce' );
		}
		$quote = $order->get_meta( '_pay77_fee_quote' );
		if ( $quote !== '' || ( $invoice['who_covers_fee'] ?? '' ) === 'user' ) {
			if ( ! Pay77WooTerms::matches( $quote, $invoice, $expected_amount, $expected_currency ) ) {
				return '77 Pay fee or total mismatch. Review the payment manually.';
			}
			return '';
		}
		$fiat = $invoice['fiat_currency_code'] ?? null;
		$use_fiat = is_string($fiat) && is_string($expected_currency)
			&& strtoupper($fiat) === strtoupper($expected_currency);
		$actual_amount = $invoice[$use_fiat ? 'fiat_amount' : 'amount'] ?? null;
		$actual_currency = $use_fiat ? $fiat : ($invoice['currency_code'] ?? null);

		$actual = $decimal($actual_amount);
		if ($expected === null || $actual === null || !is_string($expected_currency)
			|| trim($expected_currency) === '' || !is_string($actual_currency)) {
			return 'Missing or invalid amount or currency. Review payment manually.';
		}
		if (strtoupper($expected_currency) === strtoupper($actual_currency) && $actual === $expected) {
			return '';
		}

		return sprintf(
			/* translators: 1: Expected amount, 2: Expected currency, 3: Invoice amount, 4: Invoice currency. */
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

		$page=max(1,(int)get_option('pay77_reconcile_page',1));
        $args=apply_filters('pay77_reconcile_args',['limit'=>40,'page'=>$page,'orderby'=>'ID','order'=>'ASC','status'=>['pending'],'payment_method'=>PAY77_GATEWAY_ID]);
        $orders=wc_get_orders($args);
        update_option('pay77_reconcile_page',count($orders)<40?1:$page+1,false);
        foreach ( $orders as $order ) {
			if ( '' === (string) $order->get_meta( self::META_UID ) ) {
				continue;
			}

			try{ self::sync_order($order,$gateway); }catch(\Throwable $e){$gateway->log('Scheduled check failed for order '.$order->get_id(),'error');}
		}
	}
}
