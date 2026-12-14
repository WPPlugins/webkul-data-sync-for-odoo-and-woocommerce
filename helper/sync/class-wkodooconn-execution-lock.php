<?php
/** Database connection locks shared by HTTP and scheduled workers.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Sync;

defined( 'ABSPATH' ) || exit;

final class Wkodooconn_Execution_Lock {
	/** @var string Database lock name. */
	private $name;

	/** @param string $scope Operation scope. */
	public function __construct( $scope = 'sync' ) {
		global $wpdb;
		$this->name = 'wkodooconn_' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . $scope );
	}

	/** Acquire without waiting. Connection close automatically releases the lock. */
	public function acquire() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-owned advisory lock; must execute against MySQL and must never be cached.
		return 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $this->name ) );
	}

	/** Release only this connection's lock. */
	public function release() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-owned advisory lock; must execute against MySQL and must never be cached.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $this->name ) );
	}
}
