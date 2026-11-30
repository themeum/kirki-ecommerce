<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Resource;

/**
 * Admin API resource for a review of any status, with its product, its customer and its reply count.
 *
 * It is the only review resource that shows the author email. Load the `product` relation and the
 * `replies_count` aggregate before using it on a list, and the `replies` relation to show the replies.
 *
 * @since 1.0.3
 */
class AdminReviewResource extends Resource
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
        $product = $this->product;
        $has_replies_loaded = $this->resource->relation_loaded('replies');
        $reply_count = $this->replies_count !== null
            ? (int) $this->replies_count
            : ($has_replies_loaded ? $this->replies->count() : 0);

        $data = [
            'id' => (int) $this->id,
            'status' => $this->status,
            'rating' => (int) $this->rating,
            'title' => $this->title,
            'content' => $this->content,
            'is_verified' => (bool) $this->is_verified,
            'order_item_id' => $this->order_item_id ? (int) $this->order_item_id : null,
            'product' => $product ? [
                'id' => (int) $product->id,
                'title' => $product->title,
                'slug' => $product->slug,
            ] : null,
            'customer' => [
                'name' => $this->author_name,
                'email' => $this->author_email,
                'user_id' => $this->user_id ? (int) $this->user_id : null,
            ],
            'reply_count' => $reply_count,
            'has_reply' => $reply_count > 0,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];

        if ($has_replies_loaded) {
            $data['replies'] = AdminReviewReplyResource::collection($this->replies->all());
        }

        return $data;
    }
}
