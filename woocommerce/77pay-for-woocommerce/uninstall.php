<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_pay77_settings' );
delete_transient( 'pay77_crypto_currencies' );
wp_clear_scheduled_hook( 'pay77_sync_pending_orders' );
delete_option( 'pay77_production_test' );
delete_option( 'pay77_webhook_receipt' );
