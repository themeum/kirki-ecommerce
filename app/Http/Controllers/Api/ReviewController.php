<?php

namespace Kirki\Ecommerce\App\Http\Controllers\Api;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Actions\Review\BulkReviewAction;
use Kirki\Ecommerce\App\Actions\Review\SaveReviewReplyAction;
use Kirki\Ecommerce\App\DTO\Review\AdminReviewListFilterDTO;
use Kirki\Ecommerce\App\Http\Requests\Review\AdminReviewListRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewBulkRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewReplyRequest;
use Kirki\Ecommerce\App\Resources\Review\AdminReviewReplyResource;
use Kirki\Ecommerce\App\Resources\Review\AdminReviewListResource;
use Kirki\Ecommerce\App\Resources\Review\AdminReviewSummaryResource;
use Kirki\Ecommerce\App\Services\ReviewReplyService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\response;
use function Kirki\Ecommerce\Framework\user;

/**
 * REST controller for managing product reviews in the admin.
 *
 * @since 1.1.0
 */
class ReviewController
{
    /** @var ReviewService */
    protected $review_service;

    /** @var ReviewReplyService */
    protected $reply_service;

    /**
     * Create the controller with the review services.
     *
     * @since 1.1.0
     *
     * @param ReviewService      $review_service Reads reviews.
     * @param ReviewReplyService $reply_service  Removes replies.
     */
    public function __construct(ReviewService $review_service, ReviewReplyService $reply_service)
    {
        $this->review_service = $review_service;
        $this->reply_service = $reply_service;
    }

    /**
     * List the reviews of all products, with the status counts.
     *
     * Without a `status` filter every status except spam is listed. The `counts` do not change with the filters.
     *
     * @since 1.1.0
     *
     * @param AdminReviewListRequest $request The filters, search, sort and page.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The paginated reviews with `counts`.
     */
    public function get(AdminReviewListRequest $request)
    {
        $filters = AdminReviewListFilterDTO::from_request($request);

        return response()->json([
            'data' => AdminReviewListResource::make(
                $this->review_service->paginated($filters),
                $this->review_service->status_counts()
            ),
            'message' => __('Reviews retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Return the rating summary of the whole store with the work counters.
     *
     * @since 1.1.0
     *
     * @param Request $request The request.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The summary, `pending_count` and `needs_reply_count`.
     */
    public function summary(Request $request)
    {
        return response()->json([
            'data' => AdminReviewSummaryResource::make($this->review_service->store_summary()),
            'message' => __('Review summary retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Apply one action to a list of reviews in one step.
     *
     * @since 1.1.0
     *
     * @param ReviewBulkRequest $request The action and the review IDs.
     * @param BulkReviewAction  $action  Applies the action.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The number of reviews changed.
     */
    public function bulk(ReviewBulkRequest $request, BulkReviewAction $action)
    {
        $validated = $request->validated();

        $affected = $action->execute($validated['action'], $validated['ids']);

        return response()->json([
            'data' => ['affected' => $affected],
            'message' => __('Reviews updated successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Write the one public reply of a review: create it, or replace its text.
     *
     * @since 1.1.0
     *
     * @param ReviewReplyRequest    $request The reply text; the route `id` is the review ID.
     * @param SaveReviewReplyAction $action  Stores the reply.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reply, with a 201 status when it was created.
     */
    public function save_reply(ReviewReplyRequest $request, SaveReviewReplyAction $action)
    {
        $validated = $request->validated();

        [$reply, $is_created] = $action->execute($request->int('id'), (int) user()->get_id(), $validated['content']);

        return response()->json([
            'data' => AdminReviewReplyResource::make($reply),
            'message' => $is_created
                ? __('Reply added successfully.', 'kirki-ecommerce')
                : __('Reply updated successfully.', 'kirki-ecommerce'),
        ], $is_created ? Response::CREATED : Response::OK);
    }

    /**
     * Delete the reply of a review.
     *
     * @since 1.1.0
     *
     * @param Request $request The request; the route `id` is the review ID.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Success response.
     */
    public function delete_reply(Request $request)
    {
        $this->reply_service->delete_for_review($request->int('id'));

        return response()->json([
            'data' => true,
            'message' => __('Reply deleted successfully.', 'kirki-ecommerce'),
        ]);
    }
}
