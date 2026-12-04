<?php
/** Kirki Ecommerce products collection source. */
namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionResult;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\EcommerceElements\Resource\AttributeResource;
use Kirki\EcommerceElements\Resource\ProductResource;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductCollection extends CollectionSource {
	public function collection_type() {
		return 'kirki_ecommerce_products';
	}

	public function item_type() {
		return 'kirki_ecommerce_product';
	}

	public function title() {
		return __( 'Products', 'kirki-ecommerce' );
	}

	public function group() {
		return __( 'Ecommerce', 'kirki-ecommerce' );
	}

	public function is_available() {
		return ProductResource::is_available();
	}

	public function fields() {
		return array(
			array( 'id' => 'image', 'title' => __( 'Image', 'kirki-ecommerce' ), 'type' => 'image' ),
			array( 'id' => 'title', 'title' => __( 'Title', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'ribbon', 'title' => __( 'Ribbon', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'ribbon_color', 'title' => __( 'Ribbon color', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'description', 'title' => __( 'Description', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'category_title', 'title' => __( 'Category', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'slug', 'title' => __( 'Slug', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'sku', 'title' => __( 'SKU', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'display_price', 'title' => __( 'Price', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'display_price_amount', 'title' => __( 'Price amount', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'currency_symbol', 'title' => __( 'Currency symbol', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'display_sale_price', 'title' => __( 'Sale price', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'display_sale_price_amount', 'title' => __( 'Sale price amount', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'base_price', 'title' => __( 'Base price', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'base_sale_price', 'title' => __( 'Base sale price', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'currency', 'title' => __( 'Currency', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'inventory', 'title' => __( 'Inventory', 'kirki-ecommerce' ), 'type' => 'number' ),
			array( 'id' => 'availability_label', 'title' => __( 'Availability', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'availability_status', 'title' => __( 'Availability status', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'status', 'title' => __( 'Status', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'created_at', 'title' => __( 'Created at', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'updated_at', 'title' => __( 'Updated at', 'kirki-ecommerce' ), 'type' => 'text' ),
			// The product's SEO from the plugin (ProductResource::seo()), for the product details template's SEO settings.
			array( 'id' => 'seo_title', 'title' => __( 'SEO title', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'seo_description', 'title' => __( 'SEO description', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'seo_keywords', 'title' => __( 'SEO keywords', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'og_title', 'title' => __( 'Open Graph title', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'og_description', 'title' => __( 'Open Graph description', 'kirki-ecommerce' ), 'type' => 'text' ),
			array( 'id' => 'og_image', 'title' => __( 'Open Graph image', 'kirki-ecommerce' ), 'type' => 'image' ),
		);
	} 

	/**
	 * One entry per filter wrapper. Attributes become a color swatch filter (type 'color')
	 * or a checkbox list; the id is the attribute slug, e.g. ?filter[material]=7,8.
	 */
	public function filters() {
		$filters = array(
			$this->filter_option( 'category', __( 'Category', 'kirki-ecommerce' ), 'filter-category' ),
			$this->filter_option( 'brand', __( 'Brand', 'kirki-ecommerce' ), 'filter-brand' ),
			$this->filter_option( 'price', __( 'Price', 'kirki-ecommerce' ), 'filter-price' ),
		);

		// Attributes used by a published product come first. A wrapper without a key (shop page
		// template / prebuilt) takes the first filter of its type, so it gets one with options.
		$used       = array_flip( AttributeResource::used_ids() );
		$attributes = AttributeResource::all();
		usort(
			$attributes,
			function ( $a, $b ) use ( $used ) {
				return isset( $used[ $b['id'] ] ) <=> isset( $used[ $a['id'] ] );
			}
		);

		foreach ( $attributes as $attribute ) {
			$type      = 'color' === $attribute['type'] ? 'filter-color' : 'filter-list';
			$filters[] = $this->filter_option( $attribute['slug'], $attribute['name'], $type );
		}

		$filters[] = $this->filter_option( 'stock', __( 'Stock', 'kirki-ecommerce' ), 'filter-list' );

		return $filters;
	}

	public function sorts() {
		return array( $this->filter_option( 'sort', __( 'Sort', 'kirki-ecommerce' ), 'sort' ) );
	}

	/**
	 * Sort values of the sort wrapper (?filter[sort]=low_to_high) => product list sorting.
	 */
	public const SORTS = array(
		'newest'      => array( 'created_at', 'desc' ),
		'oldest'      => array( 'created_at', 'asc' ),
		'low_to_high' => array( 'low_to_high', 'asc' ),
		'high_to_low' => array( 'high_to_low', 'desc' ),
		'title'       => array( 'title', 'asc' ),
	);

	/**
	 * @param string $id    Filter key, also its URL key.
	 * @param string $title
	 * @param string $type  Wrapper type; its insert preset is assets/presets/templates/collection-filters/<type>.json (registered in assets/presets/index.json as collection-<type>).
	 * @return array
	 */
	private function filter_option( $id, $title, $type ) {
		return array(
			'id'     => $id,
			'title'  => $title,
			'type'   => $type,
			'preset' => KIRKI_ECOM_ELEMENTS_URL . 'assets/presets/templates/collection-filters/' . $type . '.json',
		);
	}

	public function items( CollectionQuery $query ) {
		$related = $this->related_filters( $query );

		// A product without categories has no related products.
		if ( false === $related ) {
			return new CollectionResult( array(), 0 );
		}

		// Related products leave out the product they are shown on.
		$exclude_id = $related ? (int) $query->parent_id : 0;

		return $this->items_with_offset(
			$query,
			function ( $page, $limit ) use ( $exclude_id, $query, $related ) {
				$filters = array_merge(
					array(
						'status'     => 'published',
						'search'     => $query->search,
						'page'       => $page,
						'limit'      => $limit,
						'sort_by'    => $query->sort_by,
						'sort_order' => $query->sort_order,
					),
					$this->selected_filters( $query )
				);

				// Related products: keep only the picked categories the product also has.
				if ( $related ) {
					$categories = $related['category_ids'];
					if ( isset( $filters['category_ids'] ) ) {
						$categories = array_values( array_intersect( $filters['category_ids'], $categories ) );
					}
					if ( ! $categories ) {
						return array( array(), 0 );
					}
					$filters['category_ids'] = $categories;
				}

				// Storefront collection items receive the formatted prices from these product rows.
				return ProductResource::paginate( $filters, $exclude_id );
			}
		);
	}

	/**
	 * Number of published products the picked filters leave, e.g. for "Show 24 results".
	 *
	 * @param array  $filters Picked values, key => ids: ['color' => ['2'], 'price' => ['10-50']].
	 * @param string $search  The search of the page (?q=).
	 * @return int
	 */
	public function count( array $filters, string $search = '' ): int {
		// Called directly (result count, /filters/count), not through the registered sources.
		if ( ! $this->is_available() ) {
			return 0;
		}

		$query = CollectionQuery::from_args(
			array(
				'item_per_page'    => 1,
				'q'                => $search,
				'external_filters' => $filters,
			)
		);

		return $this->items( $query )->total;
	}

	/**
	 * Related products: a collection with relation "Yes" or "Inherit" inside a product (the product
	 * details page, or a product collection item) lists the products that share a category with it.
	 * The editor sends no parent type, so there the collection shows any products as a preview.
	 *
	 * @param CollectionQuery $query
	 * @return array|false Product list filters (empty when not related), false when the product has no category.
	 */
	private function related_filters( CollectionQuery $query ) {
		if ( $this->item_type() !== $query->parent_type || ! $query->parent_id ) {
			return array();
		}

		$category_ids = ProductResource::category_ids( (int) $query->parent_id );
		if ( ! $category_ids ) {
			return false;
		}

		return array( 'category_ids' => $category_ids );
	}

	/**
	 * One published product, by id, or by another column such as slug (product details page URL).
	 *
	 * @param int|string $id     e.g. 12, or 'cotton-tote' with $column 'slug'.
	 * @param string     $column 'id' when not given.
	 * @return array|null
	 */
	public function find_item( $id, $column = 'id' ) {
		// The editor looks up the row by product ID and uses the same price fields as the listing.
		return ProductResource::find( 'id' === $column ? (int) $id : (string) $id, $column );
	}

	/**
	 * Values picked in the filter and sort wrappers => product list filters.
	 *
	 * @param CollectionQuery $query
	 * @return array e.g. ['category_ids' => [3], 'min_price' => 10.0, 'sort_by' => 'title']
	 */
	private function selected_filters( CollectionQuery $query ) {
		$selected = $query->selected_filters;
		$filters  = array();

		if ( ! empty( $selected['category'] ) ) {
			$filters['category_ids'] = array_map( 'intval', $selected['category'] );
		}

		if ( ! empty( $selected['brand'] ) ) {
			$filters['brand_ids'] = array_map( 'intval', $selected['brand'] );
		}

		// ponytail: values of different attributes are OR-ed (any picked value matches).
		$attribute_value_ids = array();
		foreach ( AttributeResource::all() as $attribute ) {
			if ( ! empty( $selected[ $attribute['slug'] ] ) ) {
				$attribute_value_ids = array_merge( $attribute_value_ids, array_map( 'intval', $selected[ $attribute['slug'] ] ) );
			}
		}
		if ( $attribute_value_ids ) {
			$filters['attribute_value_ids'] = $attribute_value_ids;
		}

		// Both stock options picked is the same as none.
		if ( ! empty( $selected['stock'] ) && 1 === count( $selected['stock'] ) ) {
			$filters['availability_status'] = (string) $selected['stock'][0];
		}

		// ?filter[price]=10-50 is in the slider's display currency. ProductService queries base prices.
		if ( ! empty( $selected['price'] ) ) {
			$range = ProductResource::base_price_range( array_map( 'floatval', explode( '-', (string) $selected['price'][0], 2 ) ) );
			if ( ! empty( $range[0] ) ) {
				$filters['min_price'] = $range[0];
			}
			if ( ! empty( $range[1] ) ) {
				$filters['max_price'] = $range[1];
			}
		}

		$sort = (string) ( $selected['sort'][0] ?? '' );
		if ( isset( self::SORTS[ $sort ] ) ) {
			$filters['sort_by']    = self::SORTS[ $sort ][0];
			$filters['sort_order'] = self::SORTS[ $sort ][1];
		}

		return $filters;
	}
}
