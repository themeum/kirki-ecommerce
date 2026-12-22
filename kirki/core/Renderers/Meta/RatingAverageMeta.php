<?php

/** Average rating of a product, or the rating of one review: kirki-ecom-meta type "rating-average". */

namespace Kirki\EcommerceElements\Renderers\Meta;

use Kirki\EcommerceElements\Renderers\Meta\Base\EcomMeta;

defined('ABSPATH') || exit;

/** e.g. "4.2". "0.0" for a product without reviews; the designed text without a product (canvas). */
class RatingAverageMeta extends RatingMeta
{
    /** Text only: skips RatingMeta's star markup and its star ratings check. */
    public function render(array $props): string
    {
        return EcomMeta::render($props);
    }

    protected function value(array $options): ?string
    {
        $rating = $this->rating($options);

        return null === $rating ? null : number_format_i18n($rating, 1);
    }
}