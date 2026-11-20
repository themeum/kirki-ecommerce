<?php
/** Category filter options, nested by parent category. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\Ecommerce\App\Models\Category;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FilterCategoryItems extends FilterItems {
	protected function item_type(): string {
		return 'kirki_ecommerce_category';
	}

	/**
	 * Active categories as a tree: one query, then children are attached to their parent.
	 * ponytail: `count` is the category's own products, not its subcategories' too.
	 */
	protected function options( array $filter ): array {
		if ( ! class_exists( Category::class ) ) {
			return array();
		}

		$rows   = Category::with_count( 'products' )->where( 'is_active', 1 )->order_by( 'ordering' )->get()->to_array();
		$by_id  = array();
		$parent = array();

		foreach ( $rows as $row ) {
			$id             = (string) $row['id'];
			$parent[ $id ]  = (string) $row['parent_id'];
			$by_id[ $id ]   = array(
				'id'       => $id,
				'title'    => wp_strip_all_tags( (string) $row['name'] ),
				'slug'     => (string) $row['slug'],
				'count'    => (int) $row['products_count'],
				'children' => array(),
			);
		}

		return $this->tree( $by_id, $parent, '' );
	}

	/**
	 * @return array[] Options whose parent is $parent_id, each with its own children.
	 */
	private function tree( array $by_id, array $parent, string $parent_id ): array {
		$options = array();

		foreach ( $by_id as $id => $option ) {
			// Categories whose parent is inactive (missing) are dropped with it.
			if ( $parent[ $id ] === $parent_id ) {
				$option['children'] = $this->tree( $by_id, $parent, $id );
				$options[]          = $option;
			}
		}

		return $options;
	}
}
