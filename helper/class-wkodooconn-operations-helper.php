<?php
/** Shared operation outcomes and access to synchronization state.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Helper;

use WKODOOCONN\Helper\Sync\Wkodooconn_Sync_Jobs;

defined( 'ABSPATH' ) || exit;

abstract class Wkodooconn_Operations_Helper {
	/** @var Wkodooconn_Sync_Jobs|null */
	private $sync_jobs;

	/** @param Wkodooconn_Sync_Jobs|null $jobs Optional job coordinator for workers. */
	public function __construct( ?Wkodooconn_Sync_Jobs $jobs = null ) {
		$this->sync_jobs = $jobs;
	}

	/** @return Wkodooconn_Sync_Jobs */
	protected function jobs() {
		if ( null === $this->sync_jobs ) {
			$this->sync_jobs = new Wkodooconn_Sync_Jobs();
		}
		return $this->sync_jobs;
	}

	/** @param mixed $data Successful operation data. @return array */
	protected function success( $data ) {
		return array( 'success' => true, 'data' => $data );
	}

	/** @param mixed $data Failed operation data. @return array */
	protected function failure( $data ) {
		return array( 'success' => false, 'data' => $data );
	}
}
