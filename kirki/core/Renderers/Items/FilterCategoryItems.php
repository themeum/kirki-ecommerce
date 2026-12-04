<?php
/** Category filter options, nested by parent category. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Resource\CategoryResource;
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
		$by_id  = array();
		$parent = array();

		foreach ( CategoryResource::all() as $category ) {
			$id            = (string) $category['id'];
			$parent[ $id ] = $category['parent_id'] ? (string) $category['parent_id'] : '';
			$by_id[ $id ]  = array(
				'id'       => $id,
				'title'    => $category['title'],
				'slug'     => $category['slug'],
				'count'    => $category['count'],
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
