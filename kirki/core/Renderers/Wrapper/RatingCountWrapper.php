<?php

/** Rating count line: kirki-ecom-wrapper type "rating-count" (texts around the rating-count meta). */

namespace Kirki\EcommerceElements\Renderers\Wrapper;

use Kirki\EcommerceElements\Renderers\Wrapper\Base\EcomWrapper;

defined('ABSPATH') || exit;

/** Renders nothing when its rating wrapper turned the count off (kirki_ecommerce_rating_settings, RatingWrapper). */
class RatingCountWrapper extends EcomWrapper
{
    public function render(array $props): string
    {
        if (!($props['options']['kirki_ecommerce_rating_settings']['ratingCount'] ?? true)) {
            return '';
        }

        return parent::render($props);
    }
}
