<?php
/**
 * Background Synchronization Engine powered by Action Scheduler.
 *
 * Runs non-blocking background imports and exports across page reloads, tab navigation,
 * and different systems/devices.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Includes\Background;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Api\Wkodooconn_Api;
use WKODOOCONN\Helper\Wkodooconn_Helper;

if ( ! class_exists( 'Wkodooconn_Background_Sync' ) ) {

	/**
	 * Class Wkodooconn_Background_Sync
	 */
	class Wkodooconn_Background_Sync {

		/**
		 * Action Scheduler Hook.
		 */
		public const AS_HOOK = 'wkodooconn_process_background_sync';

		/** Recovery after interrupted PHP requests. */
		public const RECOVERY_HOOK = 'wkodooconn_recover_background_sync';

		/**
		 * Action Scheduler Group.
		 */
		public const AS_GROUP = 'wkodooconn';

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Background_Sync|null
		 */
		protected static $instance = null;

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Background_Sync
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Constructor.
		 */
		public function __construct() {
			add_action( self::AS_HOOK, array( $this, 'handle_async_chunk' ), 10, 1 );
			add_action( self::RECOVERY_HOOK, array( $this, 'handle_async_chunk' ), 10, 1 );

			// Bypass SSL verification for internal loopback requests in local/development environments.
			add_filter( 'https_local_ssl_verify', '__return_false' );
			add_filter( 'https_ssl_verify', array( $this, 'filter_local_ssl_verify' ), 10, 2 );
			add_filter( 'http_request_args', array( $this, 'filter_local_http_request_args' ), 10, 2 );
		}

		/**
		 * Filter SSL verification for local loopback requests during development.
		 *
		 * @param bool   $verify Current verify flag.
		 * @param string $url    Request URL.
		 * @return bool
		 */
		public function filter_local_ssl_verify( $verify, $url = '' ) {
			if ( empty( $url ) ) {
				return $verify;
			}
			$host      = wp_parse_url( $url, PHP_URL_HOST );
			$site_host = wp_parse_url( home_url(), PHP_URL_HOST );

			if ( $host && ( $host === $site_host || in_array( $host, array( 'localhost', '127.0.0.1', '192.168.15.207' ), true ) ) ) {
				return false;
			}
			return $verify;
		}

		/**
		 * Filter HTTP request arguments for local loopback requests during development.
		 *
		 * @param array  $args Request arguments.
		 * @param string $url  Request URL.
		 * @return array
		 */
		public function filter_local_http_request_args( $args, $url = '' ) {
			if ( empty( $url ) || ! is_array( $args ) ) {
				return $args;
			}
			$host      = wp_parse_url( $url, PHP_URL_HOST );
			$site_host = wp_parse_url( home_url(), PHP_URL_HOST );

			if ( $host && ( $host === $site_host || in_array( $host, array( 'localhost', '127.0.0.1', '192.168.15.207' ), true ) ) ) {
				$args['sslverify'] = false;
			}
			return $args;
		}

		/**
		 * Get current active job from DB.
		 *
		 * @return array|null
		 */
		public function get_active_job() {
			$job = get_option( 'wkodooconn_active_sync_job', null );
			if ( ! is_array( $job ) || empty( $job['mode'] ) ) {
				return null;
			}
			return $job;
		}

		/**
		 * Save active job to DB.
		 *
		 * @param array $data Job data.
		 * @return void
		 */
		public function save_active_job( $data ) {
			( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs() )->save_active_sync_job( $data );
		}

		/**
		 * Clear active job.
		 *
		 * @return void
		 */
		public function clear_active_job() {
			delete_option( 'wkodooconn_active_sync_job' );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::AS_HOOK, null, self::AS_GROUP );
				as_unschedule_all_actions( self::AS_HOOK, null );
			}
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::AS_HOOK );
			}
		}

		/**
		 * Log sync event into persistent database table.
		 *
		 * @param string $entity_type Entity (product, customer, order, category).
		 * @param string $action      Action (export, import, create_wc).
		 * @param int    $object_id   Object ID.
		 * @param string $status      Status (success, failed, queued).
		 * @param string $message     Message.
		 * @param mixed  $details     Optional details/payload.
		 * @return int Inserted ID.
		 */
		public function log_event( $entity_type, $action, $object_id, $status, $message, $details = null ) {
			global $wpdb;
			$table = $wpdb->prefix . 'wkodooconn_sync_logs';

			if ( ! \WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::ensure_table() ) {
				return 0;
			}
			$entity_type = array( 'products' => 'product', 'customers' => 'customer', 'orders' => 'order', 'categories' => 'category' )[ $entity_type ] ?? $entity_type;
			$status = 'info' === $status && false !== stripos( $message, 'skip' ) ? 'skipped' : $status;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
			$inserted = $wpdb->insert(
				$table,
				array(
					'entity_type' => sanitize_key( $entity_type ),
					'action'      => sanitize_key( $action ),
					'object_id'   => (int) $object_id,
					'status'      => sanitize_key( $status ),
					'message'     => sanitize_text_field( $message ),
					'details'     => is_array( $details ) || is_object( $details ) ? wp_json_encode( $details ) : (string) $details,
					'created_at'  => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
			);

			return false === $inserted ? 0 : (int) $wpdb->insert_id;
		}

		/**
		 * Start a new background sync job.
		 *
		 * @param string $entity      'products', 'customers', or 'orders'.
		 * @param string $mode        'export', 'import', or 'create_wc'.
		 * @param string $title       Job title.
		 * @param array  $ids         Optional specific IDs.
		 * @param int    $total_count Total count if known.
		 * @return string Job ID.
		 */
		public function start_job( $entity, $mode, $title, $ids = array(), $total_count = 0 ) {
			$job_id = uniqid( 'job_' . $entity . '_' . $mode . '_' );

			$job_data = array(
				'job_id'       => $job_id,
				'entity'       => $entity,
				'mode'         => $mode,
				'subtab'       => ( 'create_wc' === $mode || 'import' === $mode ) ? 'import' : 'export',
				'title'        => $title,
				'status'       => 'running',
				'step'         => 0,
				'total'        => (int) $total_count,
				'done'         => 0,
				'synced'       => 0,
				'skipped'      => 0,
				'failed'       => 0,
				'product_ids'  => (array) $ids,
				'failed_items' => array(),
				'logs'         => array(
					array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => sprintf( /* translators: %s: Sync job title. */ __( 'Started background job: %s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $title ),
						'type' => 'info',
					),
				),
			);

			$this->save_active_job( $job_data );
			$this->schedule_next_step( $job_id );

			return $job_id;
		}

		/**
		 * Schedule next step in Action Scheduler.
		 *
		 * @param string $job_id Job ID.
		 * @return void
		 */
		public function schedule_next_step( $job_id ) {
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( self::AS_HOOK, array( 'job_id' => $job_id ), self::AS_GROUP );
			}
			elseif ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time(), self::AS_HOOK, array( 'job_id' => $job_id ), self::AS_GROUP );
			}
			elseif ( function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::AS_HOOK, array( 'job_id' => $job_id ) ) ) {
				wp_schedule_single_event( time(), self::AS_HOOK, array( 'job_id' => $job_id ) );
			}
		}

		/**
		 * Action Scheduler Callback: process background sync chunk on server.
		 *
		 * @param string $job_id Job ID.
		 * @return void
		 */
		public function handle_async_chunk( $job_id = '' ) {
			$job = $this->get_active_job();
			if ( ! $job || empty( $job['status'] ) || 'running' !== $job['status'] ) {
				return;
			}

			if ( ! empty( $job_id ) && ! empty( $job['job_id'] ) && $job_id !== $job['job_id'] ) {
				return;
			}

			$jobs = new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs();
			$result = $jobs->run_chunk_for_job( $job );

			if ( ! empty( $result['busy'] ) ) {
				if ( function_exists( 'as_schedule_single_action' ) ) {
					as_schedule_single_action( time() + 30, self::RECOVERY_HOOK, array( 'job_id' => $job_id ), self::AS_GROUP );
				}
				return;
			}

			$updated_job = $this->get_active_job();
			if ( $updated_job && 'running' === ( $updated_job['status'] ?? '' ) ) {
				$completed = ! empty( $result['completed'] );
				if ( ! $completed ) {
					$this->schedule_next_step( $updated_job['job_id'] ?? '' );
				}
			}
		}
	}
}
