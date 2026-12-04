<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

/**
 * Lets the author of a review change its rating, title and text.
 *
 * @since 1.0.4
 */
class UpdateReviewAction
{
    /** @var ReviewService */
    protected $review_service;

    /**
     * Set up the action.
     *
     * @since 1.0.4
     *
     * @param ReviewService $review_service Stores the change.
     */
    public function __construct(ReviewService $review_service)
    {
        $this->review_service = $review_service;
    }

    /**
     * Change a review of the logged-in user.
     *
     * The status hook fires when the change sends the review back to pending.
     *
     * @since 1.0.4
     *
     * @param int             $review_id Review ID.
     * @param int             $user_id   WordPress user ID of the author.
     * @param UpdateReviewDTO $dto       The new values.
     * @return Review
     * @throws NotFoundException When the review does not exist or belongs to someone else.
     */
    public function execute(int $review_id, int $user_id, UpdateReviewDTO $dto)
    {
        $review = $this->review_service->find_owned_or_fail($review_id, $user_id);
        $previous_status = $review->status;

        $dto->id = $review->id;

        $review = $this->review_service->update($dto);

        if ($previous_status !== $review->status) {
            ActionHook::fire(DevHookNames::REVIEW_STATUS_CHANGED, $review, $previous_status);
        }

        return $review;
    }
}
