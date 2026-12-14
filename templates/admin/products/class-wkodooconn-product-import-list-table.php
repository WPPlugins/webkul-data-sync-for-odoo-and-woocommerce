<?php
/**
 * Product Import List Table Class
 *
 * Implements native WordPress List Table for products imported from Odoo into staging.
 * Supports pagination, search, views, row actions, bulk actions, and Screen Options.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_Product_Import_List_Table
 */
class Wkodooconn_Product_Import_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'imported_product',
				'plural'   => 'imported_products',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Get table columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'          => '<input type="checkbox" />',
			'odoo_id'     => esc_html__( 'Odoo ID', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'name'        => esc_html__( 'Product Name', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'sku'         => esc_html__( 'SKU', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'status'      => esc_html__( 'WooCommerce Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_columns', $columns, 'product', 'import' );
	}

	/** Render an extension-provided synchronization control. */
	public function column_sync_toggle( $item ) {
		ob_start();
		do_action( 'wkodooconn_sync_toggle', 'product', 'import', $item );
		return ob_get_clean();
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'odoo_id' => array( 'odoo_id', true ),
			'name'    => array( 'name', false ),
			'sku'     => array( 'sku', false ),
			'status'  => array( 'status', false ),
		);
	}

	/**
	 * Get bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		$actions = array(
			'create_wc' => esc_html__( 'Create in WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'delete'    => esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_bulk_actions', $actions, 'product', 'import' );
	}



	/**
	 * Count imported records matching status and search filters.
	 *
	 * @param string $status Filter status ('all').
	 * @param string $search Search query.
	 * @return int
	 */
	public function count_records( $status = 'all', $search = '' ) {
		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_products';

		// Verify table exists.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks actual plugin table availability; a persistent cache could conceal missing storage.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return 0;
		}

		$where = array( '1=1' );

		if ( ! empty( $search ) ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = $wpdb->prepare( '(name LIKE %s OR sku LIKE %s OR odoo_id LIKE %s OR raw_data LIKE %s)', $like, $like, $like, $like );
		}

		$sql = "SELECT COUNT(*) FROM {$table} WHERE " . implode( ' AND ', $where );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Get table views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$all_count = $this->count_records( 'all' );
		$base_url  = admin_url( 'admin.php?page=wkodooconn&tab=products&subtab=import' );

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
	 * Checkbox column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="import_ids[]" value="%d" />',
			(int) $item['id']
		);
	}

	/**
	 * Odoo ID column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_odoo_id( $item ) {
		return sprintf( '#%d', (int) $item['odoo_id'] );
	}

	/**
	 * Name column with row actions.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_name( $item ) {
		$output = sprintf(
			'<strong><span class="row-title">%s</span></strong>',
			esc_html( $item['name'] )
		);

		$is_sku_match = ! empty( $item['wc_product_id'] ) || 'sku_match' === ( $item['status'] ?? '' );
		$action_label = $is_sku_match
		? sprintf( /* translators: %d: Existing WooCommerce record ID. */ esc_html__( 'Update in WooCommerce (#%d)', 'webkul-data-sync-for-odoo-and-woocommerce' ), (int) $item['wc_product_id'] )
		: esc_html__( 'Create in WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' );

		$actions = array(
			'create_wc' => sprintf(
				'<a href="#" class="wkodooconn-row-create-single-wc wkodooconn-u-color-hex-16a34a wkodooconn-u-font-weight-600" data-id="%d" data-name="%s">%s</a>',
				(int) $item['id'],
				esc_attr( $item['name'] ),
				$action_label
			),
			'trash'     => sprintf(
				'<a href="#" class="wkodooconn-row-delete-imported submitdelete" data-id="%d" data-name="%s">%s</a>',
				(int) $item['id'],
				esc_attr( $item['name'] ),
				esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' )
			),
		);

		return $output . $this->row_actions( $actions );
	}

	/**
	 * SKU column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_sku( $item ) {
		return ! empty( $item['sku'] ) ? esc_html( $item['sku'] ) : '<span class="wkodooconn-u-color-hex-94a3b8">—</span>';
	}

	/**
	 * WooCommerce Status column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_status( $item ) {
		if ( ! empty( $item['wc_product_id'] ) || 'sku_match' === ( $item['status'] ?? '' ) ) {
			return sprintf(
				/* translators: %d: WooCommerce product ID. */
				esc_html__( 'Will Update (SKU Match #%d)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				(int) $item['wc_product_id']
			);
		}
		return esc_html__( 'Imported (Pending)', 'webkul-data-sync-for-odoo-and-woocommerce' );
	}


	/**
	 * Default column fallback.
	 *
	 * @param array  $item        Row data.
	 * @param string $column_name Column name.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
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

		check_admin_referer( 'bulk-' . $this->_args['plural'] );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		if ( ! isset( $this->get_bulk_actions()[ $action ] ) ) {
			return;
		}
		do_action( 'wkodooconn_entity_bulk_action', 'product', 'import', $action, $import_ids );


		global $wpdb;
		$table        = $wpdb->prefix . 'wkodooconn_imported_products';
		$redirect_url = admin_url( 'admin.php?page=wkodooconn&tab=products&subtab=import' );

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
					'wkodooconn_bulk_nonce' => wp_create_nonce( \WKODOOCONN\Helper\Sync\Wkodooconn_Bulk_Redirect::nonce_action( 'products', 'create_wc', $import_ids ) ),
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
		echo '<tr id="imported-product-' . (int) $item['id'] . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Prepare items for table display.
	 *
	 * @return void
	 */
	public function prepare_items() {
		// Process bulk actions first.
		$this->process_bulk_action();

		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_imported_products';

		$user_id  = get_current_user_id();
		$per_page = (int) get_user_meta( $user_id, 'wkodooconn_imported_products_per_page', true );
		if ( $per_page < 1 ) {
			$per_page = 20;
		}

		$current_page = $this->get_pagenum();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$search       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$total_items = $this->count_records( 'all', $search );

		$where = array( '1=1' );

		if ( ! empty( $search ) ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = $wpdb->prepare( '(name LIKE %s OR sku LIKE %s OR odoo_id LIKE %s OR raw_data LIKE %s)', $like, $like, $like, $like );
		}

		$valid_columns = array( 'odoo_id', 'name', 'sku', 'status' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$orderby       = isset( $_GET['orderby'] ) && in_array( sanitize_key( wp_unslash( $_GET['orderby'] ) ), $valid_columns, true )
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		? sanitize_key( wp_unslash( $_GET['orderby'] ) )
		: 'id';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$order         = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) )
		? 'ASC'
		: 'DESC';

		$offset = ( $current_page - 1 ) * $per_page;
		$sql    = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . " ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$results     = $wpdb->get_results( $wpdb->prepare( $sql, $per_page, $offset ), ARRAY_A );
		$this->items = is_array( $results ) ? $results : array();

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
}
