<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

/**
 * Lets an administrator set the status of a review.
 *
 * @since 1.0.4
 */
class ChangeReviewStatusAction
{
    /** @var ReviewService */
    protected $review_service;

    /**
     * Set up the action.
     *
     * @since 1.0.4
     *
     * @param ReviewService $review_service Stores the status.
     */
    public function __construct(ReviewService $review_service)
    {
        $this->review_service = $review_service;
    }

    /**
     * Set the status of a review and fire the status hook when it changed.
     *
     * Setting the status the review already has succeeds and does nothing.
     *
     * @since 1.0.4
     *
     * @param int    $review_id Review ID.
     * @param string $status    One of ReviewStatus.
     * @return Review
     * @throws NotFoundException When the review does not exist.
     */
    public function execute(int $review_id, string $status)
    {
        $review = $this->review_service->find_or_fail($review_id);
        $previous_status = $review->status;

        $review = $this->review_service->set_status($review->id, $status);

        if ($previous_status !== $review->status) {
            ActionHook::fire(DevHookNames::REVIEW_STATUS_CHANGED, $review, $previous_status);
        }

        return $review;
    }
}
