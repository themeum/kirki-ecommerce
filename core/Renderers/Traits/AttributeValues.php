<?php
/** Reads the values of one product attribute, for the attribute based filters. */
namespace Kirki\EcommerceElements\Renderers\Traits;

use Kirki\Ecommerce\App\DTO\Product\ProductListFilterDTO;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\EcommerceElements\Collections\ProductCollection;

use function Kirki\Ecommerce\Framework\app;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared by FilterListItems and FilterColorItems. Each one turns the values into its own options.
 * Data comes from the ecommerce plugin's services: AttributeService (via
 * ProductCollection::attributes()) and ProductService for the product counts.
 */
trait AttributeValues {
	/**
	 * Values of the attribute whose slug is $slug, with the number of published products using each.
	 * ponytail: one ProductService count query per value; add a grouped count to the plugin
	 * if attributes grow large.
	 *
	 * @param string $slug
	 * @return array[] [['id' => '5', 'value' => 'Red', 'color' => '#FF0000', 'count' => 2], ...]
	 */
	protected function attribute_values( string $slug ): array {
		$values = array();

		foreach ( ProductCollection::attributes() as $attribute ) {
			if ( $attribute['slug'] !== $slug ) {
				continue;
			}

			foreach ( $attribute['values'] as $value ) {
				$values[] = array(
					'id'    => (string) $value['id'],
					'value' => wp_strip_all_tags( (string) $value['value'] ),
					'color' => (string) ( $value['color'] ?? '' ),
					'count' => $this->product_count( (int) $value['id'] ),
				);
			}
		}

		return $values;
	}

	/**
	 * Published products that have the attribute value.
	 */
	private function product_count( int $attribute_value_id ): int {
		$page = app( ProductService::class )->paginated(
			ProductListFilterDTO::from_array(
				array(
					'status'              => 'published',
					'attribute_value_ids' => array( $attribute_value_id ),
					'limit'               => 1,
				)
			)
		)->to_array();

		return (int) ( $page['total'] ?? 0 );
	}
}
