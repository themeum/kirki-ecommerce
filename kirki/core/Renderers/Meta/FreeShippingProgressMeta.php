<?php

/** The filled part of the free shipping progress bar. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Reads kirki_ecommerce_cart.free_shipping.percent (CartResource) and sets it as the element's
 * width, so the bar fills as the subtotal gets closer to free shipping. Without it (editor,
 * Library Edit) the designed width stays. The track around it is a plain div.
 */
class FreeShippingProgressMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $html    = parent::render($props);
        $options = $props['options'] ?? [];
        $percent = $options['kirki_ecommerce_cart']['free_shipping']['percent'] ?? null;
        if (null === $percent) {
            return $html;
        }

        $tags = new WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag()) {
            return $html;
        }

        $style = rtrim((string) $tags->get_attribute('style'), ';');
        if ('' !== $style) {
            $style .= ';';
        }
        $tags->set_attribute('style', $style . 'width:' . (int) $percent . '%;');
        $tags->set_attribute('role', 'progressbar');
        $tags->set_attribute('aria-valuemin', '0');
        $tags->set_attribute('aria-valuemax', '100');
        $tags->set_attribute('aria-valuenow', (string) (int) $percent);

        return $tags->get_updated_html();
    }
}
