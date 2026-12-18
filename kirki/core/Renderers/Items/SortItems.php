<?php

/** Sort options of the product list. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

defined('ABSPATH') || exit;

/** Ids are the keys of ProductCollection::SORTS. */
class SortItems extends FilterItems
{
    protected function options(array $filter): array
    {
        return static::sorts();
    }

    /** Sort options, the first one is the default order of a product collection. */
    public static function sorts(): array
    {
        return [
            ['id' => 'newest', 'title' => __('Newest', 'kirki-ecommerce')],
            ['id' => 'oldest', 'title' => __('Oldest', 'kirki-ecommerce')],
            ['id' => 'low_to_high', 'title' => __('Price: low to high', 'kirki-ecommerce')],
            ['id' => 'high_to_low', 'title' => __('Price: high to low', 'kirki-ecommerce')],
            ['id' => 'title', 'title' => __('Name', 'kirki-ecommerce')],
        ];
    }
}
