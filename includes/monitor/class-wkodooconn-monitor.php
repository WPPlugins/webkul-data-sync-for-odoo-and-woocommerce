<?php
/**
 * Persistent sync activity and read-only monitoring.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Includes\Monitor;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync;

class Wkodooconn_Monitor {
	/** Check once per request and repair a missing activity table. */
	public static function ensure_table() {
		global $wpdb;
		static $ready = null;
		if ( null !== $ready ) {
			return $ready;
		}
		$table = $wpdb->prefix . 'wkodooconn_sync_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks actual plugin table availability; a persistent cache could conceal missing storage.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			\WKODOOCONN\Includes\Installation\Wkodooconn_Activator::create_sync_logs_table();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks actual plugin table availability; a persistent cache could conceal missing storage.
		$ready = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
		return $ready;
	}

	/** Normalize stored escaped messages; callers must still escape HTML output. */
	public static function display_text( $text ) {
		$text = (string) $text;
		for ( $i = 0; $i < 3; ++$i ) {
			$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded === $text ) {
				break;
            }
			$text = $decoded;
		}
		return $text;
	}

	/** Keep diagnostic logs for 30 days by default. */
	public static function schedule_retention() {
		if ( ! wp_next_scheduled( 'wkodooconn_prune_sync_logs' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'wkodooconn_prune_sync_logs' );
		}
	}

	/** Bound each cleanup to avoid long table locks on busy stores. */
	public static function prune_logs() {
		global $wpdb;
		$days = max( 1, (int) apply_filters( 'wkodooconn_log_retention_days', 30 ) );
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$table = $wpdb->prefix . 'wkodooconn_sync_logs';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s LIMIT 5000", $cutoff ) );
	}

	/** Register observers in admin, cron and frontend requests. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'schedule_retention' ) );
		add_action( 'wkodooconn_prune_sync_logs', array( __CLASS__, 'prune_logs' ) );
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( __CLASS__, 'order_query' ), 10, 2 );
		add_action( 'wkodooconn_api_after_execute_kw', array( __CLASS__, 'api_result' ), 10, 5 );
		add_action( 'update_option_wkodooconn_active_sync_job', array( __CLASS__, 'job_changed' ), 10, 2 );
		add_action( 'add_option_wkodooconn_active_sync_job', static function ( $option, $job ) {
			self::job_changed( array(), $job );

		}, 10, 2 );
		foreach ( array( 'product', 'order' ) as $entity ) {
			foreach ( array( 'import', 'export' ) as $direction ) {
				add_action( "wkodooconn_after_queue_{$entity}_{$direction}ed", static function ( $wc_id, $odoo_id ) use ( $entity, $direction ) {
					self::record( $entity, $direction, $wc_id, 'success', sprintf( /* translators: 1: Entity label, 2: Sync direction, 3: WooCommerce ID, 4: Odoo ID. */ __( '%1$s %2$s completed: WooCommerce #%3$d, Odoo #%4$d.', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'product' === $entity ? __( 'Product', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'Order', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'import' === $direction ? __( 'import', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'export', 'webkul-data-sync-for-odoo-and-woocommerce' ), $wc_id, $odoo_id ), array( 'wc_id' => $wc_id, 'odoo_id' => $odoo_id, 'source' => 'queue' ) );
				}, 10, 2 );
				add_action( "wkodooconn_queue_{$entity}_{$direction}_failed", static function ( $id, $error ) use ( $entity, $direction ) {
					self::record( $entity, $direction, $id, 'failed', is_wp_error( $error ) ? $error->get_error_message() : __( 'Sync returned an empty or unsuccessful result.', 'webkul-data-sync-for-odoo-and-woocommerce' ), array( 'source' => 'queue', 'id_system' => 'import' === $direction ? 'odoo' : 'woocommerce' ) );
				}, 10, 2 );
				add_action( "wkodooconn_action_{$direction}_{$entity}s_item_exception", static function ( $item, $error ) use ( $entity, $direction ) {
					self::record( $entity, $direction, is_array( $item ) ? ( $item['id'] ?? 0 ) : $item, 'failed', $error->getMessage(), array( 'source' => 'queue' ) );
				}, 10, 2 );
			}
		}
	}

	/** Keep operational metadata only; never log RPC credential envelopes. */
	public static function api_result( $result, $model, $method, $args = array(), $kwargs = array() ) {
		$read = in_array( $method, array( 'search', 'read', 'search_read', 'search_count', 'fields_get', 'check_access_rights' ), true );
		if ( $read && ! is_wp_error( $result ) ) {
			return;
		}
		$entities = array( 'product' => 'product', 'res' => 'customer', 'sale' => 'order', 'stock' => 'stock', 'payment' => 'payment', 'account' => 'accounting' );
		$prefix = explode( '.', $model )[0];
		$entity = false !== strpos( $model, 'categ' ) ? 'category' : ( $entities[ $prefix ] ?? 'api' );
		$failed = is_wp_error( $result ) || ( in_array( $method, array( 'create', 'write', 'unlink' ), true ) && ! $result );
		$ids = 'create' === $method && ! $failed ? (array) $result : ( isset( $args[0] ) && is_array( $args[0] ) && isset( $args[0][0] ) && is_numeric( $args[0][0] ) ? $args[0] : array() );
		self::record( $entity, 'api_' . $method, count( $ids ) === 1 ? reset( $ids ) : 0, $failed ? 'failed' : 'success', is_wp_error( $result ) ? $result->get_error_message() : sprintf( $failed ? /* translators: 1: Odoo model name, 2: API method name. */ __( '%1$s.%2$s failed.', 'webkul-data-sync-for-odoo-and-woocommerce' ) : /* translators: 1: Odoo model name, 2: API method name. */ __( '%1$s.%2$s completed.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $model, $method ), array( 'model' => $model, 'method' => $method, 'odoo_ids' => array_map( 'intval', $ids ), 'error_code' => is_wp_error( $result ) ? $result->get_error_code() : '' ) );
	}

	/** Persist state transitions once, retaining history after the active job is replaced. */
	public static function job_changed( $old, $job ) {
		if ( ! is_array( $job ) || empty( $job['status'] ) ) {
			return;
		}
		if ( is_array( $old ) && ( $old['job_id'] ?? '' ) === ( $job['job_id'] ?? '' ) && ( $old['status'] ?? '' ) === $job['status'] ) {
			return;
		}
		$details = array_intersect_key( $job, array_flip( array( 'job_id', 'entity', 'mode', 'status', 'total', 'done', 'synced', 'skipped', 'failed', 'updated_at' ) ) );
		self::record( $job['entity'] ?? 'sync', 'job_' . ( $job['mode'] ?? 'sync' ), 0, $job['status'], sprintf( /* translators: 1: Job identifier, 2: Job status. */ __( 'Sync job %1$s: %2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $job['job_id'] ?? '', $job['status'] ), $details );
	}

	/** Shared entry point for existing sync writers. */
	public static function record( $entity, $action, $id, $status, $message, $details = null ) {
		return Wkodooconn_Background_Sync::get_instance()->log_event( $entity, $action, $id, $status, $message, $details );
	}

	/** Live counts come from the scheduler, never historical queued events. */
	public static function snapshot() {
		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_sync_logs';
		$counts = array( 'success' => 0, 'failed' => 0 );
		$ready = self::ensure_table();
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live connector activity from a custom table; reads must reflect the latest background-worker results. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$rows = $ready ? $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} WHERE action IN ('export', 'import', 'create_wc') GROUP BY status", ARRAY_A ) : array();
		foreach ( (array) $rows as $row ) {
			$key = 'error' === $row['status'] ? 'failed' : $row['status'];
			$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + (int) $row['total'];
		}
		$queue = self::queue_counts();
		$job = Wkodooconn_Background_Sync::get_instance()->get_active_job();
		if ( $job && isset( $job['title'] ) ) {
			$job['title'] = self::display_text( $job['title'] );
        }
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live connector activity from a custom table; reads must reflect the latest background-worker results. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$recent = $ready ? $wpdb->get_results( "SELECT id, created_at, entity_type, action, object_id, status, message FROM {$table} ORDER BY id DESC LIMIT 10", ARRAY_A ) : array();
		foreach ( $recent as &$row ) {
			$row['message'] = self::display_text( $row['message'] );
		}
		unset( $row );
		$terminal = $counts['success'] + $counts['failed'];
		return array(
			'counts' => $counts,
			'rate' => $terminal ? round( 100 * $counts['success'] / $terminal, 1 ) : null,
			'queue' => $queue,
			'job' => $job ? array_intersect_key( $job, array_flip( array( 'job_id', 'title', 'status', 'entity', 'mode', 'done', 'total', 'synced', 'skipped', 'failed', 'updated_at' ) ) ) : null,
			'storage_ready' => $ready,
			'recent' => $recent,
		);
	}

	/** Current scheduler totals shared by Dashboard and Sync Monitor. */
	public static function queue_counts() {
		$queue = array( 'pending' => 0, 'in-progress' => 0, 'failed' => 0 );
		if ( class_exists( '\ActionScheduler' ) && \ActionScheduler::is_initialized() ) {
			$groups = array_unique( apply_filters( 'wkodooconn_monitor_queue_groups', array( 'wkodooconn', \WKODOOCONN\Helper\Wkodooconn_Helper::get_queue_manager()->get_group() ) ) );
			foreach ( $groups as $group ) {
				foreach ( array_keys( $queue ) as $status ) {
					$queue[ $status ] += (int) \ActionScheduler::store()->query_actions( array( 'group' => $group, 'status' => $status ), 'count' );
				}
			}
		}
		return $queue;
	}

	/**
	 * Summarize record outcomes for today and the previous six site-local dates.
	 * API calls and job lifecycle events are excluded to avoid double counting.
	 *
	 * @return array Dashboard totals and daily chart points.
	 */
	public static function dashboard() {
		global $wpdb;
		$today = current_datetime()->setTime( 0, 0 );
		$start = $today->modify( '-6 days' );
		$end = $today->modify( '+1 day' );
		$days = array();
		for ( $i = 0; $i < 7; ++$i ) {
			$date = $start->modify( '+' . $i . ' days' );
			$key = $date->format( 'Y-m-d' );
			$days[ $key ] = array( 'date' => $key, 'label' => wp_date( 'D', $date->getTimestamp() ), 'success' => 0, 'failed' => 0, 'skipped' => 0, 'total' => 0 );
		}
		$ready = self::ensure_table();
		$table = $wpdb->prefix . 'wkodooconn_sync_logs';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live connector activity from a custom table; reads must reflect the latest background-worker results. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$rows = $ready ? $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
				"SELECT DATE(created_at) AS day, status, COUNT(*) AS total FROM {$table}
				WHERE created_at >= %s AND created_at < %s
				AND action IN ('export', 'import', 'create_wc')
				AND status IN ('success', 'failed', 'error', 'skipped')
				GROUP BY DATE(created_at), status ORDER BY day ASC",
				$start->format( 'Y-m-d H:i:s' ), $end->format( 'Y-m-d H:i:s' )
			),
			ARRAY_A
		) : null;
		$ready = $ready && is_array( $rows ) && empty( $wpdb->last_error );
		$totals = array( 'success' => 0, 'failed' => 0, 'skipped' => 0 );
		foreach ( (array) $rows as $row ) {
			$status = 'error' === $row['status'] ? 'failed' : $row['status'];
			if ( ! isset( $days[ $row['day'] ], $totals[ $status ] ) ) {
				continue;
			}
			$count = (int) $row['total'];
			$days[ $row['day'] ][ $status ] += $count;
			$days[ $row['day'] ]['total'] += $count;
			$totals[ $status ] += $count;
		}
		return array( 'available' => $ready, 'totals' => $totals, 'days' => array_values( $days ), 'queue' => self::queue_counts(), 'max_daily' => max( 1, max( array_column( $days, 'total' ) ) ) );
	}

	/** Query a consistent set of store records for totals and paginated lists. */
	public static function entity_page( $entity, $mapped = null, $page = 1, $limit = 10 ) {
		$keys = array( 'products' => '_wkodooconn_odoo_product_id', 'customers' => '_wkodooconn_odoo_partner_id', 'orders' => '_wkodooconn_odoo_order_id' );
		$meta = null === $mapped ? array() : self::mapping_query( $keys[ $entity ], $mapped );
		if ( 'orders' === $entity ) {
			$args = array( 'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ), 'limit' => $limit, 'page' => $page, 'paginate' => true, 'orderby' => 'ID', 'order' => 'DESC' );
			if ( null !== $mapped ) {
				if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
					$args['meta_query'] = $meta;
				}
				$args['wkodooconn_monitor_mapped'] = $mapped;
			}
			$result = wc_get_orders( $args );
			return array( 'total' => (int) $result->total, 'items' => $result->orders );
		}
		if ( 'customers' === $entity ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$query = new \WP_User_Query( array( 'role' => 'customer', 'number' => $limit, 'offset' => ( $page - 1 ) * $limit, 'count_total' => true, 'meta_query' => $meta, 'orderby' => 'ID', 'order' => 'DESC' ) );
			return array( 'total' => (int) $query->get_total(), 'items' => $query->get_results() );
		}
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
		$query = new \WP_Query( array( 'post_type' => 'product', 'post_status' => array( 'publish', 'draft', 'pending' ), 'posts_per_page' => $limit, 'paged' => $page, 'meta_query' => $meta, 'orderby' => 'ID', 'order' => 'DESC' ) );
		return array( 'total' => (int) $query->found_posts, 'items' => $query->posts );
	}

	/** Metadata query shared by entity totals and unsynced pagination. */
	public static function mapping_query( $key, $mapped ) {
		return $mapped ? array( array( 'key' => $key, 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ) ) : array( 'relation' => 'OR', array( 'key' => $key, 'compare' => 'NOT EXISTS' ), array( 'key' => $key, 'value' => array( '', '0' ), 'compare' => 'IN' ) );
	}

	/** Use WooCommerce order queries for both HPOS and legacy storage. */
	public static function order_query( $args, $query_vars ) {
		if ( isset( $query_vars['wkodooconn_monitor_mapped'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Mapping metadata is the source of truth for these admin filters and counts; core queries retain their normal caching.
			$args['meta_query'] = self::mapping_query( '_wkodooconn_odoo_order_id', (bool) $query_vars['wkodooconn_monitor_mapped'] );
		}
		return $args;
	}
}
