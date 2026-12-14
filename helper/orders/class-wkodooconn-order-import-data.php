<?php
/** Fetch and validate a complete order before changing WooCommerce records.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Orders;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Order_Import_Data {
	/** @var object Odoo client. */
	private $api;

	/** @param object $api Odoo client. */
	public function __construct( $api ) {
		$this->api = $api;
	}

	/** Fetch a record or fail before saving any order data.
	 * @param string $model Model name.
	 * @param int    $id Record ID.
	 * @param array  $fields Field names.
	 * @return array Record.
	 */
	private function record( $model, $id, $fields ) {
		$result = $this->api->read( $model, array( (int) $id ), $fields );
		if ( is_wp_error( $result ) || empty( $result[0] ) ) {
			throw new \RuntimeException( esc_html( is_wp_error( $result ) ? $result->get_error_message() : __( 'Required Odoo order data is missing.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		return $result[0];
	}

	/** Resolve an Odoo relation ID.
	 * @param mixed $value Relation value.
	 * @return int ID.
	 */
	private function id( $value ) {
		return (int) ( is_array( $value ) ? ( $value[0] ?? 0 ) : $value );
	}

	/** Fetch billing/shipping address.
	 * @param int $id Partner ID.
	 * @return array WooCommerce address.
	 */
	private function address( $id ) {
		$p = $this->record( 'res.partner', $id, array( 'name', 'street', 'street2', 'city', 'zip', 'country_id', 'state_id', 'email', 'phone', 'is_company' ) );
		$country = $this->id( $p['country_id'] ) ? $this->record( 'res.country', $this->id( $p['country_id'] ), array( 'code' ) ) : array();
		$state = $this->id( $p['state_id'] ) ? $this->record( 'res.country.state', $this->id( $p['state_id'] ), array( 'code' ) ) : array();
		$names = explode( ' ', (string) $p['name'], 2 );
		return array( 'first_name' => $names[0], 'last_name' => $names[1] ?? '', 'company' => ! empty( $p['is_company'] ) ? $p['name'] : '', 'address_1' => $p['street'] ?: '', 'address_2' => $p['street2'] ?: '', 'city' => $p['city'] ?: '', 'postcode' => $p['zip'] ?: '', 'country' => $country['code'] ?? '', 'state' => $state['code'] ?? '', 'email' => $p['email'] ?: '', 'phone' => $p['phone'] ?: '' );
	}

	/** Validate currency, addresses and all monetary lines before saving.
	 * @param int $id Odoo order ID.
	 * @return array Validated import data.
	 */
	public function fetch( $id ) {
		$order = $this->record( 'sale.order', $id, array( 'id', 'name', 'partner_id', 'partner_invoice_id', 'partner_shipping_id', 'currency_id', 'state', 'date_order', 'note', 'amount_total', 'amount_tax', 'order_line' ) );
		$currency = $this->record( 'res.currency', $this->id( $order['currency_id'] ), array( 'name' ) );
		$order['currency'] = $currency['name'];
		$order['billing'] = $this->address( $this->id( $order['partner_invoice_id'] ) ?: $this->id( $order['partner_id'] ) );
		$order['shipping'] = $this->address( $this->id( $order['partner_shipping_id'] ) ?: $this->id( $order['partner_id'] ) );
		$fields = $this->api->execute_kw( 'sale.order.line', 'fields_get', array(), array( 'attributes' => array( 'type' ) ) );
		if ( is_wp_error( $fields ) ) {
			throw new \RuntimeException( esc_html( $fields->get_error_message() ) );
		}
		$line_fields = array( 'id', 'name', 'product_id', 'product_uom_qty', 'price_unit', 'discount', 'price_subtotal', 'price_tax', 'price_total', 'display_type' );
		$tax_field = isset( $fields['tax_ids'] ) ? 'tax_ids' : 'tax_id';
		$line_fields[] = $tax_field;
		if ( isset( $fields['is_delivery'] ) ) {
			$line_fields[] = 'is_delivery';
		}
		$lines = empty( $order['order_line'] ) ? array() : $this->api->read( 'sale.order.line', $order['order_line'], $line_fields );
		if ( is_wp_error( $lines ) ) {
			throw new \RuntimeException( esc_html( $lines->get_error_message() ) );
		}
		if ( count( $lines ) !== count( $order['order_line'] ) ) {
			throw new \RuntimeException( esc_html( __( 'Some Odoo order lines could not be read.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		$product_ids = array_values( array_unique( array_filter( array_map( function ( $line ) {
			return $this->id( $line['product_id'] ?? 0 );

		}, $lines ) ) ) );
		$products = $product_ids ? $this->api->read( 'product.product', $product_ids, array( 'id', 'default_code' ) ) : array();
		if ( is_wp_error( $products ) ) {
			throw new \RuntimeException( esc_html( $products->get_error_message() ) );
		}
		$product_codes = array_column( $products, 'default_code', 'id' );
		$order['lines'] = array();
		$total = 0;
		foreach ( $lines as $line ) {
			if ( ! empty( $line['display_type'] ) ) {
				continue;
			}
			$code = $product_codes[ $this->id( $line['product_id'] ?? 0 ) ] ?? '';
			$line['is_delivery'] = ! empty( $line['is_delivery'] ) || 'WKODOOCONN-SHIPPING' === $code;
			$line['is_fee'] = 'WKODOOCONN-FEE' === $code;
			$line['taxes'] = array();
			if ( abs( (float) $line['price_tax'] ) > 0.00001 ) {
				// Preserve exact source amounts; never silently apply the store's default taxes.
				$taxes = $this->api->read( 'account.tax', $line[ $tax_field ], array( 'amount', 'amount_type', 'name' ) );
				if ( is_wp_error( $taxes ) || count( $taxes ) !== 1 || 'percent' !== ( $taxes[0]['amount_type'] ?? '' ) ) {
					throw new \RuntimeException( esc_html( __( 'This order has unsupported compound or grouped taxes. Configure a supported tax mapping before importing.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				}
				$rates = \WC_Tax::find_rates( array( 'country' => $order['shipping']['country'], 'state' => $order['shipping']['state'], 'postcode' => $order['shipping']['postcode'], 'city' => $order['shipping']['city'], 'tax_class' => '' ) );
				$matches = array_filter( $rates, static function ( $rate ) use ( $taxes ) {
					return 'yes' !== ( $rate['compound'] ?? 'no' ) && abs( (float) $rate['rate'] - (float) $taxes[0]['amount'] ) < 0.00001;

				} );
				if ( count( $matches ) !== 1 ) {
					throw new \RuntimeException( esc_html( __( 'Create a matching WooCommerce tax rate for this order before importing.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
				}
				$line['taxes'][ key( $matches ) ] = (float) $line['price_tax'];
			}
			$total += (float) $line['price_total'];
			$order['lines'][] = $line;
		}
		if ( abs( $total - (float) $order['amount_total'] ) > 0.01 ) {
			throw new \RuntimeException( esc_html( __( 'Odoo order lines do not reconcile with its total.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		return $order;
	}
}
