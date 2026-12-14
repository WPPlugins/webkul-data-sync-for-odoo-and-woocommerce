<?php
/** Background updates of existing mapped WooCommerce products. */
namespace WKODOOCONN\Helper\Products;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Product_Update_Worker {
	private $jobs;

	public function __construct( $jobs ) {
		$this->jobs = $jobs;
	}

	public function run_product_sync_chunk( &$job ) {
		$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
		$helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
		$ids = array_slice( $job['product_ids'], (int) $job['done'], 5 );
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			$name = $product ? $product->get_name() : __( 'Missing product', 'webkul-data-sync-for-odoo-and-woocommerce' );
			$remote_id = (int) ( $job['update_products'][ $id ] ?? 0 );
			$status = 'success';
			try {
				if ( ! $product || ! $remote_id || (int) $product->get_meta( '_wkodooconn_odoo_product_id', true ) !== $remote_id ) {
					throw new \RuntimeException( __( 'The product or its Odoo mapping changed. Link it again before updating.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'product', $id, 'import' ) || 'yes' !== $helper->get_setting( 'product_import_update_existing', 'yes' ) ) {
					$status = 'skipped';
					$reason = __( 'Excluded from synchronization or updates to existing products are disabled.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				} else {
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
					$matches = wc_get_products( array( 'meta_key' => '_wkodooconn_odoo_product_id', 'meta_value' => $remote_id, 'return' => 'ids', 'limit' => 2 ) );
					if ( count( $matches ) !== 1 || (int) $matches[0] !== (int) $id ) {
						throw new \RuntimeException( __( 'This Odoo product has ambiguous WooCommerce mappings. Resolve the duplicate mappings first.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					}
					$raw = $api->products()->get_product( $remote_id, array( 'id', 'name', 'default_code', 'list_price', 'qty_available', 'type', 'public_categ_ids', 'website_published', 'description_sale', 'weight', 'volume', 'attribute_line_ids', 'product_variant_ids' ) );
					if ( is_wp_error( $raw ) ) {
						throw new \RuntimeException( $raw->get_error_message() );
					}
					if ( ! is_array( $raw ) || (int) ( $raw['id'] ?? 0 ) !== $remote_id ) {
						throw new \RuntimeException( __( 'The mapped product could not be found in Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					}
					// Never let the shared importer fall back to creating or updating a different product.
					$origin = $product->get_meta( '_wkodooconn_created_from', true );
					$guard = static function ( $candidate ) use ( $id, $remote_id, $origin ) {
						if ( $candidate->get_id() !== (int) $id || (int) get_post_meta( $id, '_wkodooconn_odoo_product_id', true ) !== $remote_id ) {
							throw new \RuntimeException( esc_html__( 'The selected product mapping changed during the update.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
						}
						$candidate->update_meta_data( '_wkodooconn_created_from', 'odoo' === $origin ? 'odoo' : 'woocommerce' );
					};
					add_action( 'wkodooconn_before_save_imported_product', $guard, 1 );
					try {
						$queue = new \WKODOOCONN\Queue\Wkodooconn_Product_Import_Queue();
						remove_action( $queue->get_hook(), array( $queue, 'handle_batch' ), 10 );
						$queue->process_item( $raw );
					} finally {
						remove_action( 'wkodooconn_before_save_imported_product', $guard, 1 );
					}
					/* translators: 1: Product name, 2: WooCommerce ID, 3: Odoo ID. */
					$reason = sprintf( __( 'Updated "%1$s" (WooCommerce #%2$d) from Odoo #%3$d.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $id, $remote_id );
				}
			} catch ( \Throwable $error ) {
				$status = 'failed';
				$reason = $error->getMessage();
				$job['failed_items'][] = array( 'id' => $id, 'name' => $name, 'error' => $reason );
			}
			if ( 'success' !== $status ) {
				/* translators: 1: Product name, 2: WooCommerce ID, 3: Outcome reason. */
				$reason = sprintf( __( '"%1$s" (WooCommerce #%2$d): %3$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $id, $reason );
			}
			++$job[ 'success' === $status ? 'synced' : $status ];
			++$job['done'];
			$job['logs'][] = array( 'time' => current_time( 'H:i:s' ), 'msg' => $reason, 'type' => $status );
			$job['logs'] = array_slice( $job['logs'], -500 );
			\WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::record( 'product', 'import', $id, $status, $reason, array( 'wc_id' => $id, 'odoo_id' => $remote_id, 'job_id' => $job['job_id'] ) );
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
