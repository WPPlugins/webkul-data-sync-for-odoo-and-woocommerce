<?php
/**
 * Customers helper class.
 * Prepares and formats WooCommerce customer/partner data for Odoo ERP synchronization.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Helper\Customers;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Customers_Helper' ) ) {

	/**
	 * Class Wkodooconn_Customers_Helper
	 */
	class Wkodooconn_Customers_Helper {

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Customers_Helper|null
		 */
		protected static $instance = null;

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Customers_Helper
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Format billing customer data from WooCommerce order into Odoo res.partner payload.
		 *
		 * @param \WC_Order|int $order WooCommerce order instance or ID.
		 * @return array
		 */
		public function prepare_customer_data_from_order( $order ) {
			if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
				$order = wc_get_order( $order );
			}

			if ( ! $order instanceof \WC_Order ) {
				return array();
			}

			$first_name = $order->get_billing_first_name();
			$last_name  = $order->get_billing_last_name();
			$name       = trim( $first_name . ' ' . $last_name );

			if ( empty( $name ) ) {
				$name = $order->get_billing_company() ? $order->get_billing_company() : __( 'Guest Customer', 'webkul-data-sync-for-odoo-and-woocommerce' );
			}

			$data = array(
				'name'          => sanitize_text_field( $name ),
				'email'         => sanitize_email( $order->get_billing_email() ),
				'phone'         => sanitize_text_field( $order->get_billing_phone() ),
				'street'        => sanitize_text_field( $order->get_billing_address_1() ),
				'street2'       => sanitize_text_field( $order->get_billing_address_2() ),
				'city'          => sanitize_text_field( $order->get_billing_city() ),
				'zip'           => sanitize_text_field( $order->get_billing_postcode() ),
				'is_company'    => ! empty( $order->get_billing_company() ),
				'customer_rank' => 1,
			);

			return apply_filters( 'wkodooconn_prepare_customer_data_from_order', $data, $order );
		}

		/**
		 * Format customer data from WordPress User into Odoo res.partner payload.
		 *
		 * @param \WP_User|int $user WordPress user object or ID.
		 * @return array
		 */
		public function prepare_customer_data_from_user( $user ) {
			if ( is_numeric( $user ) ) {
				$user = get_user_by( 'id', $user );
			}

			if ( ! $user instanceof \WP_User ) {
				return array();
			}

			$first_name = get_user_meta( $user->ID, 'first_name', true );
			$last_name  = get_user_meta( $user->ID, 'last_name', true );
			$name       = trim( $first_name . ' ' . $last_name );

			if ( empty( $name ) ) {
				$name = $user->display_name ? $user->display_name : $user->user_login;
			}

			$data = array(
				'name'          => sanitize_text_field( $name ),
				'email'         => sanitize_email( $user->user_email ),
				'phone'         => sanitize_text_field( get_user_meta( $user->ID, 'billing_phone', true ) ),
				'street'        => sanitize_text_field( get_user_meta( $user->ID, 'billing_address_1', true ) ),
				'street2'       => sanitize_text_field( get_user_meta( $user->ID, 'billing_address_2', true ) ),
				'city'          => sanitize_text_field( get_user_meta( $user->ID, 'billing_city', true ) ),
				'zip'           => sanitize_text_field( get_user_meta( $user->ID, 'billing_postcode', true ) ),
				'customer_rank' => 1,
			);

			return apply_filters( 'wkodooconn_prepare_customer_data_from_user', $data, $user );
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Helper' ) ) {
		class_alias( Wkodooconn_Customers_Helper::class, 'WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Helper' );
	}
}
