<?php

/** Number of a product's approved reviews: kirki-ecom-meta type "rating-count". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** e.g. "Based on 214 reviews" becomes "Based on 3 reviews". Hidden when the rating wrapper turns the count off. */
class RatingCountMeta extends EcomMeta
{
    public function render(array $props): string
    {
        if (!($props['options']['kirki_ecommerce_rating_settings']['ratingCount'] ?? true)) {
            return '';
        }

        return parent::render($props);
    }

    protected function value(array $options): ?string
    {
        $product = $this->product($options);
        if (!isset($product['review_count'])) {
            return null;
        }

        $count      = (int) $product['review_count'];
        $count_text = $this->review_count_text();
        if (preg_match('/\d[\d.,]*/', $count_text)) {
            return (string) preg_replace('/\d[\d.,]*/', number_format_i18n($count), $count_text, 1);
        }

        /* translators: %s: number of reviews */
        return sprintf(_n('(%s review)', '(%s reviews)', $count, 'kirki-ecommerce'), number_format_i18n($count));
    }

    protected function review_count_text(): string
    {
        $contents = (array) ($this->element['properties']['contents'] ?? []);

        return implode('', array_filter($contents, 'is_string'));
    }
}