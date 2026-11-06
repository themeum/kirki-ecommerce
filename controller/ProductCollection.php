<?php
/** Kirki Ecommerce products collection source. */
namespace Kirki\EcommerceElements;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionResult;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\Ecommerce\App\DTO\Product\ProductListFilterDTO;
use Kirki\Ecommerce\App\Resources\Product\ProductListResource;
use Kirki\Ecommerce\App\Services\ProductService;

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
			&& class_exists( ProductListResource::class );
	}

	public function fields() {
		return array(
			array( 'id' => 'image', 'title' => __( 'Image', 'kirki' ), 'type' => 'image' ),
			array( 'id' => 'title', 'title' => __( 'Title', 'kirki' ), 'type' => 'text' ),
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

	public function filters() {
		return array( 'kirki_ecommerce_categories', 'kirki_ecommerce_brands' );
	}

	public function sorts() {
		return array(
			array( 'id' => 'date', 'title' => __( 'Date', 'kirki' ) ),
			array( 'id' => 'price', 'title' => __( 'Price', 'kirki' ) ),
			array( 'id' => 'title', 'title' => __( 'Title', 'kirki' ) ),
			array( 'id' => 'rating', 'title' => __( 'Rating', 'kirki' ) ),
		);
	}

	public function items( CollectionQuery $query ) {
		$service = new ProductService();

		return $this->items_with_offset(
			$query,
			function ( $page, $limit ) use ( $service, $query ) {
				$filters = ProductListFilterDTO::from_array(
					array(
						'status'       => 'published',
						'search'       => $query->search,
						'page'         => $page,
						'limit'        => $limit,
						'sort_by'      => $query->sort_by,
						'sort_order'   => $query->sort_order,
						'category_ids' => $this->selected_ids( $query, 'kirki_ecommerce_categories' ),
						'brand_ids'    => $this->selected_ids( $query, 'kirki_ecommerce_brands' ),
					)
				);

				$products = ProductListResource::paginated( $service->paginated( $filters ) );

				return array( array_map( array( $this, 'product_item' ), $products['results'] ), $products['total'] );
			}
		);
	}

	public function find_item( $id ) {
		$product = ( new ProductService() )->find( (int) $id );
		if ( 'published' !== $product->status ) {
			return null;
		}

		return $this->product_item( ProductListResource::make( $product ) );
	}

	/**
	 * Flatten a ProductListResource row into plain field values.
	 *
	 * @param array $product
	 * @return array
	 */
	public function product_item( $product ) {
		$item = array( 'id' => (int) $product['id'] );

		foreach ( array( 'title', 'slug', 'image', 'sku', 'inventory', 'availability_status', 'availability_label', 'status', 'created_at', 'updated_at' ) as $field ) {
			$item[ $field ] = $this->plain_value( $product[ $field ] ?? '' );
		}

		// Prices are shown formatted with the currency, as the storefront does.
		foreach ( array( 'base_price', 'display_price', 'base_sale_price', 'display_sale_price' ) as $field ) {
			$money          = $product[ $field . '_money_object' ] ?? null;
			$item[ $field ] = $money ? $this->plain_value( $money->display ?? '' ) : '';
		}

		return $item;
	}

	/**
	 * Ids picked in a linked filter, or null when none so the filter is skipped.
	 *
	 * @param CollectionQuery $query
	 * @param string          $collection_type
	 * @return int[]|null
	 */
	private function selected_ids( CollectionQuery $query, $collection_type ) {
		if ( empty( $query->selected_filters[ $collection_type ] ) ) {
			return null;
		}

		return array_map( 'intval', $query->selected_filters[ $collection_type ] );
	}

	private function plain_value( $value ) {
		if ( $value instanceof \DateTimeInterface ) {
			return $value->format( DATE_ATOM );
		}

		return is_scalar( $value ) ? wp_strip_all_tags( (string) $value ) : '';
	}
}