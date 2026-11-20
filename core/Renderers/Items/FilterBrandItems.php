<?php
/** Brand filter options. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\Ecommerce\App\Models\Brand;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FilterBrandItems extends FilterItems {
	protected function item_type(): string {
		return 'kirki_ecommerce_brand';
	}

	protected function options( array $filter ): array {
		if ( ! class_exists( Brand::class ) ) {
			return array();
		}

		$options = array();

		foreach ( Brand::with_count( 'products' )->where( 'is_active', 1 )->order_by( 'name' )->get()->to_array() as $row ) {
			$options[] = array(
				'id'    => (string) $row['id'],
				'title' => wp_strip_all_tags( (string) $row['name'] ),
				'slug'  => (string) $row['slug'],
				'count' => (int) $row['products_count'],
			);
		}

		return $options;
	}
}
