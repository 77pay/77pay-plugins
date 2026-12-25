<?php

defined( 'ABSPATH' ) || exit;

class Pay77_Gateway extends WC_Payment_Gateway {

	const CURRENCIES_TRANSIENT = 'pay77_crypto_currencies';
	const FALLBACK_CRYPTO      = array( 'USDT', 'BTC', 'ETH', 'TON', 'XMR', 'LTC', 'TRX', 'SOL', 'BNB', 'ZEC', 'USDC' );
	const MAX_BUTTON_URL       = 250;
	const MAX_RETURN_URL       = 500;

	public function __construct() {
		$this->id                 = PAY77_GATEWAY_ID;
		$this->icon               = apply_filters( 'pay77_gateway_icon', PAY77_PLUGIN_URL . 'assets/images/logo.svg' );
		$this->has_fields         = false;
		$this->method_title       = __( '77 Pay', '77pay-for-woocommerce' );
		$this->method_description = __( 'Accept cryptocurrency payments through 77 Pay invoices. Customers are redirected to the 77 Pay payment page and returned to the store after the payment.', '77pay-for-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou_page' ) );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'admin_order_details' ) );
	}

	public function init_form_fields() {
		$webhook_url = function_exists( 'WC' ) && WC()->api_request_url( $this->id ) ? WC()->api_request_url( $this->id ) : home_url( '/?wc-api=' . $this->id );

		$this->form_fields = array(
			'enabled'           => array(
				'title'   => __( 'Enable/Disable', '77pay-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable 77 Pay', '77pay-for-woocommerce' ),
				'default' => 'no',
			),
			'title'             => array(
				'title'       => __( 'Title', '77pay-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Payment method name shown to customers at checkout.', '77pay-for-woocommerce' ),
				'default'     => __( 'Cryptocurrency (77 Pay)', '77pay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'       => array(
				'title'       => __( 'Description', '77pay-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Payment method description shown to customers at checkout.', '77pay-for-woocommerce' ),
				'default'     => __( 'Pay with USDT, BTC, TON and other cryptocurrencies. You will be redirected to the 77 Pay payment page.', '77pay-for-woocommerce' ),
				'desc_tip'    => true,
			),
			'api_section'       => array(
				'title'       => __( 'API credentials', '77pay-for-woocommerce' ),
				'type'        => 'title',
				'description' => __( 'Open your merchant account in the 77 Pay dashboard, generate an API key and paste it below. The merchant account has to be approved before invoices can be created.', '77pay-for-woocommerce' ),
			),
			'api_base_url'      => array(
				'title'       => __( 'API base URL', '77pay-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Change only if 77 Pay support asked you to use another endpoint, for example a staging environment.', '77pay-for-woocommerce' ),
				'default'     => Pay77_API_Client::DEFAULT_BASE_URL,
				'desc_tip'    => true,
			),
			'api_key'           => array(
				'title'       => __( 'API key', '77pay-for-woocommerce' ),
				'type'        => 'password',
				'description' => __( 'Merchant account API key. It starts with "mck_" and is shown only once when generated.', '77pay-for-woocommerce' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'public_key'        => array(
				'title'       => __( 'Webhook public key (PEM)', '77pay-for-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Optional. Download the public key of the merchant account and paste it here to verify webhook signatures. Forward HTTP_PAYLOAD_SIGNATURE unchanged through every proxy. PHP exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE. Order status is checked through the API.', '77pay-for-woocommerce' ),
				'default'     => '',
				'css'         => 'height: 140px; font-family: monospace;',
				'placeholder' => "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----",
			),
			'webhook_section'   => array(
				'title'       => __( 'Webhook', '77pay-for-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: Merchant webhook URL. */
					__( 'Set the webhook URL of the merchant account in the 77 Pay dashboard to %s. Pending orders are also re-checked every five minutes in case the webhook cannot reach your store.', '77pay-for-woocommerce' ),
					'<code>' . esc_html( $webhook_url ) . '</code>'
				),
			),
			'payment_section'   => array(
				'title' => __( 'Payment options', '77pay-for-woocommerce' ),
				'type'  => 'title',
			),
			'accepted_crypto'   => array(
				'title'       => __( 'Accepted cryptocurrencies', '77pay-for-woocommerce' ),
				'type'        => 'multiselect',
				'class'       => 'wc-enhanced-select',
				'css'         => 'width: 400px;',
				'description' => __( 'Cryptocurrencies the customer may pay with. Leave empty to accept every cryptocurrency available in 77 Pay.', '77pay-for-woocommerce' ),
				'options'     => $this->crypto_currency_options(),
				'default'     => array(),
				'desc_tip'    => true,
			),
			'expiration_time'   => array(
				'title'             => __( 'Invoice lifetime (minutes)', '77pay-for-woocommerce' ),
				'type'              => 'number',
				'description'       => __( 'How long the customer has to pay after opening the payment page. Expired invoices cancel the order.', '77pay-for-woocommerce' ),
				'default'           => 30,
				'custom_attributes' => array(
					'min'  => 5,
					'max'  => 1440,
					'step' => 1,
				),
				'desc_tip'          => true,
			),
			'paid_order_status' => array(
				'title'       => __( 'Order status after payment', '77pay-for-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Status the order gets once 77 Pay reports the invoice as paid.', '77pay-for-woocommerce' ),
				'default'     => 'processing',
				'options'     => array(
					'processing' => __( 'Processing (default WooCommerce behaviour)', '77pay-for-woocommerce' ),
					'completed'  => __( 'Completed', '77pay-for-woocommerce' ),
				),
				'desc_tip'    => true,
			),
			'debug'             => array(
				'title'       => __( 'Debug log', '77pay-for-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Log API requests and webhooks', '77pay-for-woocommerce' ),
				'description' => sprintf(
					/* translators: %s: WooCommerce log source. */
					__( 'Logs are written to WooCommerce > Status > Logs with the source %s.', '77pay-for-woocommerce' ),
					'<code>pay77</code>'
				),
				'default'     => 'no',
			),
		);
	}

	public function is_available() {
		return parent::is_available() && '' !== trim( (string) $this->get_option( 'api_key' ) );
	}

	public function api_client() {
		return new Pay77_API_Client( $this->get_option( 'api_base_url' ), $this->get_option( 'api_key' ), 'yes' === $this->get_option( 'debug' ) );
	}

	public function log( $message, $level = 'debug' ) {
		if ( 'debug' === $level && 'yes' !== $this->get_option( 'debug' ) ) {
			return;
		}

		wc_get_logger()->log( $level, $message, array( 'source' => 'pay77' ) );
	}

	public function process_admin_options() {
		$saved = parent::process_admin_options();

		delete_transient( self::CURRENCIES_TRANSIENT );

		if ( '' !== trim( (string) $this->get_option( 'api_key' ) ) ) {
			$result = $this->api_client()->list_invoices( 1 );
			if ( is_wp_error( $result ) ) {
				$data    = $result->get_error_data();
				$message = is_array( $data ) && isset( $data['status'] ) && 404 === (int) $data['status']
					? __( 'the API base URL does not answer on /v1/invoices/public (HTTP 404), check the URL', '77pay-for-woocommerce' )
					: $result->get_error_message();
				/* translators: %s: Connection error message. */
				WC_Admin_Settings::add_error( sprintf( __( '77 Pay connection check failed: %s', '77pay-for-woocommerce' ), $message ) );
			} else {
				WC_Admin_Settings::add_message( __( '77 Pay connection check passed.', '77pay-for-woocommerce' ) );
			}
		}

		return $saved;
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}

		$invoice = $this->reusable_invoice( $order );
		if ( ! $invoice ) {
			$invoice = $this->create_invoice( $order );
		}

		if ( is_wp_error( $invoice ) ) {
			$this->log( 'Invoice creation failed for order #' . $order->get_id() . ': ' . $invoice->get_error_message(), 'error' );
			wc_add_notice( __( 'We could not start the 77 Pay payment. Please try again or choose another payment method.', '77pay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		if ( empty( $invoice['payment_url'] ) || ! $this->is_absolute_http_url( $invoice['payment_url'] ) ) {
			$this->log( 'Invoice for order #' . $order->get_id() . ' has no usable payment_url: ' . ( isset( $invoice['payment_url'] ) ? $invoice['payment_url'] : '' ), 'error' );
			wc_add_notice( __( 'We could not start the 77 Pay payment. Please try again or choose another payment method.', '77pay-for-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		return array(
			'result'   => 'success',
			'redirect' => $invoice['payment_url'],
		);
	}

	public function thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_payment_method() !== $this->id ) {
			return;
		}

		if ( ! $order->is_paid() ) {
			require_once __DIR__ . '/Wait110.php';
            $key110=isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
            $owner110=$order->get_customer_id() && (int)$order->get_customer_id()===get_current_user_id();
            if (!$owner110 && (!$key110 || !hash_equals($order->get_order_key(),$key110))) return;
            $tick110=\Pay77Wait110_WooCommerce::claim($order->get_meta(Pay77_Order_Sync::META_UID),time());
            if($tick110)$result110=Pay77_Order_Sync::sync_order( $order, $this );
            $order=wc_get_order($order_id);
            if (!$order) return;

        // The thank-you page already performed the first authenticated lookup.
        $ticket110=$order->get_order_key();
        if (!Pay77Wait110_WooCommerce::$delay || !$ticket110 || !$tick110 || !$order->has_status('pending')) return;
        $url110=WC()->api_request_url('pay77_status110');
        $params110=wp_json_encode(array($url110,$order->get_id(),$ticket110,wp_create_nonce('pay77_status110')),JSON_HEX_TAG|JSON_HEX_AMP);
        if ($params110) {
            $js110="(function(){let [url,id,key,nonce]=".$params110.";
                if(new URL(url,location.href).origin!==location.origin)return;
                async function poll(){
                    const ctl=new AbortController(),timer=setTimeout(()=>ctl.abort(),30000);
                    let delay=15;
                    try{
                      const r=await fetch(url,{method:'POST',cache:'no-store',redirect:'error',signal:ctl.signal,body:new URLSearchParams({id,key,nonce})});
                      if(r.status===403||r.status===404)return;
                      if(r.ok){const v=await r.json();if(v.nonce)nonce=v.nonce;if(v.done){location.reload();return;}if(v.stop)return;delay=Math.max(5,Number(v.wait)||15);}
                    }catch(e){}finally{clearTimeout(timer);}
                    setTimeout(poll,Math.min(delay,86400)*1000);
                }
                const delay=".min(86400,max(5,Pay77Wait110_WooCommerce::$delay,Pay77_API_Client::$pause110)).";
                setTimeout(poll,delay*1000);
            })();";
            wp_print_inline_script_tag($js110);
        }

		}

		if ( ! $order->has_status( 'pending' ) ) {
			return;
		}

		$payment_url = $order->get_meta( Pay77_Order_Sync::META_PAYMENT_URL );

		echo '<section class="pay77-thankyou woocommerce-info">';
		echo '<p>' . esc_html__( 'Your 77 Pay payment is being confirmed. The order will be updated automatically once the payment is received.', '77pay-for-woocommerce' ) . '</p>';
		if ( $payment_url ) {
			echo '<p><a class="button" href="' . esc_url( $payment_url ) . '">' . esc_html__( 'Open the payment page', '77pay-for-woocommerce' ) . '</a></p>';
		}
		echo '</section>';
	}

	public function admin_order_details( $order ) {
		if ( ! $order instanceof WC_Order || $order->get_payment_method() !== $this->id ) {
			return;
		}

		$invoice_id = $order->get_meta( Pay77_Order_Sync::META_INVOICE_ID );
		if ( '' === (string) $invoice_id ) {
			return;
		}

		$payment_url = $order->get_meta( Pay77_Order_Sync::META_PAYMENT_URL );
		$status      = $order->get_meta( Pay77_Order_Sync::META_LAST_STATUS );

		echo '<div class="pay77-order-details"><h3>' . esc_html__( '77 Pay', '77pay-for-woocommerce' ) . '</h3><p>';
		echo esc_html__( 'Invoice', '77pay-for-woocommerce' ) . ': ';
		if ( $payment_url ) {
			echo '<a href="' . esc_url( $payment_url ) . '" target="_blank" rel="noopener">' . esc_html( $invoice_id ) . '</a>';
		} else {
			echo esc_html( $invoice_id );
		}
		echo '<br>' . esc_html__( 'Last known status', '77pay-for-woocommerce' ) . ': ' . esc_html( $status ? $status : 'unknown' );
		echo '</p></div>';
	}

	private function reusable_invoice( WC_Order $order ) {
		$uid = (string) $order->get_meta( Pay77_Order_Sync::META_UID );
		if ( '' === $uid ) {
			return null;
		}

		$expected = $this->expected_amount( $order );
		if ( (string) $order->get_meta( Pay77_Order_Sync::META_EXPECTED_AMOUNT ) !== $expected['amount']
			|| strtoupper( (string) $order->get_meta( Pay77_Order_Sync::META_EXPECTED_CURRENCY ) ) !== $expected['currency'] ) {
			return null;
		}

		$result = $this->api_client()->get_invoice( Pay77_Order_Sync::invoice_id_from_uid( $uid ) );
		if ( is_wp_error( $result ) || empty( $result['invoice'] ) || ! is_array( $result['invoice'] ) ) {
			return null;
		}

		$invoice = $result['invoice'];
		if ( empty( $invoice['status'] ) || 'created' !== $invoice['status'] || empty( $invoice['payment_url'] ) ) {
			return null;
		}

		if ( ! empty( $invoice['expired_at'] ) && strtotime( $invoice['expired_at'] ) <= time() ) {
			return null;
		}

		return $invoice;
	}

	private function create_invoice( WC_Order $order ) {
		$expected = $this->expected_amount( $order );
		$payload  = $this->invoice_payload( $order, $expected );
		$result   = $this->api_client()->create_invoice( $payload );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( empty( $result['invoice'] ) || ! is_array( $result['invoice'] ) || empty( $result['invoice']['id'] ) ) {
			return new WP_Error( 'pay77_bad_response', __( '77 Pay API returned an unexpected response.', '77pay-for-woocommerce' ) );
		}

		$invoice = $result['invoice'];

		Pay77_Order_Sync::store_invoice( $order, $invoice, $expected['amount'], $expected['currency'] );
		$order->add_order_note(
			/* translators: 1: Invoice ID, 2: Amount, 3: Currency code. */
			sprintf( __( '77 Pay invoice %1$s created for %2$s %3$s.', '77pay-for-woocommerce' ), $invoice['id'], $expected['amount'], $expected['currency'] )
		);

		return $invoice;
	}

	private function expected_amount( WC_Order $order ) {
		$currency  = strtoupper( (string) $order->get_currency() );
		$is_crypto = $this->is_crypto_currency( $currency );
		$amount    = wc_format_decimal( $order->get_total(), $is_crypto ? 8 : 2 );

		return array(
			'amount'   => (string) $amount,
			'currency' => $currency,
			'crypto'   => $is_crypto,
		);
	}

	private function invoice_payload( WC_Order $order, array $expected ) {
		$store_name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: 1: Order number, 2: Store name. */
		$title       = sprintf( __( 'Order %1$s at %2$s', '77pay-for-woocommerce' ), $order->get_order_number(), $store_name );
		$description = $this->order_description( $order );
		$success_url = $order->get_checkout_order_received_url();
		$fail_url    = $order->get_checkout_payment_url();

		$payload = array(
			'merchant_invoice_id' => (string) $order->get_id(),
			'title'               => array(
				'en' => $title,
				'ru' => $title,
			),
			'description'         => array(
				'en' => $description,
				'ru' => $description,
			),
			'expiration_time'     => $this->expiration_time(),
		);

		if ( strlen( $success_url ) <= self::MAX_RETURN_URL ) {
			$payload['return_success_url'] = $success_url;
		}

		if ( strlen( $fail_url ) <= self::MAX_RETURN_URL ) {
			$payload['return_fail_url'] = $fail_url;
		}

		if ( strlen( $success_url ) <= self::MAX_BUTTON_URL ) {
			$payload['paid_button_name'] = 'callback';
			$payload['paid_button_url']  = $success_url;
		}

		if ( $expected['crypto'] ) {
			$payload['invoice_type']  = 'crypto';
			$payload['currency_code'] = $expected['currency'];
			$payload['amount']        = $expected['amount'];
		} else {
			$payload['invoice_type']       = 'fiat';
			$payload['fiat_currency_code'] = $expected['currency'];
			$payload['fiat_amount']        = $expected['amount'];

			$accepted = array_values( array_unique( array_filter( array_map( 'strtoupper', (array) $this->get_option( 'accepted_crypto', array() ) ) ) ) );
			if ( ! empty( $accepted ) ) {
				$payload['accepted_crypto'] = $accepted;
			}
		}

		return apply_filters( 'pay77_invoice_payload', $payload, $order );
	}

	private function order_description( WC_Order $order ) {
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			$lines[] = $item->get_quantity() . ' x ' . $item->get_name();
		}

		return wc_trim_string( implode( ', ', $lines ), 500 );
	}

	private function is_absolute_http_url( $url ) {
		$url = (string) $url;

		return false !== filter_var( $url, FILTER_VALIDATE_URL ) && in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true );
	}

	private function expiration_time() {
		return max( 5, min( 1440, absint( $this->get_option( 'expiration_time', 30 ) ) ) );
	}

	private function is_crypto_currency( $code ) {
		$options = get_transient( self::CURRENCIES_TRANSIENT );
		$codes   = is_array( $options ) && ! empty( $options ) ? array_keys( $options ) : self::FALLBACK_CRYPTO;

		return in_array( strtoupper( $code ), array_map( 'strtoupper', $codes ), true );
	}

	private function crypto_currency_options() {
		$options = get_transient( self::CURRENCIES_TRANSIENT );

		if ( ! is_array( $options ) && is_admin() ) {
			$options = $this->fetch_crypto_currency_options();
			set_transient( self::CURRENCIES_TRANSIENT, $options, empty( $options ) ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		}

		if ( ! is_array( $options ) || empty( $options ) ) {
			$options = array_combine( self::FALLBACK_CRYPTO, self::FALLBACK_CRYPTO );
		}

		foreach ( (array) $this->get_option( 'accepted_crypto', array() ) as $code ) {
			$code = strtoupper( (string) $code );
			if ( '' !== $code && ! isset( $options[ $code ] ) ) {
				$options[ $code ] = $code;
			}
		}

		return $options;
	}

	private function fetch_crypto_currency_options() {
		$client = new Pay77_API_Client( $this->get_option( 'api_base_url' ), '', false );
		$result = $client->get_crypto_currencies();

		if ( is_wp_error( $result ) || empty( $result['currencies'] ) || ! is_array( $result['currencies'] ) ) {
			return array();
		}

		$options = array();
		foreach ( $result['currencies'] as $currency ) {
			if ( empty( $currency['code'] ) ) {
				continue;
			}

			$code = strtoupper( (string) $currency['code'] );
			$name = ! empty( $currency['name_en'] ) ? $currency['name_en'] : ( ! empty( $currency['name'] ) ? $currency['name'] : $code );

			$options[ $code ] = strtoupper( $name ) === $code ? $code : $code . ' (' . $name . ')';
		}

		return $options;
	}
}
