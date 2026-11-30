<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Resource;
use Kirki\Ecommerce\Framework\Supports\MediaAttachment;

/**
 * API resource for a delivered order item that waits for a review.
 *
 * @since 1.0.3
 */
class ReviewableItemResource extends Resource
{
    /**
     * Convert the entry to an array.
     *
     * @since 1.0.3
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        $product = $this->product;
        $media = $product && $product->media ? $product->media->first() : null;

        return [
            'order_id' => (int) $this->order_id,
            'order_number' => $this->order_number,
            'order_item_id' => (int) $this->order_item_id,
            'delivered_at' => $this->delivered_at,
            'product' => [
                'id' => (int) $product->id,
                'title' => $product->title,
                'slug' => $product->slug,
                'image' => $media ? MediaAttachment::make($media->ID ?? $media->id) : null,
            ],
        ];
    }
}
