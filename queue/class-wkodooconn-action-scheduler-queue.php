<?php
/**
 * Abstract Action Scheduler Queue Base Class.
 * Handles chunking, async dispatching, memory safeguards, and execution budgeting
 * using WooCommerce Action Scheduler.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Queue;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Action_Scheduler_Queue' ) ) {

	/**
	 * Class Wkodooconn_Action_Scheduler_Queue
	 */
	abstract class Wkodooconn_Action_Scheduler_Queue {

		/**
		 * Action Scheduler Group name.
		 *
		 * @var string
		 */
		protected $group = 'odoo-connector';

		/**
		 * Action Hook identifier.
		 *
		 * @var string
		 */
		protected $hook = '';

		/**
		 * Default batch chunk size.
		 *
		 * @var int
		 */
		protected $batch_size = 20;

		/**
		 * Execution time limit in seconds per batch before rescheduling remainder.
		 *
		 * @var int
		 */
		protected $time_limit = 20;

		/**
		 * Batch start timestamp.
		 *
		 * @var float
		 */
		protected $start_time = 0;

		/**
		 * Constructor.
		 */
		public function __construct() {
			if ( ! empty( $this->hook ) ) {
				add_action( $this->hook, array( $this, 'handle_batch' ), 10, 1 );
			}
		}

		/**
		 * Get Action Hook name.
		 *
		 * @return string
		 */
		public function get_hook() {
			return $this->hook;
		}

		/**
		 * Get Action Scheduler Group name.
		 *
		 * @return string
		 */
		public function get_group() {
			return apply_filters( 'wkodooconn_action_scheduler_group', $this->group, $this->hook );
		}

		/**
		 * Get batch chunk size.
		 *
		 * @return int
		 */
		public function get_batch_size() {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- All concrete queue hooks start with wkodooconn_action_; preserve these public extension hook names.
			return (int) apply_filters( "{$this->hook}_batch_size", $this->batch_size );
		}

		/**
		 * Check if Action Scheduler is available in current environment.
		 *
		 * @return bool
		 */
		public function is_available() {
			return function_exists( 'as_enqueue_async_action' );
		}

		/** Record scheduling/cancellation separately from per-record outcomes. */
		protected function log_queue_event( $status, $message, $count = 0, $action_id = 0 ) {
			\WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::record( 'queue', 'queue', 0, $status, $message, array( 'hook' => $this->hook, 'group' => $this->get_group(), 'items' => $count, 'action_id' => $action_id ) );
		}

		/**
		 * Enqueue items into Action Scheduler in chunks.
		 *
		 * @param array $items Array of items (IDs or payloads).
		 * @param int   $batch_size Optional custom batch chunk size.
		 * @return int Number of scheduled batch actions.
		 */
		public function enqueue( array $items, $batch_size = 0 ) {
			if ( empty( $items ) ) {
				return 0;
			}

			if ( ! $this->is_available() ) {
				$this->log_queue_event( 'failed', __( 'Action Scheduler is unavailable.', 'webkul-data-sync-for-odoo-and-woocommerce' ), count( $items ) );
				Wkodooconn_Helper::log( sprintf( /* translators: %s: Action Scheduler hook name. */ __( 'Action Scheduler is not available to enqueue %s.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $this->hook ), 'error' );
				return 0;
			}

			$chunk_size = $batch_size > 0 ? (int) $batch_size : $this->get_batch_size();
			$chunks     = array_chunk( $items, max( 1, $chunk_size ) );
			$group      = $this->get_group();
			$count      = 0;

			foreach ( $chunks as $chunk ) {
				$action_id = as_enqueue_async_action(
					$this->hook,
					array( 'items' => $chunk ),
					$group
				);

				$this->log_queue_event( $action_id ? 'queued' : 'failed', $action_id ? __( 'Sync batch queued.', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'Failed to enqueue sync batch.', 'webkul-data-sync-for-odoo-and-woocommerce' ), count( $chunk ), $action_id );
				if ( $action_id ) {
					$count++;
				}
			}

			Wkodooconn_Helper::log(
				sprintf(
					/* translators: 1: Item count, 2: Batch count, 3: Hook name, 4: Scheduler group. */ __( 'Enqueued %1$d items across %2$d Action Scheduler job(s) for hook [%3$s] under group [%4$s].', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					count( $items ),
					$count,
					$this->hook,
					$group
				),
				'info'
			);

			do_action( 'wkodooconn_action_scheduler_enqueued', $this->hook, $items, $count );

			return $count;
		}

		/**
		 * Enqueue a single item.
		 *
		 * @param mixed $item Item data or ID.
		 * @return int Action ID or 0.
		 */
		public function enqueue_single( $item ) {
			if ( ! $this->is_available() ) {
				$this->log_queue_event( 'failed', __( 'Action Scheduler is unavailable.', 'webkul-data-sync-for-odoo-and-woocommerce' ), 1 );
				return 0;
			}

			$action_id = as_enqueue_async_action(
				$this->hook,
				array( 'items' => array( $item ) ),
				$this->get_group()
			);
			$this->log_queue_event( $action_id ? 'queued' : 'failed', $action_id ? __( 'Sync item queued.', 'webkul-data-sync-for-odoo-and-woocommerce' ) : __( 'Failed to enqueue sync item.', 'webkul-data-sync-for-odoo-and-woocommerce' ), 1, $action_id );
			return $action_id;
		}

		/**
		 * Handle execution of an action batch.
		 * Safeguards execution against CPU timeouts and memory exhaustion.
		 *
		 * @param array $items Items passed to the action.
		 * @return void
		 */
		public function handle_batch( $items = array() ) {
			if ( ! is_array( $items ) || empty( $items ) ) {
				return;
			}

			$lock = new \WKODOOCONN\Helper\Sync\Wkodooconn_Execution_Lock();
			if ( ! $lock->acquire() ) {
				as_schedule_single_action( time() + 30, $this->hook, array( 'items' => $items ), $this->get_group() );
				return;
			}
			try {
				$this->run_batch( $items );
			} finally {
				$lock->release();
			}
		}

		/** Process a batch under the shared lock.
		 * @param array $items Pending items.
		 */
		private function run_batch( $items ) {
			$this->start_time = microtime( true );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- All concrete queue hooks start with wkodooconn_action_; preserve these public extension hook names.
			$this->time_limit = (int) apply_filters( "{$this->hook}_time_limit", $this->time_limit );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Trusted WordPress table prefix and prepared/allowlisted SQL fragments; custom storage requires fresh reads.
			do_action( "{$this->hook}_batch_start", $items );

			$unprocessed = array();
			$terminal_error = null;

			foreach ( $items as $index => $item ) {
				// Check resource safeguards before processing each item.
				if ( $this->time_exceeded() || $this->memory_exceeded() ) {
					// Collect remaining unprocessed items.
					$unprocessed = array_slice( $items, $index );
					break;
				}

				$attempt = is_array( $item ) ? (int) ( $item['_wkodooconn_attempt'] ?? 0 ) : 0;
				$payload = is_array( $item ) && array_key_exists( '_wkodooconn_payload', $item ) ? $item['_wkodooconn_payload'] : $item;
				if ( is_array( $payload ) && ! empty( $payload['required_extension'] ) && ! in_array( $payload['required_extension'], apply_filters( 'wkodooconn_sync_extensions', array() ), true ) ) {
					$this->log_queue_event( 'cancelled', __( 'Queued sync requires an inactive extension.', 'webkul-data-sync-for-odoo-and-woocommerce' ), 1 );
					continue;
				}
				try {
					$result = $this->process_item( $payload );

					if ( false !== $result && null !== $result ) {
						// Process item requested a retry or state update.
						throw new \RuntimeException( esc_html( is_wp_error( $result ) ? $result->get_error_message() : __( 'Sync requested a retry.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
					}
				} catch ( \Throwable $e ) {
					if ( $attempt < 3 ) {
						$retry = array( '_wkodooconn_payload' => $payload, '_wkodooconn_attempt' => $attempt + 1 );
						$scheduled = as_schedule_single_action( time() + 60 * ( 2 ** $attempt ), $this->hook, array( 'items' => array( $retry ) ), $this->get_group() );
						if ( ! $scheduled ) {
							throw new \RuntimeException( esc_html( __( 'Failed to schedule sync recovery.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
						}
						$this->log_queue_event( 'queued', __( 'Failed sync item scheduled for retry.', 'webkul-data-sync-for-odoo-and-woocommerce' ), 1, $scheduled );
					} else {
						$terminal_error = $e;
						$this->log_queue_event( 'failed', __( 'Sync retry limit reached. Review the error and retry the record manually.', 'webkul-data-sync-for-odoo-and-woocommerce' ), 1 );
					}

					Wkodooconn_Helper::log( sprintf( /* translators: 1: Queue hook name, 2: Error message. */ __( 'Exception in [%1$s] item processing: %2$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $this->hook, $e->getMessage() ), 'error' );
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- All concrete queue hooks start with wkodooconn_action_; preserve these public extension hook names.
					do_action( "{$this->hook}_item_exception", $item, $e );
				}
			}

			// If any items remain unprocessed due to CPU/memory limits or retries, enqueue them as next async action.
			if ( ! empty( $unprocessed ) ) {
				Wkodooconn_Helper::log(
					sprintf( /* translators: 1: Queue hook name, 2: Remaining item count. */ __( 'Resource budget reached in [%1$s]. Rescheduling %2$d remaining items.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $this->hook, count( $unprocessed ) ),
					'info'
				);

				$this->enqueue( array_values( $unprocessed ) );
			}
			elseif ( ! $terminal_error ) {
				$this->complete();
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- All concrete queue hooks start with wkodooconn_action_; preserve these public extension hook names.
			do_action( "{$this->hook}_batch_end", $items, $unprocessed );
			if ( $terminal_error ) {
				throw $terminal_error;
			}
		}

		/**
		 * Check if time budget has been exceeded for this run.
		 *
		 * @return bool
		 */
		protected function time_exceeded() {
			$elapsed = microtime( true ) - $this->start_time;
			return $elapsed >= $this->time_limit;
		}

		/**
		 * Check if memory limit (80% threshold) has been reached.
		 *
		 * @return bool
		 */
		protected function memory_exceeded() {
			$memory_limit   = $this->get_memory_limit() * 0.8;
			$current_memory = memory_get_usage( true );

			return $current_memory >= $memory_limit;
		}

		/**
		 * Get server memory limit in bytes.
		 *
		 * @return int
		 */
		protected function get_memory_limit() {
			if ( function_exists( 'ini_get' ) ) {
				$val = ini_get( 'memory_limit' );
			} else {
				$val = '128M';
			}

			if ( ! $val || -1 === (int) $val ) {
				$val = '1024M';
			}

			if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
				$bytes = wp_convert_hr_to_bytes( $val );
			} else {
				$last  = strtolower( substr( $val, -1 ) );
				$bytes = (int) $val;
				switch ( $last ) {
					case 'g':
						$bytes *= 1024 * 1024 * 1024;
						break;
					case 'm':
						$bytes *= 1024 * 1024;
						break;
					case 'k':
						$bytes *= 1024;
						break;
				}
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- All concrete queue hooks start with wkodooconn_action_; preserve these public extension hook names.
			return (int) apply_filters( "{$this->hook}_memory_limit", $bytes );
		}

		/**
		 * Check if there are scheduled actions pending or running for this hook.
		 *
		 * @return bool
		 */
		public function is_active() {
			if ( ! function_exists( 'as_has_scheduled_action' ) ) {
				return false;
			}
			return (bool) as_has_scheduled_action( $this->hook, null, $this->get_group() );
		}

		/**
		 * Cancel all pending occurrences of this action hook in the group.
		 *
		 * @return void
		 */
		public function cancel() {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $this->hook, null, $this->get_group() );
				$this->log_queue_event( 'cancelled', __( 'Pending sync batches cancelled.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				Wkodooconn_Helper::log( sprintf( /* translators: 1: Queue hook name, 2: Scheduler group. */ __( 'Cancelled all scheduled actions for hook [%1$s] in group [%2$s].', 'webkul-data-sync-for-odoo-and-woocommerce' ), $this->hook, $this->get_group() ), 'info' );
			}
		}

		/**
		 * Complete execution callback.
		 *
		 * @return void
		 */
		protected function complete() {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- All concrete queue hooks start with wkodooconn_action_; preserve these public extension hook names.
			do_action( "{$this->hook}_completed" );
		}

		/**
		 * Process a single item from the batch.
		 *
		 * @param mixed $item Item data or ID.
		 * @return mixed False/null if completed, or modified item to retry.
		 */
		abstract public function process_item( $item );
	}
}
