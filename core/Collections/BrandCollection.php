<?php
/** Kirki Ecommerce brands collection source, used as a product filter. */
namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\Ecommerce\App\Models\Brand;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BrandCollection extends CollectionSource {
	public function collection_type() {
		return 'kirki_ecommerce_brands';
	}

	public function item_type() {
		return 'kirki_ecommerce_brand';
	}

	public function title() {
		return __( 'Brands', 'kirki' );
	}

	public function group() {
		return __( 'Ecommerce', 'kirki' );
	}

	public function is_available() {
		return defined( 'KIRKI_ECOMMERCE_VERSION' ) && class_exists( Brand::class );
	}

	public function fields() {
		return array(
			array( 'id' => 'title', 'title' => __( 'Name', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'slug', 'title' => __( 'Slug', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'description', 'title' => __( 'Description', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'logo', 'title' => __( 'Logo', 'kirki' ), 'type' => 'image' ),
			array( 'id' => 'count', 'title' => __( 'Product count', 'kirki' ), 'type' => 'number' ),
		);
	}

	public function items( CollectionQuery $query ) {
		$brands = Brand::with_count( 'products' )->where( 'is_active', 1 );

		if ( '' !== $query->search ) {
			$brands->where( 'name', 'like', '%' . $query->search . '%' );
		}

		$brands->order_by( 'name' );

		return $this->items_with_offset(
			$query,
			function ( $page, $limit ) use ( $brands ) {
				$result = ( clone $brands )->paginate( $limit, $page )->to_array();

				return array( array_map( array( $this, 'brand_item' ), $result['results'] ), $result['total'] );
			}
		);
	}

	public function find_item( $id ) {
		$brand = Brand::with_count( 'products' )->find( (int) $id );

		return $brand ? $this->brand_item( $brand->to_array() ) : null;
	}

	private function brand_item( $brand ) {
		return array(
			'id'          => (int) $brand['id'],
			'title'       => wp_strip_all_tags( (string) $brand['name'] ),
			'slug'        => (string) $brand['slug'],
			'description' => wp_strip_all_tags( (string) $brand['description'] ),
			'logo'        => (string) $brand['logo'],
			'count'       => (int) $brand['products_count'],
		);
	}
}
