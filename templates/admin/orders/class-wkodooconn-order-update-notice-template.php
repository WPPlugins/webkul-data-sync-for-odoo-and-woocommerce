<?php
/** Order update bulk-action notice. */
namespace WKODOOCONN\Templates\Admin\Orders;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Order_Update_Notice_Template {
	public static function render( $message ) {
		?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
		<?php
	}
}
