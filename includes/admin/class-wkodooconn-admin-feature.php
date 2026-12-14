<?php
/** Shared coordinator reference for admin page and view classes.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Includes\Admin;

defined( 'ABSPATH' ) || exit;

abstract class Wkodooconn_Admin_Feature {
	/** @var Wkodooconn_Admin_Functions */
	protected $admin;

	/** @param Wkodooconn_Admin_Functions $admin Admin coordinator. */
	public function __construct( Wkodooconn_Admin_Functions $admin ) {
		$this->admin = $admin;
	}

}
