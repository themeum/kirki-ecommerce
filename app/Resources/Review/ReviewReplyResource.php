<?php

namespace Kirki\Ecommerce\App\Resources\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Resource;

/**
 * Public API resource for a reply to a review.
 *
 * The author of a store reply is the store name; the administrator who wrote it is never shown. The author of a
 * customer reply is the author name of the review.
 *
 * @since 1.1.0
 */
class ReviewReplyResource extends Resource
{
    /** @var string */
    protected $review_author_name;

    /**
     * Create the resource.
     *
     * @since 1.1.0
     *
     * @param \Kirki\Ecommerce\App\Models\ReviewReply $reply              The reply.
     * @param string                                  $review_author_name Author name of the review, shown for a customer reply.
     */
    public function __construct($reply, string $review_author_name = '')
    {
        parent::__construct($reply);

        $this->review_author_name = $review_author_name;
    }

    /**
     * Convert the reply to an array.
     *
     * @since 1.1.0
     *
     * @return array<string, mixed>
     */
    public function to_array()
    {
        $is_customer = $this->author_type === ReviewReplyAuthor::CUSTOMER;

        return [
            'id' => (int) $this->id,
            'content' => $this->content,
            'author_type' => $is_customer ? ReviewReplyAuthor::CUSTOMER : ReviewReplyAuthor::STORE,
            'author_name' => $is_customer ? $this->review_author_name : (string) Settings::get('general.store_name', ''),
            'created_at' => $this->created_at,
        ];
    }
}
