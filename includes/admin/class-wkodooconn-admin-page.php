<?php
/** Admin Page feature implementation.
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */
namespace WKODOOCONN\Includes\Admin;

defined( 'ABSPATH' ) || exit;


class Wkodooconn_Admin_Page extends \WKODOOCONN\Includes\Admin\Wkodooconn_Admin_Feature {
	/** @var object|null Table prepared during the admin load hook. */
	protected $category_list_table = null;

	/** @var object|null Table prepared during the admin load hook. */
	protected $product_export_list_table = null;

	/** @var object|null Table prepared during the admin load hook. */
	protected $product_import_list_table = null;

	/** @var object|null Table prepared during the admin load hook. */
	protected $customer_export_list_table = null;

	/** @var object|null Table prepared during the admin load hook. */
	protected $customer_import_list_table = null;

	/** @var object|null Table prepared during the admin load hook. */
	protected $order_export_list_table = null;

	/** @var object|null Table prepared during the admin load hook. */
	protected $order_import_list_table = null;

	/** @var object|null Table prepared during the admin load hook. */
	protected $sync_log_list_table = null;

	/**
	 * Register admin menu items under WooCommerce.
	 *
	 * @return void
	 */
	public function register_admin_menu() {
		$capability = apply_filters( 'wkodooconn_admin_menu_capability', 'manage_woocommerce' );
		$menu_title = apply_filters( 'wkodooconn_admin_menu_title', esc_html__( 'Odoo Connector', 'webkul-data-sync-for-odoo-and-woocommerce' ) );

		// Register submenu under WooCommerce.
		$hook_suffix = add_submenu_page(
			'woocommerce',
			$menu_title,
			$menu_title,
			$capability,
			'wkodooconn',
			array( $this, 'render_admin_app' )
		);

		if ( $hook_suffix ) {
			add_action( "load-{$hook_suffix}", array( $this, 'on_load_admin_page' ) );
		}

		do_action( 'wkodooconn_register_admin_submenus', 'woocommerce', $capability );
	}

	/**
	 * Handler for load-{$hook_suffix} on Odoo Connector admin pages.
	 *
	 * @return void
	 */
	public function on_load_admin_page() {
		if ( ! get_option( 'wkodooconn_tables_created_v2' ) ) {
			require_once WKODOOCONN_PLUGIN_DIR . 'includes/installation/class-wkodooconn-activator.php';
			\WKODOOCONN\Includes\Installation\Wkodooconn_Activator::create_tables();
			update_option( 'wkodooconn_tables_created_v2', 1 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';

		if ( 'category' === $current_tab ) {
			$this->add_screen_options();
			require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/category/class-wkodooconn-category-list-table.php';
			$this->category_list_table = new \Wkodooconn_Category_List_Table();
			$this->category_list_table->process_bulk_action();
		}
		elseif ( 'products' === $current_tab ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$subtab = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : 'export';
			if ( 'import' === $subtab ) {
				add_screen_option(
					'per_page',
					array(
						'label'   => esc_html__( 'Imported Products per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'default' => 20,
						'option'  => 'wkodooconn_imported_products_per_page',
					)
				);
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/products/class-wkodooconn-product-import-list-table.php';
				$this->product_import_list_table = new \Wkodooconn_Product_Import_List_Table();
				$this->product_import_list_table->process_bulk_action();
			} else {
				add_screen_option(
					'per_page',
					array(
						'label'   => esc_html__( 'Products per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'default' => 20,
						'option'  => 'wkodooconn_products_per_page',
					)
				);
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/products/class-wkodooconn-product-export-list-table.php';
				$this->product_export_list_table = new \Wkodooconn_Product_Export_List_Table();
				$this->product_export_list_table->process_bulk_action();
			}
		}
		elseif ( 'customers' === $current_tab ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$subtab = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : 'export';
			if ( 'import' === $subtab ) {
				add_screen_option(
					'per_page',
					array(
						'label'   => esc_html__( 'Imported Customers per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'default' => 20,
						'option'  => 'wkodooconn_imported_customers_per_page',
					)
				);
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/customers/class-wkodooconn-customer-import-list-table.php';
				$this->customer_import_list_table = new \Wkodooconn_Customer_Import_List_Table();
				$this->customer_import_list_table->process_bulk_action();
			} else {
				add_screen_option(
					'per_page',
					array(
						'label'   => esc_html__( 'Customers per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'default' => 20,
						'option'  => 'wkodooconn_customers_per_page',
					)
				);
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/customers/class-wkodooconn-customer-export-list-table.php';
				$this->customer_export_list_table = new \Wkodooconn_Customer_Export_List_Table();
				$this->customer_export_list_table->process_bulk_action();
			}
		}
		elseif ( 'orders' === $current_tab ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$subtab = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : 'export';
			if ( 'import' === $subtab ) {
				add_screen_option(
					'per_page',
					array(
						'label'   => esc_html__( 'Imported Orders per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'default' => 20,
						'option'  => 'wkodooconn_imported_orders_per_page',
					)
				);
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/orders/class-wkodooconn-order-import-list-table.php';
				$this->order_import_list_table = new \Wkodooconn_Order_Import_List_Table();
				$this->order_import_list_table->process_bulk_action();
			} else {
				add_screen_option(
					'per_page',
					array(
						'label'   => esc_html__( 'Orders per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'default' => 20,
						'option'  => 'wkodooconn_orders_per_page',
					)
				);
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/orders/class-wkodooconn-order-export-list-table.php';
				$this->order_export_list_table = new \Wkodooconn_Order_Export_List_Table();
				$this->order_export_list_table->process_bulk_action();
			}
		}
		elseif ( 'sync-monitor' === $current_tab || 'logs' === $current_tab ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
			$section = isset( $_GET['subtab'] ) ? sanitize_key( wp_unslash( $_GET['subtab'] ) ) : ( isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'overview' );
			if ( 'activity' === $section ) {
				add_screen_option(
					'per_page',
					array(
						'label'   => esc_html__( 'Sync Logs per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
						'default' => 20,
						'option'  => 'wkodooconn_sync_logs_per_page',
					)
				);
				require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/monitor/class-wkodooconn-list-sync-log.php';
				$this->sync_log_list_table = new \Wkodooconn_List_Sync_Log();
				$this->sync_log_list_table->process_bulk_action();
			}
		}
	}

	/**
	 * Add Screen Options to the Odoo Connector admin page.
	 *
	 * @return void
	 */
	public function add_screen_options() {
		$args = array(
			'label'   => esc_html__( 'Categories per page', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			'default' => 20,
			'option'  => 'wkodooconn_categories_per_page',
		);
		add_screen_option( 'per_page', $args );
	}

	/**
	 * Save screen options value in user meta.
	 *
	 * @param mixed  $status Screen option status.
	 * @param string $option Option name.
	 * @param mixed  $value  Submitted value.
	 * @return mixed
	 */
	public function set_screen_option( $status, $option, $value ) {
		if ( in_array( $option, array(
			'wkodooconn_categories_per_page',
			'wkodooconn_products_per_page',
			'wkodooconn_imported_products_per_page',
			'wkodooconn_customers_per_page',
			'wkodooconn_imported_customers_per_page',
			'wkodooconn_orders_per_page',
			'wkodooconn_imported_orders_per_page',
			'wkodooconn_sync_logs_per_page',
		), true ) ) {
			return (int) $value;
		}
		return $status;
	}

	/**
	 * Re-order WooCommerce submenus so Odoo Connector appears before Settings.
	 *
	 * @return void
	 */
	public function order_menu_before_settings() {
		global $submenu;

		if ( ! isset( $submenu['woocommerce'] ) || ! is_array( $submenu['woocommerce'] ) ) {
			return;
		}

		$wc_sub       = $submenu['woocommerce'];
		$our_key      = null;
		$settings_key = null;

		foreach ( $wc_sub as $key => $item ) {
			if ( isset( $item[2] ) && 'wkodooconn' === $item[2] ) {
				$our_key = $key;
			}
			if ( isset( $item[2] ) && ( 'wc-settings' === $item[2] || false !== strpos( $item[2], 'wc-settings' ) ) ) {
				$settings_key = $key;
			}
		}

		if ( null !== $our_key && null !== $settings_key ) {
			$our_item = $wc_sub[ $our_key ];
			unset( $wc_sub[ $our_key ] );

			$reordered = array();
			foreach ( $wc_sub as $key => $item ) {
				if ( $key === $settings_key ) {
					$reordered[] = $our_item;
				}
				$reordered[] = $item;
			}

			$submenu['woocommerce'] = $reordered;
		}
	}

	/**
	 * Get registered admin tabs list.
	 *
	 * @return array
	 */
	public function get_admin_tabs() {
		$tabs = array(
			'dashboard'    => array(
				'label' => esc_html__( 'Dashboard', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
			'connection'   => array(
				'label' => esc_html__( 'Connection', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
			'category'     => array(
				'label' => esc_html__( 'Category', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
			'products'     => array(
				'label' => esc_html__( 'Products', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
			'customers'    => array(
				'label' => esc_html__( 'Customers', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
			'orders'       => array(
				'label' => esc_html__( 'Orders', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
			'sync-monitor' => array(
				'label' => esc_html__( 'Sync Monitor', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
			'settings'     => array(
				'label' => esc_html__( 'Settings', 'webkul-data-sync-for-odoo-and-woocommerce' ),
			),
		);

		return apply_filters( 'wkodooconn_admin_tabs', $tabs );
	}

	/**
	 * Render admin page container with PHP tabs and direct GET tab parameter routing.
	 *
	 * @return void
	 */
	public function render_admin_app() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'webkul-data-sync-for-odoo-and-woocommerce' ) );
		}

		$tabs        = $this->get_admin_tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin view selection only; write handlers verify their own nonce and capability.
		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		if ( ! array_key_exists( $current_tab, $tabs ) ) {
			$current_tab = 'dashboard';
		}

		?>
		<div class="wrap wkodooconn-wrap">
			<div class="wkodooconn-spa-container">
				<?php
		$this->admin->render_header( $tabs, $current_tab );
		$this->admin->render_notices();
		?>
				<div class="wkodooconn-tab-content wkodooconn-u-margin-top-20px">
					<?php
		switch ( $current_tab ) {
			case 'dashboard':
				$this->admin->render_dashboard_tab();
							break;
			case 'connection':
				$this->admin->render_connection_tab();
							break;
			case 'category':
				$this->admin->render_category_tab();
							break;
			case 'products':
				$this->render_products_tab();
							break;
			case 'customers':
				$this->render_customers_tab();
							break;
			case 'orders':
				$this->render_orders_tab();
							break;
			case 'sync-monitor':
			case 'logs':
				$this->render_sync_monitor_tab();
							break;
			case 'settings':
				$this->render_settings_tab();
							break;
			default:
				do_action( 'wkodooconn_render_admin_tab_' . $current_tab );
							break;
		}
		?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Products Tab in PHP with Subtabs (Export & Import).
	 *
	 * @return void
	 */
	public function render_products_tab() {
		require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/products/class-wkodooconn-products-template.php';
		\WKODOOCONN\Templates\Admin\Products\Wkodooconn_Products_Template::render();
	}

	/**
	 * Render Customers Tab.
	 *
	 * @return void
	 */
	public function render_customers_tab() {
		require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/customers/class-wkodooconn-customers-template.php';
		\WKODOOCONN\Templates\Admin\Customers\Wkodooconn_Customers_Template::render();
	}

	/**
	 * Render Orders Tab.
	 *
	 * @return void
	 */
	public function render_orders_tab() {
		require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/orders/class-wkodooconn-orders-template.php';
		\WKODOOCONN\Templates\Admin\Orders\Wkodooconn_Orders_Template::render();
	}

	/**
	 * Render Sync Monitor Tab.
	 *
	 * @return void
	 */
	public function render_sync_monitor_tab() {
		require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/monitor/class-wkodooconn-sync-monitor.php';
		\WKODOOCONN\Templates\Admin\Monitor\Wkodooconn_Sync_Monitor::render();
	}

	/**
	 * Render Settings Tab in PHP with Subtabs Support.
	 *
	 * @return void
	 */
	public function render_settings_tab() {
		require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/settings/class-wkodooconn-settings-template.php';
		\WKODOOCONN\Templates\Admin\Wkodooconn_Settings_Template::render();
	}

	/** Return the category table prepared by the admin load hook. */
	public function get_category_list_table() {
		if ( ! $this->category_list_table ) {
			require_once WKODOOCONN_PLUGIN_DIR . 'templates/admin/category/class-wkodooconn-category-list-table.php';
			$this->category_list_table = new \Wkodooconn_Category_List_Table();
		}
		return $this->category_list_table;
	}
}
