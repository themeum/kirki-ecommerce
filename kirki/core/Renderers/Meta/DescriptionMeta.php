<?php

/** Product short description. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class DescriptionMeta extends EcomMeta
{
    protected function value(array $options): ?string
    {
        $product = $this->product($options);

        return isset($product['description']) ? (string) $product['description'] : null;
    }
}
