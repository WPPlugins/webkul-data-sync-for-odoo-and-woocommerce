<?php
/**
 * Shared eCommerce payment mapping fields.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Templates\Admin\Settings;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Payment_Mapping_Fields {

	/** Render one gateway's provider selection, retaining unavailable saved IDs. */
	public static function render_select( $gateway_id, $saved, $providers ) {
		$choices = is_wp_error( $providers ) ? array() : $providers;
		?>
		<select name="payment_mapping[<?php echo esc_attr( $gateway_id ); ?>]" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: WooCommerce payment gateway name. */ __( 'Odoo eCommerce payment for %s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $gateway_id ) ); ?>" <?php disabled( is_wp_error( $providers ) ); ?> class="wkodooconn-u-width-100pct wkodooconn-u-max-width-320px">
			<option value=""><?php esc_html_e( '— Not mapped —', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
			<?php if ( '' !== (string) $saved && ! isset( $choices[ $saved ] ) ) : ?>
				<option value="<?php echo esc_attr( $saved ); ?>" selected><?php echo esc_html( sprintf( /* translators: %s: Odoo payment provider ID. */ __( 'Unavailable provider (#%s) — select again', 'webkul-data-sync-for-odoo-and-woocommerce' ), $saved ) ); ?></option>
			<?php endif; ?>
			<?php foreach ( $choices as $id => $label ) : ?>
				<option value="<?php echo esc_attr( $id ); ?>" <?php selected( (string) $saved, (string) $id ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/** Render cache guidance, discovery errors, and an authenticated refresh action. */
	public static function render_notice( $providers ) {
		?>
		<p><?php esc_html_e( 'Payment providers are cached for 15 minutes. Refresh after changing payments in Odoo. Previous journal mappings must be selected again as eCommerce payments.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
		<p id="wkodooconn-payment-provider-message" role="status"><?php
		if ( is_wp_error( $providers ) ) {
			echo esc_html( $providers->get_error_message() );
		} elseif ( empty( $providers ) ) {
			esc_html_e( 'No enabled or test payment providers found. Configure them under Odoo Website > Configuration > Payment Providers, then refresh.', 'webkul-data-sync-for-odoo-and-woocommerce' );
		}
		?></p>
		<button type="button" class="button" id="wkodooconn-refresh-payments"><?php esc_html_e( 'Refresh Odoo Payments', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></button>
		<?php
			wp_localize_script(
				'wkodooconn-admin-script',
				'wkodooconn_payment_mapping',
				array(
					'nonce'                      => wp_create_nonce( 'wkodooconn_admin_nonce' ),
					'ajaxUrl'                    => admin_url( 'admin-ajax.php' ),
					'unableToLoadOdooPayments'   => __( 'Unable to load Odoo payments.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'unavailableProviderMessage' => __( 'Unavailable provider — select again', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'odooPaymentsRefreshed'      => __( 'Odoo payments refreshed.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'noProvidersMessage'         => __( 'No enabled or test payment providers found in Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
	}
}
