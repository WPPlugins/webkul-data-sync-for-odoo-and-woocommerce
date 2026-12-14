<?php
/**
 * Categories helper class.
 * Prepares and formats WooCommerce product category data for Odoo eCommerce category synchronization.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Helper\Categories;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Categories_Helper' ) ) {

	/**
	 * Class Wkodooconn_Categories_Helper
	 */
	class Wkodooconn_Categories_Helper {

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Categories_Helper|null
		 */
		protected static $instance = null;

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Categories_Helper
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Format WooCommerce product category term into Odoo product.public.category payload.
		 *
		 * @param \WP_Term|int $term           WooCommerce product category term or term ID.
		 * @param int|null     $parent_odoo_id Optional parent Odoo category ID.
		 * @return array
		 */
		public function prepare_category_data( $term, $parent_odoo_id = null ) {
			if ( is_numeric( $term ) ) {
				$term = get_term( (int) $term, 'product_cat' );
			}

			if ( ! $term instanceof \WP_Term ) {
				return array();
			}

			$data = array(
				'name' => sanitize_text_field( $term->name ),
			);

			if ( ! empty( $parent_odoo_id ) ) {
				$data['parent_id'] = (int) $parent_odoo_id;
			}

			return apply_filters( 'wkodooconn_prepare_category_data', $data, $term, $parent_odoo_id );
		}

		/**
		 * Get parent category term ID for hierarchy resolution.
		 *
		 * @param \WP_Term $term WooCommerce category term.
		 * @return int
		 */
		public function get_parent_term_id( $term ) {
			if ( ! $term instanceof \WP_Term ) {
				return 0;
			}
			return (int) $term->parent;
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Helper\Categories\Wkodooconn_Category_Helper' ) ) {
		class_alias( Wkodooconn_Categories_Helper::class, 'WKODOOCONN\Helper\Categories\Wkodooconn_Category_Helper' );
	}
}
