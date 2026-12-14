<?php
/** Monitor operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Monitor;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Utilities\LoggingUtil;
use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Monitor_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Read current sync activity without advancing jobs.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_monitor_status( array $input = array() ) {
		return $this->success( Wkodooconn_Monitor::snapshot() );
	}

	/** Operation: Clear the persistent activity history. */
	public function clear_sync_logs( array $input = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_sync_logs';
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies. Table names use the trusted WordPress prefix; dynamic predicates are prepared or allowlisted. Compatible with WP 6.0, before %i support.
		$deleted = $wpdb->query( "DELETE FROM {$table}" );
		if ( false === $deleted ) {
			return $this->failure( array( 'message' => __( 'Could not clear activity logs.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		return $this->success( array( 'message' => esc_html__( 'All sync logs cleared.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
	}

	/**
	 * Operation: Delete a single sync log entry.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function delete_sync_log_entry( array $input = array() ) {
		$id = isset( $input['id'] ) ? (int) $input['id'] : 0;
		if ( ! $id ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid log entry ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'wkodooconn_sync_logs';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
		$deleted = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		if ( ! $deleted ) {
			return $this->failure( array( 'message' => __( 'Log entry could not be deleted.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		return $this->success( array( 'message' => esc_html__( 'Log entry deleted.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
	}

	/**
	 * Find regular WooCommerce log files for the exact source used by the connector.
	 *
	 * @return array<string,string> Absolute paths keyed by their selectable filenames.
	 */
	public static function get_log_files() {
		if ( is_callable( array( LoggingUtil::class, 'get_log_directory' ) ) ) {
			$directory = LoggingUtil::get_log_directory( false );
		} elseif ( defined( 'WC_LOG_DIR' ) ) {
			$directory = WC_LOG_DIR;
		} else {
			return array();
		}

		if ( ! $directory || ! is_dir( $directory ) || ! is_readable( $directory ) ) {
			return array();
		}

		$files = array();
		// WooCommerce adds an optional rotation digit, date and hash to the source.
		$pattern = '/\A' . preg_quote( Wkodooconn_Helper::LOG_SOURCE, '/' ) . '(?:\.[0-9])?-[0-9]{4}-[0-9]{2}-[0-9]{2}-[a-f0-9]+\.log\z/';
		foreach ( scandir( $directory, SCANDIR_SORT_NONE ) ?: array() as $name ) {
			if ( preg_match( $pattern, $name ) ) {
				$path = trailingslashit( $directory ) . $name;
				if ( ! is_link( $path ) && is_file( $path ) ) {
					$files[ $name ] = $path;
				}
			}
		}
		// Keep the most recently updated file selected even when older logs are rotated.
		$modified = array_map( 'filemtime', $files );
		array_multisort( $modified, SORT_DESC, $files );
		return $files;
	}

	/**
	 * Operation: Clear a WooCommerce debug log file.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function clear_log_file( array $input = array() ) {
		$file  = $input['file'] ?? '';
		$files = self::get_log_files();
		if ( ! is_string( $file ) || ! isset( $files[ $file ] ) ) {
			return $this->failure( array( 'message' => esc_html__( 'Invalid log file.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		try {
			// Open an existing file only. It may have been rotated since the list was built.
			$handle  = new \SplFileObject( $files[ $file ], 'r+b' );
			$cleared = $handle->flock( LOCK_EX ) && $handle->ftruncate( 0 );
		} catch ( \RuntimeException $exception ) {
			$cleared = false;
		}
		if ( $cleared ) {
			return $this->success( array( 'message' => esc_html__( 'Log file cleared.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
		}

		return $this->failure( array( 'message' => esc_html__( 'Log file could not be cleared.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ) );
	}
}
