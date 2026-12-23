<?php

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class Pay77_Blocks_Support extends AbstractPaymentMethodType {

	protected $name = PAY77_GATEWAY_ID;

	public function initialize() {
		$this->settings = get_option( 'woocommerce_' . PAY77_GATEWAY_ID . '_settings', array() );
	}

	public function is_active() {
		$gateway = pay77_gateway();

		return $gateway ? $gateway->is_available() : false;
	}

	public function get_payment_method_script_handles() {
		wp_register_script(
			'pay77-blocks',
			PAY77_PLUGIN_URL . 'assets/js/blocks.js',
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities', 'wp-i18n' ),
			PAY77_VERSION,
			true
		);

		wp_set_script_translations( 'pay77-blocks', '77pay-for-woocommerce', PAY77_PLUGIN_DIR . 'languages' );

		return array( 'pay77-blocks' );
	}

	public function get_payment_method_data() {
		$gateway = pay77_gateway();
		if ( ! $gateway ) {
			return array();
		}

		return array(
			'title'       => $gateway->get_title(),
			'description' => $gateway->get_description(),
			'icon'        => $gateway->icon,
			'supports'    => array_values( array_filter( $gateway->supports, array( $gateway, 'supports' ) ) ),
		);
	}
}
