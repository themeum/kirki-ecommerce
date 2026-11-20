<?php
/** Brand filter options. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Resource\BrandResource;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FilterBrandItems extends FilterItems {
	protected function item_type(): string {
		return 'kirki_ecommerce_brand';
	}

	protected function options( array $filter ): array {
		$options = array();

		foreach ( BrandResource::all() as $brand ) {
			$options[] = array(
				'id'    => (string) $brand['id'],
				'title' => $brand['title'],
				'slug'  => $brand['slug'],
				'count' => $brand['count'],
			);
		}

		return $options;
	}
}
