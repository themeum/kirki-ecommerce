<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Services\ReviewReplyService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Lets an administrator answer a review, or the review author answer under their own published review.
 *
 * @since 1.1.0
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
     * Store a reply to a review and fire the reply hook.
     *
     * @since 1.1.0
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

    /**
     * Store a customer reply under the user's own published review and fire the reply hook.
     *
     * @since 1.1.0
     *
     * @param int    $review_id Review ID.
     * @param int    $user_id   WordPress user ID of the review author.
     * @param string $content   The reply text.
     * @return ReviewReply
     * @throws NotFoundException When the review does not exist or belongs to someone else.
     * @throws HttpException When reviews are off (403) or the review is not published (422).
     */
    public function execute_as_customer(int $review_id, int $user_id, string $content)
    {
        throw_if(!$this->review_service->is_enabled(), __('Reviews are turned off.', 'kirki-ecommerce'), HttpException::class, Response::FORBIDDEN);

        $review = $this->review_service->find_owned_or_fail($review_id, $user_id);

        throw_if($review->status !== ReviewStatus::APPROVED, __('You can reply only to a published review.', 'kirki-ecommerce'), HttpException::class, Response::UNPROCESSABLE_ENTITY);

        $reply = $this->reply_service->create($review->id, $user_id, $content, ReviewReplyAuthor::CUSTOMER);

        ActionHook::fire(DevHookNames::REVIEW_REPLY_CREATED, $reply, $review);

        return $reply;
    }
}
