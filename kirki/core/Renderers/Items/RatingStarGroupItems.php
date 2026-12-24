<?php

/** The stars of the rating-stars asset: kirki-ecom-items type "rating-star-group". */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Asset;
use Kirki\EcommerceElements\Renderers\Item\ItemFactory;
use Kirki\EcommerceElements\Renderers\Items\Base\EcomItems;
use Kirki\EcommerceElements\Renderers\Meta\RatingMeta;
use Kirki\EcommerceElements\Resource\ReviewResource;
use WP_HTML_Tag_Processor;

defined('ABSPATH') || exit;

/**
 * The group holds one designed star per state (kirki-ecom-item type "rating-star", settings.state active,
 * preview or inactive). With a rating (RatingMeta::rating_from(): the review's inside a review item, else the
 * product's average) it renders 5 stars: the active star up to the rounded rating, then the inactive star, so a
 * product without reviews shows 5 inactive stars. The preview star is for the canvas only. Without a product or
 * review (Edit Component, Library Edit) the group renders as designed.
 *
 * Renders nothing when its rating wrapper turned the stars off (kirki_ecommerce_rating_settings, RatingWrapper),
 * or when the store turned star ratings off (the library preview still shows them).
 */
class RatingStarGroupItems extends EcomItems
{
    protected const STARS = 5;

    public function render(array $props): string
    {
        $options = $props['options'] ?? [];
        if (!($options['kirki_ecommerce_rating_settings']['stars'] ?? true)) {
            return '';
        }
        if (!ReviewResource::shows_stars() && !Asset::is_library_preview()) {
            return '';
        }

        $rating = RatingMeta::rating_from($options);
        $stars  = $this->stars_by_state($props['elements'] ?? []);
        if (null === $rating || !isset($stars['active'], $stars['inactive'])) {
            return parent::render($props);
        }

        $active = (int) round($rating);
        $inner  = '';
        for ($position = 1; $position <= static::STARS; $position++) {
            $star   = $position <= $active ? $stars['active'] : $stars['inactive'];
            $inner .= ItemFactory::make($star)->render(['element' => $star] + $props);
        }

        $tags = new WP_HTML_Tag_Processor($this->replace_inner_html(parent::render($props), $inner));
        if ($tags->next_tag()) {
            $tags->set_attribute('data-rating', (string) $rating);
            $tags->set_attribute('role', 'img');
            /* translators: %s: rating, e.g. 4.2 */
            $label = __('Rated %s out of 5', 'kirki-ecommerce');
            $tags->set_attribute('aria-label', sprintf($label, number_format_i18n($rating, 1)));
        }

        return $tags->get_updated_html();
    }

    protected function stars_by_state(array $elements): array
    {
        $stars = [];
        foreach ($this->element['children'] ?? [] as $child_id) {
            $child = $elements[$child_id] ?? [];
            $state = (string) ($child['properties']['settings']['state'] ?? '');
            if ('rating-star' === ($child['properties']['type'] ?? '') && '' !== $state && !isset($stars[$state])) {
                $stars[$state] = $child;
            }
        }

        return $stars;
    }
}
