<?php
/** Store pages (product index, product details, cart): render their Kirki utility page. */
namespace Kirki\EcommerceElements;

use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\HelperFunctions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TemplateInclude {

	/** Utility page types of the store pages (kirki_utility_page_type_constant). */
	public function add_utility_page_type_constant( $constants ) {
		$constants['KIRKI_ECOM_PRODUCT_INDEX']   = 'kirki_ecommerce_product_index';
		$constants['KIRKI_ECOM_PRODUCT_DETAILS'] = 'kirki_ecommerce_product_details';
		$constants['KIRKI_ECOM_CART']            = 'kirki_ecommerce_cart';
		return $constants;
	}

	public function may_be_change_template( $template ) {
  
    if($this->is_product_single_page($template)) {
      $utility_page = HelperFunctions::find_utility_page_for_this_context('kirki_ecommerce_product_details');

      if($utility_page) {
        global $wp_query;
        $product_slug = \sanitize_title( (string) ( $wp_query->query_vars['kirki_ecommerce_p_slug'] ?? '' ) );
        $product_data = ( new ProductCollection() )->find_item_by_slug( $product_slug );

        if ( empty( $product_data ) ) {
          return $template;
        }

        $this->set_utility_context( 'kirki_ecommerce_product_details', $utility_page['id'] );
        $html = \apply_filters(
                'kirki_html_generator',
                '',
                $utility_page['id'],
                [
                  // itemType makes the page act like a product collection item, so a collection
                  // with relation "Inherit" gets this product as its parent (related products).
                  'itemType'                => 'kirki_ecommerce_product',
                  'kirki_ecommerce_product' => $product_data,
                  'kirki_utility_page_id'   => $utility_page['id'],
                ]
            );

        $custom_data = [
            'kirki_template_content' => $html,
            'kirki_template_id'      => $utility_page['id'],
        ];
        \set_query_var('kirki_custom_data', $custom_data);

        
        return KIRKI_FULL_CANVAS_TEMPLATE_PATH;
      }
    }
    if($this->is_product_index_page($template)) {
      $utility_page = HelperFunctions::find_utility_page_for_this_context('kirki_ecommerce_product_index');

      if($utility_page) {
        $this->set_utility_context( 'kirki_ecommerce_product_index', $utility_page['id'] );
        $html = \apply_filters(
                'kirki_html_generator',
                '',
                $utility_page['id'],
                [ 'kirki_utility_page_id' => $utility_page['id'] ]
            );

        $custom_data = [
            'kirki_template_content' => $html,
            'kirki_template_id'      => $utility_page['id'],
        ];
        \set_query_var('kirki_custom_data', $custom_data);

        return KIRKI_FULL_CANVAS_TEMPLATE_PATH;
      }
    }
     if($this->is_cart_page($template)) {
      $utility_page = HelperFunctions::find_utility_page_for_this_context('kirki_ecommerce_cart');

      if($utility_page) {
        $this->set_utility_context( 'kirki_ecommerce_cart', $utility_page['id'] );
        $html = \apply_filters(
                'kirki_html_generator',
                '',
                $utility_page['id'],
                [ 'kirki_utility_page_id' => $utility_page['id'] ]
            );

        $custom_data = [
            'kirki_template_content' => $html,
            'kirki_template_id'      => $utility_page['id'],
        ];
        \set_query_var('kirki_custom_data', $custom_data);

        return KIRKI_FULL_CANVAS_TEMPLATE_PATH;
      }
    }
  
		return $template;
	}

  /**
   * Makes the page context (wp_kirki.context) point to the utility page that holds the blocks,
   * like Kirki's own utility pages. Collections then send that page to the collection API, so
   * pagination and filters read their blocks from it.
   */
  private function set_utility_context( $type, $utility_page_id ) {
    \set_query_var( 'kirki_utility_page_type', $type );
    \set_query_var( 'kirki_utility_page_id', $utility_page_id );
  }

  private function is_product_index_page($template) {

    if ( strpos($template, 'kirki-ecommerce/resources/views/site/shop.php') !== false ) {
			return true;
		}
		return false;
  }

  private function is_product_single_page($template) {
    if ( strpos($template, 'kirki-ecommerce/resources/views/site/shop/single.php') !== false  ) {
      return true;
    }
    return false;
  }

  private function is_cart_page($template) {
    if ( strpos($template, 'kirki-ecommerce/resources/views/site/cart.php') !== false  ) {
      return true;
    }
    return false;
  }


}