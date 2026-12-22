<?php

/** Star rating of a product or of one review: kirki-ecom-meta type "rating". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;
use Kirki\EcommerceElements\Resource\ReviewResource;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * A container of five star elements. Inside a review item (ReviewCollection) it shows the review's
 * rating, elsewhere the product's average. It sets data-rating ("4.2"), the CSS variable
 * --kecom-rating-fill (84%, for a fill overlay), an aria-label, and data-rating-active on the stars up to
 * the rounded value, so the style can color them. Without a rating (no product, or the canvas) the
 * designed stars stay as they are. It renders nothing when the store turned star ratings off
 * (reviews off, ReviewResource::shows_stars()); the library preview still shows it.
 */
class RatingMeta extends EcomMeta
{
    public function render(array $props): string
    {
        if ($this->hidden()) {
            return '';
        }

        $html   = parent::render($props);
        $rating = $this->rating($props['options'] ?? []);
        if (null === $rating) {
            return $html;
        }

        $active = array_slice((array) ($this->element['children'] ?? []), 0, (int) round($rating));
        $tags   = new WP_HTML_Tag_Processor($html);
        if (!$tags->next_tag()) {
            return $html;
        }

        $style = trim((string) $tags->get_attribute('style'), '; ');
        $tags->set_attribute('data-rating', (string) $rating);
        $tags->set_attribute('style', ltrim($style . ';--kecom-rating-fill:' . round($rating * 20) . '%', ';'));
        $tags->set_attribute('role', 'img');
        /* translators: %s: rating, e.g. 4.2 */
        $tags->set_attribute('aria-label', sprintf(__('Rated %s out of 5', 'kirki-ecommerce'), number_format_i18n($rating, 1)));

        while ($tags->next_tag()) {
            if (in_array($tags->get_attribute('data-kirki'), $active, true)) {
                $tags->set_attribute('data-rating-active', 'true');
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * @return bool True when the store shows no star ratings (the setting is off) and this is not the library preview.
     */
    protected function hidden(): bool
    {
        return !ReviewResource::shows_stars() && !Asset::is_library_preview();
    }

    /**
     * @param array $options Render options.
     * @return float|null The review's rating inside a review item, else the product's average; null without one.
     */
    protected function rating(array $options)
    {
        return static::rating_from($options);
    }

    /**
     * Also used by RatingInstance (the kirki_ecommerce_rating render option).
     *
     * @param array $options Render options.
     * @return float|null The review's rating inside a review item, else the product's average; null without one.
     */
    public static function rating_from(array $options)
    {
        $review = $options['kirki_ecommerce_review'] ?? null;
        if (is_array($review) && isset($review['rating'])) {
            return (float) $review['rating'];
        }

        $product = $options['kirki_ecommerce_product'] ?? [];
        if (!is_array($product) || !isset($product['rating_average'])) {
            return null;
        }

        return '' === $product['rating_average'] ? 0.0 : (float) str_replace(',', '.', $product['rating_average']);
    }
}
