<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Resource;

/**
 * Public API resource for a store reply to a review.
 *
 * The author is the store name. The administrator who wrote the reply is never shown.
 *
 * @since 1.0.3
 */
class ReviewReplyResource extends Resource
{
    /**
     * Convert the reply to an array.
     *
     * @since 1.0.3
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        return [
            'id' => (int) $this->id,
            'content' => $this->content,
            'author_name' => (string) Settings::get('general.store_name', ''),
            'created_at' => $this->created_at,
        ];
    }
}
