<?php
/**
 * Category List Table Class
 *
 * Implements native WordPress List Table for WooCommerce categories with Odoo mappings.
 * Fetches only limited items per page from the database and supports native pagination,
 * search, views, bulk actions, and Screen Options.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Functions;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Wkodooconn_Category_List_Table
 */
class Wkodooconn_Category_List_Table extends WP_List_Table {

	/**
	 * Mapped Odoo categories lookup cache for current page items.
	 *
	 * @var array
	 */
	protected $odoo_cats_cache = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'category',
				'plural'   => 'categories',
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
		return apply_filters( 'wkodooconn_category_table_columns', array(
			'cb'       => '<input type="checkbox" />',
			'name'     => esc_html__( 'WooCommerce Category', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'odoo_cat' => esc_html__( 'Mapped Odoo Category', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'odoo_id'  => esc_html__( 'Odoo ID', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'count'    => esc_html__( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'status'   => esc_html__( 'Status', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		), $this );
	}

	/**
	 * Get sortable columns.
	 *
	 * @return array
	 */
	public function get_sortable_columns() {
		return array(
			'name'  => array( 'name', true ),
			'count' => array( 'count', false ),
		);
	}

	/**
	 * Get bulk actions.
	 *
	 * @return array
	 */
	public function get_bulk_actions() {
		return apply_filters( 'wkodooconn_category_table_bulk_actions', array(
			'clear_mapping' => esc_html__( 'Clear Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' ),
		), $this );
	}

	/** Extension point for category list filter controls. */
	protected function extra_tablenav( $which ) {
		do_action( 'wkodooconn_category_table_extra_tablenav', $which, $this );
	}

	/**
	 * Count categories matching status and search filters.
	 *
	 * @param string $status Filter status ('all', 'mapped', 'unmapped').
	 * @param string $search Search query.
	 * @return int
	 */
	public function count_categories( $status = 'all', $search = '' ) {
		$args = array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'fields'     => 'count',
		);

		if ( ! empty( $search ) ) {
			$args['search'] = $search;
		}

		if ( 'mapped' === $status ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = array(
				array(
					'key'     => '_wkodooconn_odoo_category_id',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			);
		} elseif ( 'unmapped' === $status ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wkodooconn_odoo_category_id',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wkodooconn_odoo_category_id',
					'value'   => 0,
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			);
		}

		$args = apply_filters( 'wkodooconn_category_table_query_args', $args );
		$count = wp_count_terms( $args );
		return is_wp_error( $count ) ? 0 : (int) $count;
	}

	/**
	 * Get table views (All | Mapped | Unmapped).
	 *
	 * @return array
	 */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$current_status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$base_url       = admin_url( 'admin.php?page=wkodooconn&tab=category' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		if ( ! empty( $_GET['s'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
			$base_url = add_query_arg( 's', rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ), $base_url );
		}

		$base_url = apply_filters( 'wkodooconn_category_table_views_url', $base_url );

		$all_count      = $this->count_categories( 'all' );
		$mapped_count   = $this->count_categories( 'mapped' );
		$unmapped_count = $this->count_categories( 'unmapped' );

		return array(
			'all'      => sprintf(
				'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
				esc_url( remove_query_arg( 'status', $base_url ) ),
				'all' === $current_status ? 'current' : '',
				esc_html__( 'All', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$all_count
			),
			'mapped'   => sprintf(
				'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', 'mapped', $base_url ) ),
				'mapped' === $current_status ? 'current' : '',
				esc_html__( 'Mapped', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$mapped_count
			),
			'unmapped' => sprintf(
				'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
				esc_url( add_query_arg( 'status', 'unmapped', $base_url ) ),
				'unmapped' === $current_status ? 'current' : '',
				esc_html__( 'Unmapped', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				$unmapped_count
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
			'<input type="checkbox" name="term_ids[]" value="%d" />',
			(int) $item['term_id']
		);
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

		if ( ! empty( $item['parent_name'] ) ) {
			$output .= sprintf(
				'<span class="description wkodooconn-u-display-block wkodooconn-u-color-hex-64748b wkodooconn-u-font-size-12px">%s: %s</span>',
				esc_html__( 'Parent', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				esc_html( $item['parent_name'] )
			);
		}

		$output .= sprintf(
			'<span class="wkodooconn-u-color-hex-94a3b8 wkodooconn-u-font-size-11px wkodooconn-u-display-block">slug: %s</span>',
			esc_html( $item['slug'] )
		);

		$actions = array();

		if ( $item['is_mapped'] ) {
			$clear_url = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => 'clear_mapping',
						'term_id' => $item['term_id'],
					),
					admin_url( 'admin.php?page=wkodooconn&tab=category' )
				),
				'wkodooconn_clear_category_' . $item['term_id']
			);

			$actions['trash'] = sprintf(
				'<a href="%s" class="submitdelete wkodooconn-u-color-hex-b32d2e">%s</a>',
				esc_url( $clear_url ),
				esc_html__( 'Clear Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' )
			);

			$actions['edit'] = sprintf(
				'<a href="#" class="wkodooconn-trigger-edit-mapping" data-term-id="%d" data-term-name="%s" data-odoo-id="%d">%s</a>',
				(int) $item['term_id'],
				esc_attr( $item['name'] ),
				(int) $item['odoo_id'],
				esc_html__( 'Edit Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' )
			);
		} else {
			$actions['map'] = sprintf(
				'<a href="#" class="wkodooconn-trigger-map-category" data-term-id="%d" data-term-name="%s">%s</a>',
				(int) $item['term_id'],
				esc_attr( $item['name'] ),
				esc_html__( 'Map Category', 'webkul-data-sync-for-odoo-and-woocommerce' )
			);
		}

		return $output . $this->row_actions( $actions );
	}

	/**
	 * Mapped Odoo category column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_odoo_cat( $item ) {
		if ( $item['is_mapped'] ) {
			return sprintf(
				'<span class="wkodooconn-odoo-cat-label" title="%s">%s</span>',
				esc_attr( $item['odoo_cat_name'] ),
				esc_html( $item['odoo_cat_name'] )
			);
		}
		return '<span class="wkodooconn-u-color-hex-94a3b8">—</span>';
	}

	/**
	 * Odoo ID column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_odoo_id( $item ) {
		if ( ! empty( $item['odoo_id'] ) ) {
			return sprintf( '<code>#%d</code>', (int) $item['odoo_id'] );
		}
		return '<span class="wkodooconn-u-color-hex-94a3b8">—</span>';
	}

	/**
	 * Products count column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_count( $item ) {
		return esc_html( $item['count'] );
	}

	/**
	 * Status column.
	 *
	 * @param array $item Row data.
	 * @return string
	 */
	protected function column_status( $item ) {
		if ( $item['is_mapped'] ) {
			return '<span class="wkodooconn-badge wkodooconn-badge--connected"><span class="dashicons dashicons-yes-alt"></span> ' . esc_html__( 'Connected', 'webkul-data-sync-for-odoo-and-woocommerce' ) . '</span>';
		}
		return '<span class="wkodooconn-badge wkodooconn-badge--unmapped">' . esc_html__( 'Not Mapped', 'webkul-data-sync-for-odoo-and-woocommerce' ) . '</span>';
	}

	/**
	 * Default column fallback.
	 *
	 * @param array  $item        Row data.
	 * @param string $column_name Column name.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return apply_filters( 'wkodooconn_category_table_column', isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '', $item, $column_name );
	}

	/**
	 * Process single row and bulk actions.
	 *
	 * @return void
	 */
	public function process_bulk_action() {
		// Single row action: clear_mapping via GET.
		if ( isset( $_GET['action'] ) && 'clear_mapping' === $_GET['action'] && isset( $_GET['term_id'] ) ) {
			$term_id = filter_var( wp_unslash( $_GET['term_id'] ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			check_admin_referer( 'wkodooconn_clear_category_' . $term_id );

			if ( ! $term_id || ! current_user_can( 'manage_woocommerce' ) || ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'category', $term_id ) ) {
				wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}

			delete_term_meta( $term_id, '_wkodooconn_odoo_category_id' );

			$redirect = admin_url( 'admin.php?page=wkodooconn&tab=category&message=cleared' );
			wp_safe_redirect( $redirect );
			exit;
		}

		// Bulk action: clear_mapping via GET or POST.
		$action   = $this->current_action();
		$term_ids = \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Input::bulk_ids( 'term_ids' );

		if ( 'clear_mapping' === $action && ! empty( $term_ids ) ) {
			check_admin_referer( 'bulk-' . $this->_args['plural'] );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}

			foreach ( $term_ids as $term_id ) {
				if ( ! \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Record_Access::can_modify( 'category', $term_id ) ) {
					wp_die( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
			}

			$cleared_count = 0;
			foreach ( $term_ids as $t_id ) {
				if ( $t_id > 0 ) {
					delete_term_meta( $t_id, '_wkodooconn_odoo_category_id' );
					$cleared_count++;
				}
			}

			$redirect = add_query_arg(
				array(
					'message' => 'bulk_cleared',
					'count'   => $cleared_count,
				),
				admin_url( 'admin.php?page=wkodooconn&tab=category' )
			);
			wp_safe_redirect( $redirect );
			exit;
		}
	}

	/**
	 * Prepare table items (LIMITED data fetch from DB for current page).
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->process_bulk_action();

		$columns  = $this->get_columns();
		$hidden   = array();
		$sortable = $this->get_sortable_columns();
		$this->_column_headers = array( $columns, $hidden, $sortable );

		// Number of items per page from Screen Options.
		$per_page = $this->get_items_per_page( 'wkodooconn_categories_per_page', 20 );
		$paged    = $this->get_pagenum();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		// Sorting
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'name';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display/filter input; write actions have separate nonce and capability checks.
		$order   = isset( $_GET['order'] ) && 'desc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'DESC' : 'ASC';

		// Limited query directly from database for the active page slice.
		$args = array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'number'     => $per_page,
			'offset'     => ( $paged - 1 ) * $per_page,
			'orderby'    => $orderby,
			'order'      => $order,
		);

		if ( ! empty( $search ) ) {
			$args['search'] = $search;
		}

		if ( 'mapped' === $status ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = array(
				array(
					'key'     => '_wkodooconn_odoo_category_id',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			);
		} elseif ( 'unmapped' === $status ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wkodooconn_odoo_category_id',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wkodooconn_odoo_category_id',
					'value'   => 0,
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			);
		}

		$args = apply_filters( 'wkodooconn_category_table_query_args', $args );
		$terms       = get_terms( $args );
		$total_items = $this->count_categories( $status, $search );

		// Collect Odoo category IDs needed for this page.
		$needed_odoo_ids = array();
		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$o_id = (int) get_term_meta( $term->term_id, '_wkodooconn_odoo_category_id', true );
				if ( $o_id > 0 ) {
					$needed_odoo_ids[] = $o_id;
				}
			}
		}

		// Fetch Odoo names only for mapped terms present on this page slice.
		$odoo_cats_map = array();
		if ( ! empty( $needed_odoo_ids ) ) {
			$helper = Wkodooconn_Helper::get_instance();
			if ( $helper->is_configured() ) {
				$odoo_cats = Wkodooconn_Admin_Functions::get_odoo_categories_cached();
				if ( ! empty( $odoo_cats ) && is_array( $odoo_cats ) ) {
					foreach ( $odoo_cats as $c ) {
						$odoo_cats_map[ (int) $c['id'] ] = $c['name'];
					}
				}
			}
		}

		$items = array();
		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$odoo_id   = (int) get_term_meta( $term->term_id, '_wkodooconn_odoo_category_id', true );
				$is_mapped = $odoo_id > 0;

				$odoo_cat_name = '';
				if ( $odoo_id > 0 && isset( $odoo_cats_map[ $odoo_id ] ) ) {
					$odoo_cat_name = $odoo_cats_map[ $odoo_id ];
				} elseif ( $odoo_id > 0 ) {
					$odoo_cat_name = sprintf(
						/* translators: %d: odoo category id */
						esc_html__( 'Odoo Category #%d', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						$odoo_id
					);
				}

				$parent_name = '';
				if ( $term->parent ) {
					$parent_term = get_term( $term->parent, 'product_cat' );
					if ( $parent_term && ! is_wp_error( $parent_term ) ) {
						$parent_name = $parent_term->name;
					}
				}

				$items[] = array(
					'term_id'       => $term->term_id,
					'name'          => $term->name,
					'slug'          => $term->slug,
					'count'         => (int) $term->count,
					'parent_id'     => $term->parent,
					'parent_name'   => $parent_name,
					'odoo_id'       => $odoo_id > 0 ? $odoo_id : null,
					'odoo_cat_name' => $odoo_cat_name,
					'is_mapped'     => $is_mapped,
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
