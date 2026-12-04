<?php
/** Sort options of the product list. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Ids are the keys of ProductCollection::SORTS. */
class SortItems extends FilterItems {
	protected function options( array $filter ): array {
		return self::sorts();
	}

	/** Sort options, the first one is the default order of a product collection. */
	public static function sorts(): array {
		return array(
			array( 'id' => 'newest', 'title' => __( 'Newest', 'kirki-ecommerce' ) ),
			array( 'id' => 'oldest', 'title' => __( 'Oldest', 'kirki-ecommerce' ) ),
			array( 'id' => 'low_to_high', 'title' => __( 'Price: low to high', 'kirki-ecommerce' ) ),
			array( 'id' => 'high_to_low', 'title' => __( 'Price: high to low', 'kirki-ecommerce' ) ),
			array( 'id' => 'title', 'title' => __( 'Name', 'kirki-ecommerce' ) ),
		);
	}
}
