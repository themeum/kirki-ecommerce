<?php
/** Store pages (product index, product details, cart): render their Kirki page. */
namespace Kirki\EcommerceElements;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\HelperFunctions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The store pages are made from Pages > Ecommerce (Ecommerce/src/main.js):
 *
 *   Storefront       utility page, type kirki_ecommerce_product_index
 *   Cart             utility page, type kirki_ecommerce_cart
 *   Product details  template (kirki_template), condition { type: 'kirki_ecommerce_products', where: 'single' }
 *
 * The product details page is a template so it gets Kirki's template features: the editor's item
 * selector (the product to preview, condition_items()), and SEO from the product's fields. The others show no item, so they stay utility pages.
 *
 * kirki-ecommerce routes these URLs to its own views; on template_include they are swapped for
 * the Kirki page, before Kirki picks the page's header and footer (TemplateRedirection, 9999).
 */
class TemplateInclude {
	public const PRODUCTS = 'kirki_ecommerce_products';

	/** kirki-ecommerce view => utility page type ('' for the product details template). */
	private const VIEWS = array(
		'kirki-ecommerce/resources/views/site/shop/single.php' => '',
		'kirki-ecommerce/resources/views/site/shop.php'        => 'kirki_ecommerce_product_index',
		'kirki-ecommerce/resources/views/site/cart.php'        => 'kirki_ecommerce_cart',
	);

	/** Utility page types of the store pages (kirki_utility_page_type_constant). */
	public function add_utility_page_type_constant( $constants ) {
		$constants['KIRKI_ECOM_PRODUCT_INDEX'] = 'kirki_ecommerce_product_index';
		$constants['KIRKI_ECOM_CART']          = 'kirki_ecommerce_cart';
		return $constants;
	}

	/**
	 * The products the editor's item selector lists for the product details template
	 * (kirki_template_condition_items, CollectionItem::get_items_from_condition()).
	 *
	 * @param array  $data       [['ID' => id, 'title' => title], ...]
	 * @param array  $conditions The template's conditions.
	 * @param string $search
	 * @param int    $limit
	 * @return array
	 */
	public function condition_items( $data, $conditions, $search, $limit ) {
		if ( ! self::is_product_details( (array) ( $conditions[0] ?? array() ) ) ) {
			return $data;
		}

		$query = CollectionQuery::from_args(
			array(
				'item_per_page' => $limit,
				'q'             => $search,
			)
		);
		foreach ( ( new ProductCollection() )->items( $query )->items as $product ) {
			$data[] = array(
				'ID'    => $product['id'] ?? '',
				'title' => $product['title'] ?? '',
			);
		}

		return $data;
	}

	/**
	 * Values of the product picked in the editor (or the first product) for the product details template's
	 * SEO preview (kirki_template_seo_post_data, PageSettings::get_seo_post_data()): field id => value.
	 *
	 * @param array      $data      Field id => value.
	 * @param array|null $condition The template's first condition.
	 * @param string     $item_id   The product picked in the editor, '' for none.
	 * @return array
	 */
	public function seo_post_data( $data, $condition, $item_id ) {
		if ( ! self::is_product_details( (array) $condition ) ) {
			return $data;
		}

		$collection = new ProductCollection();
		$product    = $item_id ? $collection->find_item( $item_id ) : null;
		if ( empty( $product ) ) {
			$query   = CollectionQuery::from_args( array( 'item_per_page' => 1 ) );
			$product = $collection->items( $query )->items[0] ?? null;
		}
		if ( empty( $product ) ) {
			return $data;
		}

		foreach ( $collection->fields() as $field ) {
			$value                = (string) $collection->field_value( $product, $field['id'] );
			$data[ $field['id'] ] = 'image' === $field['type'] ? array( 'url' => $value ) : $value;
		}

		return $data;
	}

	/**
	 * A product details template without a saved SEO title shows the product's title as its SEO title in
	 * the editor (kirki_page_seo_settings, PageSettings::get_page_settings_data()); saving the settings keeps
	 * it. The frontend falls back to the product's title the same way (default_document_title()).
	 *
	 * @param array|string $seo_settings Saved SEO settings, '' when none.
	 * @param \WP_Post     $post
	 * @return array|string
	 */
	public function default_seo_settings( $seo_settings, $post ) {
		$conditions = get_post_meta( $post->ID, 'kirki_template_conditions', true );
		if ( ! empty( $seo_settings['seoSettings']['seoTitleTag']['value'] ) || ! self::is_product_details( (array) ( $conditions[0] ?? array() ) ) ) {
			return $seo_settings;
		}

		$seo_settings = is_array( $seo_settings ) ? $seo_settings : array();

		$seo_settings['seoSettings']['seoTitleTag']['value'] = array(
			array(
				'type'  => 'kirki_ecommerce_product',
				'value' => 'title',
			),
		);

		return $seo_settings;
	}

	/**
	 * A product details page without an SEO title (e.g. a template made before the default, or a cleared
	 * title) is titled with its product. Runs after Kirki's SEO title (PluginInitEvents, 10).
	 *
	 * @param array $parts document_title_parts.
	 * @return array
	 */
	public function default_document_title( $parts ) {
		$product = get_query_var( 'kirki_ecommerce_product' );
		if ( empty( $parts['title'] ) && is_array( $product ) && ! empty( $product['title'] ) ) {
			$parts['title'] = $product['title'];
		}

		return $parts;
	}

	/**
	 * The store URL of a store page for the editor (kirki_page_preview_url, PageUrl::get_preview_url()):
	 * the shop, the cart, or the first product for the product details template.
	 *
	 * @param string $url     '' to keep Kirki's URL.
	 * @param int    $page_id
	 * @return string
	 */
	public function preview_url( $url, $page_id ) {
		if ( ! class_exists( Url::class ) ) {
			return $url;
		}

		$utility_type = get_post_meta( $page_id, 'kirki_utility_page_type', true );
		if ( 'kirki_ecommerce_product_index' === $utility_type ) {
			return Url::get_shop_url();
		}
		if ( 'kirki_ecommerce_cart' === $utility_type ) {
			return Url::get_cart_url();
		}

		$conditions = get_post_meta( $page_id, 'kirki_template_conditions', true );
		if ( ! self::is_product_details( (array) ( $conditions[0] ?? array() ) ) ) {
			return $url;
		}

		$query   = CollectionQuery::from_args( array( 'item_per_page' => 1 ) );
		$product = ( new ProductCollection() )->items( $query )->items[0] ?? null;

		return empty( $product['slug'] ) ? $url : Url::get_product_url( $product['slug'] );
	}

	private static function is_product_details( array $condition ): bool {
		return self::PRODUCTS === ( $condition['type'] ?? '' ) && 'single' === ( $condition['where'] ?? '' );
	}

	public function may_be_change_template( $template ) {
		foreach ( self::VIEWS as $view => $utility_type ) {
			if ( false === strpos( (string) $template, $view ) ) {
				continue;
			}

			$options = '' === $utility_type ? $this->product_details_options() : $this->utility_options( $utility_type );
			if ( ! $options ) {
				return $template;
			}

			$page_id = $options['kirki_template_id'];
			set_query_var(
				'kirki_custom_data',
				array(
					'kirki_template_content' => apply_filters( 'kirki_html_generator', '', $page_id, $options ),
					'kirki_template_id'      => $page_id,
				)
			);

			return KIRKI_FULL_CANVAS_TEMPLATE_PATH;
		}

		return $template;
	}

	/**
	 * Render options of the product details template with the URL's product, null without one.
	 */
	private function product_details_options(): ?array {
		$template_id = self::find_template();
		if ( ! $template_id ) {
			return null;
		}

		global $wp_query;
		$slug    = sanitize_title( (string) ( $wp_query->query_vars['kirki_ecommerce_p_slug'] ?? '' ) );
		$product = ( new ProductCollection() )->find_item( $slug, 'slug' );
		if ( empty( $product ) ) {
			return null;
		}

		// For the template's SEO fields (Preview::getSeoValue()).
		set_query_var( 'kirki_ecommerce_product', $product );

		return array(
			'kirki_template_id'       => $template_id,
			// itemType makes the page act like a product collection item, so a collection
			// with relation "Inherit" gets this product as its parent (related products).
			'itemType'                => 'kirki_ecommerce_product',
			'kirki_ecommerce_product' => $product,
		);
	}

	/**
	 * Render options of a utility store page, null without one. The page context (wp_kirki.context)
	 * points to the utility page, like Kirki's own utility pages, so collections send it to the
	 * collection API and pagination and filters read their blocks from it.
	 */
	private function utility_options( string $type ): ?array {
		$page = HelperFunctions::find_utility_page_for_this_context( $type );
		if ( ! $page ) {
			return null;
		}

		set_query_var( 'kirki_utility_page_type', $type );
		set_query_var( 'kirki_utility_page_id', $page['id'] );

		return array(
			'kirki_template_id'     => $page['id'],
			'kirki_utility_page_id' => $page['id'],
		);
	}

	/**
	 * The published product details template.
	 *
	 * @return int Template post id, 0 when there is none.
	 */
	public static function find_template(): int {
		$ids = get_posts(
			array(
				'post_type'   => 'kirki_template',
				'post_status' => 'publish',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $ids as $id ) {
			$condition = get_post_meta( $id, 'kirki_template_conditions', true )[0] ?? array();
			if ( self::is_product_details( (array) $condition ) ) {
				return (int) $id;
			}
		}

		return 0;
	}
}
