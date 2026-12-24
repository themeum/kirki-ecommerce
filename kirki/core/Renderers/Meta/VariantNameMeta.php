<?php

/** Product attribute name, e.g. "Color:": kirki-ecom-meta with type "variant-name". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class VariantNameMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        $current_label = $options['kirki_ecommerce_variant_settings']['currentVariantLabel'] ?? true;
        if (!$current_label) {
            return '';
        }

        return parent::render($props);
    }

    protected function value(array $options): ?string
    {
        $name = $options['kirki_ecommerce_attribute']['name'] ?? null;

        return null === $name ? null : $name . ':';
    }
}
