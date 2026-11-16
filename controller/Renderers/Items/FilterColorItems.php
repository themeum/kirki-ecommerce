<?php
/** Color swatch filter: the values of a color attribute. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Renderers\Traits\AttributeValues;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Item asset: filter-color-item (kirki-ecom-item type "color"). Item\ColorItem paints the
 * swatch from the option's color.
 */
class FilterColorItems extends FilterItems {
	use AttributeValues;

	/**
	 * @return array[] [['id' => '5', 'title' => 'Red', 'count' => 2, 'color' => '#FF0000'], ...]
	 */
	protected function options( array $filter ): array {
		$options = array();
		foreach ( $this->attribute_values( $filter['key'] ) as $row ) {
			$options[] = array(
				'id'    => (string) $row['id'],
				'title' => $row['value'],
				'count' => $row['count'],
				'color' => sanitize_hex_color( $row['color'] ) ?? '',
			);
		}

		return $options;
	}
}
