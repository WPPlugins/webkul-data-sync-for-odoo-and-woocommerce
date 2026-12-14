<?php
/**
 * Authorize automatic sync starts after a validated list-table bulk action.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Sync;

defined( 'ABSPATH' ) || exit;

final class Wkodooconn_Bulk_Redirect {
	/** Bind the nonce to the entity, direction and exact selected IDs. */
	public static function nonce_action( $entity, $mode, array $ids ) {
		return 'wkodooconn_bulk_' . $entity . '_' . $mode . '_' . hash( 'sha256', implode( ',', array_map( 'absint', $ids ) ) );
	}

	/** Return only verified redirect data for the browser to consume. */
	public static function read( $entity ) {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! in_array( $entity, array( 'products', 'customers', 'orders' ), true ) ) {
			return array();
		}
		$flag = array( 'products' => 'do_export', 'customers' => 'do_customer_export', 'orders' => 'do_order_export' );
		$key  = array( 'products' => 'export_ids', 'customers' => 'customer_ids', 'orders' => 'order_ids' );
		$mode = isset( $_GET[ $flag[ $entity ] ] ) && '1' === $_GET[ $flag[ $entity ] ] ? 'export' : 'create_wc';
		if ( 'create_wc' === $mode && ( ! isset( $_GET['do_create'] ) || '1' !== $_GET['do_create'] ) ) {
			return array();
		}
		$ids_key = 'export' === $mode ? $key[ $entity ] : 'create_ids';
		$raw = isset( $_GET[ $ids_key ] ) && is_string( $_GET[ $ids_key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $ids_key ] ) ) : '';
		$nonce = isset( $_GET['wkodooconn_bulk_nonce'] ) && is_string( $_GET['wkodooconn_bulk_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['wkodooconn_bulk_nonce'] ) ) : '';
		if ( ! preg_match( '/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $raw ) ) {
			return array();
		}
		$ids = array_map( 'absint', explode( ',', $raw ) );
		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $entity, $mode, $ids ) ) ) {
			return array();
		}
		return array( 'mode' => $mode, 'ids' => $ids );
	}
}
