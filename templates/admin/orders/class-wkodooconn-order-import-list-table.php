<?php
/**
 * Order Import List Table Class
 *
 * Implements native WordPress List Table for orders imported from Odoo into staging.
 * Supports pagination, search, views, row actions, bulk actions, and Screen Options.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_Order_Import_List_Table
 */
class Wkodooconn_Order_Import_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'imported_order',
				'plural'   => 'imported_orders',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Define table columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'            => '<input type="checkbox" />',
			'order_number'  => esc_html__( 'Odoo Order #', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'customer_name' => esc_html__( 'Customer', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'total_amount'  => esc_html__( 'Total Amount', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'odoo_id'       => esc_html__( 'Odoo Order ID', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'status'        => esc_html__( 'Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_columns', $columns, 'order', 'import' );
	}

	/** Render an extension-provided synchronization control. */
	public function column_sync_toggle( $item ) {
		ob_start();
		do_action( 'wkodooconn_sync_toggle', 'order', 'import', $item );
		return ob_get_clean();
	}

	/**
	 * Table views.
	 *
	 * @return array
	 */
	protected function get_views() {
		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_orders';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks actual plugin table availability; a persistent cache could conceal missing storage.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			$all_count = 0;
		} else {
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
			$all_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		}

		$base_url = admin_url( 'admin.php?page=wkodooconn&tab=orders&subtab=import' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		if ( ! empty( $_GET['s'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
			$base_url = add_query_arg( 's', rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ), $base_url );
		}

		return array(
			'all' => sprintf(
				'<a href="%s" class="current">%s <span class="count">(%d)</span></a>',
				esc_url( $base_url ),
				esc_html__( 'Pending Import', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$all_count
			),
		);
	}

	/**
	 * Define sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'order_number' => array( 'order_number', true ),
			'total_amount' => array( 'total_amount', false ),
			'odoo_id'      => array( 'odoo_id', false ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Current order item row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="import_ids[]" value="%d" />',
			(int) $item['id']
		);
	}

	/**
	 * Order number and row actions column.
	 *
	 * @param array $item Current order item row.
	 * @return string
	 */
	public function column_order_number( $item ) {
		$name_out = sprintf(
			'<strong>%1$s</strong> <span class="wkodooconn-u-color-hex-64748b wkodooconn-u-font-size-12px">(#%2$d)</span>',
			esc_html( $item['order_number'] ),
			(int) $item['id']
		);

		$is_update_order = ! empty( $item['wc_order_id'] );
		$action_label    = $is_update_order
		? sprintf( /* translators: %d: Existing WooCommerce record ID. */ esc_html__( 'Update in WooCommerce (#%d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), (int) $item['wc_order_id'] )
		: esc_html__( 'Create in WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' );

		$actions = array(
			'create_wc' => sprintf(
				'<a href="#" class="wkodooconn-row-create-single-wc-order wkodooconn-u-color-hex-0284c7 wkodooconn-u-font-weight-600" data-id="%1$d" data-name="%2$s">%3$s</a>',
				(int) $item['id'],
				esc_attr( $item['order_number'] ),
				$action_label
			),
			'delete'    => sprintf(
				'<a href="#" class="wkodooconn-row-delete-imported-order wkodooconn-u-color-hex-dc2626" data-id="%1$d" data-name="%2$s">%3$s</a>',
				(int) $item['id'],
				esc_attr( $item['order_number'] ),
				esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' )
			),
		);

		return $name_out . $this->row_actions( $actions );
	}

	/**
	 * Customer column.
	 *
	 * @param array $item Current order item row.
	 * @return string
	 */
	public function column_customer_name( $item ) {
		return ! empty( $item['customer_name'] ) ? esc_html( $item['customer_name'] ) : '<span class="wkodooconn-u-color-hex-94a3b8">&mdash;</span>';
	}

	/**
	 * Total amount column.
	 *
	 * @param array $item Current order item row.
	 * @return string
	 */
	public function column_total_amount( $item ) {
		$amt = (float) $item['total_amount'];
		return function_exists( 'wc_price' ) ? wc_price( $amt ) : esc_html( (string) $amt );
	}

	/**
	 * Odoo Order ID column.
	 *
	 * @param array $item Current order item row.
	 * @return string
	 */
	public function column_odoo_id( $item ) {
		return sprintf( '#%d', (int) $item['odoo_id'] );
	}

	/**
	 * Status column.
	 *
	 * @param array $item Current order item row.
	 * @return string
	 */
	public function column_status( $item ) {
		if ( ! empty( $item['wc_order_id'] ) ) {
			return sprintf(
				/* translators: %d: WooCommerce order ID. */
				esc_html__( 'Will Update (Order #%d)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				(int) $item['wc_order_id']
			);
		}
		return esc_html__( 'Imported (Pending)', 'webkul-data-sync-for-odoo-and-woocommerce' );
	}


	/**
	 * Define bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		$actions = array(
			'create_wc' => esc_html__( 'Create in WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'delete'    => esc_html__( 'Delete Selected Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_bulk_actions', $actions, 'order', 'import' );
	}



	/**
	 * Process single row and bulk actions.
	 *
	 * @return void
	 */
	public function process_bulk_action() {
		$action     = $this->current_action();
		$import_ids = \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Input::bulk_ids( 'import_ids' );

		if ( ! is_string( $action ) || '' === $action || empty( $import_ids ) ) {
			return;
		}

		$nonce = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bulk-' . $this->_args['plural'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		if ( ! isset( $this->get_bulk_actions()[ $action ] ) ) {
			return;
		}
		do_action( 'wkodooconn_entity_bulk_action', 'order', 'import', $action, $import_ids );


		global $wpdb;
		$table        = $wpdb->prefix . 'wkodooconn_imported_orders';
		$redirect_url = admin_url( 'admin.php?page=wkodooconn&tab=orders&subtab=import' );

		if ( 'delete' === $action ) {
			$id_placeholders = implode( ',', array_fill( 0, count( $import_ids ), '%d' ) );
			// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
			$wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The IN-list contains one generated %d placeholder per integer ID; the matching IDs are passed to prepare().
					"DELETE FROM {$table} WHERE id IN ({$id_placeholders})",
					$import_ids
				)
			);
			$redirect_url = add_query_arg( 'deleted', count( $import_ids ), $redirect_url );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		if ( 'create_wc' === $action ) {
			$redirect_url = add_query_arg(
				array(
					'create_ids' => implode( ',', $import_ids ),
					'do_create'  => 1,
					'wkodooconn_bulk_nonce' => wp_create_nonce( \WKODOOCONN\Helper\Sync\Wkodooconn_Bulk_Redirect::nonce_action( 'orders', 'create_wc', $import_ids ) ),
				),
				$redirect_url
			);
			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	/**
	 * Render single row with custom ID attribute for easy DOM operations.
	 *
	 * @param array $item Row data.
	 * @return void
	 */
	public function single_row( $item ) {
		echo '<tr id="imported-order-' . (int) $item['id'] . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Prepare order items for display.
	 *
	 * @return void
	 */
	public function prepare_items() {
		// Process bulk actions first.
		$this->process_bulk_action();

		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_orders';

		// Verify table exists.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks actual plugin table availability; a persistent cache could conceal missing storage.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			$this->items = array();
			$this->set_pagination_args(
				array(
					'total_items' => 0,
					'per_page'    => 20,
					'total_pages' => 0,
				)
			);
			return;
		}

		$user_id  = get_current_user_id();
		$per_page = (int) get_user_meta( $user_id, 'wkodooconn_imported_orders_per_page', true );
		if ( $per_page < 1 ) {
			$per_page = 20;
		}

		$current_page = $this->get_pagenum();
		$offset       = ( $current_page - 1 ) * $per_page;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$search       = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';

		$where = array( '1=1' );
		if ( ! empty( $search ) ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = $wpdb->prepare( '(order_number LIKE %s OR customer_name LIKE %s OR odoo_id LIKE %s)', $like, $like, $like );
		}

		$where_sql = implode( ' AND ', $where );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$orderby = isset( $_GET['orderby'] ) && in_array( sanitize_key( wp_unslash( $_GET['orderby'] ) ), array( 'order_number', 'total_amount', 'odoo_id' ), true )
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		? sanitize_key( wp_unslash( $_GET['orderby'] ) )
		: 'id';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$order   = isset( $_GET['order'] ) && in_array( strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ), array( 'ASC', 'DESC' ), true )
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) )
		: 'DESC';

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$total_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}" );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$this->items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$per_page,
				$offset
			),
			ARRAY_A
		);

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
}
