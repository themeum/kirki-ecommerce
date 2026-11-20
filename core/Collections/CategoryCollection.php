<?php
/** Kirki Ecommerce categories collection source, used as a product filter. */
namespace Kirki\EcommerceElements\Collections;

use Kirki\App\ExternalCollections\CollectionQuery;
use Kirki\App\ExternalCollections\CollectionSource;
use Kirki\Ecommerce\App\Models\Category;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CategoryCollection extends CollectionSource {
	public function collection_type() {
		return 'kirki_ecommerce_categories';
	}

	public function item_type() {
		return 'kirki_ecommerce_category';
	}

	public function title() {
		return __( 'Categories', 'kirki' );
	}

	public function group() {
		return __( 'Ecommerce', 'kirki' );
	}

	public function is_available() {
		return defined( 'KIRKI_ECOMMERCE_VERSION' ) && class_exists( Category::class );
	}

	public function fields() {
		return array(
			array( 'id' => 'title', 'title' => __( 'Name', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'slug', 'title' => __( 'Slug', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'description', 'title' => __( 'Description', 'kirki' ), 'type' => 'text' ),
			array( 'id' => 'image', 'title' => __( 'Image', 'kirki' ), 'type' => 'image' ),
			array( 'id' => 'count', 'title' => __( 'Product count', 'kirki' ), 'type' => 'number' ),
		);
	}

	/**
	 * Top-level categories, or the children of the parent category when the
	 * collection is nested inside another categories collection.
	 */
	public function items( CollectionQuery $query ) {
		$categories = Category::with_count( 'products' )->where( 'is_active', 1 );

		if ( $query->parent_id && ! $query->related ) {
			$categories->where( 'parent_id', (int) $query->parent_id );
		} else {
			$categories->where_null( 'parent_id' );
		}

		if ( '' !== $query->search ) {
			$categories->where( 'name', 'like', '%' . $query->search . '%' );
		}

		$categories->order_by( 'ordering' );

		return $this->items_with_offset(
			$query,
			function ( $page, $limit ) use ( $categories ) {
				$result = ( clone $categories )->paginate( $limit, $page )->to_array();

				return array( array_map( array( $this, 'category_item' ), $result['results'] ), $result['total'] );
			}
		);
	}

	public function find_item( $id ) {
		$category = Category::with_count( 'products' )->find( (int) $id );

		return $category ? $this->category_item( $category->to_array() ) : null;
	}

	private function category_item( $category ) {
		return array(
			'id'          => (int) $category['id'],
			'parent_id'   => (int) $category['parent_id'],
			'title'       => wp_strip_all_tags( (string) $category['name'] ),
			'slug'        => (string) $category['slug'],
			'description' => wp_strip_all_tags( (string) $category['description'] ),
			'image'       => (string) $category['image'],
			'count'       => (int) $category['products_count'],
		);
	}
}
