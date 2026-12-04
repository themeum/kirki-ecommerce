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
 * Lets an administrator answer a review.
 *
 * @since 1.0.4
 */
class CreateReviewReplyAction
{
    /** @var ReviewService */
    protected $review_service;

    /** @var ReviewReplyService */
    protected $reply_service;

    /**
     * Set up the action.
     *
     * @since 1.0.4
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
     * Store a reply to a review and fire the reply hook.
     *
     * @since 1.0.4
     *
     * @param int    $review_id Review ID.
     * @param int    $user_id   WordPress user ID of the administrator.
     * @param string $content   The reply text.
     * @return ReviewReply
     * @throws NotFoundException When the review does not exist.
     */
    public function execute(int $review_id, int $user_id, string $content)
    {
        $review = $this->review_service->find_or_fail($review_id);
        $reply = $this->reply_service->create($review->id, $user_id, $content);

        ActionHook::fire(DevHookNames::REVIEW_REPLY_CREATED, $reply, $review);

        return $reply;
    }
}
