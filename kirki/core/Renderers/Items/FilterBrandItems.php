<?php

/** Brand filter options. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Resource\BrandResource;
use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;

defined('ABSPATH') || exit;

class FilterBrandItems extends FilterItems
{
    protected function item_type(): string
    {
        return 'kirki_ecommerce_brand';
    }

    protected function options(array $filter): array
    {
        $options = [];

        foreach (BrandResource::all() as $brand) {
            $options[] = [
                'id'    => (string) $brand['id'],
                'title' => $brand['title'],
                'slug'  => $brand['slug'],
                'count' => $brand['count'],
            ];
        }

        return $options;
    }
}
