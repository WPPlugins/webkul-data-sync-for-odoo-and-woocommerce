<?php
/** Product update bulk-action notice. */
namespace WKODOOCONN\Templates\Admin\Products;

defined( 'ABSPATH' ) || exit;

class Wkodooconn_Product_Update_Notice_Template {
	public static function render( $message ) {
		?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html( $message ); ?></p></div>
		<?php
	}
}
