<?php
/** Checkbox list filter: the values of one product attribute, or the stock options. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\ProductCollection;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FilterListItems extends FilterItems {
	protected function options( array $filter ): array {
		if ( 'stock' === $filter['key'] ) {
			return array(
				array( 'id' => 'in_stock', 'title' => __( 'In stock', 'kirki' ) ),
				array( 'id' => 'out_of_stock', 'title' => __( 'Out of stock', 'kirki' ) ),
			);
		}

		return $this->attribute_options( $filter['key'] );
	}

	/**
	 * Values of the attribute whose slug is $slug, with the number of products using each.
	 * ponytail: counts include unpublished products.
	 *
	 * @param string $slug
	 * @return array[] [['id' => '5', 'title' => 'Red', 'count' => 2, 'color' => '#FF0000'], ...]
	 */
	protected function attribute_options( string $slug ): array {
		global $wpdb;

		$attribute_id = 0;
		foreach ( ProductCollection::attributes() as $attribute ) {
			if ( $attribute['slug'] === $slug ) {
				$attribute_id = $attribute['id'];
			}
		}
		if ( ! $attribute_id ) {
			return array();
		}

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT v.id, v.value, v.color, COUNT(DISTINCT p.product_id) AS products_count
				FROM {$wpdb->prefix}kirki_ecommerce_attribute_values v
				LEFT JOIN {$wpdb->prefix}kirki_ecommerce_attribute_value_product p ON p.attribute_value_id = v.id
				WHERE v.attribute_id = %d
				GROUP BY v.id
				ORDER BY v.id",
				$attribute_id
			),
			ARRAY_A
		);

		$options = array();
		foreach ( (array) $rows as $row ) {
			$options[] = array(
				'id'    => (string) $row['id'],
				'title' => wp_strip_all_tags( (string) $row['value'] ),
				'count' => (int) $row['products_count'],
				'color' => sanitize_hex_color( (string) $row['color'] ) ?? '',
			);
		}

		return $options;
	}
}
