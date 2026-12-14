<?php
/**
 * Order Export List Table Class
 *
 * Implements native WordPress List Table for WooCommerce orders for export to Odoo.
 * Supports pagination, search, views, row actions, bulk actions, and Screen Options.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_Order_Export_List_Table
 */
class Wkodooconn_Order_Export_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'order',
				'plural'   => 'orders',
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
			'cb'           => '<input type="checkbox" />',
			'order'        => esc_html__( 'Order', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'customer'     => esc_html__( 'Customer', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'date'         => esc_html__( 'Date', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'status'       => esc_html__( 'Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'total'        => esc_html__( 'Total', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'created_from' => esc_html__( 'Created Via', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'odoo_status'  => esc_html__( 'Odoo Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_columns', $columns, 'order', 'wc' );
	}

	/** Render an extension-provided synchronization control. */
	public function column_sync_toggle( $item ) {
		ob_start();
		do_action( 'wkodooconn_sync_toggle', 'order', 'wc', $item );
		return ob_get_clean();
	}

	/**
	 * Define sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'order' => array( 'ID', true ),
			'date'  => array( 'date', false ),
			'total' => array( 'order_total', false ),
		);
	}

	/**
	 * Define bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		$actions = array(
			'export_selected' => esc_html__( 'Export/update on Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'update_from_odoo' => esc_html__( 'Update from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'delete'          => esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_bulk_actions', $actions, 'order', 'wc' );
	}



	/**
	 * Build meta query array for link status, view status, and creation source.
	 *
	 * @param string $status       Table view status ('all', 'synced', 'not_synced').
	 * @param string $created_from Creation source filter ('', 'woocommerce', 'odoo').
	 * @return array Meta query argument array for wc_get_orders.
	 */
	protected function build_meta_query( $status = 'all', $created_from = '' ) {
		$meta_query = array();

		if ( 'synced' === $status ) {
			$meta_query[] = array(
				'key'     => '_wkodooconn_odoo_order_id',
				'value'   => 0,
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
		} elseif ( 'not_synced' === $status ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wkodooconn_odoo_order_id',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wkodooconn_odoo_order_id',
					'value'   => 0,
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => '_wkodooconn_odoo_order_id',
					'value'   => '',
					'compare' => '=',
				),
			);
		}

		if ( 'odoo' === $created_from ) {
			$meta_query[] = array(
				'key'     => '_wkodooconn_created_from',
				'value'   => 'odoo',
				'compare' => '=',
			);
		} elseif ( 'woocommerce' === $created_from ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wkodooconn_created_from',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wkodooconn_created_from',
					'value'   => 'odoo',
					'compare' => '!=',
				),
			);
		}

		if ( count( $meta_query ) > 1 ) {
			$meta_query['relation'] = 'AND';
		}

		return $meta_query;
	}

	/**
	 * Count orders matching status, search, and creation filters.
	 *
	 * @param string $status       Filter status ('all', 'synced', 'not_synced').
	 * @param string $search       Search query.
	 * @param string $created_from Creation source filter ('', 'woocommerce', 'odoo').
	 * @return int
	 */
	public function count_orders( $status = 'all', $search = '', $created_from = '' ) {
		$args = array(
			'limit'    => 1,
			'paginate' => true,
		);

		if ( ! empty( $search ) ) {
			$args['search'] = $search;
		}

		$meta_query = $this->build_meta_query( $status, $created_from );
		if ( ! empty( $meta_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = $meta_query;
		}

		$results = function_exists( 'wc_get_orders' ) ? \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Helper::query_orders( $args ) : (object) array( 'total' => 0 );
		return is_object( $results ) && isset( $results->total ) ? (int) $results->total : 0;
	}

	/**
	 * Get table views (All | Synced | Not Synced).
	 *
	 * @return array
	 */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$current_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$base_url       = admin_url( 'admin.php?page=wkodooconn&tab=orders&subtab=export' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$search       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$created_from = isset( $_GET['filter_created_from'] ) ? sanitize_key( wp_unslash( $_GET['filter_created_from'] ) ) : '';

		if ( ! empty( $search ) ) {
			$base_url = add_query_arg( 's', rawurlencode( $search ), $base_url );
		}
		if ( ! empty( $created_from ) ) {
			$base_url = add_query_arg( 'filter_created_from', $created_from, $base_url );
		}

		$all_count        = $this->count_orders( 'all', $search, $created_from );
		$synced_count     = $this->count_orders( 'synced', $search, $created_from );
		$not_synced_count = $this->count_orders( 'not_synced', $search, $created_from );

		return array(
			'all'        => sprintf(
				'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
				esc_url( remove_query_arg( 'status', $base_url ) ),
				'all' === $current_status ? 'current' : '',
				esc_html__( 'All', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$all_count
			),
			'synced'     => sprintf(
				'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', 'synced', $base_url ) ),
				'synced' === $current_status ? 'current' : '',
				esc_html__( 'Synced', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$synced_count
			),
			'not_synced' => sprintf(
				'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', 'not_synced', $base_url ) ),
				'not_synced' === $current_status ? 'current' : '',
				esc_html__( 'Not Synced', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$not_synced_count
			),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="order_ids[]" value="%d" />',
			(int) $item->get_id()
		);
	}

	/**
	 * Order number and row actions column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_order( $item ) {
		$order_id  = $item->get_id();
		$order_num = $item->get_order_number();
		$edit_url  = $item->get_edit_order_url();
		$odoo_id   = (int) $item->get_meta( '_wkodooconn_odoo_order_id', true );

		$output = sprintf(
			'<strong><a href="%s" class="row-title">#%s</a></strong>',
			esc_url( $edit_url ),
			esc_html( $order_num )
		);

		$actions = array(
			'edit' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $edit_url ),
				esc_html__( 'View / Edit', 'webkul-data-sync-for-odoo-and-woocommerce' )
			),
		);

		return $output . $this->row_actions( $actions );
	}

	/**
	 * Customer column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_customer( $item ) {
		$name  = trim( $item->get_billing_first_name() . ' ' . $item->get_billing_last_name() );
		$email = $item->get_billing_email();

		if ( empty( $name ) ) {
			$name = $item->get_billing_company() ? $item->get_billing_company() : esc_html__( 'Guest Customer', 'webkul-data-sync-for-odoo-and-woocommerce' );
		}

		$out = '<strong>' . esc_html( $name ) . '</strong>';
		if ( ! empty( $email ) ) {
			$out .= '<div class="wkodooconn-u-color-hex-64748b wkodooconn-u-font-size-12px wkodooconn-u-word-break-break-all">' . esc_html( $email ) . '</div>';
		}
		return $out;
	}

	/**
	 * Date column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_date( $item ) {
		$date = $item->get_date_created();
		return $date ? esc_html( $date->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ) : '&mdash;';
	}

	/**
	 * Status column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_status( $item ) {
		return esc_html( wc_get_order_status_name( $item->get_status() ) );
	}

	/**
	 * Total column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_total( $item ) {
		return $item->get_formatted_order_total();
	}

	/**
	 * Created Via column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_created_from( $item ) {
		$source = $item->get_meta( '_wkodooconn_created_from', true );
		if ( 'odoo' === $source ) {
			return esc_html__( 'Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' );
		}
		return esc_html__( 'WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' );
	}

	/**
	 * Odoo Status column.
	 *
	 * @param \WC_Order $item Current order object.
	 * @return string
	 */
	public function column_odoo_status( $item ) {
		$odoo_id = (int) $item->get_meta( '_wkodooconn_odoo_order_id', true );

		if ( $odoo_id > 0 ) {
			return sprintf(
				'<span>%s (#%d)</span>',
				esc_html__( 'Synced', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$odoo_id
			);
		}

		return esc_html__( 'Not Synced', 'webkul-data-sync-for-odoo-and-woocommerce' );
	}


	/**
	 * Default column fallback.
	 *
	 * @param \WC_Order $item        Order object.
	 * @param string    $column_name Column name.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		return '';
	}

	/**
	 * Process single row and bulk actions.
	 *
	 * @return void
	 */
	public function process_bulk_action() {
		$action    = $this->current_action();
		$order_ids = \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Input::bulk_ids( 'order_ids' );

		if ( ! is_string( $action ) || '' === $action || empty( $order_ids ) ) {
			return;
		}

		$nonce = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] )
			? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) )
			: '';
		if ( ! wp_verify_nonce( $nonce, 'bulk-' . $this->_args['plural'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		if ( ! isset( $this->get_bulk_actions()[ $action ] ) ) {
			return;
		}
		if ( in_array( $action, array( 'delete', 'clear_mapping' ), true ) ) {
			foreach ( $order_ids as $id ) {
				if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'order', $id, 'delete' === $action ) ) {
					wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
			}
		}
		do_action( 'wkodooconn_entity_bulk_action', 'order', 'wc', $action, $order_ids );


		$redirect_url = admin_url( 'admin.php?page=wkodooconn&tab=orders&subtab=export' );

		if ( 'delete' === $action ) {
			$deleted = 0;
			foreach ( $order_ids as $oid ) {
				$order = wc_get_order( $oid );
				if ( $order ) {
					$order->delete( true );
					++$deleted;
				}
			}
			$redirect_url = add_query_arg( 'deleted', $deleted, $redirect_url );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		if ( 'export_selected' === $action ) {
			$redirect_url = add_query_arg(
				array(
					'order_ids'        => implode( ',', $order_ids ),
					'do_order_export'  => 1,
					'wkodooconn_bulk_nonce' => wp_create_nonce( \WKODOOCONN\Helper\Sync\Wkodooconn_Bulk_Redirect::nonce_action( 'orders', 'export', $order_ids ) ),
				),
				$redirect_url
			);
			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	/**
	 * Extra controls between bulk actions and pagination.
	 *
	 * @param string $which Which placement: 'top' or 'bottom'.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$created_filter = isset( $_GET['filter_created_from'] ) ? sanitize_key( wp_unslash( $_GET['filter_created_from'] ) ) : '';
		?>
		<div class="alignleft actions">
			<label for="filter-by-created-from" class="screen-reader-text"><?php esc_html_e( 'Filter by creation source', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></label>
			<select name="filter_created_from" id="filter-by-created-from">
				<option value=""><?php esc_html_e( 'All Creation Sources', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<option value="woocommerce" <?php selected( $created_filter, 'woocommerce' ); ?>><?php esc_html_e( 'Created from WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<option value="odoo" <?php selected( $created_filter, 'odoo' ); ?>><?php esc_html_e( 'Created from Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
			</select>

			<?php submit_button( esc_html__( 'Filter', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'secondary', 'filter_action', false, array( 'id' => 'post-query-submit' ) ); ?>
		</div>
		<?php
	}

	/**
	 * Render single row with custom ID attribute for easy DOM operations.
	 *
	 * @param \WC_Order $item Order object.
	 * @return void
	 */
	public function single_row( $item ) {
		echo '<tr id="export-order-' . (int) $item->get_id() . '">';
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

		$user_id  = get_current_user_id();
		$per_page = (int) get_user_meta( $user_id, 'wkodooconn_orders_per_page', true );
		if ( $per_page < 1 ) {
			$per_page = 20;
		}

		$current_page = $this->get_pagenum();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$search       = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$status       = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$created_from = isset( $_GET['filter_created_from'] ) ? sanitize_key( wp_unslash( $_GET['filter_created_from'] ) ) : '';

		$total_items = $this->count_orders( $status, $search, $created_from );

		$args = array(
			'limit'    => $per_page,
			'page'     => $current_page,
			'paginate' => true,
		);

		if ( ! empty( $search ) ) {
			$args['search'] = $search;
		}

		$meta_query = $this->build_meta_query( $status, $created_from );
		if ( ! empty( $meta_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = $meta_query;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'date';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$order   = isset( $_GET['order'] ) && in_array( strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ), array( 'ASC', 'DESC' ), true )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
			? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) )
			: 'DESC';

		$args['orderby'] = $orderby;
		$args['order']   = $order;

		$results     = function_exists( 'wc_get_orders' ) ? \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Helper::query_orders( $args ) : (object) array( 'orders' => array() );
		$this->items = is_object( $results ) && isset( $results->orders ) ? $results->orders : array();

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
}
