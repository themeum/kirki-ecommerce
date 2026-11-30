<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Resource;

/**
 * API resource for the answer to "can this visitor review this product?".
 *
 * @since 1.0.3
 */
class ReviewEligibilityResource extends Resource
{
    /**
     * Convert the answer to an array.
     *
     * @since 1.0.3
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        return [
            'can_review' => (bool) $this->can_review,
            'reason' => $this->reason,
            'would_be_verified' => (bool) $this->would_be_verified,
            'requires_guest_fields' => (bool) $this->requires_guest_fields,
            'own_review' => $this->own_review ? OwnReviewResource::make($this->own_review) : null,
        ];
    }
}
