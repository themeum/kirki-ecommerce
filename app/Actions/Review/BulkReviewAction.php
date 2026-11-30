<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Review\ReviewBulkAction;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;
use Throwable;

/**
 * Applies one action to a list of reviews in one transaction.
 *
 * @since 1.0.3
 */
class BulkReviewAction
{
    /** @var ReviewService */
    protected $review_service;

    /**
     * Set up the action.
     *
     * @since 1.0.3
     *
     * @param ReviewService $review_service Stores the changes.
     */
    public function __construct(ReviewService $review_service)
    {
        $this->review_service = $review_service;
    }

    /**
     * Apply an action to every existing review in the list.
     *
     * An ID that matches no review is ignored. All changes are saved together, or none when a database error
     * stops the action. The developer hooks fire after the changes are saved.
     *
     * @since 1.0.3
     *
     * @param string $action One of ReviewBulkAction.
     * @param int[]  $ids    Review IDs.
     * @return int Number of reviews the action was applied to.
     * @throws Throwable When a database error rolls the transaction back.
     */
    public function execute(string $action, array $ids)
    {
        $reviews = Review::where_in('id', array_values(array_unique(array_map('intval', $ids))))->get();
        $changes = [];

        DB::begin_transaction();

        try {
            foreach ($reviews as $review) {
                $previous_status = $review->status;

                if ($action === ReviewBulkAction::DELETE) {
                    $this->review_service->delete($review->id);
                } else {
                    $review = $this->review_service->set_status($review->id, $this->status_for($action));
                }

                $changes[] = [$review, $previous_status];
            }

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollback();

            throw $exception;
        }

        foreach ($changes as [$review, $previous_status]) {
            if ($action === ReviewBulkAction::DELETE) {
                ActionHook::fire(DevHookNames::REVIEW_DELETED, $review);
            } elseif ($previous_status !== $review->status) {
                ActionHook::fire(DevHookNames::REVIEW_STATUS_CHANGED, $review, $previous_status);
            }
        }

        return count($changes);
    }

    /**
     * Get the status a status action sets.
     *
     * `unapprove` sets pending.
     *
     * @since 1.0.3
     *
     * @param string $action One of ReviewBulkAction except delete.
     * @return string One of ReviewStatus.
     */
    protected function status_for(string $action)
    {
        if ($action === ReviewBulkAction::APPROVE) {
            return ReviewStatus::APPROVED;
        }

        if ($action === ReviewBulkAction::SPAM) {
            return ReviewStatus::SPAM;
        }

        return $action === ReviewBulkAction::HIDE ? ReviewStatus::HIDDEN : ReviewStatus::PENDING;
    }
}
