<?php
/** Background updates of existing mapped WooCommerce customers. */
namespace WKODOOCONN\Helper\Customers;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Customer_Update_Worker {
	private $jobs;

	public function __construct( $jobs ) {
		$this->jobs = $jobs;
	}

	public function run_customer_sync_chunk( &$job ) {
		$api = \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
		$ids = array_slice( $job['product_ids'], (int) $job['done'], 5 );
		foreach ( $ids as $id ) {
			$user = get_userdata( $id );
			$customer = $user ? new \WC_Customer( $id ) : null;
			$name = $user ? $user->display_name : __( 'Missing customer', 'webkul-data-sync-for-odoo-and-woocommerce' );
			$remote_id = (int) ( $job['update_customers'][ $id ] ?? 0 );
			$status = 'success';
			try {
				if ( ! $customer || ! in_array( 'customer', (array) $user->roles, true ) || ! $remote_id || (int) get_user_meta( $id, '_wkodooconn_odoo_partner_id', true ) !== $remote_id ) {
					throw new \RuntimeException( __( 'The customer or its Odoo mapping changed. Link it again before updating.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
				}
				if ( ! apply_filters( 'wkodooconn_should_sync_record', true, 'customer', $id, 'import' ) ) {
					$status = 'skipped';
					$reason = __( 'Excluded from synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				} else {
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
					$matches = get_users( array( 'meta_key' => '_wkodooconn_odoo_partner_id', 'meta_value' => $remote_id, 'fields' => 'ID', 'number' => 2 ) );
					if ( count( $matches ) !== 1 || (int) $matches[0] !== (int) $id ) {
						throw new \RuntimeException( __( 'This Odoo customer has duplicate WooCommerce mappings. Resolve them before updating.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					}
					$raw = $api->customers()->get_customer( $remote_id, array( 'id', 'name', 'email', 'phone', 'street', 'street2', 'city', 'zip', 'country_id', 'state_id' ) );
					if ( is_wp_error( $raw ) ) {
						throw new \RuntimeException( $raw->get_error_message() );
					}
					if ( ! is_array( $raw ) || (int) ( $raw['id'] ?? 0 ) !== $remote_id ) {
						throw new \RuntimeException( __( 'The mapped customer could not be found in Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					}
					if ( (int) get_user_meta( $id, '_wkodooconn_odoo_partner_id', true ) !== $remote_id ) {
						throw new \RuntimeException( __( 'The customer mapping changed during the update.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
					}
					if ( ! empty( $raw['name'] ) ) {
						$parts = explode( ' ', sanitize_text_field( $raw['name'] ), 2 );
						$customer->set_first_name( $parts[0] );
						$customer->set_last_name( $parts[1] ?? '' );
						$customer->set_display_name( sanitize_text_field( $raw['name'] ) );
						$customer->set_billing_first_name( $parts[0] );
						$customer->set_billing_last_name( $parts[1] ?? '' );
					}
					foreach ( array( 'email' => 'email', 'phone' => 'phone', 'street' => 'address_1', 'street2' => 'address_2', 'city' => 'city', 'zip' => 'postcode' ) as $field => $property ) {
						if ( array_key_exists( $field, $raw ) ) {
							$value = false === $raw[ $field ] ? '' : (string) $raw[ $field ];
							if ( 'email' === $field && '' !== $value && ! is_email( $value ) ) {
								throw new \RuntimeException( __( 'Odoo returned an invalid customer email address.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
							}
							$customer->{ 'set_billing_' . $property }( sanitize_text_field( $value ) );
						}
					}
					foreach ( array( 'country' => 'res.country', 'state' => 'res.country.state' ) as $property => $model ) {
						if ( ! array_key_exists( $property . '_id', $raw ) ) {
							continue;
						}
						$relation = $raw[ $property . '_id' ];
						$code = '';
						if ( ! empty( $relation[0] ) ) {
							$rows = $api->read( $model, array( (int) $relation[0] ), array( 'code' ) );
							if ( is_wp_error( $rows ) || empty( $rows[0]['code'] ) ) {
								throw new \RuntimeException( __( 'Unable to resolve the customer country or state from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
							}
							$code = sanitize_text_field( $rows[0]['code'] );
						}
						$customer->{ 'set_billing_' . $property }( $code );
					}
					// Import lifecycle suppresses outbound automation. Account credentials and roles are preserved.
					do_action( 'wkodooconn_before_materialize_customer' );
					try {
						$customer->save();
					} finally {
						do_action( 'wkodooconn_after_materialize_customer' );
					}
					/* translators: 1: Customer name, 2: WooCommerce ID, 3: Odoo ID. */
					$reason = sprintf( __( 'Updated customer "%1$s" (WooCommerce #%2$d) from Odoo #%3$d.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $id, $remote_id );
				}
			} catch ( \Throwable $error ) {
				$status = 'failed';
				$reason = $error->getMessage();
				$job['failed_items'][] = array( 'id' => $id, 'name' => $name, 'error' => $reason );
			}
			if ( 'success' !== $status ) {
				/* translators: 1: Customer name, 2: WooCommerce ID, 3: Outcome reason. */
				$reason = sprintf( __( 'Customer "%1$s" (WooCommerce #%2$d): %3$s', 'webkul-data-sync-for-odoo-and-woocommerce' ), $name, $id, $reason );
			}
			++$job[ 'success' === $status ? 'synced' : $status ];
			++$job['done'];
			$job['logs'][] = array( 'time' => current_time( 'H:i:s' ), 'msg' => $reason, 'type' => $status );
			$job['logs'] = array_slice( $job['logs'], -500 );
			\WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor::record( 'customer', 'import', $id, $status, $reason, array( 'wc_id' => $id, 'odoo_id' => $remote_id, 'job_id' => $job['job_id'] ) );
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
