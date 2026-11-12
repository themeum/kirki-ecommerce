<?php
/** Checkbox list filter: the values of one product attribute, or the stock options. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Renderers\Traits\AttributeValues;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Item asset: filter-list-item (kirki-ecom-item type "list"). */
class FilterListItems extends FilterItems {
	use AttributeValues;

	/**
	 * @return array[] [['id' => '31', 'title' => 'Cotton', 'count' => 4], ...]
	 */
	protected function options( array $filter ): array {
		if ( 'stock' === $filter['key'] ) {
			return array(
				array( 'id' => 'in_stock', 'title' => __( 'In stock', 'kirki' ) ),
				array( 'id' => 'out_of_stock', 'title' => __( 'Out of stock', 'kirki' ) ),
			);
		}

		$options = array();
		foreach ( $this->attribute_values( $filter['key'] ) as $row ) {
			$options[] = array(
				'id'    => (string) $row['id'],
				'title' => $row['value'],
				'count' => $row['count'],
			);
		}

		return $options;
	}
}
