<?php
/** Customer Importer feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Customers;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Customer_Importer {
	/** @var \WP_Error|null Last creation eligibility error. */
	private $creation_error;

	/** Return an actionable reason when an extension prevents materialization. */
	public function get_creation_error() {
		return $this->creation_error;
	}


	/**
	 * Helper: Create/update WooCommerce customer user from imported staging row.
	 *
	 * @param array $row Staging row from wp_wkodooconn_imported_customers.
	 * @param bool  $is_update Reference parameter set to true if an existing user was updated.
	 * @return int Created/Updated user ID.
	 */
	public function create( $row, &$is_update = false ) {
		$row = (array) $row;
		$this->creation_error = apply_filters( 'wkodooconn_customer_creation_error', null, $row );
		if ( is_wp_error( $this->creation_error ) ) {
			$is_update = false;
			Wkodooconn_Monitor::record( 'customer', 'create_wc', $row['id'] ?? 0, 'skipped', $this->creation_error->get_error_message(), array( 'odoo_id' => (int) ( $row['odoo_id'] ?? 0 ), 'staging_id' => (int) ( $row['id'] ?? 0 ) ) );
			return 0;
		}
		do_action( 'wkodooconn_before_materialize_customer' );
		try {
			$id = $this->save( $row, $is_update );
			$error = '';
		} catch ( \Throwable $exception ) {
			$id = 0;
			$error = $exception->getMessage();
		} finally {
			do_action( 'wkodooconn_after_materialize_customer' );
		}
		Wkodooconn_Monitor::record( 'customer', 'create_wc', $id ?: ( $row['id'] ?? 0 ), $id ? 'success' : 'failed', $id ? sprintf( $is_update ? /* translators: %d: WooCommerce record ID. */ __( 'Customer updated in WooCommerce (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ) : /* translators: %d: WooCommerce record ID. */ __( 'Customer created in WooCommerce (#%d).', 'webkul-data-sync-for-odoo-and-woocommerce' ), $id ) : ( $error ?: __( 'Failed to save customer in WooCommerce.', 'webkul-data-sync-for-odoo-and-woocommerce' ) ), array( 'wc_id' => (int) $id, 'odoo_id' => (int) ( $row['odoo_id'] ?? 0 ), 'staging_id' => (int) ( $row['id'] ?? 0 ) ) );
		return $id;
	}

	/** Save a staged customer; callers use the monitored wrapper. */
	protected function save( $row, &$is_update = false ) {
		global $wpdb;
		$row       = (array) $row;
		$table     = $wpdb->prefix . 'wkodooconn_imported_customers';
		$odoo_id   = (int) $row['odoo_id'];
		$email     = sanitize_email( $row['email'] );
		$name      = sanitize_text_field( $row['name'] );
		$is_update = false;

		if ( empty( $email ) ) {
			$email = 'odoo_customer_' . $odoo_id . '@store.local';
		}

		$user = null;
		if ( ! empty( $row['wc_customer_id'] ) && (int) $row['wc_customer_id'] > 0 ) {
			$user = get_user_by( 'id', (int) $row['wc_customer_id'] );
		}

		if ( ! $user ) {
			$mapped_users = get_users(
				array(
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded mapping lookup through the core metadata API; required to avoid duplicate or ambiguous record links.
					'meta_key'   => '_wkodooconn_odoo_partner_id',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
					'meta_value' => $odoo_id,
					'number'     => 1,
				)
			);
			if ( ! empty( $mapped_users ) ) {
				$user = $mapped_users[0];
			}
		}

		if ( ! $user && ! empty( $email ) ) {
			$found = get_user_by( 'email', $email );
			if ( $found && in_array( 'customer', (array) $found->roles, true ) ) {
				$user = $found;
			}
		}

		if ( $user ) {
			$is_update = true;
			$user_id   = $user->ID;
		} else {
			$is_update = false;
			$username  = sanitize_user( current( explode( '@', $email ) ) );
			if ( empty( $username ) || username_exists( $username ) ) {
				$username = ( ! empty( $username ) ? $username : 'customer' ) . '_' . $odoo_id;
			}
			$password = wp_generate_password( 12, true );
			$user_id  = wp_create_user( $username, $password, $email );
			if ( is_wp_error( $user_id ) ) {
				return 0;
			}
			$user = get_user_by( 'id', $user_id );
			if ( $user ) {
				$user->set_role( 'customer' );
			}
		}

		$parts = explode( ' ', $name, 2 );
		$first = $parts[0] ?? '';
		$last  = $parts[1] ?? '';

		update_user_meta( $user_id, 'first_name', $first );
		update_user_meta( $user_id, 'last_name', $last );
		update_user_meta( $user_id, 'billing_first_name', $first );
		update_user_meta( $user_id, 'billing_last_name', $last );
		update_user_meta( $user_id, 'billing_email', $email );
		if ( ! empty( $row['phone'] ) ) {
			update_user_meta( $user_id, 'billing_phone', sanitize_text_field( $row['phone'] ) );
		}
		update_user_meta( $user_id, '_wkodooconn_odoo_partner_id', $odoo_id );
		update_user_meta( $user_id, '_wkodooconn_odoo_customer_id', $odoo_id );
		if ( ! $is_update || empty( get_user_meta( $user_id, '_wkodooconn_created_from', true ) ) ) {
			update_user_meta( $user_id, '_wkodooconn_created_from', 'odoo' );
		}

		if ( ! empty( $row['raw_data'] ) ) {
			$raw = json_decode( $row['raw_data'], true );
			if ( ! empty( $raw['street'] ) ) {
				update_user_meta( $user_id, 'billing_address_1', sanitize_text_field( $raw['street'] ) );
			}
			if ( ! empty( $raw['city'] ) ) {
				update_user_meta( $user_id, 'billing_city', sanitize_text_field( $raw['city'] ) );
			}
			if ( ! empty( $raw['zip'] ) ) {
				update_user_meta( $user_id, 'billing_postcode', sanitize_text_field( $raw['zip'] ) );
			}
		}

		if ( $user_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Writes plugin-owned staging or activity storage; no core CRUD API or cached result applies.
			$wpdb->delete( $table, array( 'id' => (int) $row['id'] ) );
		}

		return $user_id;
	}
}
