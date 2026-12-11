<?php

/** Price filter: a single option holding the store's price range. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Resource\ProductResource;

defined('ABSPATH') || exit;

/**
 * Renders the price item asset (filter-price-item) once, like any other filter renders its
 * options. Its option carries the range for the slider and the labels:
 *
 *   ['id' => 'price', 'title' => 'Price', 'min' => 32, 'max' => 89, 'value' => [40, 60]]
 *
 * PriceRangeAction (the slider track), PriceHandleAction (its inputs) and PriceRangeMeta (labels) read it from
 * ecom_filter_option. The asset has only a default state, so the option is never shown as checked;
 * the slider itself shows the picked range (?filter[price]=40-60).
 */
class FilterPriceItems extends FilterItems
{
    protected function options(array $filter): array
    {
        return [
            array_merge(
                [
                    'id'    => 'price',
                    'title' => __('Price', 'kirki-ecommerce'),
                ],
                static::range($filter['selected'])
            ),
        ];
    }

    // The price item asset has no checked state (only default), so the option is never selected.
    // Restore this to show a checked state while a narrower range is picked.
    // protected function is_selected( array $option, array $filter ): bool {
    //  return $option['value'] !== array( $option['min'], $option['max'] );
    // }

    /**
     * Lowest and highest variant price of published products (ProductResource::price_bounds()),
     * and the picked range.
     *
     * @param string[] $selected e.g. ['10-50'] from ?filter[price]=10-50.
     * @return array ['min' => 0, 'max' => 180, 'value' => [45, 180]]
     */
    /** No published product has a price yet, so there is no range to pick. */
    protected function has_products(array $options): bool
    {
        return ($options[0]['max'] ?? 0) > 0;
    }

    public static function range(array $selected): array
    {
        [$min, $max] = ProductResource::price_bounds();

        $value = [$min, $max];
        if (!empty($selected[0])) {
            $picked = array_map('intval', explode('-', (string) $selected[0]));
            $value  = [
                max($min, min($max, $picked[0] ?? $min)),
                max($min, min($max, $picked[1] ?? $max)),
            ];
        }

        return [
            'min'   => $min,
            'max'   => $max,
            'value' => $value,
        ];
    }
}
