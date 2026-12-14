<?php
/** Object-level permissions for WooCommerce records managed from connector screens.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Includes\Admin;

defined( 'ABSPATH' ) || exit;

final class Wkodooconn_Admin_Record_Access {
	/** Verify the record belongs to the requested screen and the user can change it. */
	public static function can_modify( $entity, $id, $delete = false ) {
		switch ( $entity ) {
			case 'customer':
				$user = get_userdata( $id );
				return $user && in_array( 'customer', $user->roles, true )
					&& ( ! $delete || get_current_user_id() !== $id )
					&& current_user_can( $delete ? 'delete_user' : 'edit_user', $id );
			case 'product':
				return 'product' === get_post_type( $id ) && current_user_can( $delete ? 'delete_post' : 'edit_post', $id );
			case 'order':
				$order = wc_get_order( $id );
				return $order && 'shop_order' === $order->get_type() && current_user_can( $delete ? 'delete_shop_order' : 'edit_shop_order', $id );
			case 'category':
				return term_exists( $id, 'product_cat' ) && current_user_can( 'edit_term', $id );
		}
		return false;
	}
}
