<?php
/**
 * Plugin Name: 77 Pay for WooCommerce
 * Description: Accept BTC, ETH and USDT across networks such as Ethereum and TRON. Automatic conversion to stablecoins available. Fees range from 0.3% to 1%.
 * Version: 1.2.4
 * Author: 77 Pay
 * Author URI: https://77.me
 * Text Domain: 77pay-for-woocommerce
 * Requires Plugins: woocommerce
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'PAY77_VERSION', '1.2.4' );
define( 'PAY77_PLUGIN_FILE', __FILE__ );
define( 'PAY77_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PAY77_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PAY77_GATEWAY_ID', 'pay77' );
define( 'PAY77_CRON_HOOK', 'pay77_sync_pending_orders' );
define( 'PAY77_CRON_INTERVAL', 'pay77_every_minute' );

register_activation_hook( __FILE__, 'pay77_activate' );
register_deactivation_hook( __FILE__, 'pay77_deactivate' );

add_action( 'before_woocommerce_init', 'pay77_declare_woocommerce_compatibility' );
add_action( 'plugins_loaded', 'pay77_init', 11 );
add_action( 'woocommerce_blocks_loaded', 'pay77_register_blocks_support' );
add_filter( 'cron_schedules', 'pay77_cron_schedules' );

function pay77_activate() {
	pay77_schedule_cron();
}

function pay77_deactivate() {
	wp_clear_scheduled_hook( PAY77_CRON_HOOK );
}

function pay77_schedule_cron() {
	if ( wp_next_scheduled( PAY77_CRON_HOOK ) && wp_get_schedule( PAY77_CRON_HOOK ) !== PAY77_CRON_INTERVAL ) {
        wp_clear_scheduled_hook( PAY77_CRON_HOOK );
    }
    if ( ! wp_next_scheduled( PAY77_CRON_HOOK ) ) {
		wp_schedule_event( time() + MINUTE_IN_SECONDS, PAY77_CRON_INTERVAL, PAY77_CRON_HOOK );
	}
}

function pay77_cron_schedules( $schedules ) {
	$schedules[ PAY77_CRON_INTERVAL ] = array(
		'interval' => MINUTE_IN_SECONDS,
		'display'  => did_action( 'init' ) ? __( 'Every minute (77 Pay)', '77pay-for-woocommerce' ) : 'Every minute (77 Pay)',
	);

	return $schedules;
}

function pay77_declare_woocommerce_compatibility() {
	if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		return;
	}

	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
}

function pay77_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action( 'admin_notices', 'pay77_missing_woocommerce_notice' );
		return;
	}

	require_once PAY77_PLUGIN_DIR . 'includes/class-pay77-api-client.php';
	require_once PAY77_PLUGIN_DIR . 'includes/class-pay77-order-sync.php';
	require_once PAY77_PLUGIN_DIR . 'includes/class-pay77-webhook-handler.php';
	require_once PAY77_PLUGIN_DIR . 'includes/class-pay77-gateway.php';
	require_once PAY77_PLUGIN_DIR . 'includes/class-pay77-connection.php';
	add_action( 'admin_post_pay77_check_connection', array( 'Pay77_Connection', 'check' ) );
	add_action( 'wp_ajax_pay77_check_connection', array( 'Pay77_Connection', 'check' ) );

	add_filter( 'woocommerce_payment_gateways', 'pay77_register_gateway' );
	add_action( 'woocommerce_api_' . PAY77_GATEWAY_ID, array( 'Pay77_Webhook_Handler', 'handle' ) );
	add_action( PAY77_CRON_HOOK, array( 'Pay77_Order_Sync', 'sync_pending_orders' ) );
	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'pay77_plugin_action_links' );

	add_action( 'init', 'pay77_schedule_cron' );
}

function pay77_missing_woocommerce_notice() {
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( '77 Pay for WooCommerce requires WooCommerce to be installed and active.', '77pay-for-woocommerce' );
	echo '</p></div>';
}

function pay77_register_gateway( $gateways ) {
	$gateways[] = 'Pay77_Gateway';

	return $gateways;
}

function pay77_register_blocks_support() {
	if ( ! class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}

	require_once PAY77_PLUGIN_DIR . 'includes/class-pay77-blocks-support.php';

	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function ( $registry ) {
			$registry->register( new Pay77_Blocks_Support() );
		}
	);
}

function pay77_plugin_action_links( $links ) {
	$settings_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . PAY77_GATEWAY_ID );
	array_unshift( $links, '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', '77pay-for-woocommerce' ) . '</a>' );

	return $links;
}

function pay77_gateway() {
	if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
		return null;
	}

	$gateways = WC()->payment_gateways()->payment_gateways();

	return isset( $gateways[ PAY77_GATEWAY_ID ] ) ? $gateways[ PAY77_GATEWAY_ID ] : null;
}

add_action( 'woocommerce_api_pay77_status110', static function () {
	nocache_headers();
	$id = filter_input( INPUT_POST, 'id', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	$action = 'pay77_status110_' . $id;
	if ( ! $id || ! check_ajax_referer( $action, 'nonce', false ) ) {
		wp_send_json( array( 'stop' => true ), 403 );
	}
	$key   = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
	$order = $id ? wc_get_order( $id ) : false;
	$owner = $order instanceof WC_Order && $order->get_customer_id() && (int) $order->get_customer_id() === get_current_user_id();
	if ( ! $order instanceof WC_Order || PAY77_GATEWAY_ID !== $order->get_payment_method()
		|| ( ! $owner && ( ! $key || ! hash_equals( $order->get_order_key(), $key ) ) ) ) {
		wp_send_json( array( 'stop' => true ), 403 );
	}
	if ( ! $order->has_status( 'pending' ) ) {
		wp_send_json( array( 'done' => true ) );
	}
	require_once __DIR__ . '/includes/Wait110.php';
	$gateway = pay77_gateway();
	$uid = $order->get_meta( Pay77_Order_Sync::META_UID );
	if ( ! $gateway || ! $uid || ! Pay77Wait110_WooCommerce::claim( $uid, time() ) ) {
		wp_send_json( array( 'stop' => true ) );
	}
	Pay77_Order_Sync::sync_order( $order, $gateway );
	$order = wc_get_order( $id );
	if ( ! $order || ! $order->has_status( 'pending' ) || $uid !== $order->get_meta( Pay77_Order_Sync::META_UID ) ) {
		wp_send_json( array( 'done' => true ) );
	}
	wp_send_json( array(
		'nonce' => wp_create_nonce( $action ),
		'wait'  => max( 5, Pay77Wait110_WooCommerce::$delay, Pay77_API_Client::$pause110 ),
		'stop'  => 0 === Pay77Wait110_WooCommerce::$delay,
		'paymentUrl' => esc_url_raw( $order->get_meta( Pay77_Order_Sync::META_PAYMENT_URL ), array( 'https' ) ),
	) );
} );
