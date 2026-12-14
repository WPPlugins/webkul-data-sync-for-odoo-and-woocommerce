<?php
/**
 * Products helper class.
 * Prepares and formats WooCommerce product data for Odoo ERP synchronization.
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

namespace WKODOOCONN\Helper\Products;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wkodooconn_Products_Helper' ) ) {

	/**
	 * Class Wkodooconn_Products_Helper
	 */
	class Wkodooconn_Products_Helper {

		/**
		 * Singleton instance.
		 *
		 * @var Wkodooconn_Products_Helper|null
		 */
		protected static $instance = null;

		/**
		 * Get singleton instance.
		 *
		 * @return Wkodooconn_Products_Helper
		 */
		public static function get_instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Format a WooCommerce product into Odoo product.template payload.
		 *
		 * @param \WC_Product|int $product WooCommerce product instance or ID.
		 * @return array
		 */
		public function prepare_product_data( $product ) {
			if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $product );
			}

			if ( ! $product instanceof \WC_Product ) {
				return array();
			}

			$helper        = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
			$export_weight = 'yes' === $helper->get_setting( 'product_export_weight', 'yes' );
			$export_desc   = 'yes' === $helper->get_setting( 'product_export_desc', 'yes' );
			$export_sku    = 'yes' === $helper->get_setting( 'product_export_sku', 'yes' );

			$price = (float) $product->get_regular_price();
			if ( $price <= 0.0 && $product->is_type( 'variable' ) ) {
				$price = (float) $product->get_price();
				if ( $price <= 0.0 && method_exists( $product, 'get_variation_regular_price' ) ) {
					$price = (float) $product->get_variation_regular_price( 'min', true );
				}
			}

			$data = array(
				'name'              => sanitize_text_field( $product->get_name() ),
				'list_price'        => $price,
				'type'              => $this->map_product_type( $product->get_type() ),
				'website_published' => 'publish' === $product->get_status(),
			);

			if ( $export_sku ) {
				$data['default_code'] = sanitize_text_field( $product->get_sku() );
			}

			if ( $export_desc ) {
				$data['description'] = wp_strip_all_tags( $product->get_short_description() );
			}

			if ( $export_weight ) {
				$data['weight'] = (float) wc_get_weight( (float) $product->get_weight(), 'kg' );
				$l = (float) wc_get_dimension( (float) $product->get_length(), 'm' );
				$w = (float) wc_get_dimension( (float) $product->get_width(), 'm' );
				$h = (float) wc_get_dimension( (float) $product->get_height(), 'm' );
				if ( $l > 0 && $w > 0 && $h > 0 ) {
					$data['volume'] = $l * $w * $h;
				}
			}

			if ( 'yes' === $helper->get_setting( 'product_export_images', 'yes' ) && $product->get_image_id() ) {
				$path = get_attached_file( $product->get_image_id() );
				if ( $path && is_readable( $path ) && wp_attachment_is_image( $product->get_image_id() ) ) {
					$data['image_1920'] = base64_encode( file_get_contents( $path ) );
				}
			}

			$cat_ids          = $product->get_category_ids();
			$public_categ_ids = array();
			if ( ! empty( $cat_ids ) && is_array( $cat_ids ) ) {
				foreach ( $cat_ids as $c_id ) {
					$odoo_c_id = (int) get_term_meta( $c_id, '_wkodooconn_odoo_category_id', true );
					if ( $odoo_c_id > 0 ) {
						$public_categ_ids[] = $odoo_c_id;
					}
				}
			}

			if ( ! empty( $public_categ_ids ) ) {
				$data['public_categ_ids'] = array( array( 6, 0, array_values( array_unique( $public_categ_ids ) ) ) );
			}

			return apply_filters( 'wkodooconn_prepare_product_data', $data, $product );
		}

		/**
		 * Map WooCommerce product type to Odoo product type.
		 *
		 * @param string $wc_type WooCommerce product type.
		 * @return string Odoo product type ('consu', 'service', etc.).
		 */
		public function map_product_type( $wc_type ) {
			$map = apply_filters(
				'wkodooconn_product_type_mapping',
				array(
					'simple'   => 'consu',
					'variable' => 'consu',
					'grouped'  => 'consu',
					'virtual'  => 'service',
					'booking'  => 'service',
				)
			);

			return $map[ $wc_type ] ?? 'consu';
		}

		/**
		 * Extract stock quantity from product.
		 *
		 * @param \WC_Product $product Product instance.
		 * @return float
		 */
		public function get_stock_quantity( $product ) {
			if ( ! $product instanceof \WC_Product ) {
				return 0.0;
			}
			$qty = (float) ( $product->get_stock_quantity() ?? 0.0 );
			return apply_filters( 'wkodooconn_product_stock_quantity', $qty, $product );
		}

		/**
		 * Synchronize a WooCommerce variable product and its variations to Odoo.
		 *
		 * @param \WC_Product                         $product      WooCommerce variable product.
		 * @param int                                 $odoo_tmpl_id Odoo product.template ID.
		 * @param \WKODOOCONN\Api\Wkodooconn_Api|null $api          API instance.
		 * @return array Sync results with status per variation.
		 */
		public function sync_variable_product_export( $product, $odoo_tmpl_id, $api = null ) {
			if ( ! $product instanceof \WC_Product || ! $product->is_type( 'variable' ) || ! $odoo_tmpl_id ) {
				return array();
			}

			$api = $api ?: \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			if ( ! $api ) {
				return array();
			}

			$helper        = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
			$export_sku    = 'yes' === $helper->get_setting( 'product_export_sku', 'yes' );
			$export_weight = 'yes' === $helper->get_setting( 'product_export_weight', 'yes' );

			$attributes           = $product->get_attributes();
			$variation_attributes = array();
			foreach ( $attributes as $attr_key => $attr_obj ) {
				if ( is_object( $attr_obj ) && method_exists( $attr_obj, 'get_variation' ) ) {
					if ( $attr_obj->get_variation() ) {
						$variation_attributes[ $attr_key ] = $attr_obj;
					}
				} else {
					$variation_attributes[ $attr_key ] = $attr_obj;
				}
			}

			if ( empty( $variation_attributes ) ) {
				$variation_attributes = $attributes;
			}

			// Map attributes and values in Odoo.
			$attr_value_map = array();
			$attr_label_map = array();

			foreach ( $variation_attributes as $attr_key => $attr_obj ) {
				$is_tax     = is_object( $attr_obj ) && method_exists( $attr_obj, 'is_taxonomy' ) && $attr_obj->is_taxonomy();
				$raw_name   = is_object( $attr_obj ) && method_exists( $attr_obj, 'get_name' ) ? $attr_obj->get_name() : $attr_key;
				$attr_label = $is_tax ? wc_attribute_label( $raw_name ) : ( is_object( $attr_obj ) && method_exists( $attr_obj, 'get_name' ) ? $attr_obj->get_name() : $attr_key );
				$attr_label = sanitize_text_field( $attr_label );

				// Search or create product.attribute in Odoo.
				$attr_ids = $api->execute_kw( 'product.attribute', 'search', array( array( array( 'name', '=ilike', $attr_label ) ) ) );
				if ( ! empty( $attr_ids ) && ! is_wp_error( $attr_ids ) ) {
					$odoo_attr_id = (int) $attr_ids[0];
				} else {
					$odoo_attr_id = (int) $api->execute_kw(
						'product.attribute',
						'create',
						array(
							array(
								'name'           => $attr_label,
								'create_variant' => 'always',
							),
						)
					);
				}

				if ( ! $odoo_attr_id || is_wp_error( $odoo_attr_id ) ) {
					continue;
				}

				$clean_key                                            = strtolower( trim( str_replace( 'attribute_', '', $raw_name ) ) );
				$attr_label_map[ $clean_key ]                         = $odoo_attr_id;
				$attr_label_map[ strtolower( trim( $attr_label ) ) ] = $odoo_attr_id;

				// Gather all values for this attribute.
				$val_names = array();
				if ( $is_tax ) {
					$terms = wc_get_product_terms( $product->get_id(), $raw_name, array( 'fields' => 'all' ) );
					if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
						foreach ( $terms as $term ) {
							$val_names[] = $term->name;
						}
					}
				}
				elseif ( is_object( $attr_obj ) && method_exists( $attr_obj, 'get_options' ) ) {
					$opts = $attr_obj->get_options();
					if ( is_array( $opts ) ) {
						foreach ( $opts as $opt ) {
							$val_names[] = trim( $opt );
						}
					}
				}

				// Also scan child variations for any additional values.
				foreach ( $product->get_children() as $cid ) {
					$child_var = wc_get_product( $cid );
					if ( $child_var ) {
						$c_attrs = $child_var->get_attributes();
						foreach ( $c_attrs as $ck => $cv ) {
							$ck_clean = strtolower( trim( str_replace( 'attribute_', '', $ck ) ) );
							if ( $ck_clean === $clean_key || $ck_clean === strtolower( trim( $attr_label ) ) ) {
								if ( ! empty( $cv ) ) {
									if ( $is_tax ) {
										$t           = get_term_by( 'slug', $cv, $raw_name );
										$val_names[] = $t ? $t->name : $cv;
									} else {
										$val_names[] = $cv;
									}
								}
							}
						}
					}
				}

				$val_names = array_values( array_unique( array_filter( array_map( 'trim', $val_names ) ) ) );

				// Search or create product.attribute.value in Odoo.
				$val_ids = array();
				foreach ( $val_names as $val_name ) {
					$v_search = $api->execute_kw(
						'product.attribute.value',
						'search',
						array(
							array(
								array( 'attribute_id', '=', $odoo_attr_id ),
								array( 'name', '=ilike', $val_name ),
							),
						)
					);

					if ( ! empty( $v_search ) && ! is_wp_error( $v_search ) ) {
						$val_ids[] = (int) $v_search[0];
					} else {
						$new_val_id = $api->execute_kw(
							'product.attribute.value',
							'create',
							array(
								array(
									'name'         => $val_name,
									'attribute_id' => $odoo_attr_id,
								),
							)
						);
						if ( $new_val_id && ! is_wp_error( $new_val_id ) ) {
							$val_ids[] = (int) $new_val_id;
						}
					}
				}

				if ( ! empty( $val_ids ) ) {
					$attr_value_map[ $odoo_attr_id ] = array_values( array_unique( $val_ids ) );
				}
			}

			// Synchronize product.template.attribute.line on Odoo template.
			$existing_lines = $api->search_read(
				'product.template.attribute.line',
				array( array( 'product_tmpl_id', '=', (int) $odoo_tmpl_id ) ),
				array( 'id', 'attribute_id', 'value_ids' )
			);

			$lines_by_attr = array();
			if ( ! empty( $existing_lines ) && is_array( $existing_lines ) ) {
				foreach ( $existing_lines as $el ) {
					$a_id                    = is_array( $el['attribute_id'] ) ? (int) $el['attribute_id'][0] : (int) $el['attribute_id'];
					$lines_by_attr[ $a_id ] = (int) $el['id'];
				}
			}

			foreach ( $attr_value_map as $odoo_attr_id => $val_ids ) {
				if ( isset( $lines_by_attr[ $odoo_attr_id ] ) ) {
					$line_id = $lines_by_attr[ $odoo_attr_id ];
					$api->execute_kw(
						'product.template.attribute.line',
						'write',
						array(
							array( $line_id ),
							array( 'value_ids' => array( array( 6, 0, $val_ids ) ) ),
						)
					);
				} else {
					$api->execute_kw(
						'product.template.attribute.line',
						'create',
						array(
							array(
								'product_tmpl_id' => (int) $odoo_tmpl_id,
								'attribute_id'    => (int) $odoo_attr_id,
								'value_ids'       => array( array( 6, 0, $val_ids ) ),
							),
						)
					);
				}
			}

			// Read generated variants and PTAV records from Odoo.
			$odoo_variants = $api->search_read(
				'product.product',
				array( array( 'product_tmpl_id', '=', (int) $odoo_tmpl_id ) ),
				array( 'id', 'default_code', 'lst_price', 'product_template_variant_value_ids', 'weight' )
			);

			if ( empty( $odoo_variants ) || is_wp_error( $odoo_variants ) ) {
				return array();
			}

			$all_ptav_ids = array();
			foreach ( $odoo_variants as $ov ) {
				if ( ! empty( $ov['product_template_variant_value_ids'] ) && is_array( $ov['product_template_variant_value_ids'] ) ) {
					$all_ptav_ids = array_merge( $all_ptav_ids, $ov['product_template_variant_value_ids'] );
				}
			}

			$ptav_map = array();
			if ( ! empty( $all_ptav_ids ) ) {
				$ptavs = $api->search_read(
					'product.template.attribute.value',
					array( array( 'id', 'in', array_values( array_unique( $all_ptav_ids ) ) ) ),
					array( 'id', 'name', 'attribute_id', 'product_attribute_value_id' )
				);
				if ( ! empty( $ptavs ) && is_array( $ptavs ) ) {
					foreach ( $ptavs as $ptav ) {
						$attr_str               = is_array( $ptav['attribute_id'] ) ? $ptav['attribute_id'][1] : '';
						$ptav_map[ $ptav['id'] ] = array(
							'attr_name' => $attr_str,
							'val_name'  => $ptav['name'],
						);
					}
				}
			}

			// Index Odoo variants by normalized attribute hash.
			$odoo_variants_by_key = array();
			foreach ( $odoo_variants as $ov ) {
				$pairs = array();
				if ( ! empty( $ov['product_template_variant_value_ids'] ) && is_array( $ov['product_template_variant_value_ids'] ) ) {
					foreach ( $ov['product_template_variant_value_ids'] as $ptav_id ) {
						if ( isset( $ptav_map[ $ptav_id ] ) ) {
							$k          = strtolower( trim( $ptav_map[ $ptav_id ]['attr_name'] ) );
							$v          = strtolower( trim( $ptav_map[ $ptav_id ]['val_name'] ) );
							$pairs[ $k ] = $v;
						}
					}
				}
				ksort( $pairs );
				$key = md5( wp_json_encode( $pairs ) );
				$odoo_variants_by_key[ $key ] = $ov;
			}

			// Match each WooCommerce child variation.
			$base_price = (float) $product->get_regular_price();
			if ( $base_price <= 0.0 ) {
				$base_price = (float) $product->get_price();
			}
			$first_variant_id = 0;
			$results          = array();

			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				if ( ! $variation ) {
					continue;
				}

				$wc_pairs = array();
				foreach ( $variation->get_attributes() as $attr_slug => $val_slug ) {
					$clean_slug = strtolower( trim( str_replace( 'attribute_', '', $attr_slug ) ) );
					$attr_label = $clean_slug;

					// Resolve taxonomy label and term name.
					if ( taxonomy_exists( $clean_slug ) ) {
						$attr_label = wc_attribute_label( $clean_slug );
						$term       = get_term_by( 'slug', $val_slug, $clean_slug );
						$val_name   = $term ? $term->name : $val_slug;
					} else {
						// Look for matching attribute label in parent product.
						foreach ( $variation_attributes as $p_attr_key => $p_attr_obj ) {
							$p_raw = is_object( $p_attr_obj ) && method_exists( $p_attr_obj, 'get_name' ) ? $p_attr_obj->get_name() : $p_attr_key;
							if ( strtolower( trim( $p_raw ) ) === $clean_slug || strtolower( trim( wc_attribute_label( $p_raw ) ) ) === $clean_slug ) {
								$attr_label = is_object( $p_attr_obj ) && method_exists( $p_attr_obj, 'get_name' ) ? $p_attr_obj->get_name() : $p_attr_key;
								break;
							}
						}
						$val_name = $val_slug;
					}

					$wc_pairs[ strtolower( trim( $attr_label ) ) ] = strtolower( trim( $val_name ) );
				}

				ksort( $wc_pairs );
				$wc_key = md5( wp_json_encode( $wc_pairs ) );

				if ( isset( $odoo_variants_by_key[ $wc_key ] ) ) {
					$ov          = $odoo_variants_by_key[ $wc_key ];
					$odoo_var_id = (int) $ov['id'];

					if ( ! $first_variant_id ) {
						$first_variant_id = $odoo_var_id;
					}

					// Update Odoo variant fields (SKU and Weight).
					$var_payload = array();
					if ( $export_sku && $variation->get_sku() ) {
						$var_payload['default_code'] = sanitize_text_field( $variation->get_sku() );
					}
					if ( $export_weight && (float) $variation->get_weight() > 0 ) {
						$var_payload['weight'] = (float) $variation->get_weight();
					}
					if ( ! empty( $var_payload ) ) {
						$api->execute_kw( 'product.product', 'write', array( array( $odoo_var_id ), $var_payload ) );
					}

					// Update price extra on PTAV if variant price differs from template base price.
					$var_price = (float) $variation->get_regular_price();
					if ( $var_price <= 0.0 ) {
						$var_price = (float) $variation->get_price();
					}
					if ( $var_price > 0.0 && $base_price > 0.0 && abs( $var_price - $base_price ) > 0.001 ) {
						$price_diff = $var_price - $base_price;
						if ( ! empty( $ov['product_template_variant_value_ids'] ) && is_array( $ov['product_template_variant_value_ids'] ) ) {
							$ptav_id = (int) $ov['product_template_variant_value_ids'][0];
							$api->execute_kw(
								'product.template.attribute.value',
								'write',
								array(
									array( $ptav_id ),
									array( 'price_extra' => (float) $price_diff ),
								)
							);
						}
					}

					$variation->update_meta_data( '_wkodooconn_odoo_variant_id', $odoo_var_id );
					$variation->update_meta_data( '_wkodooconn_odoo_product_id', (int) $odoo_tmpl_id );
					$variation->save();

					$results[ $child_id ] = array(
						'status'  => 'success',
						'odoo_id' => $odoo_var_id,
					);
				} else {
					$results[ $child_id ] = array(
						'status' => 'unmatched',
					);
				}
			}

			if ( $first_variant_id > 0 && ! $product->get_meta( '_wkodooconn_odoo_variant_id', true ) ) {
				$product->update_meta_data( '_wkodooconn_odoo_variant_id', $first_variant_id );
				$product->save();
			}

			do_action( 'wkodooconn_after_variable_product_exported', $product->get_id(), $odoo_tmpl_id, $results );

			return $results;
		}

		/**
		 * Synchronize an imported Odoo variable product template and its variants into WooCommerce.
		 *
		 * @param array                               $odoo_template    Odoo product.template data row / raw array.
		 * @param \WKODOOCONN\Api\Wkodooconn_Api|null $api              API instance.
		 * @param \WC_Product|null                    $existing_product Existing WooCommerce product if matched.
		 * @return int Created or updated parent WooCommerce product ID.
		 */
		public function sync_variable_product_import( array $odoo_template, $api = null, $existing_product = null ) {
			$odoo_tmpl_id = (int) ( $odoo_template['id'] ?? 0 );
			if ( ! $odoo_tmpl_id ) {
				return 0;
			}

			$api = $api ?: \WKODOOCONN\Api\Wkodooconn_Api::get_instance();
			if ( ! $api ) {
				return 0;
			}

			$helper          = \WKODOOCONN\Helper\Wkodooconn_Helper::get_instance();
			$update_existing = 'yes' === $helper->get_setting( 'product_import_update_existing', 'yes' );
			$update_title    = 'yes' === $helper->get_setting( 'product_import_update_title', 'yes' );
			$update_price    = 'yes' === $helper->get_setting( 'product_import_update_price', 'yes' );
			$update_stock    = 'yes' === $helper->get_setting( 'product_import_update_stock', 'yes' );
			$update_sku      = 'yes' === $helper->get_setting( 'product_import_update_sku', 'yes' );
			$update_weight   = 'yes' === $helper->get_setting( 'product_import_update_weight', 'yes' );
			$import_weight   = 'yes' === $helper->get_setting( 'product_import_weight', 'yes' );
			$def_status      = $helper->get_setting( 'product_import_default_status', 'publish' );

			$is_new = false;
			if ( ! $existing_product ) {
				$existing = wc_get_products(
					array(
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required existing-record/category mapping lookup through the core metadata API; prevents duplicate imports.
						'meta_key'   => '_wkodooconn_odoo_product_id',
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Required mapping lookup/filter through core APIs; record lookups are bounded and admin lists paginated.
						'meta_value' => $odoo_tmpl_id,
						'limit'      => 1,
					)
				);
				if ( ! empty( $existing ) ) {
					$existing_product = $existing[0];
				}
				elseif ( ! empty( $odoo_template['default_code'] ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
					$sku_id = wc_get_product_id_by_sku( trim( $odoo_template['default_code'] ) );
					if ( $sku_id && function_exists( 'wc_get_product' ) ) {
						$existing_product = wc_get_product( $sku_id );
					}
				}
			}

			if ( ! $existing_product ) {
				$is_new  = true;
				$product = new \WC_Product_Variable();
				$product->set_status( $def_status );
			} else {
				if ( ! $existing_product instanceof \WC_Product_Variable ) {
					wp_set_object_terms( $existing_product->get_id(), 'variable', 'product_type' );
					$product = new \WC_Product_Variable( $existing_product->get_id() );
				} else {
					$product = $existing_product;
				}
			}

			// Parent name, SKU, description, weight, categories.
			if ( $is_new || ( $update_existing && $update_title ) ) {
				$product->set_name( sanitize_text_field( $odoo_template['name'] ?? '' ) );
			}

			$sku = is_string( $odoo_template['default_code'] ?? null ) ? trim( $odoo_template['default_code'] ) : '';
			if ( ! empty( $sku ) && ( $is_new || ( $update_existing && $update_sku ) ) ) {
				$product->set_sku( sanitize_text_field( $sku ) );
			}

			if ( isset( $odoo_template['description_sale'] ) && ( $is_new || ( $update_existing && 'yes' === $helper->get_setting( 'product_import_update_desc', 'yes' ) ) ) ) {
				$product->set_short_description( wp_kses_post( $odoo_template['description_sale'] ) );
			}
			elseif ( isset( $odoo_template['description'] ) && ( $is_new || ( $update_existing && 'yes' === $helper->get_setting( 'product_import_update_desc', 'yes' ) ) ) ) {
				$product->set_short_description( wp_kses_post( $odoo_template['description'] ) );
			}

			if ( ( $is_new && $import_weight ) || ( $update_existing && $update_weight ) ) {
				if ( isset( $odoo_template['weight'] ) ) {
					$product->set_weight( (float) $odoo_template['weight'] );
				}
				if ( isset( $odoo_template['volume'] ) && (float) $odoo_template['volume'] > 0 ) {
					$product->update_meta_data( '_wkodooconn_odoo_volume', (float) $odoo_template['volume'] );
				}
				if ( isset( $odoo_template['length'] ) ) {
					$product->set_length( (float) $odoo_template['length'] );
				}
				if ( isset( $odoo_template['width'] ) ) {
					$product->set_width( (float) $odoo_template['width'] );
				}
				if ( isset( $odoo_template['height'] ) ) {
					$product->set_height( (float) $odoo_template['height'] );
				}
			}

			// Map Categories.
			if ( ! empty( $odoo_template['public_categ_ids'] ) && is_array( $odoo_template['public_categ_ids'] ) ) {
				$wc_term_ids = array();
				foreach ( $odoo_template['public_categ_ids'] as $odoo_c_id ) {
					$mapped_terms = get_terms(
						array(
							'taxonomy'   => 'product_cat',
							'hide_empty' => false,
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required existing-record/category mapping lookup through the core metadata API; prevents duplicate imports.
							'meta_query' => array(
								array(
									'key'     => '_wkodooconn_odoo_category_id',
									'value'   => (int) $odoo_c_id,
									'compare' => '=',
								),
							),
							'fields'     => 'ids',
						)
					);
					if ( ! empty( $mapped_terms ) && ! is_wp_error( $mapped_terms ) ) {
						$wc_term_ids = array_merge( $wc_term_ids, $mapped_terms );
					}
				}
				if ( ! empty( $wc_term_ids ) ) {
					$product->set_category_ids( array_unique( $wc_term_ids ) );
				}
			}

			$product->update_meta_data( '_wkodooconn_odoo_product_id', $odoo_tmpl_id );
			$product->update_meta_data( '_wkodooconn_created_from', 'odoo' );
			do_action( 'wkodooconn_before_save_imported_product', $product, $odoo_template );
			$parent_id = $product->save();

			if ( ! $parent_id ) {
				return 0;
			}

			// Fetch attribute lines and values from Odoo.
			$line_ids = ! empty( $odoo_template['attribute_line_ids'] ) && is_array( $odoo_template['attribute_line_ids'] )
			? $odoo_template['attribute_line_ids']
			: array();

			if ( ! empty( $line_ids ) ) {
				$lines = $api->search_read(
					'product.template.attribute.line',
					array( array( 'id', 'in', $line_ids ) ),
					array( 'id', 'attribute_id', 'value_ids' )
				);

				$all_val_ids = array();
				if ( ! empty( $lines ) && is_array( $lines ) ) {
					foreach ( $lines as $l ) {
						if ( ! empty( $l['value_ids'] ) && is_array( $l['value_ids'] ) ) {
							$all_val_ids = array_merge( $all_val_ids, $l['value_ids'] );
						}
					}
				}

				$val_name_map = array();
				if ( ! empty( $all_val_ids ) ) {
					$values = $api->search_read(
						'product.attribute.value',
						array( array( 'id', 'in', array_values( array_unique( $all_val_ids ) ) ) ),
						array( 'id', 'name', 'attribute_id' )
					);
					if ( ! empty( $values ) && is_array( $values ) ) {
						foreach ( $values as $v ) {
							$val_name_map[ $v['id'] ] = $v['name'];
						}
					}
				}

				$wc_attributes = array();
				$pos           = 0;
				foreach ( $lines as $line ) {
					$attr_label = is_array( $line['attribute_id'] ) ? $line['attribute_id'][1] : (string) $line['attribute_id'];
					$opt_names  = array();
					if ( ! empty( $line['value_ids'] ) && is_array( $line['value_ids'] ) ) {
						foreach ( $line['value_ids'] as $vid ) {
							if ( isset( $val_name_map[ $vid ] ) ) {
								$opt_names[] = $val_name_map[ $vid ];
							}
						}
					}

					$wc_attr = new \WC_Product_Attribute();
					$wc_attr->set_id( 0 );
					$wc_attr->set_name( sanitize_text_field( $attr_label ) );
					$wc_attr->set_options( $opt_names );
					$wc_attr->set_position( $pos++ );
					$wc_attr->set_visible( true );
					$wc_attr->set_variation( true );
					$wc_attributes[] = $wc_attr;
				}

				$product->set_attributes( $wc_attributes );
				$product->save();
			}

			// Fetch variants from Odoo.
			$var_fields = array( 'id', 'default_code', 'lst_price', 'weight', 'product_template_variant_value_ids' );
			if ( $api->products()->supports_qty_available() ) {
				$var_fields[] = 'qty_available';
			}

			$odoo_variants = $api->search_read(
				'product.product',
				array( array( 'product_tmpl_id', '=', $odoo_tmpl_id ) ),
				$var_fields
			);

			if ( empty( $odoo_variants ) || is_wp_error( $odoo_variants ) ) {
				return $parent_id;
			}

			// Fetch PTAVs for variant attribute values.
			$all_ptav_ids = array();
			foreach ( $odoo_variants as $ov ) {
				if ( ! empty( $ov['product_template_variant_value_ids'] ) && is_array( $ov['product_template_variant_value_ids'] ) ) {
					$all_ptav_ids = array_merge( $all_ptav_ids, $ov['product_template_variant_value_ids'] );
				}
			}

			$ptav_map = array();
			if ( ! empty( $all_ptav_ids ) ) {
				$ptavs = $api->search_read(
					'product.template.attribute.value',
					array( array( 'id', 'in', array_values( array_unique( $all_ptav_ids ) ) ) ),
					array( 'id', 'name', 'attribute_id', 'product_attribute_value_id' )
				);
				if ( ! empty( $ptavs ) && is_array( $ptavs ) ) {
					foreach ( $ptavs as $ptav ) {
						$attr_str                = is_array( $ptav['attribute_id'] ) ? $ptav['attribute_id'][1] : '';
						$ptav_map[ $ptav['id'] ] = array(
							'attr_name' => $attr_str,
							'val_name'  => $ptav['name'],
						);
					}
				}
			}

			// Map existing child variations of parent.
			$existing_children      = $product->get_children();
			$existing_by_variant_id = array();
			$existing_by_sku        = array();

			foreach ( $existing_children as $cid ) {
				$child = wc_get_product( $cid );
				if ( $child instanceof \WC_Product_Variation ) {
					$ovid = (int) $child->get_meta( '_wkodooconn_odoo_variant_id', true );
					if ( $ovid > 0 ) {
						$existing_by_variant_id[ $ovid ] = $child;
					}
					$csku = $child->get_sku();
					if ( ! empty( $csku ) ) {
						$existing_by_sku[ $csku ] = $child;
					}
				}
			}

			$first_var_id = 0;
			foreach ( $odoo_variants as $ov ) {
				$ovid = (int) $ov['id'];
				if ( ! $first_var_id ) {
					$first_var_id = $ovid;
				}

				$variation = $existing_by_variant_id[ $ovid ] ?? null;
				if ( ! $variation && ! empty( $ov['default_code'] ) && isset( $existing_by_sku[ $ov['default_code'] ] ) ) {
					$variation = $existing_by_sku[ $ov['default_code'] ];
				}

				$var_is_new = false;
				if ( ! $variation ) {
					$var_is_new = true;
					$variation  = new \WC_Product_Variation();
					$variation->set_parent_id( $parent_id );
					$variation->set_status( $def_status );
				}

				// Build attributes for variation.
				$var_attrs = array();
				if ( ! empty( $ov['product_template_variant_value_ids'] ) && is_array( $ov['product_template_variant_value_ids'] ) ) {
					foreach ( $ov['product_template_variant_value_ids'] as $ptav_id ) {
						if ( isset( $ptav_map[ $ptav_id ] ) ) {
							$attr_key               = sanitize_title( $ptav_map[ $ptav_id ]['attr_name'] );
							$var_attrs[ $attr_key ] = $ptav_map[ $ptav_id ]['val_name'];
						}
					}
				}
				$variation->set_attributes( $var_attrs );

				// SKU.
				if ( ! empty( $ov['default_code'] ) && ( $var_is_new || ( $update_existing && $update_sku ) ) ) {
					$variation->set_sku( sanitize_text_field( $ov['default_code'] ) );
				}

				// Price.
				if ( isset( $ov['lst_price'] ) && ( $var_is_new || ( $update_existing && $update_price ) ) ) {
					$price = (float) $ov['lst_price'];
					$variation->set_regular_price( $price );
					$variation->set_price( $price );
				}

				// Stock.
				if ( isset( $ov['qty_available'] ) && ( $var_is_new || ( $update_existing && $update_stock ) ) ) {
					$variation->set_manage_stock( true );
					$variation->set_stock_quantity( (float) $ov['qty_available'] );
				}

				// Weight.
				if ( isset( $ov['weight'] ) && ( ( $var_is_new && $import_weight ) || ( $update_existing && $update_weight ) ) ) {
					$variation->set_weight( (float) $ov['weight'] );
				}

				$variation->update_meta_data( '_wkodooconn_odoo_variant_id', $ovid );
				$variation->update_meta_data( '_wkodooconn_odoo_product_id', $odoo_tmpl_id );
				$variation->save();
			}

			if ( $first_var_id > 0 && ! $product->get_meta( '_wkodooconn_odoo_variant_id', true ) ) {
				$product->update_meta_data( '_wkodooconn_odoo_variant_id', $first_var_id );
				$product->save();
			}

			\WC_Product_Variable::sync( $parent_id );
			wc_delete_product_transients( $parent_id );

			do_action( 'wkodooconn_after_variable_product_imported', $parent_id, $odoo_tmpl_id, $odoo_template );

			return $parent_id;
		}
	}

	if ( ! class_exists( 'WKODOOCONN\Helper\Products\Wkodooconn_Product_Helper' ) ) {
		class_alias( Wkodooconn_Products_Helper::class, 'WKODOOCONN\Helper\Products\Wkodooconn_Product_Helper' );
	}
}
