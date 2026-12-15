<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Services\ReviewReplyService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

/**
 * Lets an administrator write the one public reply of a review.
 *
 * @since 1.1.0
 */
class SaveReviewReplyAction
{
    /** @var ReviewService */
    protected $review_service;

    /** @var ReviewReplyService */
    protected $reply_service;

    /**
     * Set up the action.
     *
     * @since 1.1.0
     *
     * @param ReviewService      $review_service Finds the review.
     * @param ReviewReplyService $reply_service  Stores the reply.
     */
    public function __construct(ReviewService $review_service, ReviewReplyService $reply_service)
    {
        $this->review_service = $review_service;
        $this->reply_service = $reply_service;
    }

    /**
     * Create or update the reply of a review, and fire the reply hook when the reply is new.
     *
     * @since 1.1.0
     *
     * @param int    $review_id Review ID.
     * @param int    $user_id   WordPress user ID of the administrator.
     * @param string $content   The reply text.
     * @return array{0: ReviewReply, 1: bool} The reply, and whether it was created.
     * @throws NotFoundException When the review does not exist.
     */
    public function execute(int $review_id, int $user_id, string $content)
    {
        $review = $this->review_service->find_or_fail($review_id);

        [$reply, $is_created] = $this->reply_service->upsert($review->id, $user_id, $content);

        if ($is_created) {
            ActionHook::fire(DevHookNames::REVIEW_REPLY_CREATED, $reply, $review);
        }

        return [$reply, $is_created];
    }
}
