<?php

/** Number of a product's approved reviews: kirki-ecom-meta type "rating-count". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * e.g. "Based on 214 reviews" becomes "Based on 3 reviews", or "Based on 1 review". Hidden when the rating
 * wrapper turns the count off, or when reviews are off (the library preview still shows it).
 */
class RatingCountMeta extends EcomMeta
{
    public function render(array $props): string
    {
        if (!($props['options']['kirki_ecommerce_rating_settings']['ratingCount'] ?? true)) {
            return '';
        }
        if (!ReviewResource::shows_stars() && !Asset::is_library_preview()) {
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
        // The designed number, with the word "review(s)" when it follows: "214", "(214)", "(214 reviews)".
        if (preg_match('/\d+(?:[.,]\d+)*(?:(\s+)(reviews?)\b)?/iu', $count_text, $match)) {
            $replacement = number_format_i18n($count);
            if (isset($match[2])) {
                $word         = _n('review', 'reviews', $count, 'kirki-ecommerce');
                $replacement .= $match[1] . (ctype_upper($match[2][0]) ? ucfirst($word) : $word);
            }

            return implode($replacement, explode($match[0], $count_text, 2));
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
