<?php

/** Product ribbon text and color renderer. */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

class RibbonMeta extends EcomMeta
{
    public function render(array $props): string
    {
        $product = $this->product($props['options'] ?? []);
        $html  = parent::render($props);
        $color = sanitize_hex_color((string) ($product['ribbon_color'] ?? ''));
        if (!$color) {
            return $html;
        }

        $tags = new WP_HTML_Tag_Processor($html);
        if ($tags->next_tag()) {
            $style = (string) $tags->get_attribute('style');
            $tags->set_attribute('style', rtrim($style, ';') . ('' !== $style ? ';' : '') . 'background-color:' . $color . ';');
            return $tags->get_updated_html();
        }

        return $html;
    }

    protected function value(array $options): ?string
    {
        $product = $this->product($options);

        return array_key_exists('ribbon', $product) ? (string) $product['ribbon'] : null;
    }
}
