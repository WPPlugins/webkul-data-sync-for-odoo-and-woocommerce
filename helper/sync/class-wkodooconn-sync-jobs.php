<?php
/** Sync Jobs feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Sync;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Sync_Jobs {
	/**
	 * Get persisted active sync job data from database.
	 *
	 * @return array|null
	 */
	public function get_active_sync_job() {
		wp_cache_delete( 'wkodooconn_active_sync_job', 'options' );
		$job = get_option( 'wkodooconn_active_sync_job', null );
		if ( ! is_array( $job ) || empty( $job['mode'] ) ) {
			return null;
		}
		return $job;
	}

	/**
	 * Save active sync job data in database.
	 *
	 * @param array $data Job state array.
	 * @return void
	 */
	public function save_active_sync_job( $data ) {
		if ( empty( $data ) ) {
			delete_option( 'wkodooconn_active_sync_job' );
			return;
		}
		if ( ! empty( $data['job_id'] ) && $data['job_id'] === get_option( 'wkodooconn_cancelled_sync_job', '' ) ) {
			return;
		}
		$existing = $this->get_active_sync_job();
		if ( is_array( $existing ) && ( $existing['job_id'] ?? '' ) === ( $data['job_id'] ?? ( $existing['job_id'] ?? '' ) ) ) {
			$data = array_merge( $existing, $data );
		}
		elseif ( is_array( $existing ) && in_array( $existing['status'] ?? '', array( 'running', 'paused' ), true ) ) {
			return;
		}
		elseif ( ! empty( $data['step'] ) && is_array( $existing ) ) {
			return;
		}
		$data['updated_at'] = time();
		update_option( 'wkodooconn_active_sync_job', $data, false );
	}

	/**
	 * Clear active sync job from database.
	 *
	 * @return void
	 */
	public function clear_active_sync_job() {
		$current = $this->get_active_sync_job();
		if ( ! empty( $current['job_id'] ) ) {
			update_option( 'wkodooconn_cancelled_sync_job', $current['job_id'], false );
		}
		delete_option( 'wkodooconn_active_sync_job' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK, null, \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP );
			as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::RECOVERY_HOOK, null, \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP );
			as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK, null );
		}
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK );
		}
	}

	/**
	 * Generic chunk runner for active sync job.
	 *
	 * @param array $job Active job data.
	 * @return array Chunk result.
	 */
	public function run_chunk_for_job( &$job ) {
		$lock = new Wkodooconn_Execution_Lock();
		if ( ! $lock->acquire() ) {
			return array( 'completed' => false, 'busy' => true );
		}
		try {
			// Reload after acquiring the lock; callers may have read an older step.
			wp_cache_delete( 'wkodooconn_active_sync_job', 'options' );
			$current = $this->get_active_sync_job();
			if ( $current && in_array( $current['status'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
				$job['status'] = $current['status'];
				return array( 'completed' => false, 'paused' => 'paused' === $current['status'], 'cancelled' => 'cancelled' === $current['status'] );
			}
			if ( ! $current || ( $current['job_id'] ?? '' ) !== ( $job['job_id'] ?? '' ) || 'running' !== ( $current['status'] ?? '' ) ) {
				return array( 'completed' => true );
			}
			$job = $current;
			return $this->run_locked_chunk( $job );
		} finally {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::RECOVERY_HOOK, null, \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP );
			}
			$lock->release();
		}
	}

	/** Run a chunk while holding the shared execution lock.
	 * @param array $job Current job.
	 * @return array Chunk outcome.
	 */
	protected function run_locked_chunk( &$job ) {
		$current_db_job = $this->get_active_sync_job();
		if ( $current_db_job && in_array( $current_db_job['status'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
			$job['status'] = $current_db_job['status'];
			return array( 'completed' => false, 'paused' => ( 'paused' === $job['status'] ), 'cancelled' => ( 'cancelled' === $job['status'] ) );
		}

		try {
			if ( function_exists( 'as_schedule_single_action' ) && ! empty( $job['job_id'] ) ) {
				as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::RECOVERY_HOOK, null, \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP );
				$watchdog = as_schedule_single_action( time() + 120, \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::RECOVERY_HOOK, array( 'job_id' => $job['job_id'] ), \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP );
				if ( ! $watchdog ) {
					throw new \RuntimeException( esc_html__( 'The sync recovery action could not be scheduled.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
			}
			if ( ! empty( $job['required_extension'] ) && ! in_array( $job['required_extension'], apply_filters( 'wkodooconn_sync_extensions', array() ), true ) ) {
				throw new \RuntimeException( esc_html( __( 'This sync job requires an inactive extension.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}
			do_action( 'wkodooconn_before_sync_chunk', $job );
			if ( ! in_array( $job['mode'] ?? 'export', array( 'export', 'import', 'create_wc' ), true ) ) {
				throw new \RuntimeException( esc_html( __( 'Unsupported sync mode.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}
			$entity = $job['entity'] ?? 'products';
			if ( 'create_wc' === $job['mode'] && empty( $job['product_ids'] ) && empty( $job['selection_snapshotted'] ) && in_array( $entity, array( 'products', 'customers', 'orders' ), true ) ) {
				global $wpdb;
				$table = $wpdb->prefix . 'wkodooconn_imported_' . $entity;
				// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned staging storage; read fresh state so concurrent sync and exclusion changes are respected. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support. Fixed allowlisted predicate and plugin table; variable values use placeholders.
				$job['product_ids'] = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$table} WHERE " . \WKODOOCONN\Helper\Wkodooconn_Helper::staging_condition() . ' ORDER BY id ASC' ) );
				$job['selection_snapshotted'] = true;
				$job['total'] = count( $job['product_ids'] );
				if ( ! $job['product_ids'] ) {
					$job['status'] = 'completed';
					$this->save_active_sync_job( $job );
					return array( 'completed' => true );
				}
			}

			if ( 'products' === $entity ) {
				return $this->worker( 'product' )->run_product_sync_chunk( $job );
			}
			elseif ( 'customers' === $entity ) {
				return $this->worker( 'customer' )->run_customer_sync_chunk( $job );
			}
			elseif ( 'orders' === $entity ) {
				return $this->worker( 'order' )->run_order_sync_chunk( $job );
			}
			throw new \RuntimeException( esc_html( __( 'Unsupported sync entity.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		} catch ( \Throwable $error ) {
			$job['status'] = 'failed';
			$job['failed'] = (int) ( $job['failed'] ?? 0 ) + 1;
			$job['logs'][] = array( 'time' => current_time( 'H:i:s' ), 'msg' => $error->getMessage(), 'type' => 'failed' );
			Wkodooconn_Monitor::record( $job['entity'] ?? 'sync', $job['mode'] ?? 'sync', 0, 'failed', $error->getMessage(), array( 'job_id' => $job['job_id'] ?? '' ) );
			$this->save_active_sync_job( $job );
		} finally {
			do_action( 'wkodooconn_after_sync_chunk', $job );
		}

		return array( 'completed' => true );
	}

	/** Resolve a worker without loading the admin layer.
	 * @param string $entity Internal singular entity name.
	 * @return object Feature worker.
	 */
	protected function worker( $entity ) {
		$classes = array(
			'product'  => \WKODOOCONN\Helper\Products\Wkodooconn_Product_Sync::class,
			'customer' => \WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Sync::class,
			'order'    => \WKODOOCONN\Helper\Orders\Wkodooconn_Order_Sync::class,
		);
		return apply_filters( 'wkodooconn_sync_worker', new $classes[ $entity ]( $this ), $entity, $this );
	}
}
