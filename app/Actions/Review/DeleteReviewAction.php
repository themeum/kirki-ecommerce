<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

/**
 * Deletes a review, for its author or for an administrator.
 *
 * @since 1.1.0
 */
class DeleteReviewAction
{
    /** @var ReviewService */
    protected $review_service;

    /**
     * Set up the action.
     *
     * @since 1.1.0
     *
     * @param ReviewService $review_service Deletes the review.
     */
    public function __construct(ReviewService $review_service)
    {
        $this->review_service = $review_service;
    }

    /**
     * Delete the own review of a user and fire the deleted hook.
     *
     * @since 1.1.0
     *
     * @param int $review_id Review ID.
     * @param int $user_id   WordPress user ID of the author.
     * @return Review The deleted review.
     * @throws NotFoundException When the review does not exist or belongs to someone else.
     */
    public function execute(int $review_id, int $user_id)
    {
        $review = $this->review_service->find_owned_or_fail($review_id, $user_id);

        $this->review_service->delete($review->id);

        ActionHook::fire(DevHookNames::REVIEW_DELETED, $review);

        return $review;
    }
}
