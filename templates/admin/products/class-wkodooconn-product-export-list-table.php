<?php
/**
 * Product Export List Table Class
 *
 * Implements native WordPress List Table for WooCommerce products for export to Odoo.
 * Supports pagination, search, views, row actions, bulk actions, and Screen Options.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_Product_Export_List_Table
 */
class Wkodooconn_Product_Export_List_Table extends WP_List_Table {

	/** @var array Search results reused by list counts and pagination in this request. */
	private $search_results = array();


	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'product',
				'plural'   => 'products',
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
			'cb'           => '<input type="checkbox" />',
			'image'        => '<span class="wc-image dashicons dashicons-format-image" title="' . esc_attr__( 'Image', 'webkul-data-sync-for-odoo-and-woocommerce' ) . '"></span>',
			'name'         => esc_html__( 'Product', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'sku'          => esc_html__( 'SKU', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'categories'   => esc_html__( 'Categories', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'created_from' => esc_html__( 'Created Via', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'odoo_status'  => esc_html__( 'Odoo Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		);
		return apply_filters( 'wkodooconn_entity_table_columns', $columns, 'product', 'wc' );
	}

	/** Render an extension-provided synchronization control. */
	public function column_sync_toggle( $item ) {
		ob_start();
		do_action( 'wkodooconn_sync_toggle', 'product', 'wc', $item );
		return ob_get_clean();
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'name' => array( 'title', true ),
			'sku'  => array( 'sku', false ),
		);
	}

	/**
	 * Get bulk actions.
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
		return apply_filters( 'wkodooconn_entity_table_bulk_actions', $actions, 'product', 'wc' );
	}


	/**
	 * Get product IDs matching search by Title, Slug, Content, Excerpt, or SKU meta.
	 *
	 * @param string $search Search query.
	 * @return array|null Array of post IDs or null if no search term.
	 */
	protected function get_search_product_ids( $search ) {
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

		// 1. Search postmeta for SKU
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Combined core-field and metadata search; results are cached on this table instance for the current request.
		$sku_post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE %s",
				$like
			)
		);

		// 2. Search posts by Title, Name/Slug, Content, Excerpt
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Combined core-field and metadata search; results are cached on this table instance for the current request.
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status IN ('publish','draft','pending','private') AND (post_title LIKE %s OR post_name LIKE %s OR post_excerpt LIKE %s OR post_content LIKE %s)",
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
				array_map( 'intval', (array) $sku_post_ids ),
				array_map( 'intval', (array) $post_ids ),
				$id_matches
			)
		);

		$this->search_results[ $cache_key ] = ! empty( $combined ) ? $combined : array( 0 );
		return $this->search_results[ $cache_key ];
	}

	/**
	 * Build meta query based on status view, link filter, and created_from filter.
	 *
	 * @param string $status       Status view ('all', 'synced', 'not_synced').
	 * @param string $created_from Created from filter ('', 'woocommerce', 'odoo').
	 * @return array
	 */
	protected function build_meta_query( $status = 'all', $created_from = '' ) {
		$meta_query = array();

		if ( 'synced' === $status ) {
			$meta_query[] = array(
				'key'     => '_wkodooconn_odoo_product_id',
				'value'   => 0,
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
		} elseif ( 'not_synced' === $status ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wkodooconn_odoo_product_id',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wkodooconn_odoo_product_id',
					'value'   => 0,
					'compare' => '<=',
					'type'    => 'NUMERIC',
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
	 * Count products matching status, search, and creation filters.
	 *
	 * @param string $status       Filter status ('all', 'synced', 'not_synced').
	 * @param string $search       Search query.
	 * @param string $created_from Creation source filter ('', 'woocommerce', 'odoo').
	 * @return int
	 */
	public function count_products( $status = 'all', $search = '', $created_from = '' ) {
		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
		);

		if ( ! empty( $search ) ) {
			$matching_ids = $this->get_search_product_ids( $search );
			if ( null !== $matching_ids ) {
				$args['post__in'] = $matching_ids;
			}
		}

		$meta_query = $this->build_meta_query( $status, $created_from );
		if ( ! empty( $meta_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = $meta_query;
		}

		$query = new \WP_Query( $args );
		return (int) $query->found_posts;
	}

	/**
	 * Get table views (All | Synced | Not Synced).
	 *
	 * @return array
	 */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$current_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$base_url       = admin_url( 'admin.php?page=wkodooconn&tab=products&subtab=export' );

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

		$all_count        = $this->count_products( 'all', $search, $created_from );
		$synced_count     = $this->count_products( 'synced', $search, $created_from );
		$not_synced_count = $this->count_products( 'not_synced', $search, $created_from );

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
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<input type="checkbox" name="product_ids[]" value="%d" />',
			(int) $item['id']
		);
	}

	/**
	 * Image column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_image( $item ) {
		if ( ! empty( $item['image'] ) ) {
			return sprintf(
				'<div class="wkodooconn-table-thumb"><img src="%s" alt="%s" width="40" height="40" class="wkodooconn-u-object-fit-cover wkodooconn-u-border-radius-4px wkodooconn-u-border-1px-solid-hex-e2e8f0" /></div>',
				esc_url( $item['image'] ),
				esc_attr( $item['name'] )
			);
		}
		return '<div class="wkodooconn-table-thumb wkodooconn-table-thumb--placeholder"><span class="dashicons dashicons-format-image wkodooconn-u-color-hex-94a3b8 wkodooconn-u-font-size-24px wkodooconn-u-line-height-40px"></span></div>';
	}

	/**
	 * Name column with row actions.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_name( $item ) {
		$edit_url = admin_url( 'post.php?post=' . (int) $item['id'] . '&action=edit' );

		$output = sprintf(
			'<strong><a href="%s" class="row-title">%s</a></strong>',
			esc_url( $edit_url ),
			esc_html( $item['name'] )
		);

		$output .= sprintf(
			'<div class="wkodooconn-row-meta wkodooconn-u-font-size-11px wkodooconn-u-color-hex-64748b wkodooconn-u-margin-top-2px">ID: #%d %s</div>',
			(int) $item['id'],
			! empty( $item['type'] ) ? '• ' . esc_html( wc_get_product_types()[ $item['type'] ] ?? $item['type'] ) : ''
		);

		$actions = array(
			'edit'      => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $edit_url ),
				esc_html__( 'Edit', 'webkul-data-sync-for-odoo-and-woocommerce' )
			),
		);

		$actions = apply_filters( 'wkodooconn_export_row_actions', $actions, 'product', $item );

		if ( ! empty( $item['odoo_id'] ) ) {
			$actions['clear_link'] = sprintf(
				'<a href="#" class="wkodooconn-row-clear-mapping wkodooconn-u-color-hex-b45309" data-id="%d" data-name="%s">%s</a>',
				(int) $item['id'],
				esc_attr( $item['name'] ),
				esc_html__( 'Clear Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' )
			);
		}

		$actions['trash'] = sprintf(
			'<a href="#" class="wkodooconn-row-delete-wc submitdelete" data-id="%d" data-name="%s">%s</a>',
			(int) $item['id'],
			esc_attr( $item['name'] ),
			esc_html__( 'Delete', 'webkul-data-sync-for-odoo-and-woocommerce' )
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
	 * Categories column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_categories( $item ) {
		return ! empty( $item['categories'] ) ? esc_html( $item['categories'] ) : '<span class="wkodooconn-u-color-hex-94a3b8">—</span>';
	}

	/**
	 * Created Via column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_created_from( $item ) {
		$source = ! empty( $item['created_from'] ) && 'odoo' === $item['created_from'] ? 'odoo' : 'woocommerce';
		if ( 'odoo' === $source ) {
			return esc_html__( 'Odoo', 'webkul-data-sync-for-odoo-and-woocommerce' );
		}
		return esc_html__( 'WooCommerce', 'webkul-data-sync-for-odoo-and-woocommerce' );
	}

	/**
	 * Odoo Status column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_odoo_status( $item ) {
		if ( ! empty( $item['odoo_id'] ) ) {
			return sprintf(
				'<span>%s (#%d)</span>',
				esc_html__( 'Synced', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				(int) $item['odoo_id']
			);
		}
		$output = esc_html__( 'Not Synced', 'webkul-data-sync-for-odoo-and-woocommerce' );
		$actions = apply_filters( 'wkodooconn_export_row_actions', array(), 'product', $item );
		$output .= isset( $actions['link_odoo'] ) ? '<div>' . $actions['link_odoo'] . '</div>' : '';
		return $output;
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
		$action      = $this->current_action();
		$product_ids = \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Input::bulk_ids( 'product_ids' );

		if ( ! is_string( $action ) || '' === $action || empty( $product_ids ) ) {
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
			foreach ( $product_ids as $id ) {
				if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'product', $id, 'delete' === $action ) ) {
					wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
			}
		}
		do_action( 'wkodooconn_entity_bulk_action', 'product', 'wc', $action, $product_ids );

		$redirect_url = admin_url( 'admin.php?page=wkodooconn&tab=products&subtab=export' );

		if ( 'delete' === $action ) {
			$deleted = 0;
			foreach ( $product_ids as $pid ) {
				if ( wp_delete_post( $pid, true ) ) {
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
			foreach ( $product_ids as $pid ) {
				delete_post_meta( $pid, '_wkodooconn_odoo_product_id' );
				delete_post_meta( $pid, '_wkodooconn_odoo_variant_id' );
				if ( $sync_engine ) {
					$sync_engine->log_event( 'product', 'clear_mapping', $pid, 'success', sprintf( 'Cleared Odoo mapping for product #%d', $pid ) );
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
					'export_ids' => implode( ',', $product_ids ),
					'do_export'  => 1,
					'wkodooconn_bulk_nonce' => wp_create_nonce( \WKODOOCONN\Helper\Sync\Wkodooconn_Bulk_Redirect::nonce_action( 'products', 'export', $product_ids ) ),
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
		echo '<tr id="export-product-' . (int) $item['id'] . '">';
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

		$user_id  = get_current_user_id();
		$per_page = (int) get_user_meta( $user_id, 'wkodooconn_products_per_page', true );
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

		$total_items = $this->count_products( $status, $search, $created_from );

		$args = array(
			'post_type'      => 'product',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => $per_page,
			'paged'          => $current_page,
		);

		if ( ! empty( $search ) ) {
			$matching_ids = $this->get_search_product_ids( $search );
			if ( null !== $matching_ids ) {
				$args['post__in'] = $matching_ids;
			}
		}

		$meta_query = $this->build_meta_query( $status, $created_from );
		if ( ! empty( $meta_query ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = $meta_query;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'title';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$order   = isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'DESC' : 'ASC';

		if ( 'sku' === $orderby ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_key'] = '_sku';
			$args['orderby']  = 'meta_value';
		} else {
			$args['orderby'] = 'title';
		}
		$args['order'] = $order;

		$query = new \WP_Query( $args );
		$items = array();

		if ( $query->have_posts() ) {
			while ( $query->have_posts() ) {
				$query->the_post();
				$product_id = get_the_ID();
				$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

				if ( ! $product ) {
					continue;
				}

				$image_id  = $product->get_image_id();
				$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : '';

				$terms     = get_the_terms( $product_id, 'product_cat' );
				$cat_names = array();
				if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
					foreach ( $terms as $term ) {
						$cat_names[] = $term->name;
					}
				}

				$items[] = array(
					'id'           => $product_id,
					'name'         => $product->get_name(),
					'sku'          => $product->get_sku(),
					'type'         => $product->get_type(),
					'image'        => $image_url,
					'categories'   => implode( ', ', $cat_names ),
					'created_from' => $product->get_meta( '_wkodooconn_created_from', true ) ?: 'woocommerce',
					'odoo_id'      => (int) $product->get_meta( '_wkodooconn_odoo_product_id', true ),
					'is_excluded'  => (bool) $product->get_meta( '_wkodooconn_exclude_sync', true ),
				);
			}
			wp_reset_postdata();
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
