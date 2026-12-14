<?php
/** Connection View feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Templates\Admin\Connection;

defined( 'ABSPATH' ) || exit;

use WKODOOCONN\Helper\Wkodooconn_Helper;

class Wkodooconn_Connection_View extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/**
	 * Render Connection Tab in PHP.
	 *
	 * @return void
	 */
	public function render_connection_tab() {
		$helper        = Wkodooconn_Helper::get_instance();
		$is_connected  = $helper->is_configured();
		$settings      = $helper->get_settings();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
		$is_editing    = ! $is_connected || isset( $_GET['edit'] );
		$odoo_url      = ! empty( $settings['odoo_url'] ) ? $settings['odoo_url'] : '';
		$odoo_db       = ! empty( $settings['odoo_db'] ) ? $settings['odoo_db'] : '';
		$odoo_username = ! empty( $settings['odoo_username'] ) ? $settings['odoo_username'] : '';
		$odoo_password = $settings['odoo_password'] ?? '';
		$masked_pwd    = '' !== $odoo_password ? str_repeat( '•', 16 ) : esc_html__( '(Not set)', 'webkul-data-sync-for-odoo-and-woocommerce' );
		$nonce         = wp_create_nonce( 'wkodooconn_admin_nonce' );
		$ajax_url      = admin_url( 'admin-ajax.php' );
		?>
		<div class="wkodooconn-tab-pane wkodooconn-tab-connection">
			<!-- Dismissible Connection Alert Box -->
			<div id="wkodooconn-conn-alert" class="notice notice-success is-dismissible wkodooconn-u-display-none wkodooconn-u-margin-0-0-20px-0">
				<p id="wkodooconn-conn-alert-msg"></p>
			</div>

			<?php if ( $is_connected && ! $is_editing ) : ?>
				<!-- Connected Overview Card -->
				<div class="wkodooconn-card wkodooconn-connected-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Odoo ERP Connected Instance', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Your WooCommerce store is linked with your remote Odoo ERP system.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
						<span class="wkodooconn-status-badge wkodooconn-status-badge--connected">
							<span class="wkodooconn-status-badge__dot">●</span>
							<span><?php esc_html_e( 'Connected', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
						</span>
					</div>

					<div class="wkodooconn-info-grid">
						<div class="wkodooconn-info-item">
							<span class="wkodooconn-info-label"><?php esc_html_e( 'Odoo Server URL', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							<div class="wkodooconn-info-value">
								<code><?php echo esc_html( $odoo_url ); ?></code>
								<?php if ( ! empty( $odoo_url ) ) : ?>
									<a href="<?php echo esc_url( $odoo_url ); ?>" target="_blank" rel="noopener noreferrer" class="wkodooconn-external-link" title="<?php esc_attr_e( 'Open Odoo URL', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
										<span class="dashicons dashicons-external wkodooconn-u-font-size-14px wkodooconn-u-line-height-1-2"></span>
									</a>
								<?php endif; ?>
							</div>
						</div>

						<div class="wkodooconn-info-item">
							<span class="wkodooconn-info-label"><?php esc_html_e( 'Database Name', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							<div class="wkodooconn-info-value">
								<code><?php echo esc_html( $odoo_db ); ?></code>
							</div>
						</div>

						<div class="wkodooconn-info-item">
							<span class="wkodooconn-info-label"><?php esc_html_e( 'User Login / Email', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							<div class="wkodooconn-info-value">
								<code><?php echo esc_html( $odoo_username ); ?></code>
							</div>
						</div>

						<div class="wkodooconn-info-item">
							<span class="wkodooconn-info-label"><?php esc_html_e( 'Password / API Key', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							<div class="wkodooconn-info-value wkodooconn-key-field-wrap">
								<code class="wkodooconn-key-code" id="wkodooconn-info-key-code" data-raw="<?php echo esc_attr( $odoo_password ); ?>" data-masked="<?php echo esc_attr( $masked_pwd ); ?>"><?php echo esc_html( $masked_pwd ); ?></code>
								<button type="button" id="wkodooconn-toggle-info-password" class="wkodooconn-btn-eye-toggle" title="<?php esc_attr_e( 'Show / Hide', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>" aria-label="<?php esc_attr_e( 'Show / Hide', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>">
									<span class="dashicons dashicons-visibility"></span>
								</button>
							</div>
						</div>

						<div class="wkodooconn-info-item">
							<span class="wkodooconn-info-label"><?php esc_html_e( 'Integration Protocol', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							<div class="wkodooconn-info-value">
								<span><?php esc_html_e( 'Stateless JSON-RPC (/jsonrpc)', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</div>
						</div>

						<div class="wkodooconn-info-item">
							<span class="wkodooconn-info-label"><?php esc_html_e( 'Health Status', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							<div class="wkodooconn-info-value">
								<span class="wkodooconn-status-badge wkodooconn-status-badge--connected">
									<span class="wkodooconn-status-badge__dot">●</span>
									<span><?php esc_html_e( 'Active & Verified', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</span>
							</div>
						</div>
					</div>

					<div class="wkodooconn-connected-actions">
						<div class="wkodooconn-actions-left">
							<button type="button" id="wkodooconn-btn-test-conn" class="button wkodooconn-btn-secondary">
								<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Test Connection', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=connection&edit=1' ) ); ?>" class="button wkodooconn-btn-secondary">
								<span class="dashicons dashicons-edit" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Edit Credentials', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</a>
						</div>
						<div class="wkodooconn-actions-right">
							<button type="button" id="wkodooconn-btn-delete-conn" class="button wkodooconn-btn-danger">
								<span class="dashicons dashicons-trash" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Delete Connection', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>
						</div>
					</div>
				</div>
			<?php else : ?>
				<!-- Edit / Setup Connection Form Card -->
				<div class="wkodooconn-card wkodooconn-form-card">
					<div class="wkodooconn-card__header-with-action">
						<div>
							<h3 class="wkodooconn-card__title"><?php esc_html_e( 'Configure Odoo ERP Connection', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></h3>
							<p class="wkodooconn-card__subtitle"><?php esc_html_e( 'Enter your Odoo server credentials to link your WooCommerce store.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></p>
						</div>
					</div>

					<form id="wkodooconn-conn-form" method="post" class="wkodooconn-u-margin-top-20px">
						<div class="wkodooconn-form-grid">
							<!-- Odoo URL -->
							<div class="wkodooconn-form-row">
								<div class="components-base-control">
									<label for="odoo_url" class="components-base-control__label">
										<?php esc_html_e( 'Odoo Server URL', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> <span class="wkodooconn-u-color-hex-dc2626">*</span>
									</label>
									<input
										type="url"
										id="odoo_url"
										name="odoo_url"
										class="components-text-control__input"
										value="<?php echo esc_attr( $odoo_url ); ?>"
										placeholder="https://your-instance.odoo.com"
										required
									/>
									<div class="components-base-control__help">
										<?php esc_html_e( 'Full domain or IP address of your Odoo ERP server with https:// or http://.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</div>
								</div>
							</div>

							<!-- Database Name -->
							<div class="wkodooconn-form-row">
								<div class="components-base-control">
									<label for="odoo_db" class="components-base-control__label">
										<?php esc_html_e( 'Database Name', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> <span class="wkodooconn-u-color-hex-dc2626">*</span>
									</label>
									<input
										type="text"
										id="odoo_db"
										name="odoo_db"
										class="components-text-control__input"
										value="<?php echo esc_attr( $odoo_db ); ?>"
										placeholder="production"
										required
									/>
									<div class="components-base-control__help">
										<?php esc_html_e( 'Name of your target Odoo PostgreSQL database instance.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</div>
								</div>
							</div>

							<!-- Username -->
							<div class="wkodooconn-form-row">
								<div class="components-base-control">
									<label for="odoo_username" class="components-base-control__label">
										<?php esc_html_e( 'User Login / Email', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> <span class="wkodooconn-u-color-hex-dc2626">*</span>
									</label>
									<input
										type="text"
										id="odoo_username"
										name="odoo_username"
										class="components-text-control__input"
										value="<?php echo esc_attr( $odoo_username ); ?>"
										placeholder="admin@example.com"
										required
									/>
									<div class="components-base-control__help">
										<?php esc_html_e( 'Email address or username with API access to Odoo.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</div>
								</div>
							</div>

							<!-- Password / API Key with Show/Hide Eye Toggle -->
							<div class="wkodooconn-form-row">
								<div class="components-base-control">
									<label for="odoo_password" class="components-base-control__label">
										<?php esc_html_e( 'Password / API Key', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?> <span class="wkodooconn-u-color-hex-dc2626">*</span>
									</label>
									<div class="wkodooconn-form-password-input-wrap">
										<input
											type="password"
											id="odoo_password"
											name="odoo_password"
											class="components-text-control__input"
											value="<?php echo esc_attr( $odoo_password ); ?>"
											placeholder="<?php esc_attr_e( 'Enter password or API key', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>"
											required
										/>
										<button
											type="button"
											id="wkodooconn-toggle-form-password"
											class="wkodooconn-btn-eye-toggle-input"
											title="<?php esc_attr_e( 'Show / Hide', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>"
											aria-label="<?php esc_attr_e( 'Show / Hide', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>"
										>
											<span class="dashicons dashicons-visibility"></span>
										</button>
									</div>
									<div class="components-base-control__help">
										<?php esc_html_e( 'User password or Odoo 14+ generated API key.', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?>
									</div>
								</div>
							</div>
						</div>

						<div class="wkodooconn-form-actions">
							<button type="button" id="wkodooconn-btn-test-conn" class="button wkodooconn-btn-secondary">
								<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Test Connection', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>
							<button type="submit" id="wkodooconn-btn-save-conn" class="button button-primary wkodooconn-btn-primary">
								<span class="dashicons dashicons-saved" aria-hidden="true"></span>
								<span><?php esc_html_e( 'Save Connection', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
							</button>
							<?php if ( $is_connected ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=wkodooconn&tab=connection' ) ); ?>" class="button wkodooconn-btn-secondary">
									<span><?php esc_html_e( 'Cancel', 'webkul-data-sync-for-odoo-and-woocommerce' ); ?></span>
								</a>
							<?php endif; ?>
						</div>
					</form>
				</div>
			<?php endif; ?>
		</div>

		<?php
		wp_localize_script(
			'wkodooconn-admin-script',
			'wkodooconn_connection',
			array(
				'nonce'                    => $nonce,
				'ajaxUrl'                  => $ajax_url,
				'notSet'                   => __( '(Not set)', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'odooUrl'                  => $odoo_url,
				'odooDb'                   => $odoo_db,
				'odooUsername'             => $odoo_username,
				'odooPassword'             => $odoo_password,
				'requiredFieldsMessage'    => __( 'Please fill in all connection fields before testing.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'testing'                  => __( 'Testing...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'connectionSuccessMessage' => __( 'Connection established successfully with Odoo ERP!', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'connectionErrorMessage'   => __( 'Connection failed. Please check credentials.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'saving'                   => __( 'Saving...', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'connectedUrl'             => admin_url( 'admin.php?page=wkodooconn&tab=connection&message=connected' ),
				'saveConnection'           => __( 'Save Connection', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'failedToSaveConnection'   => __( 'Failed to save connection.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'confirmDeleteMessage'     => __( 'Are you sure you want to delete the active Odoo connection credentials?', 'webkul-data-sync-for-odoo-and-woocommerce' ),
				'deletedUrl'               => admin_url( 'admin.php?page=wkodooconn&tab=connection&message=deleted' ),
				'failedToDeleteConnection' => __( 'Failed to delete connection.', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			)
		);
	}
}
