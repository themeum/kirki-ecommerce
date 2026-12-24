<?php

/** The title of the sort option in use, e.g. for the button of a sort dropdown. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Collections\CollectionRegistry;
use Kirki\EcommerceElements\Renderers\Items\SortItems;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads ecom_filter (FilterWrapper of type sort): the picked sort, else the default (first) one. */
class SortLabelMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        if (!isset($options['ecom_filter'])) {
            return null;
        }

        $sorts    = CollectionRegistry::sort_options((string) ($options['ecom_filter']['key'] ?? '')) ?? SortItems::sorts();
        $selected = (string) ($options['ecom_filter']['selected'][0] ?? $sorts[0]['id']);
        foreach ($sorts as $sort) {
            if ($selected === $sort['id']) {
                return $sort['title'];
            }
        }

        return $sorts[0]['title'];
    }
}
