<?php

/** Color swatch filter: the values of a color attribute. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Resource\AttributeResource;

defined('ABSPATH') || exit;

/**
 * Item asset: filter-color-item (kirki-ecom-item type "color"). Item\ColorItem paints the
 * swatch from the option's color.
 */
class FilterColorItems extends FilterItems
{
    /**
     * @return array[] [['id' => '5', 'title' => 'Red', 'count' => 2, 'color' => '#FF0000'], ...]
     */
    protected function options(array $filter): array
    {
        $options = [];
        foreach (AttributeResource::values($filter['key']) as $row) {
            $options[] = [
                'id'    => (string) $row['id'],
                'title' => $row['value'],
                'count' => $row['count'],
                'color' => sanitize_hex_color($row['color']) ?? '',
            ];
        }

        return $options;
    }
}
