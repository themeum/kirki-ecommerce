<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\Framework\Resource;

use function Kirki\Ecommerce\Framework\user;

/**
 * Admin API resource for a reply, with its author type and the user who wrote it.
 *
 * @since 1.1.0
 */
class AdminReviewReplyResource extends Resource
{
    /**
     * Convert the reply to an array.
     *
     * @since 1.1.0
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        return [
            'id' => (int) $this->id,
            'review_id' => (int) $this->review_id,
            'content' => $this->content,
            'author_type' => $this->author_type === ReviewReplyAuthor::CUSTOMER ? ReviewReplyAuthor::CUSTOMER : ReviewReplyAuthor::STORE,
            'user_id' => $this->user_id ? (int) $this->user_id : null,
            'author_name' => $this->user_id ? (user((int) $this->user_id)->get_display_name() ?: null) : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
