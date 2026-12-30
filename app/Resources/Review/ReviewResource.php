<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Resource;

/**
 * Public API resource for an approved review, with its replies.
 *
 * It has no author email and no status. Load the `replies` relation before using it on a list.
 *
 * @since 1.1.0
 */
class ReviewResource extends Resource
{
    /**
     * Convert the review to an array.
     *
     * @since 1.1.0
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        return [
            'id' => (int) $this->id,
            'rating' => (int) $this->rating,
            'title' => $this->title,
            'content' => $this->content,
            'author_name' => $this->author_name,
            'is_verified' => (bool) $this->is_verified,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'replies' => $this->replies ? ReviewReplyResource::collection($this->replies, (string) $this->author_name) : [],
        ];
    }
}
