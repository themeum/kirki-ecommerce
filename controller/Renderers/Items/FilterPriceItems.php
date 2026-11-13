<?php
/** Price filter: a single option holding the store's price range. */
namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\Ecommerce\App\DTO\Product\ProductListFilterDTO;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

use function Kirki\Ecommerce\Framework\app;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the price item asset (filter-price-item) once, like any other filter renders its
 * options. Its option carries the range for the slider and the labels:
 *
 *   ['id' => 'price', 'title' => 'Price', 'min' => 32, 'max' => 89, 'value' => [40, 60]]
 *
 * PriceRangeAction (the slider track), PriceHandleAction (its inputs) and PriceRangeMeta (labels) read it from
 * ecom_filter_option. The option is "checked" while a narrower range is picked (?filter[price]=40-60).
 */
class FilterPriceItems extends FilterItems {
	protected function options( array $filter ): array {
		return array(
			array_merge(
				array(
					'id'    => 'price',
					'title' => __( 'Price', 'kirki' ),
				),
				self::range( $filter['selected'] )
			),
		);
	}

	protected function is_selected( array $option, array $filter ): bool {
		return $option['value'] !== array( $option['min'], $option['max'] );
	}

	/**
	 * Lowest and highest variant price of published products (ProductService loads the
	 * products with their variants, Money converts the stored minor-unit prices), and the picked range. Cached per request.
	 * VariantResource is not used: it needs each variant's product loaded and only adds work here.
	 * VariantService::all() is not used: its list query raises a strtolower(null) deprecation.
	 * ponytail: loads every published product; add a min/max query to the plugin for big stores.
	 *
	 * @param string[] $selected e.g. ['10-50'] from ?filter[price]=10-50.
	 * @return array ['min' => 0, 'max' => 180, 'value' => [45, 180]]
	 */
	public static function range( array $selected ): array {
		static $bounds = null;

		if ( null === $bounds ) {
			$bounds = array( 0, 0 );

			if ( class_exists( ProductService::class ) ) {
				$products = app( ProductService::class )->all( ProductListFilterDTO::from_array( array( 'status' => 'published' ) ) );

				$prices = array();
				foreach ( $products as $product ) {
					foreach ( $product->variants->all() as $variant ) {
						$prices[] = (float) Money::prepare_amount_from_minor( $variant->base_price );
					}
				}

				if ( $prices ) {
					$bounds = array( (int) floor( min( $prices ) ), (int) ceil( max( $prices ) ) );
				}
			}
		}

		list( $min, $max ) = $bounds;

		$value = array( $min, $max );
		if ( ! empty( $selected[0] ) ) {
			$picked = array_map( 'intval', explode( '-', (string) $selected[0] ) );
			$value  = array(
				max( $min, min( $max, $picked[0] ?? $min ) ),
				max( $min, min( $max, $picked[1] ?? $max ) ),
			);
		}

		return array(
			'min'   => $min,
			'max'   => $max,
			'value' => $value,
		);
	}
}
