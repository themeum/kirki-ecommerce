<?php
/** Kirki Ecommerce products collection source. */
namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionResult;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\Ecommerce\App\DTO\Product\ProductListFilterDTO;
use Kirki\Ecommerce\App\DTO\Attribute\AttributeListFilterDTO;
use Kirki\Ecommerce\App\Resources\AttributeResource;
use Kirki\Ecommerce\App\Services\AttributeService;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Resources\Product\ProductListWithVariantsResource;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;

use function Kirki\Ecommerce\Framework\app;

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
		return __( 'Products', 'kirki' );
	}

	public function group() {
		return __( 'Ecommerce', 'kirki' );
	}

	public function is_available() {
		return defined( 'KIRKI_ECOMMERCE_VERSION' )
			&& class_exists( ProductService::class )
			&& class_exists( ProductListFilterDTO::class )
			&& class_exists( ProductListWithVariantsResource::class );
	}

	public function fields() {
		return array(
			array( 'id' => 'image', 'title' => __( 'Image', 'kirki' ), 'type' => 'image' ),
			array( 'id' => 'title', 'title' => __( 'Title', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'ribbon', 'title' => __( 'Ribbon', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'ribbon_color', 'title' => __( 'Ribbon color', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'description', 'title' => __( 'Description', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'category_title', 'title' => __( 'Category', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'slug', 'title' => __( 'Slug', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'sku', 'title' => __( 'SKU', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'display_price', 'title' => __( 'Price', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'display_sale_price', 'title' => __( 'Sale price', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'base_price', 'title' => __( 'Base price', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'base_sale_price', 'title' => __( 'Base sale price', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'inventory', 'title' => __( 'Inventory', 'kirki' ), 'type' => 'number' ),
			array( 'id' => 'availability_label', 'title' => __( 'Availability', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'availability_status', 'title' => __( 'Availability status', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'status', 'title' => __( 'Status', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'created_at', 'title' => __( 'Created at', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'updated_at', 'title' => __( 'Updated at', 'kirki' ), 'type' => 'text' ),
		);
	}

	/**
	 * One entry per filter wrapper. Attributes become a color swatch filter (type 'color')
	 * or a checkbox list; the id is the attribute slug, e.g. ?filter[material]=7,8.
	 */
	public function filters() {
		$filters = array(
			$this->filter_option( 'category', __( 'Category', 'kirki' ), 'filter-category' ),
			$this->filter_option( 'brand', __( 'Brand', 'kirki' ), 'filter-brand' ),
			$this->filter_option( 'price', __( 'Price', 'kirki' ), 'filter-price' ),
		);

		// Attributes used by a published product come first. A wrapper without a key (shop page
		// template / prebuilt) takes the first filter of its type, so it gets one with options.
		$used       = array_flip( self::used_attribute_ids() );
		$attributes = self::attributes();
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

		$filters[] = $this->filter_option( 'stock', __( 'Stock', 'kirki' ), 'filter-list' );

		return $filters;
	}

	public function sorts() {
		return array( $this->filter_option( 'sort', __( 'Sort', 'kirki' ), 'sort' ) );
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
	 * Product attributes with their values (AttributeService + AttributeResource), cached per
	 * request: filters() runs for every collection option list.
	 *
	 * @return array[] [['id' => 1, 'name' => 'Color', 'slug' => 'color', 'type' => 'color',
	 *                   'values' => [['id' => 5, 'value' => 'Red', 'color' => '#FF0000', 'media' => ...]]], ...]
	 */
	public static function attributes() {
		static $attributes = null;

		if ( null === $attributes ) {
			$attributes = array();

			if ( class_exists( AttributeService::class ) ) {
				$rows = AttributeResource::collection(
					app( AttributeService::class )->all(
						AttributeListFilterDTO::from_array(
							array(
								'sort_by'    => 'id',
								'sort_order' => 'asc',
							)
						)
					)
				);

				// Resources serialize recursively (values are resources too).
				foreach ( (array) json_decode( wp_json_encode( $rows ), true ) as $attribute ) {
					$attributes[] = array(
						'id'     => (int) $attribute['id'],
						'name'   => wp_strip_all_tags( (string) $attribute['name'] ),
						'slug'   => sanitize_key( (string) $attribute['slug'] ),
						'type'   => (string) $attribute['type'],
						'values' => (array) ( $attribute['values'] ?? array() ),
					);
				}
			}
		}

		return $attributes;
	}

	/**
	 * Ids of the attributes that have a value on a published product. Uses the product's
	 * attribute_values, the same link as the filter option counts (ProductService attribute_value_ids).
	 * Two queries (product ids, then their values eager loaded), cached per request.
	 *
	 * @return int[]
	 */
	private static function used_attribute_ids() {
		static $ids = null;

		if ( null === $ids ) {
			$ids = Product::with( 'attribute_values' )
				->select( 'id' )
				->where( 'status', 'published' )
				->get()
				->flat_map(
					function ( $product ) {
						return $product->attribute_values->pluck( 'attribute_id' )->all();
					}
				)
				->unique()
				->values()
				->all();
		}

		return $ids;
	}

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

		$service = $related ? $this->service_without( (int) $query->parent_id ) : app( ProductService::class );

		return $this->items_with_offset(
			$query,
			function ( $page, $limit ) use ( $service, $query, $related ) {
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

				$paginator = $service->paginate_with_variants( ProductListFilterDTO::from_array( $filters ) );
				$products  = ProductListWithVariantsResource::paginated( $paginator );
				$models    = $paginator->items()->all();
				$items     = array();
				foreach ( $products['results'] as $index => $product ) {
					$items[] = $this->product_item( $product, $models[ $index ] ?? null );
				}

				return array( $items, $products['total'] );
			}
		);
	}

	/**
	 * The product service, with one product left out of its list query. Related products use it
	 * to hide the product they are shown on. Excluding it in SQL keeps every page and the total exact.
	 * ProductListFilterDTO has no "exclude" filter, so the subclass adds the condition.
	 *
	 * @param int $product_id
	 * @return ProductService
	 */
	private function service_without( $product_id ) {
		return new class( $product_id ) extends ProductService {
			private $product_id;

			public function __construct( $product_id ) {
				$this->product_id = $product_id;
			}

			protected function apply_filters( QueryBuilder $query, ProductListFilterDTO $filters ) {
				return parent::apply_filters( $query, $filters )->where_not( 'id', $this->product_id );
			}
		};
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

		$product = Product::with( 'categories' )->find( (int) $query->parent_id );
		if ( ! $product || $product->categories->is_empty() ) {
			return false;
		}

		return array( 'category_ids' => array_map( 'intval', $product->categories->pluck( 'id' )->all() ) );
	}

	public function find_item( $id ) {
		$product = app( ProductService::class )->find( (int) $id );
		if ( 'published' !== $product->status ) {
			return null;
		}

		return $this->product_item( ProductListWithVariantsResource::make( $product ), $product );
	}

	/**
	 * Same as find_item() but looked up by slug (product details page URL).
	 *
	 * @param string $slug
	 * @return array|null
	 */
	public function find_item_by_slug( $slug ) {
		if ( ! class_exists( Product::class ) ) {
			return null;
		}

		$product = Product::with(
			array( 'brand', 'categories', 'tags', 'collections', 'attributes', 'attribute_values', 'variants.attribute_values', 'media' )
		)->where( 'slug', (string) $slug )->first();

		if ( ! $product || 'published' !== $product->status ) {
			return null;
		}

		return $this->product_item( ProductListWithVariantsResource::make( $product ), $product );
	}

	/**
	 * Flatten a ProductListWithVariantsResource row into plain field values.
	 *
	 * @param array  $product
	 * @param object $model Product model with its attributes loaded.
	 * @return array
	 */
	public function product_item( $product, $model = null ) {
		$item = array( 'id' => (int) $product['id'] );
		$item['ribbon']       = $model ? (string) ( $model->ribbon ?? '' ) : '';
		$item['ribbon_color'] = $model ? (string) ( $model->ribbon_color ?? '' ) : '';

		foreach ( array( 'title', 'slug', 'image', 'sku', 'inventory', 'availability_status', 'availability_label', 'status', 'created_at', 'updated_at' ) as $field ) {
			$item[ $field ] = $this->plain_value( $product[ $field ] ?? '' );
		}

		// Prices are shown formatted with the currency, as the storefront does.
		foreach ( array( 'base_price', 'display_price', 'base_sale_price', 'display_sale_price' ) as $field ) {
			$money          = $product[ $field . '_money_object' ] ?? null;
			$item[ $field ] = $money ? $this->plain_value( $money->display ?? '' ) : '';
		}

		$item['description'] = $model ? wp_strip_all_tags( (string) $model->description ) : '';
		// The product list and find_item() load the categories with the product.
		$item['category_title'] = $model ? wp_strip_all_tags( (string) ( $model->categories->first()->name ?? '' ) ) : '';
		$item['media']       = array();
		if ( $model && $model->media ) {
			foreach ( $model->media->all() as $media ) {
				$image = $this->product_image( (int) ( $media->ID ?? $media->id ?? 0 ) );
				if ( $image ) {
					$item['media'][] = $image;
				}
			}
		}
		$item['attributes']  = $model ? $this->selector_attributes( $product['attributes'] ?? array(), $product['variants'] ?? array(), $model ) : array();
		$item['variants']    = array();
		foreach ( $product['variants'] ?? array() as $variant ) {
			$item['variants'][] = array(
				'id'                  => (int) ( $variant['id'] ?? 0 ),
				'attribute_values'    => array_map( 'intval', $variant['attribute_values'] ?? array() ),
				'availability_status' => (string) ( $variant['availability_status'] ?? '' ),
				'track_inventory'     => (bool) ( $variant['track_inventory'] ?? false ),
				'allow_back_order'    => (bool) ( $variant['allow_back_order'] ?? false ),
				'in_stock'            => (bool) ( $variant['in_stock'] ?? false ),
				'available_quantity'  => (int) ( $variant['available_quantity'] ?? 0 ),
				'media'               => $this->product_image( (int) ( $variant['media']['id'] ?? 0 ) ),
			);
			if ( ! empty( $variant['is_default'] ) ) {
				$item['selected_variant_id']     = (int) ( $variant['id'] ?? 0 );
				$item['selected_variant_status'] = (string) ( $variant['availability_status'] ?? '' );
			}
		}
		if ( ! isset( $item['selected_variant_status'] ) ) {
			$item['selected_variant_id']     = $item['variants'][0]['id'] ?? 0;
			$item['selected_variant_status'] = $item['variants'][0]['availability_status'] ?? $item['availability_status'];
		}

		// The variant add to cart / add to wishlist use (data-variant-id) until the variant picker chooses another.
		$item['default_variant_id'] = (int) $item['selected_variant_id'];

		return $item;
	}

	/** Resolve one product or variant attachment for the gallery. */
	private function product_image( int $id ): ?array {
		if ( $id <= 0 ) {
			return null;
		}

		$url = wp_get_attachment_image_url( $id, 'large' );
		if ( ! $url ) {
			return null;
		}

		return array(
			'id'    => $id,
			'url'   => $url,
			'thumb' => wp_get_attachment_image_url( $id, 'medium' ) ?: $url,
			'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
		);
	}

	private function selector_attributes( $attributes, $variants, $product ) {
		// Ecommerce owns the attribute/value grouping; selectors only add display state.
		$default_variant = null;
		foreach ( $variants as $variant ) {
			if ( ! empty( $variant['is_default'] ) ) {
				$default_variant = $variant;
				break;
			}
		}
		$default_variant = $default_variant ?? ( $variants[0] ?? null );
		$selected_ids    = array_fill_keys( $default_variant['attribute_values'] ?? array(), true );

		$types = array();
		foreach ( $product->attributes->all() as $attribute ) {
			$types[ (int) $attribute->id ] = (string) $attribute->type;
		}

		foreach ( $attributes as &$attribute ) {
			$attribute_id                  = (int) $attribute['id'];
			$attribute['name']              = wp_strip_all_tags( (string) $attribute['name'] );
			$attribute['type']              = $types[ $attribute_id ] ?? '';
			$attribute['selected_value_id'] = null;
			foreach ( $attribute['values'] as &$value ) {
				$value['value'] = wp_strip_all_tags( (string) $value['value'] );
				if ( isset( $selected_ids[ $value['id'] ] ) ) {
					$attribute['selected_value_id'] = (int) $value['id'];
				}
			}
			unset( $value );
		}
		unset( $attribute );

		return $attributes;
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
		foreach ( self::attributes() as $attribute ) {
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

		// ?filter[price]=10-50
		if ( ! empty( $selected['price'] ) ) {
			$range = array_map( 'floatval', explode( '-', (string) $selected['price'][0] ) );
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

	private function plain_value( $value ) {
		if ( $value instanceof \DateTimeInterface ) {
			return $value->format( DATE_ATOM );
		}

		return is_scalar( $value ) ? wp_strip_all_tags( (string) $value ) : '';
	}
}
