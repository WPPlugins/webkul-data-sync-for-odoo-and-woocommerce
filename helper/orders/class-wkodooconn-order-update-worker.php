<?php
/** Background updates of existing mapped WooCommerce orders. */
namespace WKODOOCONN\Helper\Orders;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Order_Update_Worker {
	private $jobs;

	public function __construct( $jobs ) {
		$this->jobs = $jobs;
	}

	public function run_order_sync_chunk( &$job ) {
		$ids = array_slice( $job['product_ids'], (int) $job['done'], 5 );
		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			$name = $order ? '#' . $order->get_order_number() : __( 'Missing order', 'webkul-data-sync-for-odoo-and-woocommerce' );
			$remote_id = (int) ( $job['update_orders'][ $id ] ?? 0 );
			$status = 'success';
			try {
				if ( ! $order || ! $remote_id || (int) $order->get_meta( '_wkodooconn_odoo_order_id', true ) !== $remote_id ) {
					throw new \RuntimeException( __( 'The order or its Odoo mapping changed. Link it again before updating.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'order', $id, 'import' ) ) {
					$status = 'skipped';
					$reason = __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				} else {
					$importer = new Wkodooconn_Order_Importer();
					$is_update = false;
					$saved_id = $importer->create( array( 'id' => 0, 'odoo_id' => $remote_id, 'wc_order_id' => $id, 'update_only' => true ), $is_update );
					if ( (int) $saved_id !== (int) $id || ! $is_update ) {
						$error = $importer->get_creation_error();
						throw new \RuntimeException( is_wp_error( $error ) ? $error->get_error_message() : __( 'The mapped order could not be updated.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					}
					/* translators: 1: Order name, 2: WooCommerce ID, 3: Odoo ID. */
					$reason = sprintf( __( 'Updated order "%1$s" (WooCommerce #%2$d) from Odoo #%3$d.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $id, $remote_id );
				}
			} catch ( \Throwable $error ) {
				$status = 'failed';
				$reason = $error->getMessage();
				$job['failed_items'][] = array( 'id' => $id, 'name' => $name, 'error' => $reason );
			}
			if ( 'success' !== $status ) {
				/* translators: 1: Order name, 2: WooCommerce ID, 3: Outcome reason. */
				$reason = sprintf( __( 'Order "%1$s" (WooCommerce #%2$d): %3$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $id, $reason );
			}
			++$job[ 'success' === $status ? 'synced' : $status ];
			++$job['done'];
			$job['logs'][] = array( 'time' => current_time( 'H:i:s' ), 'msg' => $reason, 'type' => $status );
			$job['logs'] = array_slice( $job['logs'], -500 );
			\WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::record( 'order', 'import', $id, $status, $reason, array( 'wc_id' => $id, 'odoo_id' => $remote_id, 'job_id' => $job['job_id'] ) );
			$this->jobs->save_active_sync_job( $job );
		}
		++$job['step'];
		$completed = $job['done'] >= $job['total'];
		if ( $completed ) {
			$job['status'] = 'completed';
		}
		$this->jobs->save_active_sync_job( $job );
		return array( 'completed' => $completed );
	}
}
