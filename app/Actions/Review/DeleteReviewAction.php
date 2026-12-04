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
 * @since 1.0.4
 */
class DeleteReviewAction
{
    /** @var ReviewService */
    protected $review_service;

    /**
     * Set up the action.
     *
     * @since 1.0.4
     *
     * @param ReviewService $review_service Deletes the review.
     */
    public function __construct(ReviewService $review_service)
    {
        $this->review_service = $review_service;
    }

    /**
     * Delete a review and fire the deleted hook.
     *
     * With a user ID only that user's own review can be deleted. Without one, any review can be deleted,
     * which is for administrators.
     *
     * @since 1.0.4
     *
     * @param int      $review_id Review ID.
     * @param int|null $user_id   WordPress user ID of the author, or null for an administrator.
     * @return Review The deleted review.
     * @throws NotFoundException When the review does not exist or, for an author, belongs to someone else.
     */
    public function execute(int $review_id, ?int $user_id = null)
    {
        $review = $user_id === null
            ? $this->review_service->find_or_fail($review_id)
            : $this->review_service->find_owned_or_fail($review_id, $user_id);

        $this->review_service->delete($review->id);

        ActionHook::fire(DevHookNames::REVIEW_DELETED, $review);

        return $review;
    }
}
