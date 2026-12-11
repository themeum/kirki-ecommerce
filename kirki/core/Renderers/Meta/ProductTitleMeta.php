<?php

/** Product title renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class ProductTitleMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product = $this->product($options);

        return isset($product['title']) ? (string) $product['title'] : null;
    }
}
