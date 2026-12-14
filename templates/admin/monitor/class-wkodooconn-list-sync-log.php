<?php
/**
 * Sync Activity List Table Class
 *
 * Implements native WordPress List Table for sync activity log records.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_List_Sync_Log
 */
class Wkodooconn_List_Sync_Log extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'sync_log',
				'plural'   => 'sync_logs',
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
		return array(
			'created_at'  => esc_html__( 'Time', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'entity_type' => esc_html__( 'Entity', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'object_id'   => esc_html__( 'Record ID', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'action'      => esc_html__( 'Action', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'status'      => esc_html__( 'Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'message'     => esc_html__( 'Message', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'details'     => esc_html__( 'Details', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
	}

	/**
	 * Define sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'created_at'  => array( 'created_at', true ),
			'entity_type' => array( 'entity_type', false ),
			'status'      => array( 'status', false ),
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Log item row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="log_ids[]" value="%d" />',
			(int) $item['id']
		);
	}

	/**
	 * Time column.
	 *
	 * @param array $item Log item row.
	 * @return string
	 */
	public function column_created_at( $item ) {
		$time_str = mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item['created_at'] );
		$name_out = sprintf( '<strong>%s</strong>', esc_html( $time_str ) );

		$actions = array(
			'delete' => sprintf(
				'<a href="#" class="wkodooconn-row-delete-sync-log wkodooconn-u-color-hex-dc2626" data-id="%1$d">%2$s</a>',
				(int) $item['id'],
				esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' )
			),
		);

		return $name_out . $this->row_actions( $actions );
	}

	/**
	 * Entity column.
	 *
	 * @param array $item Log item row.
	 * @return string
	 */
	public function column_entity_type( $item ) {
		$labels = array( 'product' => __( 'Product', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'customer' => __( 'Customer', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'order' => __( 'Order', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'category' => __( 'Category', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'stock' => __( 'Stock', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'accounting' => __( 'Accounting', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'queue' => __( 'Queue', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'sync' => __( 'Sync', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		$entity = $labels[ strtolower( $item['entity_type'] ) ] ?? $item['entity_type'];
		$icon   = 'dashicons-admin-generic';
		if ( 'product' === strtolower( $item['entity_type'] ) ) {
			$icon = 'dashicons-products';
		} elseif ( 'customer' === strtolower( $item['entity_type'] ) ) {
			$icon = 'dashicons-admin-users';
		} elseif ( 'order' === strtolower( $item['entity_type'] ) ) {
			$icon = 'dashicons-clipboard';
		} elseif ( 'category' === strtolower( $item['entity_type'] ) ) {
			$icon = 'dashicons-category';
		}

		return sprintf(
			'<span class="wkodooconn-u-display-inline-flex wkodooconn-u-align-items-center wkodooconn-u-gap-4px wkodooconn-u-font-weight-600"><span class="dashicons %1$s wkodooconn-u-font-size-16px wkodooconn-u-width-16px wkodooconn-u-height-16px"></span> %2$s</span>',
			esc_attr( $icon ),
			esc_html( $entity )
		);
	}

	/**
	 * Action column.
	 *
	 * @param array $item Log item row.
	 * @return string
	 */
	public function column_action( $item ) {
		$labels = array( 'export' => __( 'Export', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'import' => __( 'Import', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'create_wc' => __( 'Create in WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'clear_mapping' => __( 'Clear mapping', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'automation' => __( 'Automation', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'queue' => __( 'Queue', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'job_export' => __( 'Export job', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'job_import' => __( 'Import job', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'job_create_wc' => __( 'Create in WooCommerce job', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		$act = $labels[ $item['action'] ] ?? $item['action'];
		return '<span class="wkodooconn-u-color-hex-475569 wkodooconn-u-font-weight-500">' . esc_html( $act ) . '</span>';
	}

	/**
	 * Status column.
	 *
	 * @param array $item Log item row.
	 * @return string
	 */
	public function column_status( $item ) {
		$status = strtolower( $item['status'] );
		$badge_class = 'wkodooconn-sync-badge--running';
		$labels = array( 'skipped' => __( 'Skipped', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'queued' => __( 'Queued', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'running' => __( 'Running', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'paused' => __( 'Paused', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'cancelled' => __( 'Cancelled', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'completed' => __( 'Completed', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'info' => __( 'Info', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		$label = $labels[ $status ] ?? $status;

		if ( 'success' === $status ) {
			$badge_class = 'wkodooconn-sync-badge--completed';
			$label = esc_html__( 'Success', 'webkul-data-sync-for-odoo-and-woocommerce' );
		} elseif ( in_array( $status, array( 'failed', 'error' ), true ) ) {
			$badge_class = 'wkodooconn-sync-badge--danger';
			$label = esc_html__( 'Failed', 'webkul-data-sync-for-odoo-and-woocommerce' );
		} elseif ( 'queued' === $status ) {
			$badge_class = 'wkodooconn-sync-badge--paused';
			$label = esc_html__( 'Queued', 'webkul-data-sync-for-odoo-and-woocommerce' );
		}

		return sprintf(
			'<span class="wkodooconn-sync-badge %1$s">%2$s</span>',
			esc_attr( $badge_class ),
			esc_html( $label )
		);
	}

	/**
	 * Message column.
	 *
	 * @param array $item Log item row.
	 * @return string
	 */
	public function column_message( $item ) {
		return esc_html( \WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::display_text( $item['message'] ) );
	}

	public function column_object_id( $item ) {
		return (int) $item['object_id'] ?: '—';
	}

	/**
	 * Details column.
	 *
	 * @param array $item Log item row.
	 * @return string
	 */
	public function column_details( $item ) {
		if ( empty( $item['details'] ) ) {
			return '<span class="wkodooconn-u-color-hex-94a3b8">&mdash;</span>';
		}

		return sprintf(
			'<button type="button" class="button button-small wkodooconn-btn-view-log-details" data-details="%1$s">%2$s</button>',
			esc_attr( $item['details'] ),
			esc_html__( 'View Payload', 'webkul-data-sync-for-odoo-and-woocommerce' )
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		return array();
	}

	/**
	 * Extra table nav for filtering.
	 *
	 * @param string $which Top or bottom.
	 * @return void
	 */
	public function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$current_entity = isset( $_GET['filter_entity'] ) ? sanitize_key( wp_unslash( $_GET['filter_entity'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$current_status = isset( $_GET['filter_status'] ) ? sanitize_key( wp_unslash( $_GET['filter_status'] ) ) : '';
		?>
		<div class="alignleft actions">
			<select name="filter_entity">
				<option value=""><?php esc_html_e( 'All Entities', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<option value="product" <?php selected( $current_entity, 'product' ); ?>><?php esc_html_e( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<option value="customer" <?php selected( $current_entity, 'customer' ); ?>><?php esc_html_e( 'Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<option value="order" <?php selected( $current_entity, 'order' ); ?>><?php esc_html_e( 'Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<option value="category" <?php selected( $current_entity, 'category' ); ?>><?php esc_html_e( 'Categories', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
			</select>
			<select name="filter_status">
				<option value=""><?php esc_html_e( 'All Statuses', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<option value="success" <?php selected( $current_status, 'success' ); ?>><?php esc_html_e( 'Success', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
				<?php foreach ( array( 'skipped' => __( 'Skipped', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'queued' => __( 'Queued', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'running' => __( 'Running', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'paused' => __( 'Paused', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'cancelled' => __( 'Cancelled', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'completed' => __( 'Completed', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'info' => __( 'Info', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) as $status => $label ) : ?>
					<option value="<?php echo esc_attr( $status ); ?>" <?php selected( $current_status, $status ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
				<option value="failed" <?php selected( $current_status, 'failed' ); ?>><?php esc_html_e( 'Failed', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
			</select>
			<input type="submit" name="filter_action" class="button" value="<?php esc_attr_e( 'Filter', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>" />
		</div>
		<?php
	}

	/**
	 * Prepare items.
	 *
	 * @return void
	 */
	public function prepare_items() {
		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_sync_logs';

		if ( ! \WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::ensure_table() ) {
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
		$per_page = (int) get_user_meta( $user_id, 'wkodooconn_sync_logs_per_page', true );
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
			$where[] = $wpdb->prepare( '(message LIKE %s OR details LIKE %s)', $like, $like );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		if ( ! empty( $_GET['filter_entity'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
			$where[] = $wpdb->prepare( 'entity_type = %s', sanitize_key( wp_unslash( $_GET['filter_entity'] ) ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		if ( ! empty( $_GET['filter_status'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
			$status = sanitize_key( wp_unslash( $_GET['filter_status'] ) );
			$where[] = 'failed' === $status ? "status IN ('failed', 'error')" : $wpdb->prepare( 'status = %s', $status );
		}

		$where_sql = implode( ' AND ', $where );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$orderby = isset( $_GET['orderby'] ) && in_array( sanitize_key( wp_unslash( $_GET['orderby'] ) ), array( 'created_at', 'entity_type', 'status' ), true )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
			? sanitize_key( wp_unslash( $_GET['orderby'] ) )
			: 'id';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$order   = isset( $_GET['order'] ) && in_array( strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ), array( 'ASC', 'DESC' ), true )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
			? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) )
			: 'DESC';

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live connector activity from a custom table; reads must reflect the latest background-worker results. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$total_items = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}" );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live connector activity from a custom table; reads must reflect the latest background-worker results. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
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

		$this->_column_headers = array(
			$this->get_columns(),
			array(),
			$this->get_sortable_columns(),
		);
	}
}
