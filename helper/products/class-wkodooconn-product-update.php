<?php
/** Selected product updates from Odoo. */
namespace WKODOOCONN\Helper\Products;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Product_Update {
	/** Called only after the Lite table validates its bulk nonce and capability. */
	public static function bulk( $entity, $target, $action, $ids ) {
		if ( 'product' !== $entity || 'wc' !== $target || 'update_from_odoo' !== $action ) {
			return;
		}
		try {
			self::start( $ids );
		} catch ( \Throwable $error ) {
			set_transient( 'wkodooconn_product_update_error_' . get_current_user_id(), $error->getMessage(), 60 );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=wkodooconn&tab=products&subtab=export' ) );
		exit;
	}

	/** Validate the complete selection before scheduling any updates. */
	public static function start( array $ids ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			throw new \RuntimeException( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$helper = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
		if ( ! $helper->is_configured() ) {
			throw new \RuntimeException( esc_html__( 'Configure the Odoo connection first.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		if ( 'yes' !== $helper->get_setting( 'product_import_update_existing', 'yes' ) ) {
			throw new \RuntimeException( esc_html__( 'Enable updates to existing products in Product Settings first.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids || count( $ids ) > 1000 ) {
			throw new \RuntimeException( esc_html__( 'Select between 1 and 1,000 mapped products.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$lock = new \WKODOOCONN\Helper\Sync\Wkodooconn_Execution_Lock();
		if ( ! $lock->acquire() ) {
			throw new \RuntimeException( esc_html__( 'A sync chunk is still finishing. Try again shortly.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		try {
			$jobs = new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs();
			$current = $jobs->get_active_sync_job();
			if ( $current && in_array( $current['status'], array( 'running', 'paused' ), true ) ) {
				throw new \RuntimeException( __( 'Finish or cancel the current sync job first.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
			}
			$mappings = array();
			foreach ( $ids as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product || $product->is_type( 'variation' ) || ! current_user_can( 'edit_post', $id ) || (int) $product->get_meta( '_wkodooconn_odoo_product_id', true ) < 1 ) {
					/* translators: %d: WooCommerce product ID. */
					throw new \RuntimeException( sprintf( __( 'Product #%d cannot be updated. Select existing products you can edit and link each one with Odoo first.', 'webkul-data-sync-for-odoo-and-woocommerce' ), $id ) );
				}
				$mappings[ $id ] = (int) $product->get_meta( '_wkodooconn_odoo_product_id', true );
			}
			$title = __( 'Updating selected WooCommerce products from Odoo…', 'webkul-data-sync-for-odoo-and-woocommerce' );
			$job = array(
				'job_id'             => uniqid( 'product_update_' ),
				'entity'             => 'products',
				'mode'               => 'import',
				'subtab'             => 'export',
				'required_extension' => '',
				'update_products' => $mappings,
				'title'              => $title,
				'status'             => 'running',
				'product_ids'        => $ids,
				'step'               => 0,
				'total'              => count( $ids ),
				'done'               => 0,
				'synced'             => 0,
				'failed'             => 0,
				'skipped'            => 0,
				'failed_items'       => array(),
				'created_at'         => time(),
				'logs'               => array(
					array(
						'time' => current_time( 'H:i:s' ),
						'msg'  => $title,
						'type' => 'info',
					),
				),
			);
			$jobs->save_active_sync_job( $job );
			$hook = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_HOOK;
			$group = \WKODOOCONN\Includes\Background\Wkodooconn_Background_Sync::AS_GROUP;
			if ( ! function_exists( 'as_enqueue_async_action' ) || ! as_enqueue_async_action( $hook, array( 'job_id' => $job['job_id'] ), $group ) ) {
				$message = __( 'The background update could not be scheduled. Check Action Scheduler and try again.', 'webkul-data-sync-for-odoo-and-woocommerce' );
				$job['status'] = 'failed';
				$job['logs'][] = array(
					'time' => current_time( 'H:i:s' ),
					'msg'  => $message,
					'type' => 'failed',
				);
				$jobs->save_active_sync_job( $job );
				throw new \RuntimeException( $message );
			}
			return $job;
		} finally {
			$lock->release();
		}
	}

	public static function retry( array $ids ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			throw new \RuntimeException( esc_html__( 'Permission denied.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		$current = ( new \WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs() )->get_active_sync_job();
		$failed = array_column( $current['failed_items'] ?? array(), 'id' );
		if ( empty( $current['update_products'] ) || ! $ids || array_diff( $ids, $failed ) ) {
			throw new \RuntimeException( esc_html__( 'This update is no longer available to retry. Select the products again.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}
		return self::start( $ids );
	}

	public static function notice() {
		// Read-only notice routing; sync actions validate their own nonce.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! current_user_can( 'manage_woocommerce' ) || $page !== 'wkodooconn' || $tab !== 'products' ) {
			return;
		}
		$key = 'wkodooconn_product_update_error_' . get_current_user_id();
		$message = get_transient( $key );
		if ( $message ) {
			delete_transient( $key );
			\WKODOOCONN\Templates\Admin\Products\Wkodooconn_Product_Update_Notice_Template::render( $message );
		}
	}
}
