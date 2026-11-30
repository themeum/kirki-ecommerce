<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Resource;

/**
 * API resource for a review shown to its own author, with the status the public list hides.
 *
 * @since 1.0.3
 */
class OwnReviewResource extends Resource
{
    /**
     * Convert the review to an array.
     *
     * @since 1.0.3
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        return [
            'id' => (int) $this->id,
            'product_id' => (int) $this->product_id,
            'rating' => (int) $this->rating,
            'title' => $this->title,
            'content' => $this->content,
            'is_verified' => (bool) $this->is_verified,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
