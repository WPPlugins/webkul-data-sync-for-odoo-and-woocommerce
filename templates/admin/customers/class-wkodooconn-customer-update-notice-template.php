<?php
/** Customer update bulk-action notice. */
namespace WKODOOCONN\Templates\Admin\Customers;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Customer_Update_Notice_Template {
	public static function render( $message ) {
		?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
		<?php
	}
}
