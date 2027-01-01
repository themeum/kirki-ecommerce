<?php

/** Rating filter of a product's reviews: one option per star value, 5 to 1. */

namespace Kirki\EcommerceElements\Renderers\Items;

use Kirki\EcommerceElements\Renderers\Items\Base\FilterItems;
use Kirki\EcommerceElements\Resource\ReviewResource;

defined('ABSPATH') || exit;

/**
 * Key review_rating (ReviewCollection). Single choice (radios, FilterItems::SINGLE_CHOICE_TYPES). Each
 * option has the count of the product's reviews with that rating and their percent of all, for a
 * breakdown bar (the rating-percent meta, and --kecom-rating-percent on the item).
 * Item asset: filter-rating-item (kirki-ecom-item type "rating-option").
 */
class FilterRatingItems extends FilterItems
{
    /**
     * @return array[] [['id' => '5', 'title' => '5', 'count' => 4, 'percent' => 40], ...]
     */
    protected function options(array $filter): array
    {
        $summary = ReviewResource::summary($filter['parent_id']);
        $options = [];

        foreach ([5, 4, 3, 2, 1] as $rating) {
            $count     = (int) ($summary['breakdown'][$rating] ?? 0);
            $options[] = [
                'id'      => (string) $rating,
                'title'   => (string) $rating,
                'count'   => $count,
                'percent' => $summary['count'] ? (int) round($count * 100 / $summary['count']) : 0,
            ];
        }

        return $options;
    }

    /** Keeps all 5 rows, so a rating without reviews shows an empty (0%) bar in its disabled state. */
    protected function with_products(array $options): array
    {
        return $options;
    }
}
