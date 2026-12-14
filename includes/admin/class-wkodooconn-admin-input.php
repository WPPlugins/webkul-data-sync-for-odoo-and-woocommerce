<?php
/** Validate fields consumed by the connector's authorized admin operations.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Includes\Admin;

defined( 'ABSPATH' ) || exit;

final class Wkodooconn_Admin_Input {
	const CONNECTION_FIELDS = array( 'odoo_url', 'odoo_db', 'odoo_username', 'odoo_password' );
	const SETTINGS_FIELDS = array(
		'general'  => array( 'debug_log' ),
		'products' => array(
			'product_export_sku', 'product_export_desc', 'product_export_images', 'product_export_weight',
			'product_import_default_status', 'product_import_weight', 'product_import_update_existing',
			'product_import_update_title', 'product_import_update_price', 'product_import_update_stock',
			'product_import_update_desc', 'product_import_update_sku', 'product_import_update_weight',
		),
		'orders'   => array( 'order_export_pricelist_id', 'order_export_notes', 'order_import_default_status', 'order_status_mapping' ),
		'payments' => array( 'payment_mapping' ),
	);

	/** Read only the fields accepted by the authenticated callback. */
	public static function post( array $fields ) {
		$input = array();
		foreach ( $fields as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX or settings callback verifies its nonce before reading these fields.
			if ( ! isset( $_POST[ $field ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validate_field validates the unslashed value against the named field's type and allowed values.
			$value = self::validate_field( $field, wp_unslash( $_POST[ $field ] ) );
			if ( null === $value ) {
				/* translators: %s: Name of the invalid form field. */
				return new \WP_Error( 'invalid_field', sprintf( __( 'Invalid value for %s.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $field ) );
			}
			$input[ $field ] = $value;
		}
		return $input;
	}

	/** Require an unsigned, representable decimal integer. */
	private static function integer( $value, $minimum = 0 ) {
		if ( ! is_int( $value ) && ( ! is_string( $value ) || ! ctype_digit( $value ) ) ) {
			return null;
		}
		$integer = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => $minimum ) ) );
		return false === $integer ? null : $integer;
	}

	/** Read selected records from native GET and POST list-table actions. */
	public static function bulk_ids( $field ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Each list table checks its bulk nonce and capability before dispatching a selection.
		if ( ! isset( $_REQUEST[ $field ] ) || ! is_array( $_REQUEST[ $field ] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ids() rejects the entire selection unless every element is a positive integer.
		return self::ids( wp_unslash( $_REQUEST[ $field ] ) ) ?? array();
	}

	/** Validate the whole selection before any item can be changed. */
	private static function ids( $values ) {
		if ( ! is_array( $values ) ) {
			return null;
		}
		$ids = array();
		foreach ( $values as $value ) {
			$id = self::integer( $value, 1 );
			if ( null === $id ) {
				return null;
			}
			$ids[] = $id;
		}
		return array_values( array_unique( $ids ) );
	}

	/** Validate one field, returning null for a malformed value. */
	private static function validate_field( $field, $value ) {
		switch ( $field ) {
			case 'id':
			case 'product_id':
			case 'user_id':
				return self::integer( $value, 1 );
			case 'order_export_pricelist_id':
			case 'step':
			case 'total':
				return self::integer( $value );
			case 'ids':
			case 'product_ids':
			case 'order_ids':
			case 'customer_ids':
			case 'create_ids':
				return self::ids( $value );
			case 'job_data':
				$job = is_string( $value ) ? json_decode( $value, true ) : null;
				$id  = is_array( $job ) ? self::validate_field( 'job_id', $job['job_id'] ?? null ) : null;
				return null === $id ? null : array( 'job_id' => $id );
			case 'mappings':
				return self::category_mappings( is_string( $value ) ? json_decode( $value, true ) : $value );
			case 'payment_mapping':
			case 'order_status_mapping':
				return self::settings_mapping( $field, $value );
			case 'refresh':
				return in_array( $value, array( '0', '1', 0, 1 ), true ) ? (int) $value : null;
		}

		if ( ! is_string( $value ) ) {
			return null;
		}
		switch ( $field ) {
			case 'odoo_url':
				$url = esc_url_raw( $value, array( 'http', 'https' ) );
				return $url && wp_parse_url( $url, PHP_URL_HOST ) ? $url : null;
			case 'odoo_password':
				// Passwords and API keys are opaque. Text sanitization would change valid credentials.
				return '' !== $value && false === strpos( $value, "\0" ) ? $value : null;
			case 'odoo_username':
			case 'odoo_db':
			case 'title':
				return sanitize_text_field( $value );
			case 'file':
				return preg_match( '/\A[a-zA-Z0-9_.-]+\.log\z/', $value ) ? $value : null;
			case 'job_id':
				return '' !== $value && sanitize_key( $value ) === $value ? $value : null;
			case 'subtab':
				return in_array( $value, array_merge( array_keys( self::SETTINGS_FIELDS ), array( 'export', 'import' ) ), true ) ? $value : null;
			case 'entity':
				return in_array( $value, array( 'products', 'customers', 'orders' ), true ) ? $value : null;
			case 'mode':
				return in_array( $value, array( 'import', 'export', 'create_wc' ), true ) ? $value : null;
			case 'direction':
				return in_array( $value, array( 'import', 'export' ), true ) ? $value : null;
			case 'product_import_default_status':
				return in_array( $value, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $value : null;
			case 'order_import_default_status':
				return isset( wc_get_order_statuses()[ 'wc-' . $value ] ) ? $value : null;
			default:
				// Remaining settings fields are checkboxes rendered with the value "yes".
				return in_array( $value, array( 'yes', 'no' ), true ) ? $value : null;
		}
	}

	private static function category_mappings( $rows ) {
		if ( ! is_array( $rows ) ) {
			return null;
		}
		$mappings = array();
		foreach ( $rows as $row ) {
			$term_id = is_array( $row ) ? self::integer( $row['term_id'] ?? null, 1 ) : null;
			$odoo_id = is_array( $row ) ? self::integer( $row['odoo_id'] ?? null ) : null;
			if ( null === $term_id || null === $odoo_id ) {
				return null;
			}
			$mappings[] = array( 'term_id' => $term_id, 'odoo_id' => $odoo_id );
		}
		return $mappings;
	}

	private static function settings_mapping( $field, $values ) {
		if ( ! is_array( $values ) ) {
			return null;
		}
		$mapping = array();
		foreach ( $values as $key => $value ) {
			if ( ! is_string( $key ) || '' === $key ) {
				return null;
			}
			if ( 'payment_mapping' === $field ) {
				// The payment helper verifies registered gateway and provider membership before saving.
				$value = '' === $value ? '' : self::integer( $value, 1 );
			} elseif ( ! isset( wc_get_order_statuses()[ 'wc-' . $key ] ) || ! in_array( $value, array( 'draft', 'sent', 'sale', 'done', 'cancel' ), true ) ) {
				return null;
			}
			if ( null === $value ) {
				return null;
			}
			$mapping[ $key ] = $value;
		}
		return $mapping;
	}
}
