<?php

/** Gallery indicator: kirki-ecom-meta with type "gallery-indicator". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Item\ProductImageItem;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

class GalleryIndicatorMeta extends EcomMeta
{
    protected const NONE    = 'none';
    protected const COUNTER = 'counter';

    public function render(array $props): string
    {
        $settings = $props['options']['kirki_ecommerce_gallery'] ?? [];
        $icon     = (string) ($settings['indicatorIconName'] ?? '');

        if (static::NONE === $icon) {
            return '';
        }

        $html  = parent::render($props);
        $count = $this->image_count($props['options'] ?? []);

        if (0 === $count) {
            return $html;
        }

        return static::COUNTER === $icon
            ? $this->replace_inner_html($html, $this->counter_markup($html, $count))
            : $this->replace_inner_html($html, $this->dots_markup($html, $count));
    }

    /** How many images the gallery shows, 0 without a product. */
    protected function image_count(array $options): int
    {
        $product = $options['kirki_ecommerce_product'] ?? null;

        return is_array($product) ? count(ProductImageItem::images($product)) : 0;
    }

    protected function dots_markup(string $html, int $count): string
    {
        $icon = $this->inner_html($html);
        if ('' === $icon) {
            return '';
        }

        $dots = '';
        for ($index = 0; $index < $count; $index++) {
            $dots .= sprintf(
                '<span data-ecom-indicator-dot="%d" style="display:inline-flex;opacity:%s;">%s</span>',
                $index,
                0 === $index ? '1' : '0.5',
                $icon
            );
        }

        return $dots;
    }


    protected function counter_markup(string $html, int $count): string
    {
        $counter = $this->inner_html($html);
        $text    = sprintf('<span data-ecom-indicator-current="1">1</span>/%d', $count);

        return '' === $counter ? $text : $this->replace_inner_html($counter, $text);
    }

    protected function inner_html(string $html): string
    {
        $open  = strpos($html, '>');
        $close = strrpos($html, '</');

        if (false === $open || false === $close || $close < $open) {
            return '';
        }

        return substr($html, $open + 1, $close - $open - 1);
    }

    protected function replace_inner_html(string $html, string $inner): string
    {
        $open  = strpos($html, '>');
        $close = strrpos($html, '</');

        if (false === $open || false === $close || $close < $open) {
            return $html . $inner;
        }

        return substr($html, 0, $open + 1) . $inner . substr($html, $close);
    }
}
