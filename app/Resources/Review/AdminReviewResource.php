<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\Framework\Resource;
use Kirki\Ecommerce\Framework\Supports\MediaAttachment;

/**
 * Admin API resource for a review of any status, with its product, its customer, its order and its replies.
 *
 * It is the only review resource that shows the author email. Load the `product.media`, `replies` (oldest first) and
 * `order_item.order` relations before using it on a list, so a page runs a fixed number of queries.
 *
 * @since 1.1.0
 */
class AdminReviewResource extends Resource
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
        $product = $this->product;
        $media = $product && $product->media ? $product->media->first() : null;
        $order = $this->order_item ? $this->order_item->order : null;

        return [
            'id' => (int) $this->id,
            'status' => $this->status,
            'rating' => (int) $this->rating,
            'title' => $this->title,
            'content' => $this->content,
            'is_verified' => (bool) $this->is_verified,
            'order_item_id' => $this->order_item_id ? (int) $this->order_item_id : null,
            'order' => $order ? [
                'id' => (int) $order->id,
                'order_number' => $order->order_number,
            ] : null,
            'product' => $product ? [
                'id' => (int) $product->id,
                'title' => $product->title,
                'slug' => $product->slug,
                'image' => $media ? MediaAttachment::make($media->ID ?? $media->id) : null,
            ] : null,
            'customer' => [
                'name' => $this->author_name,
                'email' => $this->author_email,
                'user_id' => $this->user_id ? (int) $this->user_id : null,
            ],
            'has_reply' => $this->replies->some(fn($reply) => $reply->author_type !== ReviewReplyAuthor::CUSTOMER),
            'replies' => AdminReviewReplyResource::collection($this->replies),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
