<?php

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'woocommerce_pay77_settings' );
delete_transient( 'pay77_crypto_currencies' );
wp_clear_scheduled_hook( 'pay77_sync_pending_orders' );
