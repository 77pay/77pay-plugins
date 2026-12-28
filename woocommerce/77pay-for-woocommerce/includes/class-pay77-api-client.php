<?php

defined( 'ABSPATH' ) || exit;

class Pay77_API_Client {
    public static function validPublicKey($value) {
        $pem = trim((string)$value);
        if (!function_exists('openssl_pkey_get_public') ||
            !preg_match('~^-----BEGIN PUBLIC KEY-----\s+[A-Za-z0-9+/=\s]+\s+-----END PUBLIC KEY-----$~D', $pem)) {
            return false;
        }
        $key = openssl_pkey_get_public($pem);
        return $key && openssl_pkey_get_details($key)['type'] === OPENSSL_KEYTYPE_RSA;
    }



	const DEFAULT_BASE_URL = 'https://app.77.me/api';

	private $base_url;
	private $api_key;
	private $debug;

	public function __construct( $base_url, $api_key, $debug = false ) {
$this->base_url = untrailingslashit( trim( (string) $base_url ) ?: self::DEFAULT_BASE_URL );
		if ($this->base_url === 'https://77.me/api') { $this->base_url = 'https://app.77.me/api'; }
		$this->api_key  = trim( (string) $api_key );
		$this->debug    = (bool) $debug;
	}

	public function create_invoice( array $invoice ) {
		return $this->request( 'POST', '/v1/invoices/public', array( 'invoice' => $invoice ) );
	}

	public static $pause110=0;
    public static function delay110($value,$now,$fallback=10){
        $value=trim((string)$value);
        if(preg_match('/^[0-9]+$/D',$value))return max(5,min(2147483647,(int)$value));
        if(preg_match('/^[A-Za-z]{3}, [0-9]{2} [A-Za-z]{3} [0-9]{4} [0-9:]{8} GMT$/D',$value)){
            $at=strtotime($value);
            if($at!==false)return max(5,$at-$now);
        }
        return $fallback;
    }
    public function get_invoice( $invoice_id ) {
        $scope='pay77_delay_'.hash('sha256',$this->base_url.'|'.$this->api_key);
        self::$pause110=max(0,(int)get_transient($scope)-time());
        if(self::$pause110)return new WP_Error('pay77_wait','Retry later');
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
			'redirection' => 0,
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

		$this->log( $method . ' ' . $path );

		$response = wp_remote_request( $url, $args );
        if ($method==='GET' && strpos($url,'/invoices/public/')!==false){
            $http=is_wp_error($response)?0:(int)wp_remote_retrieve_response_code($response);
            $retry=$http?wp_remote_retrieve_header($response,'retry-after'):'';
            if ($http===429 || ($http===503 && $retry!=='')){
                self::$pause110=max($http===429?10:5,self::delay110(is_string($retry)?$retry:'',time()));
                if($http===429)set_transient('pay77_slow_'.hash('sha256',$url),1,180);
                set_transient('pay77_delay_'.hash('sha256',$this->base_url.'|'.$this->api_key),time()+self::$pause110,self::$pause110);
            }
            if(get_transient('pay77_slow_'.hash('sha256',$url)))self::$pause110=max(10,self::$pause110);
            if(class_exists('Pay77Wait110_WooCommerce'))Pay77Wait110_WooCommerce::http($http,is_string($retry)?$retry:'');

        }

		if ( is_wp_error( $response ) ) {
			$this->log( 'Transport error: ' . $response->get_error_message(), 'error' );
			return $response;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		$this->log( sprintf( 'Response %d', $code ) );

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
			/* translators: %d: HTTP response status code. */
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
