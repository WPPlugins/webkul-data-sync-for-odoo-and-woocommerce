<?php
/**
 * Action Scheduler Queue Manager for Odoo Connector.
 * Coordinates, registers, and dispatches background queue jobs using WooCommerce Action Scheduler.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Queue;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Queue_Manager' ) ) {

	/**
	 * Class Wkodooconn_Queue_Manager
	 */
	class Wkodooconn_Queue_Manager {

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Queue_Manager|null
		 */
		protected static $instance = null;

		/**
		 * Default Action Scheduler Group name.
		 *
		 * @var string
		 */
		protected $group = 'odoo-connector';

		/**
		 * Registered background queue handler instances.
		 *
		 * @var array<string, Wkodooconn_Action_Scheduler_Queue>
		 */
		protected $queues = array();

		/**
		 * Constructor.
		 */
		public function __construct() {
			$this->init_queues();

			do_action( 'wkodooconn_queue_manager_init', $this );
		}

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Queue_Manager
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Get default Action Scheduler Group.
		 *
		 * @return string
		 */
		public function get_group() {
			return apply_filters( 'wkodooconn_action_scheduler_group', $this->group );
		}

		/**
		 * Check if Action Scheduler is active/available.
		 *
		 * @return bool
		 */
		public function is_available() {
			return function_exists( 'as_enqueue_async_action' );
		}

		/**
		 * Initialize core queues.
		 *
		 * @return void
		 */
		protected function init_queues() {
			$this->queues['product_import'] = new Wkodooconn_Product_Import_Queue();
			$this->queues['product_export'] = new Wkodooconn_Product_Export_Queue();
			$this->queues['order_import']   = new Wkodooconn_Order_Import_Queue();
			$this->queues['order_export']   = new Wkodooconn_Order_Export_Queue();

			/**
			 * Filter registered queue instances so addons (e.g. Pro) can inject custom queues.
			 *
			 * @param array<string, Wkodooconn_Action_Scheduler_Queue> $queues Queue instances map.
			 */
			$this->queues = apply_filters( 'wkodooconn_registered_queues', $this->queues );
		}

		/**
		 * Register or replace a queue.
		 *
		 * @param string                            $id    Queue identifier key.
		 * @param Wkodooconn_Action_Scheduler_Queue $queue Queue instance.
		 * @return $this
		 */
		public function register_queue( $id, $queue ) {
			if ( $queue instanceof Wkodooconn_Action_Scheduler_Queue ) {
				$this->queues[ $id ] = $queue;
			}
			return $this;
		}

		/**
		 * Get a registered queue instance.
		 *
		 * @param string $id Queue identifier.
		 * @return Wkodooconn_Action_Scheduler_Queue|null
		 */
		public function get_queue( $id ) {
			return $this->queues[ $id ] ?? null;
		}

		/**
		 * Get all registered queues.
		 *
		 * @return array<string, Wkodooconn_Action_Scheduler_Queue>
		 */
		public function get_queues() {
			return $this->queues;
		}

		/**
		 * Push items to Product Import Queue in Action Scheduler.
		 *
		 * @param array $items Array of Odoo product IDs or Odoo product records.
		 * @param int   $batch_size Optional custom batch chunk size.
		 * @return int Number of scheduled action batches.
		 */
		public function push_product_import( array $items, $batch_size = 0 ) {
			return $this->dispatch_queue( 'product_import', $items, $batch_size );
		}

		/**
		 * Push items to Product Export Queue in Action Scheduler.
		 *
		 * @param array $product_ids Array of WooCommerce product IDs.
		 * @param int   $batch_size  Optional custom batch chunk size.
		 * @return int Number of scheduled action batches.
		 */
		public function push_product_export( array $product_ids, $batch_size = 0 ) {
			return $this->dispatch_queue( 'product_export', $product_ids, $batch_size );
		}

		/**
		 * Push items to Order Import Queue in Action Scheduler.
		 *
		 * @param array $items Array of Odoo order IDs or Odoo order records.
		 * @param int   $batch_size Optional custom batch chunk size.
		 * @return int Number of scheduled action batches.
		 */
		public function push_order_import( array $items, $batch_size = 0 ) {
			return $this->dispatch_queue( 'order_import', $items, $batch_size );
		}

		/**
		 * Push items to Order Export Queue in Action Scheduler.
		 *
		 * @param array $order_ids Array of WooCommerce order IDs.
		 * @param int   $batch_size Optional custom batch chunk size.
		 * @return int Number of scheduled action batches.
		 */
		public function push_order_export( array $order_ids, $batch_size = 0 ) {
			return $this->dispatch_queue( 'order_export', $order_ids, $batch_size );
		}

		/**
		 * Generic helper to push items to a queue and dispatch via Action Scheduler.
		 *
		 * @param string $queue_id   Queue identifier.
		 * @param array  $items      Items to push.
		 * @param int    $batch_size Optional custom batch chunk size.
		 * @return int Number of scheduled action batches.
		 */
		public function dispatch_queue( $queue_id, array $items, $batch_size = 0 ) {
			$queue = $this->get_queue( $queue_id );

			if ( ! $queue || empty( $items ) ) {
				return 0;
			}

			$items = apply_filters( 'wkodooconn_queue_push_items', $items, $queue_id );

			$scheduled = $queue->enqueue( $items, $batch_size );

			do_action( 'wkodooconn_queue_dispatched', $queue_id, $items, $scheduled );

			return $scheduled;
		}

		/**
		 * Check if a queue (or any queue in the group) is currently active / has pending actions.
		 *
		 * @param string|null $queue_id Optional queue id. If null, checks any queue.
		 * @return bool
		 */
		public function is_active( $queue_id = null ) {
			if ( ! empty( $queue_id ) ) {
				$queue = $this->get_queue( $queue_id );
				return $queue ? $queue->is_active() : false;
			}

			if ( function_exists( 'as_has_scheduled_action' ) ) {
				if ( as_has_scheduled_action( '', null, $this->get_group() ) ) {
					return true;
				}
			}

			foreach ( $this->queues as $queue ) {
				if ( $queue->is_active() ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Cancel / clear scheduled actions for a queue (or all queues in the group).
		 *
		 * @param string $queue_id Queue identifier or 'all'.
		 * @return bool
		 */
		public function cancel( $queue_id = 'all' ) {
			if ( 'all' === $queue_id ) {
				if ( function_exists( 'as_unschedule_all_actions' ) ) {
					as_unschedule_all_actions( '', array(), $this->get_group() );
				}
				foreach ( $this->queues as $queue ) {
					$queue->cancel();
				}
				Wkodooconn_Helper::log( __( 'Cancelled all Action Scheduler jobs for group: ', 'webkul-data-sync-for-odoo-and-woocommerce' ) . $this->get_group(), 'info' );
				return true;
			}

			$queue = $this->get_queue( $queue_id );
			if ( $queue ) {
				$queue->cancel();
				return true;
			}

			return false;
		}

		/**
		 * Get summary status of all registered Action Scheduler queues.
		 *
		 * @return array
		 */
		public function get_status() {
			$status = array();

			foreach ( $this->queues as $id => $queue ) {
				$status[ $id ] = array(
					'hook'      => $queue->get_hook(),
					'group'     => $queue->get_group(),
					'is_active' => $queue->is_active(),
				);
			}

			return apply_filters( 'wkodooconn_queue_status', $status );
		}
	}
}
