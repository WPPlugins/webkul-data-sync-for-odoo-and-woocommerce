<?php
/**
 * Unsynced Records List Table Class
 *
 * Implements native WordPress List Table for store records not yet synchronized with Odoo.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_List_Unsynced
 */
class Wkodooconn_List_Unsynced extends WP_List_Table {

	/**
	 * Entity type ('products', 'customers', 'orders').
	 *
	 * @var string
	 */
	protected $entity = 'products';

	/**
	 * Constructor.
	 *
	 * @param string $entity Entity type.
	 */
	public function __construct( $entity = 'products' ) {
		$this->entity = in_array( $entity, array( 'products', 'customers', 'orders' ), true ) ? $entity : 'products';

		parent::__construct(
			array(
				'singular' => 'unsynced_item',
				'plural'   => 'unsynced_items',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'item'   => esc_html__( 'Item', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'type'   => esc_html__( 'Type', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'info'   => esc_html__( 'Details', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'status' => esc_html__( 'Odoo Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'action' => esc_html__( 'Action', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
	}

	/**
	 * Checkbox.
	 *
	 * @param array $item Item row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="unsynced_ids[]" value="%d" />',
			(int) $item['id']
		);
	}

	/**
	 * Item column.
	 *
	 * @param array $item Item row.
	 * @return string
	 */
	public function column_item( $item ) {
		return sprintf(
			'<strong>%1$s</strong> <span class="wkodooconn-u-color-hex-64748b wkodooconn-u-font-size-12px">(#%2$d)</span>',
			esc_html( $item['name'] ),
			(int) $item['id']
		);
	}

	/**
	 * Type column.
	 *
	 * @param array $item Item row.
	 * @return string
	 */
	public function column_type( $item ) {
		return '<span class="wkodooconn-u-font-weight-600 wkodooconn-u-text-transform-capitalize">' . esc_html( $item['type'] ) . '</span>';
	}

	/**
	 * Details column.
	 *
	 * @param array $item Item row.
	 * @return string
	 */
	public function column_info( $item ) {
		return esc_html( $item['info'] );
	}

	/**
	 * Status column.
	 *
	 * @param array $item Item row.
	 * @return string
	 */
	public function column_status( $item ) {
		return '<span class="wkodooconn-sync-badge wkodooconn-sync-badge--draft wkodooconn-u-color-hex-64748b wkodooconn-u-background-hex-f1f5f9 wkodooconn-u-border-color-hex-e2e8f0">' . esc_html__( 'Not in Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ) . '</span>';
	}

	/**
	 * Action column.
	 *
	 * @param array $item Item row.
	 * @return string
	 */
	public function column_action( $item ) {
		return sprintf(
			'<a href="%1$s" class="button button-small button-primary">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=wkodooconn&tab=' . $this->entity . '&subtab=export' ) ),
			esc_html__( 'Open Export', 'webkul-data-sync-for-odoo-and-woocommerce' )
		);
	}

	/**
	 * Prepare items.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$items = array();
		$limit = 10;

		$result = \WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::entity_page( $this->entity, false, $this->get_pagenum(), $limit );
		foreach ( $result['items'] as $record ) {
			if ( 'orders' === $this->entity ) {
				$items[] = array( 'id' => $record->get_id(), 'name' => '#' . $record->get_order_number(), 'type' => 'Order', 'info' => wp_strip_all_tags( $record->get_formatted_order_total() ) . ' · ' . wc_get_order_status_name( $record->get_status() ) );
			} elseif ( 'customers' === $this->entity ) {
				$items[] = array( 'id' => $record->ID, 'name' => $record->display_name ?: $record->user_login, 'type' => 'Customer', 'info' => $record->user_email );
			} else {
				$product = wc_get_product( $record->ID );
				$items[] = array( 'id' => $record->ID, 'name' => $record->post_title, 'type' => 'Product', 'info' => $product ? $product->get_sku() : '' );
			}
		}

		$this->items = $items;
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $limit,
				'total_pages' => (int) ceil( $result['total'] / $limit ),
			)
		);

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			array(),
		);
	}
}
