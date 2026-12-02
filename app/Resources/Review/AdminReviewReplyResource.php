<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Resource;

use function Kirki\Ecommerce\Framework\user;

/**
 * Admin API resource for a store reply, with the administrator who wrote it.
 *
 * @since 1.0.3
 */
class AdminReviewReplyResource extends Resource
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
            'review_id' => (int) $this->review_id,
            'content' => $this->content,
            'user_id' => $this->user_id ? (int) $this->user_id : null,
            'author_name' => $this->user_id ? (user((int) $this->user_id)->get_display_name() ?: null) : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
