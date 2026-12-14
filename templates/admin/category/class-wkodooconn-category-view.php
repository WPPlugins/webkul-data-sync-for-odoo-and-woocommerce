<?php
/** Category View feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Templates\Admin\Category;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;

class Wkodooconn_Category_View extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/**
	 * Render Category Tab in PHP.
	 *
	 * @return void
	 */
	public function render_category_tab() {
		$category_list_table = $this->admin->get_category_list_table();

		$category_list_table->prepare_items();

		$helper          = Wkodooconn_Helper::get_instance();
		$is_configured   = $helper->is_configured();
		$wc_categories   = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		$odoo_categories = \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Functions::get_odoo_categories_cached();
		?>
		<div class="wkodooconn-category-page-content wkodooconn-category-layout-full">
			<!-- Main Column: Category Mapping Section & Connected Categories Table -->
			<div class="wkodooconn-category-left-col">
				<!-- 1. Interactive Category Mapping Section -->
				<div class="wkodooconn-category-mapping-section" id="wkodooconn-mapping-section">
					<div class="wkodooconn-mapping-section-header">
						<div class="wkodooconn-mapping-title-group">
							<span class="dashicons dashicons-networking wkodooconn-mapping-icon" aria-hidden="true"></span>
							<div>
								<h3 class="wkodooconn-mapping-title"><?php esc_html_e( 'Category Mapping', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
								<p class="wkodooconn-mapping-desc"><?php esc_html_e( 'Link your WooCommerce product categories with corresponding Odoo categories.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
							</div>
						</div>
						<div class="wkodooconn-mapping-header-actions">
							<button type="button" id="wkodooconn-btn-map-category" class="button button-primary wkodooconn-btn-map-category">
								<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Map Category', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>
							<?php do_action( 'wkodooconn_category_actions' ); ?>
						</div>
					</div>

					<!-- Dynamic Mapping Rows Container (Appears when Map Category is clicked) -->
					<div id="wkodooconn-mapping-box" class="wkodooconn-mapping-rows-container wkodooconn-u-display-none">
						<div id="wkodooconn-mapping-rows-list" class="wkodooconn-mapping-rows-list">
							<!-- Dynamic rows inserted here -->
						</div>

						<div class="wkodooconn-mapping-rows-footer">
							<div class="wkodooconn-rows-actions-left">
								<button type="button" id="wkodooconn-btn-add-row" class="button wkodooconn-btn-add-row">
									<span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Add Another Row', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</button>
								<button type="button" id="wkodooconn-btn-save-mappings" class="button button-primary wkodooconn-btn-save-mappings">
									<span class="dashicons dashicons-saved" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Save Mappings', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</button>
							</div>
							<div class="wkodooconn-rows-hint">
								<span id="wkodooconn-mapping-count-hint"></span>
							</div>
						</div>
					</div>
				</div>

				<!-- 2. Connected Categories Table Section -->
				<div class="wkodooconn-card wkodooconn-list-table-card wkodooconn-u-padding-20px-24px wkodooconn-u-background-hex-fff wkodooconn-u-border-1px-solid-hex-e2e8f0 wkodooconn-u-border-radius-8px wkodooconn-u-box-shadow-0-1px-3px-rgba-15-23-42-0-04">
					<div class="wkodooconn-u-margin-bottom-16px">
						<h3 class="wkodooconn-u-font-size-16px wkodooconn-u-font-weight-700 wkodooconn-u-color-hex-0f172a wkodooconn-u-margin-0-0-4px"><?php esc_html_e( 'Connected Categories', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
						<p class="wkodooconn-u-font-size-13px wkodooconn-u-color-hex-64748b wkodooconn-u-margin-0"><?php esc_html_e( 'Overview of all WooCommerce product categories and their mapped Odoo counterparts.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
					</div>

					<form id="wkodooconn-category-table-form" method="get">
						<input type="hidden" name="page" value="wkodooconn" />
						<input type="hidden" name="tab" value="category" />
						<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
						<?php if ( ! empty( $_GET['status'] ) ) : ?>
							<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter or search; values are sanitized and do not authorize writes. ?>
							<input type="hidden" name="status" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['status'] ) ) ); ?>" />
						<?php endif; ?>
						<div class="wkodooconn-list-table-wrap">
							<?php
							$category_list_table->views();
							$category_list_table->search_box( esc_html__( 'Search Categories', 'webkul-data-sync-for-odoo-and-woocommerce' ), 'category-search' );
							$category_list_table->display();
							?>
						</div>
					</form>
				</div>
			</div>


		</div>

		<!-- Row Template for Mapping Addition -->
		<template id="wkodooconn-row-template">
			<div class="wkodooconn-mapping-row" data-index="__INDEX__">
				<span class="wkodooconn-row-index">#__NUM__</span>
				<div class="wkodooconn-row-field wkodooconn-field-wc">
					<select class="wkodooconn-row-select wkodooconn-select-wc">
						<option value=""><?php esc_html_e( '-- Select WooCommerce Category --', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
						<?php if ( ! empty( $wc_categories ) && ! is_wp_error( $wc_categories ) ) : ?>
							<?php foreach ( $wc_categories as $wc_term ) : ?>
								<option value="<?php echo (int) $wc_term->term_id; ?>">
									<?php echo esc_html( $wc_term->name ); ?> (<?php echo (int) $wc_term->count; ?>)
								</option>
							<?php endforeach; ?>
						<?php endif; ?>
					</select>
				</div>
				<div class="wkodooconn-row-arrow" aria-hidden="true">
					<span class="dashicons dashicons-arrow-right-alt"></span>
				</div>
				<div class="wkodooconn-row-field wkodooconn-field-odoo">
					<select class="wkodooconn-row-select wkodooconn-select-odoo">
						<option value=""><?php esc_html_e( '-- Select Odoo Category --', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
						<?php if ( ! empty( $odoo_categories ) && is_array( $odoo_categories ) ) : ?>
							<?php foreach ( $odoo_categories as $o_cat ) : ?>
								<option value="<?php echo (int) $o_cat['id']; ?>">
									<?php echo esc_html( $o_cat['name'] ); ?>
								</option>
							<?php endforeach; ?>
						<?php elseif ( ! $is_configured ) : ?>
							<option value="" disabled><?php esc_html_e( 'Odoo not connected (Configure in Connection tab)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></option>
						<?php endif; ?>
					</select>
				</div>
				<button type="button" class="wkodooconn-remove-row-btn" title="<?php esc_attr_e( 'Remove Row', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
					<span class="dashicons dashicons-trash" aria-hidden="true"></span>
				</button>
			</div>
		</template>

		<?php
		wp_localize_script(
			'wkodooconn-admin-script',
			'wkodooconn_category_mapping',
			array(
				'nonce'                   => wp_create_nonce( 'wkodooconn_admin_nonce' ),
				'ajaxUrl'                 => admin_url( 'admin-ajax.php' ),
				'selectCategoriesMessage' => __( 'Please select both a WooCommerce category and an Odoo category to save.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'saving'                  => __( 'Saving...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'savedUrl'                => admin_url( 'admin.php?page=wkodooconn&tab=category&message=saved' ),
				'saveMappings'            => __( 'Save Mappings', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			)
		);
	}
}
