<?php
/** Sync operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Sync;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;

class Wkodooconn_Sync_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/** Serialize user state transitions with worker commits.
	 * @param string $method Internal operation method.
	 * @param array $input Operation input.
	 * @return array Outcome.
	 */
	private function control_job( $method, $input ) {
		$lock = new Wkodooconn_Execution_Lock();
		if ( ! $lock->acquire() ) {
			return $this->failure( array( 'message' => __( 'A sync chunk is still finishing. Retry this action shortly.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		try {
			return $this->$method( $input );
		}
		finally {
			$lock->release();
		}
	}

	/**
	 * Operation: Save current sync job state from frontend.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function save_sync_job_state( array $input = array() ) {
		$job_data = $input['job_data'] ?? array();
		if ( is_string( $job_data ) ) {
			$job_data = json_decode( $job_data, true );
		}
		if ( empty( $job_data ) || ! is_array( $job_data ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid job data.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		$current = $this->jobs()->get_active_sync_job();
		if ( ! $current || ( $current['job_id'] ?? '' ) !== ( $job_data['job_id'] ?? '' ) ) {
			return $this->failure( array( 'message' => __( 'This sync job is no longer active.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		// Progress is owned by the server, never by a stale browser panel.
		return $this->success( array( 'saved' => true ) );
	}

	/**
	 * Operation: Clear active sync job when user dismisses/closes the panel.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function clear_sync_job( array $input = array() ) {
		return $this->control_job( 'clear_sync_job_locked', $input );
	}

	/** Apply the requested transition while holding the execution lock.
	 * @param array $input Operation input.
	 * @return array Outcome.
	 */
	private function clear_sync_job_locked( array $input ) {
		$job = $this->jobs()->get_active_sync_job();
		if ( ! $job ) {
			return $this->success( array( 'cleared' => true ) );
		}
		if ( ! is_string( $input['job_id'] ?? null ) || '' === $input['job_id'] || $input['job_id'] !== ( $job['job_id'] ?? '' ) ) {
			return $this->failure( array( 'message' => __( 'The active sync job has changed. Reload the page before closing its panel.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		if ( ! in_array( $job['status'] ?? '', array( 'completed', 'cancelled', 'failed' ), true ) ) {
			return $this->failure( array( 'message' => __( 'Finish or cancel the sync job before closing its panel.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		$this->jobs()->clear_active_sync_job();
		return $this->success( array( 'cleared' => true ) );
	}

	/**
	 * Operation: Get current persisted sync job status.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_sync_job_status( array $input = array() ) {
		$job = $this->jobs()->get_active_sync_job();
		return $this->success( array( 'job' => $job ) );
	}

	/**
	 * Operation: Start a background synchronization job powered by Action Scheduler.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function start_sync_job( array $input = array() ) {
		// On Product Export, import-mode retries contain WooCommerce IDs, not Odoo IDs.
		if ( in_array( $input['entity'] ?? '', array( 'products', 'customers', 'orders' ), true ) && 'import' === ( $input['mode'] ?? '' ) && 'export' === ( $input['subtab'] ?? '' ) ) {
			try {
				$ids = isset( $input['ids'] ) && is_array( $input['ids'] ) ? array_map( 'absint', $input['ids'] ) : array();
				$handlers = array(
					'products' => \WKODOOCONN\Helper\Products\Wkodooconn_Product_Update::class,
					'customers' => \WKODOOCONN\Helper\Customers\Wkodooconn_Customer_Update::class,
					'orders' => \WKODOOCONN\Helper\Orders\Wkodooconn_Order_Update::class,
				);
				$job = $handlers[ $input['entity'] ]::retry( $ids );
				return $this->success( array( 'job' => $job ) );
			} catch ( \Throwable $error ) {
				return $this->failure( array( 'message' => $error->getMessage() ) );
			}
		}
		$lock = new Wkodooconn_Execution_Lock();
		if ( ! $lock->acquire() ) {
			return $this->failure( array( 'message' => __( 'Synchronization is busy. Try again shortly.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		try {
			wp_cache_delete( 'wkodooconn_active_sync_job', 'options' );
			$current = $this->jobs()->get_active_sync_job();
			if ( $current && in_array( $current['status'] ?? '', array( 'running', 'paused' ), true ) ) {
				return $this->failure( array( 'message' => __( 'Finish or cancel the active synchronization before starting another.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
			}
			return $this->start_locked_job( $input );
		} finally {
			$lock->release();
		}
	}

	/** Start a validated job while holding the shared lock.
	 * @param array $input Operation input.
	 * @return array Outcome.
	 */
	private function start_locked_job( array $input ) {
		$entity = isset( $input['entity'] ) ? sanitize_key( $input['entity'] ) : 'products';
		$mode   = isset( $input['mode'] ) ? sanitize_key( $input['mode'] ) : 'export';
		if ( ! in_array( $entity, array( 'products', 'customers', 'orders' ), true ) || ! in_array( $mode, array( 'export', 'import', 'create_wc' ), true ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Unsupported sync entity or mode.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}
		$subtab = isset( $input['subtab'] ) ? sanitize_key( $input['subtab'] ) : ( 'export' === $mode ? 'export' : 'import' );
		$subtab = 'export' === $subtab ? $subtab : 'import';

		/* translators: %s: Entity name */
		$title  = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : sprintf( esc_html__( 'Syncing %s...', 'webkul-data-sync-for-odoo-and-woocommerce' ), ( array( 'products' => __( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'customers' => __( 'Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'orders' => __( 'Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ) )[ $entity ] ?? $entity ) );
		$ids    = ! empty( $input['ids'] ) && is_array( $input['ids'] ) ? array_map( 'intval', $input['ids'] ) : array();
		$total  = isset( $input['total'] ) ? (int) $input['total'] : ( ! empty( $ids ) ? count( $ids ) : 0 );

		$job_id = uniqid( 'job_' . $entity . '_' . $mode . '_' );
		$job    = array(
			'job_id'       => $job_id,
			'required_extension' => '',
			'entity'       => $entity,
			'mode'         => $mode,
			'subtab'       => $subtab,
			'title'        => $title,
			'status'       => 'running',
			'step'         => 0,
			'total'        => $total,
			'done'         => 0,
			'synced'       => 0,
			'skipped'      => 0,
			'failed'       => 0,
			'product_ids'  => $ids,
			'failed_items' => array(),
			'logs'         => array(
				array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => $title,
					'type' => 'info',
				),
			),
			'created_at'   => time(),
		);

		$job = apply_filters( 'wkodooconn_sync_job_data', $job, $input );
		$this->jobs()->save_active_sync_job( $job );
		$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();
		$sync_engine->schedule_next_step( $job_id );

		// Execute first chunk immediately for 0-latency feedback
		$this->jobs()->run_chunk_for_job( $job );

		$updated_job = $this->jobs()->get_active_sync_job();
		return $this->success( array( 'job' => $updated_job ) );
	}

	/**
	 * Operation: Poll current sync job status and advance chunk if user is watching.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function poll_sync_job( array $input = array() ) {
		$job = $this->jobs()->get_active_sync_job();
		if ( ! $job ) {
			return $this->success( array( 'active' => false, 'job' => null ) );
		}

		// If job is already paused or cancelled, do not run chunk or schedule next step.
		if ( in_array( $job['status'] ?? '', array( 'paused', 'cancelled' ), true ) ) {
			return $this->success( array( 'active' => true, 'job' => $job ) );
		}

		if ( 'running' === ( $job['status'] ?? '' ) ) {
			$this->jobs()->run_chunk_for_job( $job );
			$updated_job = $this->jobs()->get_active_sync_job();
			if ( $updated_job && 'running' === ( $updated_job['status'] ?? '' ) ) {
				$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();
				$sync_engine->schedule_next_step( $updated_job['job_id'] ?? '' );
			}
			$job = $updated_job;
		}

		return $this->success( array( 'active' => true, 'job' => $job ) );
	}

	/**
	 * Operation: Pause active sync job.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function pause_sync_job( array $input = array() ) {
		return $this->control_job( 'pause_sync_job_locked', $input );
	}

	/** Apply the requested transition while holding the execution lock.
	 * @param array $input Operation input.
	 * @return array Outcome.
	 */
	private function pause_sync_job_locked( array $input ) {
		$job = $this->jobs()->get_active_sync_job();
		if ( $job ) {
			$job['status'] = 'paused';
			$job['logs'][] = array(
				'time' => current_time( 'H:i:s' ),
				'msg'  => esc_html__( 'Sync paused by user.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'type' => 'warn',
			);
			$this->jobs()->save_active_sync_job( $job );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK, null, \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP );
				as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK, null );
			}
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK );
			}
		}

		return $this->success( array( 'job' => $job ) );
	}

	/**
	 * Operation: Resume paused sync job.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function resume_sync_job( array $input = array() ) {
		return $this->control_job( 'resume_sync_job_locked', $input );
	}

	/** Apply the requested transition while holding the execution lock.
	 * @param array $input Operation input.
	 * @return array Outcome.
	 */
	private function resume_sync_job_locked( array $input ) {
		$job = $this->jobs()->get_active_sync_job();
		if ( $job ) {
			$job['status'] = 'running';
			$job['logs'][] = array(
				'time' => current_time( 'H:i:s' ),
				'msg'  => esc_html__( 'Sync resumed by user.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'type' => 'info',
			);
			$this->jobs()->save_active_sync_job( $job );
			$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();
			$sync_engine->schedule_next_step( $job['job_id'] ?? '' );
			$this->jobs()->run_chunk_for_job( $job );
			$job = $this->jobs()->get_active_sync_job();
		}

		return $this->success( array( 'job' => $job ) );
	}

	/**
	 * Operation: Cancel active sync job and stop queue.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function cancel_sync_job( array $input = array() ) {
		return $this->control_job( 'cancel_sync_job_locked', $input );
	}

	/** Apply the requested transition while holding the execution lock.
	 * @param array $input Operation input.
	 * @return array Outcome.
	 */
	private function cancel_sync_job_locked( array $input ) {
		$job = $this->jobs()->get_active_sync_job();
		if ( $job ) {
			$remaining = max( 0, (int) ( $job['total'] ?? 0 ) - (int) ( $job['done'] ?? 0 ) );
			$job['status'] = 'cancelled';
			$job['logs'][] = array(
				'time' => current_time( 'H:i:s' ),
				'msg'  => sprintf(
					/* translators: %d: number of remaining items */
					esc_html__( 'Sync process cancelled by user. %d queued items cancelled.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					$remaining
				),
				'type' => 'failed',
			);
			$this->jobs()->save_active_sync_job( $job );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK, null, \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP );
				as_unschedule_all_actions( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK, null );
			}
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK );
			}
			$sync_engine = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::get_instance();
			// The active-job observer records cancellation separately from failures.
		}

		return $this->success( array( 'job' => $job ) );
	}

	/**
	 * Operation: Fetch live Action Scheduler queue status.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_queue_status( array $input = array() ) {
		$queue_manager = Wkodooconn_Helper::get_queue_manager();

		return $this->success(
			array(
				'status'    => $queue_manager ? $queue_manager->get_status() : array(),
				'is_active' => $queue_manager ? $queue_manager->is_active() : false,
			)
		);
	}
}
