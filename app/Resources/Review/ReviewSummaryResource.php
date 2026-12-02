<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Resource;

/**
 * API resource for the rating summary of one product.
 *
 * The numbers come from ReviewService::summary(), so every screen shows the same values.
 *
 * @since 1.0.4
 */
class ReviewSummaryResource extends Resource
{
    /**
     * Convert the summary to an array.
     *
     * @since 1.0.4
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        return [
            'count' => (int) $this->count,
            'average' => $this->average === null ? null : (float) $this->average,
            'breakdown' => array_map('intval', (array) $this->breakdown),
            'verified_count' => (int) $this->verified_count,
        ];
    }
}
