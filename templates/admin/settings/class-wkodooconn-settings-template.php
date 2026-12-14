<?php
/**
 * Settings admin template class with subtabs support.
 *
 * Subtabs:
 * - General: general synchronization switches and developer logging
 * - Products: product import and export settings
 * - Orders: order import, export, and order status mapping
 * - Payments: payment gateway mapping
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Templates\Admin;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;
use WKODOOCONN\Helper\Payments\Wkodooconn_Payments_Helper;
use WKODOOCONN\Templates\Admin\Settings\Wkodooconn_Payment_Mapping_Fields;

if ( ! class_exists( 'Wkodooconn_Settings_Template' ) ) {

	/**
	 * Class Wkodooconn_Settings_Template
	 */
	class Wkodooconn_Settings_Template {

		/**
		 * Helper instance.
		 *
		 * @var Wkodooconn_Helper
		 */
		protected $helper;

		/**
		 * Plugin settings array.
		 *
		 * @var array
		 */
		protected $settings;


		/**
		 * Constructor.
		 *
		 * @param array|null $settings Optional settings array.
		 */
		public function __construct( $settings = null ) {
			$this->helper   = Wkodooconn_Helper::get_instance();
			$this->settings = is_array( $settings ) ? $settings : $this->helper->get_settings();
		}

		/**
		 * Static render entry point.
		 *
		 * @return void
		 */
		public static function render() {
			$instance = new self();
			$instance->display();
		}

		/**
		 * Main render dispatcher.
		 *
		 * @return void
		 */
		public function display() {
			$subtabs = $this->get_subtabs();

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$current_subtab = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : 'general';
			if ( ! array_key_exists( $current_subtab, $subtabs ) ) {
				$current_subtab = 'general';
			}

			// Process fallback standard POST submission if submitted without JS.
			$this->process_post_save( $current_subtab );

			?>
			<div class="wkodooconn-tab-pane wkodooconn-tab-settings wkodooconn-u-display-flex wkodooconn-u-flex-direction-column wkodooconn-u-gap-20px">

				<!-- Subtabs Navigation -->
				<?php $this->render_subtabs( $current_subtab, $subtabs ); ?>

				<!-- Dismissible Settings Alert Box -->
				<div id="wkodooconn-settings-alert" class="notice notice-success is-dismissible wkodooconn-u-display-none wkodooconn-u-margin-0-0-10px-0">
					<p id="wkodooconn-settings-alert-msg"></p>
				</div>

				<!-- Subtab Content Pane -->
				<div class="wkodooconn-subtab-content">
					<?php
					switch ( $current_subtab ) {
						case 'products':
							$this->render_products_subtab();
							$this->render_product_status_mapping();
							break;
						case 'orders':
							$this->render_orders_subtab();
							break;
						case 'payments':
							$this->render_payments_subtab();
							break;
						case 'general':
							$this->render_general_subtab();
							break;
						default:
							do_action( 'wkodooconn_render_settings_subtab', $current_subtab, $this->settings );
							break;
					}
					?>
				</div>

			</div>

			<?php $this->localize_script_data( $current_subtab ); ?>
			<?php
		}

		/**
		 * Get registered settings subtabs.
		 *
		 * @return array
		 */
		protected function get_subtabs() {
			return apply_filters(
				'wkodooconn_settings_subtabs',
				array(
					'general'        => array(
						'label' => esc_html__( 'General', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'pro'   => false,
					),
					'products'       => array(
						'label' => esc_html__( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'pro'   => false,
					),
					'orders'         => array(
						'label' => esc_html__( 'Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'pro'   => false,
					),
					'payments'       => array(
						'label' => esc_html__( 'Payments', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'pro'   => false,
					),
				)
			);
		}

		/**
		 * Render subtabs navigation bar.
		 *
		 * @param string $current_subtab Current active subtab key.
		 * @param array  $subtabs        List of registered subtabs.
		 * @return void
		 */
		protected function render_subtabs( $current_subtab, $subtabs ) {
			?>
			<div class="wkodooconn-subtabs-wrap">
				<ul class="subsubsub">
					<?php
					$total = count( $subtabs );
					$i     = 0;
					foreach ( $subtabs as $id => $data ) :
						$i++;
						$is_active = $current_subtab === $id;
						$url       = admin_url( 'admin.php?page=wkodooconn&tab=settings&subtab=' . $id );
						?>
						<li>
							<a href="<?php echo esc_url( $url ); ?>" class="<?php echo $is_active ? 'current' : ''; ?>" aria-current="<?php echo $is_active ? 'page' : 'false'; ?>">
								<span><?php echo esc_html( $data['label'] ); ?></span>
							</a>
							<?php if ( $i < $total ) : ?>
								<span aria-hidden="true">|</span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<?php
		}

		/**
		 * Display the result of a fallback settings submission.
		 *
		 * @param string $subtab Current active subtab.
		 * @return void
		 */
		protected function process_post_save( $subtab ) {
			$result = \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Functions::get_instance()->save_settings_post( $subtab );
			if ( null === $result ) {
				return;
			}
			if ( $result['success'] ) {
				$this->settings = $result['data']['settings'];
			}
			?>
			<div class="notice notice-<?php echo $result['success'] ? 'success' : 'error'; ?> is-dismissible wkodooconn-u-margin-bottom-20px">
				<p><?php echo esc_html( $result['data']['message'] ); ?></p>
			</div>
			<?php
		}

		/**
		 * Render General Subtab.
		 *
		 * @return void
		 */
		protected function render_general_subtab() {
			$settings      = $this->settings;
			$debug_log     = ! empty( $settings['debug_log'] ) && 'yes' === $settings['debug_log'];
			$logs_url      = admin_url( 'admin.php?page=wc-status&tab=logs' );
			$scheduler_url = admin_url( 'admin.php?page=action-scheduler&s=odoo-connector' );
			?>
			<!-- General Subtab Header Card -->
			<div class="wkodooconn-products-header-card">
				<div class="wkodooconn-header-info">
					<h2>
						<span class="dashicons dashicons-admin-settings" aria-hidden="true"></span>
						<span><?php esc_html_e( 'General Connector Settings', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</h2>
					<p><?php esc_html_e( 'Configure background queue preferences and developer debugging.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
				</div>
			</div>

			<form id="wkodooconn-settings-form" method="post" class="wkodooconn-u-display-flex wkodooconn-u-flex-direction-column wkodooconn-u-gap-20px">
				<?php wp_nonce_field( 'wkodooconn_save_settings_action', 'wkodooconn_save_settings_nonce' ); ?>
				<input type="hidden" name="subtab" value="general" />

				<!-- Logging & System Preferences Card -->
				<div class="wkodooconn-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Logging & Background Queue', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Configure developer logging and monitor background queue schedules.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<table class="form-table wkodooconn-u-margin-top-10px" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php esc_html_e( 'Verbose Debug Logging', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="debug_log" value="yes" <?php checked( $debug_log ); ?> />
										<?php esc_html_e( 'Log detailed JSON-RPC requests, XML payloads, and background queue events to WooCommerce Status Logs.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
									<p class="description wkodooconn-u-margin-top-6px">
										<a href="<?php echo esc_url( $logs_url ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( 'View WooCommerce Status Logs', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> &rarr;
										</a>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Action Scheduler Queue', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<p class="wkodooconn-u-margin-0">
										<?php esc_html_e( 'Odoo background synchronization tasks are managed through WooCommerce Action Scheduler.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</p>
									<p class="description wkodooconn-u-margin-top-6px">
										<a href="<?php echo esc_url( $scheduler_url ); ?>" target="_blank" rel="noopener noreferrer">
											<?php esc_html_e( 'Manage Scheduled Connector Actions', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> &rarr;
										</a>
									</p>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Save Action Button -->
				<div class="wkodooconn-form-actions">
					<button type="submit" id="wkodooconn-btn-save-settings" class="button button-primary wkodooconn-btn-primary">
						<span class="dashicons dashicons-saved" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Save Settings', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</button>
				</div>
			</form>
			<?php
		}

		/**
		 * Render Products Subtab.
		 *
		 * @return void
		 */
		protected function render_products_subtab() {
			$settings        = $this->settings;
			$export_sku      = ( $settings['product_export_sku'] ?? 'yes' ) === 'yes';
			$export_desc     = ( $settings['product_export_desc'] ?? 'yes' ) === 'yes';
			$export_images   = ( $settings['product_export_images'] ?? 'yes' ) === 'yes';
			$export_weight   = ( $settings['product_export_weight'] ?? 'yes' ) === 'yes';
			$default_status  = $settings['product_import_default_status'] ?? 'publish';
			$import_weight   = ( $settings['product_import_weight'] ?? 'yes' ) === 'yes';
			$update_existing = ( $settings['product_import_update_existing'] ?? 'yes' ) === 'yes';

			// Attributes to update on match.
			$update_title  = ( $settings['product_import_update_title'] ?? 'yes' ) === 'yes';
			$update_price  = ( $settings['product_import_update_price'] ?? 'yes' ) === 'yes';
			$update_stock  = ( $settings['product_import_update_stock'] ?? 'yes' ) === 'yes';
			$update_desc   = ( $settings['product_import_update_desc'] ?? 'yes' ) === 'yes';
			$update_sku    = ( $settings['product_import_update_sku'] ?? 'yes' ) === 'yes';
			$update_weight = ( $settings['product_import_update_weight'] ?? 'yes' ) === 'yes';

			?>
			<!-- Products Subtab Header Card -->
			<div class="wkodooconn-products-header-card">
				<div class="wkodooconn-header-info">
					<h2>
						<span class="dashicons dashicons-products" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Product Synchronization Settings', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</h2>
					<p><?php esc_html_e( 'Configure product export options, import defaults, and attributes updated during synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
				</div>
			</div>

			<form id="wkodooconn-settings-form" method="post" class="wkodooconn-u-display-flex wkodooconn-u-flex-direction-column wkodooconn-u-gap-20px">
				<?php wp_nonce_field( 'wkodooconn_save_settings_action', 'wkodooconn_save_settings_nonce' ); ?>
				<input type="hidden" name="subtab" value="products" />

				<!-- Product Export Settings Card -->
				<div class="wkodooconn-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Product Export Settings (WooCommerce → Odoo)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Select which product attributes and real-time triggers are exported to Odoo ERP.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<table class="form-table wkodooconn-u-margin-top-10px" role="presentation">
						<tbody>

							<tr>
								<th scope="row"><?php esc_html_e( 'Export SKU as Default Code', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="product_export_sku" value="yes" <?php checked( $export_sku ); ?> />
										<?php esc_html_e( 'Synchronize WooCommerce SKU to Odoo product default_code for inventory barcode matching.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Export Product Description', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="product_export_desc" value="yes" <?php checked( $export_desc ); ?> />
										<?php esc_html_e( 'Export short and full product descriptions to Odoo sales and internal description fields.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Export Product Images', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="product_export_images" value="yes" <?php checked( $export_images ); ?> />
										<?php esc_html_e( 'Synchronize WooCommerce featured image and media gallery attachments to Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Export Weight & Dimensions', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="product_export_weight" value="yes" <?php checked( $export_weight ); ?> />
										<?php esc_html_e( 'Synchronize physical weight, length, width, and height for delivery order calculation.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Product Import Settings Card -->
				<div class="wkodooconn-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Product Import Settings (Odoo → WooCommerce)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Define default post status and specify which attributes to update on existing products.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<table class="form-table wkodooconn-u-margin-top-10px" role="presentation">
						<tbody>
							<tr>
								<th scope="row">
									<label for="product_import_default_status"><?php esc_html_e( 'Default Status for Imported Products', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></label>
								</th>
								<td>
									<select name="product_import_default_status" id="product_import_default_status" class="regular-text">
										<option value="publish" <?php selected( $default_status, 'publish' ); ?>><?php esc_html_e( 'Published (Visible in Store)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
										<option value="draft" <?php selected( $default_status, 'draft' ); ?>><?php esc_html_e( 'Draft (Hidden until reviewed)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
										<option value="pending" <?php selected( $default_status, 'pending' ); ?>><?php esc_html_e( 'Pending Review', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
										<option value="private" <?php selected( $default_status, 'private' ); ?>><?php esc_html_e( 'Private', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
									</select>
									<p class="description"><?php esc_html_e( 'Initial post status assigned to products newly created from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Import Weight & Dimensions', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="product_import_weight" value="yes" <?php checked( $import_weight ); ?> />
										<?php esc_html_e( 'Synchronize physical weight and dimensions from Odoo to WooCommerce products.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Update Existing Products', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="product_import_update_existing" value="yes" <?php checked( $update_existing ); ?> />
										<?php esc_html_e( 'Update existing WooCommerce products when matched by SKU or Odoo ID.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Attributes to Update on Match', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<fieldset class="wkodooconn-u-display-flex wkodooconn-u-flex-direction-column wkodooconn-u-gap-8px">
										<legend class="screen-reader-text"><?php esc_html_e( 'Attributes to Update on Match', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></legend>
										<label>
											<input type="checkbox" name="product_import_update_title" value="yes" <?php checked( $update_title ); ?> />
											<?php esc_html_e( 'Product Title / Name', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
										</label>
										<label>
											<input type="checkbox" name="product_import_update_price" value="yes" <?php checked( $update_price ); ?> />
											<?php esc_html_e( 'Product Regular Price & Sale Price', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
										</label>
										<label>
											<input type="checkbox" name="product_import_update_stock" value="yes" <?php checked( $update_stock ); ?> />
											<?php esc_html_e( 'Stock Quantity', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
										</label>
										<label>
											<input type="checkbox" name="product_import_update_desc" value="yes" <?php checked( $update_desc ); ?> />
											<?php esc_html_e( 'Product Short & Full Description', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
										</label>
										<label>
											<input type="checkbox" name="product_import_update_sku" value="yes" <?php checked( $update_sku ); ?> />
											<?php esc_html_e( 'Product SKU / Default Code', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
										</label>
										<label>
											<input type="checkbox" name="product_import_update_weight" value="yes" <?php checked( $update_weight ); ?> />
											<?php esc_html_e( 'Weight & Dimensions', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
										</label>
									</fieldset>
									<p class="description wkodooconn-u-margin-top-6px">
										<?php esc_html_e( 'Choose which product fields are updated when an existing WooCommerce product matches an imported Odoo record.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</p>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Save Action Button -->
				<div class="wkodooconn-form-actions">
					<button type="submit" id="wkodooconn-btn-save-settings" class="button button-primary wkodooconn-btn-primary">
						<span class="dashicons dashicons-saved" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Save Product Settings', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</button>
				</div>
			</form>
			<?php
		}

		/** Render product status mapping supplied by an extension. */
		protected function render_product_status_mapping() {
			do_action( 'wkodooconn_product_status_mapping_settings' );
		}

		/**
		 * Render Orders Subtab.
		 *
		 * @return void
		 */
		protected function render_orders_subtab() {
			$settings       = $this->settings;
			$export_notes   = ( $settings['order_export_notes'] ?? 'yes' ) === 'yes';
			$default_status = $settings['order_import_default_status'] ?? 'processing';

			// Order status mapping (WC <-> Odoo bi-directional).
			$export_mapping = get_option(
				'wkodooconn_order_status_mapping',
				array(
					'pending'    => 'draft',
					'processing' => 'sale',
					'on-hold'    => 'draft',
					'completed'  => 'done',
					'cancelled'  => 'cancel',
					'refunded'   => 'cancel',
					'failed'     => 'cancel',
				)
			);

			$wc_order_statuses = wc_get_order_statuses();

			$odoo_states = array(
				'draft'  => esc_html__( 'Quotation (draft)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'sent'   => esc_html__( 'Quotation Sent (sent)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'sale'   => esc_html__( 'Sales Order (sale)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'done'   => esc_html__( 'Locked / Done (done)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'cancel' => esc_html__( 'Cancelled (cancel)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			);
			?>
			<!-- Orders Subtab Header Card -->
			<div class="wkodooconn-products-header-card">
				<div class="wkodooconn-header-info">
					<h2>
						<span class="dashicons dashicons-cart" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Order Synchronization & Status Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</h2>
					<p><?php esc_html_e( 'Configure order export behavior, import defaults, and bidirectional order status mapping.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
				</div>
			</div>

			<form id="wkodooconn-settings-form" method="post" class="wkodooconn-u-display-flex wkodooconn-u-flex-direction-column wkodooconn-u-gap-20px">
				<?php wp_nonce_field( 'wkodooconn_save_settings_action', 'wkodooconn_save_settings_nonce' ); ?>
				<input type="hidden" name="subtab" value="orders" />

				<!-- Order Export Settings Card -->
				<div class="wkodooconn-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Order Export Settings (WooCommerce → Odoo)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Configure order export preferences and customer note synchronization.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<table class="form-table wkodooconn-u-margin-top-10px" role="presentation">
						<tbody>


							<tr>
								<th scope="row"><label for="wkodooconn-order-pricelist"><?php esc_html_e( 'Odoo Pricelist', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></label></th>
								<td><select id="wkodooconn-order-pricelist" name="order_export_pricelist_id">
									<option value="0"><?php esc_html_e( 'Automatic (one matching currency)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
									<?php $pricelists = \WKODOOCONN\Helper\Orders\Wkodooconn_Orders_Helper::pricelists(); ?>
									<?php foreach ( $pricelists as $pricelist ) : ?>
										<option value="<?php echo esc_attr( $pricelist['id'] ); ?>" <?php selected( (int) ( $settings['order_export_pricelist_id'] ?? 0 ), (int) $pricelist['id'] ); ?>><?php echo esc_html( $pricelist['name'] . ' (' . ( $pricelist['currency_id'][1] ?? '' ) . ')' ); ?></option>
									<?php endforeach; ?>
									<?php if ( ! empty( $settings['order_export_pricelist_id'] ) && ! in_array( (int) $settings['order_export_pricelist_id'], array_map( 'intval', array_column( $pricelists, 'id' ) ), true ) ) : ?>
										<option selected value="<?php echo esc_attr( $settings['order_export_pricelist_id'] ); ?>"><?php echo esc_html( sprintf( /* translators: %d: Previously saved Odoo pricelist ID. */ __( 'Saved pricelist #%d (currently unavailable)', 'webkul-data-sync-for-odoo-and-woocommerce' ), $settings['order_export_pricelist_id'] ) ); ?></option>
									<?php endif; ?>
								</select><p class="description"><?php esc_html_e( 'Lists are cached for 10 minutes. The selected pricelist must use the order currency.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p></td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Export Customer Notes', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="order_export_notes" value="yes" <?php checked( $export_notes ); ?> />
										<?php esc_html_e( 'Synchronize the customer checkout note to the Odoo sale order note.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</label>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Order Import Settings Card -->
				<div class="wkodooconn-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Order Import Settings (Odoo → WooCommerce)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Define default order status and customer provisioning rules for imported orders.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<table class="form-table wkodooconn-u-margin-top-10px" role="presentation">
						<tbody>
							<tr>
								<th scope="row">
									<label for="order_import_default_status"><?php esc_html_e( 'Default Status for Imported Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></label>
								</th>
								<td>
									<select name="order_import_default_status" id="order_import_default_status" class="regular-text">
										<?php foreach ( $wc_order_statuses as $stat_slug => $stat_label ) : ?>
											<?php $clean_slug = str_replace( 'wc-', '', $stat_slug ); ?>
											<option value="<?php echo esc_attr( $clean_slug ); ?>" <?php selected( $default_status, $clean_slug ); ?>>
												<?php echo esc_html( $stat_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
									<p class="description"><?php esc_html_e( 'Initial WooCommerce order status applied when importing orders from Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
								</td>
							</tr>

						</tbody>
					</table>
				</div>

				<!-- Order Status Mapping (WooCommerce ⇄ Odoo) Card -->
				<div class="wkodooconn-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Order Status Mapping (WooCommerce ⇄ Odoo)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Map WooCommerce order statuses to corresponding Odoo Sale Order states. This mapping is applied bi-directionally for both order export and import.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<div class="wkodooconn-u-margin-top-15px wkodooconn-u-overflow-x-auto">
						<table class="wp-list-table widefat fixed striped wkodooconn-u-border-1px-solid-hex-e2e8f0 wkodooconn-u-border-radius-6px">
							<thead>
								<tr>
									<th class="wkodooconn-u-width-220px"><?php esc_html_e( 'WooCommerce Order Status', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
									<th class="wkodooconn-u-width-280px"><?php esc_html_e( 'Mapped Odoo Sale Order State', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Recommended Mapping Behavior', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $wc_order_statuses as $wc_key => $wc_label ) : ?>
									<?php
									$clean_key  = str_replace( 'wc-', '', $wc_key );
									$mapped_val = $export_mapping[ $clean_key ] ?? 'draft';
									?>
									<tr>
										<td>
											<strong><?php echo esc_html( $wc_label ); ?></strong>
											<div class="wkodooconn-u-font-size-11px wkodooconn-u-color-hex-64748b"><code><?php echo esc_html( $clean_key ); ?></code></div>
										</td>
										<td>
											<select name="order_status_mapping[<?php echo esc_attr( $clean_key ); ?>]" class="wkodooconn-u-width-100pct wkodooconn-u-max-width-260px">
												<?php foreach ( $odoo_states as $ostate_key => $ostate_label ) : ?>
													<option value="<?php echo esc_attr( $ostate_key ); ?>" <?php selected( $mapped_val, $ostate_key ); ?>>
														<?php echo esc_html( $ostate_label ); ?>
													</option>
												<?php endforeach; ?>
											</select>
										</td>
										<td class="wkodooconn-u-color-hex-64748b wkodooconn-u-font-size-13px">
											<?php
											if ( 'processing' === $clean_key ) {
												esc_html_e( 'Sales Order (sale) is recommended so inventory reservations trigger in Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' );
											} elseif ( 'completed' === $clean_key ) {
												esc_html_e( 'Locked / Done (done) confirms order fulfillment and invoice settlement.', 'webkul-data-sync-for-odoo-and-woocommerce' );
											} elseif ( 'cancelled' === $clean_key || 'refunded' === $clean_key || 'failed' === $clean_key ) {
												esc_html_e( 'Cancelled (cancel) releases stock holds and prevents order dispatch.', 'webkul-data-sync-for-odoo-and-woocommerce' );
											} else {
												esc_html_e( 'Quotation (draft) allows review prior to confirming the sale order.', 'webkul-data-sync-for-odoo-and-woocommerce' );
											}
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>

				<!-- Save Action Button -->
				<div class="wkodooconn-form-actions">
					<button type="submit" id="wkodooconn-btn-save-settings" class="button button-primary wkodooconn-btn-primary">
						<span class="dashicons dashicons-saved" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Save Order Settings', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</button>
				</div>
			</form>
			<?php
		}

		/**
		 * Render Payments Subtab.
		 *
		 * @return void
		 */
		protected function render_payments_subtab() {
			$gateways = array();
			if ( function_exists( 'WC' ) ) {
				$gateways = WC()->payment_gateways()->payment_gateways();
			}

			$mapping = Wkodooconn_Payments_Helper::get_mapping();
			$providers = Wkodooconn_Payments_Helper::get_providers();
			?>
			<!-- Payments Subtab Header Card -->
			<div class="wkodooconn-products-header-card">
				<div class="wkodooconn-header-info">
					<h2>
						<span class="dashicons dashicons-money-alt" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Payment Methods Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</h2>
					<p><?php esc_html_e( 'Map WooCommerce gateways to the payment providers configured for your Odoo eCommerce website.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
				</div>
			</div>

			<form id="wkodooconn-settings-form" method="post" class="wkodooconn-u-display-flex wkodooconn-u-flex-direction-column wkodooconn-u-gap-20px">
				<?php wp_nonce_field( 'wkodooconn_save_settings_action', 'wkodooconn_save_settings_nonce' ); ?>
				<input type="hidden" name="subtab" value="payments" />

				<div class="wkodooconn-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'WooCommerce Gateways to Odoo eCommerce Payments', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Select an enabled Odoo payment provider for each WooCommerce gateway. Test providers are marked.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<div class="wkodooconn-u-margin-top-15px wkodooconn-u-overflow-x-auto">
						<table class="wp-list-table widefat fixed striped wkodooconn-u-border-1px-solid-hex-e2e8f0 wkodooconn-u-border-radius-6px">
							<thead>
								<tr>
									<th class="wkodooconn-u-width-100px"><?php esc_html_e( 'Status', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
									<th class="wkodooconn-u-width-220px"><?php esc_html_e( 'WooCommerce Gateway', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
									<th class="wkodooconn-u-width-180px"><?php esc_html_e( 'Gateway ID', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
									<th><?php esc_html_e( 'Odoo eCommerce Payment', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( ! empty( $gateways ) ) : ?>
									<?php foreach ( $gateways as $gateway_id => $gateway ) : ?>
										<?php $is_enabled = 'yes' === $gateway->enabled; ?>
										<tr>
											<td>
												<?php if ( $is_enabled ) : ?>
													<span class="wkodooconn-sync-badge wkodooconn-sync-badge--completed"><?php esc_html_e( 'Active', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
												<?php else : ?>
													<span class="wkodooconn-sync-badge wkodooconn-sync-badge--pending wkodooconn-u-color-hex-64748b wkodooconn-u-background-hex-f1f5f9 wkodooconn-u-border-color-hex-cbd5e1"><?php esc_html_e( 'Disabled', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
												<?php endif; ?>
											</td>
											<td>
												<strong><?php echo esc_html( $gateway->get_title() ?: $gateway_id ); ?></strong>
											</td>
											<td>
												<code><?php echo esc_html( $gateway_id ); ?></code>
											</td>
											<td>
												<?php Wkodooconn_Payment_Mapping_Fields::render_select( $gateway_id, $mapping[ $gateway_id ] ?? '', $providers ); ?>
											</td>
										</tr>
									<?php endforeach; ?>
								<?php else : ?>
									<tr>
										<td colspan="4" class="wkodooconn-u-text-align-center wkodooconn-u-color-hex-64748b wkodooconn-u-padding-24px">
											<?php esc_html_e( 'No WooCommerce payment gateways registered.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
										</td>
									</tr>
								<?php endif; ?>
							</tbody>
						</table>
					</div>

					<?php Wkodooconn_Payment_Mapping_Fields::render_notice( $providers ); ?>
				</div>

				<!-- Save Action Button -->
				<div class="wkodooconn-form-actions">
					<button type="submit" <?php disabled( is_wp_error( $providers ) ); ?> id="wkodooconn-btn-save-settings" class="button button-primary wkodooconn-btn-primary">
						<span class="dashicons dashicons-saved" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Save Payment Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
					</button>
				</div>
			</form>
			<?php
		}

		/**
		 * Supply page configuration for the bundled AJAX save handler.
		 *
		 * @param string $current_subtab Current active subtab.
		 * @return void
		 */
		protected function localize_script_data( $current_subtab ) {
			$nonce    = wp_create_nonce( 'wkodooconn_admin_nonce' );
			$ajax_url = admin_url( 'admin-ajax.php' );
			wp_localize_script(
				'wkodooconn-admin-script',
				'wkodooconn_settings',
				array(
					'nonce'                     => $nonce,
					'ajaxUrl'                   => $ajax_url,
					'subtab'                    => $current_subtab,
					'saving'                    => __( 'Saving...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'saveSettings'              => __( 'Save Settings', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'settingsSavedSuccessfully' => __( 'Settings saved successfully!', 'webkul-data-sync-for-odoo-and-woocommerce' ),
					'failedToSaveSettings'      => __( 'Failed to save settings.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				)
			);
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Templates\Admin\Wkodooconn_Settings' ) ) {
		class_alias( Wkodooconn_Settings_Template::class, 'WKODOOCONN\Templates\Admin\Wkodooconn_Settings' );
	}
}
