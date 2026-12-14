<?php

/** Checkbox list filter: the values of one product attribute, the stock options, or verified reviews. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Resource\AttributeResource;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/** Item asset: filter-list-item (kirki-ecom-item type "list"). */
class FilterListItems extends FilterItems
{
    /**
     * @return array[] [['id' => '31', 'title' => 'Cotton', 'count' => 4], ...]
     */
    protected function options(array $filter): array
    {
        // One option: the product's reviews by verified buyers (ReviewCollection).
        if ('review_verified' === $filter['key']) {
            return [
                [
                    'id'    => '1',
                    'title' => __('Verified buyers', 'kirki-ecommerce'),
                    'count' => ReviewResource::summary($filter['parent_id'])['verified_count'],
                ],
            ];
        }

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
