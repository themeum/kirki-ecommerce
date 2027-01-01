<?php

/** One color option inside the filter-color-item asset. */

namespace Kirki\EcommerceElements\Renderers\Item;

use Kirki\EcommerceElements\Renderers\Item\Base\EcomItem;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * Sets the option's color as the CSS variable --kirki-filter-color on the item. Its children
 * inherit it, so the swatch is styled with background-color: var(--kirki-filter-color) and
 * can be any element of the design. Without a color option (e.g. reused elsewhere) it renders
 * as a plain item.
 */
class ColorItem extends EcomItem
{
    protected function decorate(WP_HTML_Tag_Processor $tags, array $options)
    {
        $color = sanitize_hex_color((string) ($options['ecom_filter_option']['color'] ?? ''));
        if ($color) {
            $tags->set_attribute('style', trim($tags->get_attribute('style') . ';--kirki-filter-color:' . $color, ';'));
        }
    }
}
