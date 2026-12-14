<?php
/** Dashboard operations, independent of the admin request lifecycle.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper\Dashboard;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Includes\Monitor\Wkodooconn_Monitor;

class Wkodooconn_Dashboard_Operations extends \WKODOOCONN\Helper\Wkodooconn_Operations_Helper {
	/**
	 * Operation: Fetch Dashboard tab data on-demand.
	 *
	 * @param array $input Unslashed operation input.
	 * @return array Operation outcome, without sending an HTTP response.
	 */
	public function get_dashboard( array $input = array() ) {
		$helper        = Wkodooconn_Helper::get_instance();
		$metrics       = Wkodooconn_Monitor::dashboard();
		$settings      = $helper->get_settings();
		$is_configured = $helper->is_configured();

		return $this->success(
			array(
				'is_configured' => $is_configured,
				'is_connected'  => $is_configured && 'connected' === ( $settings['connection_status'] ?? '' ),
				'metrics'       => $metrics,
				'settings'      => array(
					'odoo_url'          => $settings['odoo_url'] ?? '',
					'odoo_db'           => $settings['odoo_db'] ?? '',
					'odoo_username'     => $settings['odoo_username'] ?? '',
					'connection_status' => $settings['connection_status'] ?? 'untested',
				),
				'queue_status'  => $metrics['queue'],
			)
		);
	}
}
