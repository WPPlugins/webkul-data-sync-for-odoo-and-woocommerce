<?php
/**
 * Customer Export List Table Class
 *
 * Implements native WordPress List Table for WooCommerce customers for export to Odoo.
 * Supports pagination, search, views, row actions, bulk actions, and Screen Options.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_Customer_Export_List_Table
 */
class Wkodooconn_Customer_Export_List_Table extends WP_List_Table {

	/** @var array Search results reused by list counts and pagination in this request. */
	private $search_results = array();


	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'customer',
				'plural'   => 'customers',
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
			'customer'     => esc_html__( 'Customer', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'email'        => esc_html__( 'Email', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'phone'        => esc_html__( 'Phone', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'created_from' => esc_html__( 'Created Via', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'odoo_status'  => esc_html__( 'Odoo Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_columns', $columns, 'customer', 'wc' );
	}

	/** Render an extension-provided synchronization control. */
	public function column_sync_toggle( $item ) {
		ob_start();
		do_action( 'wkodooconn_sync_toggle', 'customer', 'wc', $item );
		return ob_get_clean();
	}

	/**
	 * Define sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'customer' => array( 'display_name', true ),
			'email'    => array( 'user_email', false ),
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
			'clear_mapping'   => esc_html__( 'Clear Mapping / Unlink', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'delete'          => esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_bulk_actions', $actions, 'customer', 'wc' );
	}



	/**
	 * Get customer IDs matching search by Name, Email, Login, Phone, or ID.
	 *
	 * @param string $search Search query.
	 * @return array|null Array of user IDs or null if no search term.
	 */
	protected function get_search_customer_ids( $search ) {
		if ( empty( $search ) ) {
			return null;
		}

		global $wpdb;
		$search_clean = trim( $search );
		$cache_key = $wpdb->prefix . ':' . $search_clean;
		if ( array_key_exists( $cache_key, $this->search_results ) ) {
			return $this->search_results[ $cache_key ];
		}
		$like         = '%' . $wpdb->esc_like( $search_clean ) . '%';

		// 1. Search usermeta for names and billing phone.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Combined core-field and metadata search; results are cached on this table instance for the current request.
		$meta_user_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ('first_name', 'last_name', 'billing_first_name', 'billing_last_name', 'billing_phone') AND meta_value LIKE %s",
				$like
			)
		);

		// 2. Search users table by display_name, user_email, user_login, user_nicename.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Combined core-field and metadata search; results are cached on this table instance for the current request.
		$user_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT ID FROM {$wpdb->users} WHERE display_name LIKE %s OR user_email LIKE %s OR user_login LIKE %s OR user_nicename LIKE %s",
				$like,
				$like,
				$like,
				$like
			)
		);

		$id_matches = array();
		if ( is_numeric( $search_clean ) ) {
			$id_matches[] = (int) $search_clean;
		}

		$combined = array_unique(
			array_merge(
				array_map( 'intval', (array) $meta_user_ids ),
				array_map( 'intval', (array) $user_ids ),
				$id_matches
			)
		);

		$this->search_results[ $cache_key ] = ! empty( $combined ) ? $combined : array( 0 );
		return $this->search_results[ $cache_key ];
	}

	/**
	 * Build meta query based on status view and created_from filter.
	 *
	 * @param string $status       Status view ('all', 'synced', 'not_synced').
	 * @param string $created_from Created from filter ('', 'woocommerce', 'odoo').
	 * @return array
	 */
	protected function build_meta_query( $status = 'all', $created_from = '' ) {
		$meta_query = array();

		// Status tabs are the single mapping-status filter.
		$effective_link = '';
		if ( 'synced' === $status ) {
			$effective_link = 'linked';
		} elseif ( 'not_synced' === $status ) {
			$effective_link = 'unlinked';
		}

		if ( 'linked' === $effective_link ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wkodooconn_odoo_customer_id',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
				array(
					'key'     => '_wkodooconn_odoo_partner_id',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			);
		} elseif ( 'unlinked' === $effective_link ) {
			$meta_query[] = array(
				'relation' => 'AND',
				array(
					'relation' => 'OR',
					array(
						'key'     => '_wkodooconn_odoo_customer_id',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_wkodooconn_odoo_customer_id',
						'value'   => 0,
						'compare' => '<=',
						'type'    => 'NUMERIC',
					),
				),
				array(
					'relation' => 'OR',
					array(
						'key'     => '_wkodooconn_odoo_partner_id',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_wkodooconn_odoo_partner_id',
						'value'   => 0,
						'compare' => '<=',
						'type'    => 'NUMERIC',
					),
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
	 * Count customers matching status, search, and creation filters.
	 *
	 * @param string $status       Filter status ('all', 'synced', 'not_synced').
	 * @param string $search       Search query.
	 * @param string $created_from Creation source filter ('', 'woocommerce', 'odoo').
	 * @return int
	 */
	public function count_customers( $status = 'all', $search = '', $created_from = '' ) {
		$args = array(
			'role'   => 'customer',
			'fields' => 'ID',
			'number' => 1,
		);

		if ( ! empty( $search ) ) {
			$matching_ids = $this->get_search_customer_ids( $search );
			if ( null !== $matching_ids ) {
				$args['include'] = $matching_ids;
			}
		}

		$meta_query = $this->build_meta_query( $status, $created_from );
		if ( ! empty( $meta_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = $meta_query;
		}

		$query = new \WP_User_Query( $args );
		return (int) $query->get_total();
	}

	/**
	 * Get table views (All | Synced | Not Synced).
	 *
	 * @return array
	 */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$current_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$base_url       = admin_url( 'admin.php?page=wkodooconn&tab=customers&subtab=export' );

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

		$all_count        = $this->count_customers( 'all', $search, $created_from );
		$synced_count     = $this->count_customers( 'synced', $search, $created_from );
		$not_synced_count = $this->count_customers( 'not_synced', $search, $created_from );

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
	 * @param array $item Current customer item row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="customer_ids[]" value="%d" />',
			(int) $item['id']
		);
	}

	/**
	 * Customer name and row actions column.
	 *
	 * @param array $item Current customer item row.
	 * @return string
	 */
	public function column_customer( $item ) {
		$user_id   = (int) $item['id'];
		$user_name = ! empty( $item['name'] ) ? $item['name'] : sprintf( /* translators: %d: Customer user ID. */ __( 'Customer #%d', 'webkul-data-sync-for-odoo-and-woocommerce' ), $user_id );
		$edit_url  = get_edit_user_link( $user_id );

		$output = sprintf(
			'<strong><a href="%s" class="row-title">%s</a></strong>',
			esc_url( $edit_url ),
			esc_html( $user_name )
		);

		$output .= sprintf(
			'<div class="wkodooconn-row-meta wkodooconn-u-font-size-11px wkodooconn-u-color-hex-64748b wkodooconn-u-margin-top-2px">ID: #%d • %s</div>',
			$user_id,
			esc_html__( 'Customer', 'webkul-data-sync-for-odoo-and-woocommerce' )
		);

		$actions = array(
			'edit'      => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $edit_url ),
				esc_html__( 'Edit', 'webkul-data-sync-for-odoo-and-woocommerce' )
			),
		);


		$actions = apply_filters( 'wkodooconn_export_row_actions', $actions, 'customer', $item );

		if ( ! empty( $item['odoo_id'] ) ) {
			$actions['clear_link'] = sprintf(
				'<a href="#" class="wkodooconn-row-clear-mapping wkodooconn-u-color-hex-b45309" data-id="%d" data-name="%s">%s</a>',
				$user_id,
				esc_attr( $user_name ),
				esc_html__( 'Clear Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' )
			);
		}

		$actions['delete'] = sprintf(
			'<a href="#" class="wkodooconn-row-delete-customer submitdelete" data-id="%d" data-name="%s">%s</a>',
			$user_id,
			esc_attr( $user_name ),
			esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' )
		);

		return $output . $this->row_actions( $actions );
	}

	/**
	 * Email column.
	 *
	 * @param array $item Current customer item row.
	 * @return string
	 */
	public function column_email( $item ) {
		return ! empty( $item['email'] ) ? esc_html( $item['email'] ) : '<span class="wkodooconn-u-color-hex-94a3b8">&mdash;</span>';
	}

	/**
	 * Phone column.
	 *
	 * @param array $item Current customer item row.
	 * @return string
	 */
	public function column_phone( $item ) {
		return ! empty( $item['phone'] ) ? esc_html( $item['phone'] ) : '<span class="wkodooconn-u-color-hex-94a3b8">&mdash;</span>';
	}

	/**
	 * Created Via column.
	 *
	 * @param array $item Current customer item row.
	 * @return string
	 */
	public function column_created_from( $item ) {
		$source = ! empty( $item['created_from'] ) && 'odoo' === $item['created_from'] ? 'odoo' : 'woocommerce';
		if ( 'odoo' === $source ) {
			return esc_html__( 'Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' );
		}
		return esc_html__( 'WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' );
	}

	/**
	 * Odoo Status column.
	 *
	 * @param array $item Current customer item row.
	 * @return string
	 */
	public function column_odoo_status( $item ) {
		if ( ! empty( $item['odoo_id'] ) ) {
			return sprintf(
				'<span>%s (#%d)</span>',
				esc_html__( 'Synced', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				(int) $item['odoo_id']
			);
		}
		return esc_html__( 'Not Synced', 'webkul-data-sync-for-odoo-and-woocommerce' );
	}


	/**
	 * Default column fallback.
	 *
	 * @param array  $item        Customer item row.
	 * @param string $column_name Column name.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
	}

	/**
	 * Process single row and bulk actions.
	 *
	 * @return void
	 */
	public function process_bulk_action() {
		$action       = $this->current_action();
		$customer_ids = \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Input::bulk_ids( 'customer_ids' );

		if ( ! is_string( $action ) || '' === $action || empty( $customer_ids ) ) {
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
			foreach ( $customer_ids as $id ) {
				if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'customer', $id, 'delete' === $action ) ) {
					wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
			}
		}
		do_action( 'wkodooconn_entity_bulk_action', 'customer', 'wc', $action, $customer_ids );


		$redirect_url = admin_url( 'admin.php?page=wkodooconn&tab=customers&subtab=export' );

		if ( 'delete' === $action ) {
			$deleted = 0;
			foreach ( $customer_ids as $cid ) {
				if ( wp_delete_user( $cid ) ) {
					++$deleted;
				}
			}
			$redirect_url = add_query_arg( 'deleted', $deleted, $redirect_url );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		if ( 'clear_mapping' === $action ) {
			$cleared     = 0;
			$sync_engine = class_exists( '\WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync' )
				? \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance()
				: ( class_exists( '\WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Engine' ) ? \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Engine::get_instance() : null );
			foreach ( $customer_ids as $cid ) {
				delete_user_meta( $cid, '_wkodooconn_odoo_customer_id' );
				delete_user_meta( $cid, '_wkodooconn_odoo_partner_id' );
				if ( $sync_engine ) {
					$sync_engine->log_event( 'customer', 'clear_mapping', $cid, 'success', sprintf( 'Cleared Odoo mapping for customer #%d', $cid ) );
				}
				++$cleared;
			}
			$redirect_url = add_query_arg( 'mapping_cleared', $cleared, $redirect_url );
			wp_safe_redirect( $redirect_url );
			exit;
		}

		if ( 'export_selected' === $action ) {
			$redirect_url = add_query_arg(
				array(
					'customer_ids'        => implode( ',', $customer_ids ),
					'do_customer_export' => 1,
					'wkodooconn_bulk_nonce' => wp_create_nonce( \WKODOOCONN\Helper\Sync\Wkodooconn_Bulk_Redirect::nonce_action( 'customers', 'export', $customer_ids ) ),
				),
				$redirect_url
			);
			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	/**
	 * Extra table navigation filters (top of table).
	 *
	 * @param string $which Table navigation location ('top' or 'bottom').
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
	 * @param array $item Row data.
	 * @return void
	 */
	public function single_row( $item ) {
		echo '<tr id="export-customer-' . (int) $item['id'] . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Prepare customer items for display.
	 *
	 * @return void
	 */
	public function prepare_items() {
		// Process bulk actions first.
		$this->process_bulk_action();

		$user_id  = get_current_user_id();
		$per_page = (int) get_user_meta( $user_id, 'wkodooconn_customers_per_page', true );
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

		$total_items = $this->count_customers( $status, $search, $created_from );

		$args = array(
			'role'   => 'customer',
			'number' => $per_page,
			'offset' => ( $current_page - 1 ) * $per_page,
			'fields' => 'all_with_meta',
		);

		if ( ! empty( $search ) ) {
			$matching_ids = $this->get_search_customer_ids( $search );
			if ( null !== $matching_ids ) {
				$args['include'] = $matching_ids;
			}
		}

		$meta_query = $this->build_meta_query( $status, $created_from );
		if ( ! empty( $meta_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = $meta_query;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'display_name';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$order   = isset( $_GET['order'] ) && in_array( strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ), array( 'ASC', 'DESC' ), true )
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
			? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) )
			: 'ASC';

		$args['orderby'] = $orderby;
		$args['order']   = $order;

		$user_query = new \WP_User_Query( $args );
		$users      = $user_query->get_results();
		$items      = array();

		if ( ! empty( $users ) ) {
			foreach ( $users as $u ) {
				$uid       = (int) $u->ID;
				$user_name = ! empty( $u->display_name ) ? $u->display_name : trim( $u->first_name . ' ' . $u->last_name );
				if ( empty( $user_name ) ) {
					$user_name = $u->user_login;
				}

				$odoo_id = (int) get_user_meta( $uid, '_wkodooconn_odoo_customer_id', true );
				if ( ! $odoo_id ) {
					$odoo_id = (int) get_user_meta( $uid, '_wkodooconn_odoo_partner_id', true );
				}

				$phone = get_user_meta( $uid, 'billing_phone', true );

				$items[] = array(
					'id'           => $uid,
					'name'         => $user_name,
					'email'        => $u->user_email,
					'phone'        => $phone,
					'created_from' => get_user_meta( $uid, '_wkodooconn_created_from', true ) ?: 'woocommerce',
					'odoo_id'      => $odoo_id,
					'is_excluded'  => false,
				);
			}
		}

		$this->items = $items;

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total_items / $per_page ),
			)
		);
	}
}
