<?php

/** The name of the filter a wrapper filters by, e.g. "Color" or "Shoe size". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Collections\ProductCollection;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** Reads ecom_filter (FilterWrapper): the title of its key in ProductCollection::filters(). */
class FilterNameMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $key = (string) ($options['ecom_filter']['key'] ?? '');
        if ('' === $key) {
            return null;
        }

        foreach ((new ProductCollection())->filters() as $filter) {
            if ($key === $filter['id']) {
                return (string) $filter['title'];
            }
        }

        return null;
    }
}
