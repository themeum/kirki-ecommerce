<?php

/** Checkbox list filter: the values of one product attribute, or the stock options. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Resource\AttributeResource;

defined('ABSPATH') || exit;

/** Item asset: filter-list-item (kirki-ecom-item type "list"). */
class FilterListItems extends FilterItems
{
    /**
     * @return array[] [['id' => '31', 'title' => 'Cotton', 'count' => 4], ...]
     */
    protected function options(array $filter): array
    {
        if ('stock' === $filter['key']) {
            return [
                ['id' => 'in_stock', 'title' => __('In stock', 'kirki-ecommerce')],
                ['id' => 'out_of_stock', 'title' => __('Out of stock', 'kirki-ecommerce')],
            ];
        }

        $options = [];
        foreach (AttributeResource::values($filter['key']) as $row) {
            $options[] = [
                'id'    => (string) $row['id'],
                'title' => $row['value'],
                'count' => $row['count'],
            ];
        }

        return $options;
    }
}
