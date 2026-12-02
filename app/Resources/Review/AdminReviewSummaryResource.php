<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

/**
 * API resource for the rating summary of the whole store, with the work counters (admin).
 *
 * @since 1.0.4
 */
class AdminReviewSummaryResource extends ReviewSummaryResource
{
    /**
     * Convert the summary to an array, with the `pending_count` and `needs_reply_count` counters.
     *
     * @since 1.0.4
     *
     * @return array<string, mixed> The summary data.
     */
    public function to_array()
    {
        return array_merge(parent::to_array(), [
            'pending_count' => (int) $this->pending_count,
            'needs_reply_count' => (int) $this->needs_reply_count,
        ]);
    }
}
