<?php defined( 'ABSPATH' ) || exit; ?>
<tr class="pay77-connection-row"><th aria-hidden="true"></th><td>
<section id="pay77-panel" data-nonce="<?php echo esc_attr( $nonce ); ?>">
<div class="p77-row"><strong>77 Pay · <?php esc_html_e( 'Connection status', '77pay-for-woocommerce' ); ?></strong>
<button class="button button-primary" type="submit" form="pay77-test-form" id="pay77-test" data-progress="<?php esc_attr_e( 'Checking connection…', '77pay-for-woocommerce' ); ?>"><?php esc_html_e( 'Test connection', '77pay-for-woocommerce' ); ?></button></div>
<p id="pay77-message" role="status" data-dirty="<?php esc_attr_e( 'Save changes before testing.', '77pay-for-woocommerce' ); ?>" class="wait"><?php echo esc_html( (string) $notice ); ?></p>
<div class="p77-row"><?php esc_html_e( 'API connection', '77pay-for-woocommerce' ); ?>
<span class="<?php echo ! empty( $check['ok'] ) ? 'ok' : 'wait'; ?>"><?php echo esc_html( ! $api ? __( 'Not configured', '77pay-for-woocommerce' ) : ( $check['ok'] ? __( 'Connected · read access', '77pay-for-woocommerce' ) : __( 'API check failed', '77pay-for-woocommerce' ) ) ); ?></span></div>
<div class="p77-row"><?php esc_html_e( 'Public key', '77pay-for-woocommerce' ); ?>
<span class="<?php echo $valid ? 'ok' : 'wait'; ?>"><?php echo esc_html( $valid ? sprintf(
/* translators: %d is the RSA key length in bits. */
__( 'Valid RSA format · %d bits', '77pay-for-woocommerce' ), $bits ) : __( 'Enter a valid PEM key', '77pay-for-woocommerce' ) ); ?></span></div>
<div class="p77-row"><?php esc_html_e( 'Webhook', '77pay-for-woocommerce' ); ?>
<span class="<?php echo $signed ? 'ok' : 'wait'; ?>"><?php echo esc_html( $signed ? __( 'Signature verified', '77pay-for-woocommerce' ) . ' · ' . gmdate( 'Y-m-d H:i:s', $receipt['at'] ) . ' UTC' : __( 'Waiting for a signed notification', '77pay-for-woocommerce' ) ); ?></span></div>
<?php if ( $check ) : ?><p><?php echo esc_html( sprintf(
/* translators: %s is the time of the last API check in UTC. */
__( 'Saved API key checked at %s UTC. A signed notification confirms the public key.', '77pay-for-woocommerce' ), gmdate( 'H:i:s', $check['at'] ) ) ); ?></p><?php endif; ?>
<hr><label for="pay77-url"><b><?php esc_html_e( 'Webhook URL', '77pay-for-woocommerce' ); ?></b></label>
<?php if ( $public ) : ?>
<div class="p77-row p77-copy-row"><input type="text" id="pay77-url" readonly value="<?php echo esc_attr( self::callback() ); ?>"><button class="button" type="button" id="pay77-copy" data-done="<?php esc_attr_e( 'Copied', '77pay-for-woocommerce' ); ?>"><?php esc_html_e( 'Copy URL', '77pay-for-woocommerce' ); ?></button></div>
<p><?php esc_html_e( 'Paste this URL into Webhook URL for the same merchant in 77 Pay and save.', '77pay-for-woocommerce' ); ?></p>
<?php else : ?>
<p class="wait"><?php esc_html_e( 'A public HTTPS address is required. Do not register localhost. Only the keys will be checked.', '77pay-for-woocommerce' ); ?></p>
<?php endif; ?>
<a href="https://docs.77.me" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', '77pay-for-woocommerce' ); ?> ↗</a>
<hr>
<?php if ( $paid ) : ?><p class="ok"><?php esc_html_e( 'The integration test is complete.', '77pay-for-woocommerce' ); ?></p><?php endif; ?>
<?php if ( $matches ) : ?><p><a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php echo esc_html( '#' . $id . ' · ' . wc_get_order_status_name( $order->get_status() ) ); ?></a></p><?php endif; ?>
<?php if ( 'user' === $gateway->get_option( 'fee_payer' ) || ( $matches && $order->get_meta( '_pay77_fee_quote' ) ) ) : ?>
<p class="wait"><?php esc_html_e( '77 Pay adds a processing fee to the amount you pay.', '77pay-for-woocommerce' ); ?></p>
<?php endif; ?>
<?php if ( $link ) : ?>
<a class="button button-primary" target="_blank" rel="noopener noreferrer" href="<?php echo esc_url( $link, array( 'https' ) ); ?>"><?php esc_html_e( 'Pay test production invoice for 1 USD', '77pay-for-woocommerce' ); ?></a>
<p><?php esc_html_e( 'Payment is optional. Refresh this page one minute after paying. Do not pay twice.', '77pay-for-woocommerce' ); ?></p>
<?php elseif ( $public && 'yes' === $gateway->get_option( 'enabled' ) ) : ?>
<p><?php esc_html_e( 'Test connection checks the saved keys and creates a real 1 USD order and invoice. An open test is reused. Payment is optional.', '77pay-for-woocommerce' ); ?></p>
<?php endif; ?>
</section></td></tr>
