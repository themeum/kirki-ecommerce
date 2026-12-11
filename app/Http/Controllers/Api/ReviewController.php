<?php

namespace Kirki\Ecommerce\App\Http\Controllers\Api;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Actions\Review\BulkReviewAction;
use Kirki\Ecommerce\App\Actions\Review\ChangeReviewStatusAction;
use Kirki\Ecommerce\App\Actions\Review\CreateReviewReplyAction;
use Kirki\Ecommerce\App\Actions\Review\DeleteReviewAction;
use Kirki\Ecommerce\App\DTO\Review\AdminReviewListFilterDTO;
use Kirki\Ecommerce\App\Http\Requests\Review\AdminReviewListRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewBulkRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewReplyRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewStatusRequest;
use Kirki\Ecommerce\App\Resources\Review\AdminReviewReplyResource;
use Kirki\Ecommerce\App\Resources\Review\AdminReviewListResource;
use Kirki\Ecommerce\App\Resources\Review\AdminReviewResource;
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
 * @since 1.0.4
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
     * @since 1.0.4
     *
     * @param ReviewService      $review_service Reads reviews.
     * @param ReviewReplyService $reply_service  Changes and removes replies.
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
     * @since 1.0.4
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
     * @since 1.0.4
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
     * Return one review with its replies.
     *
     * @since 1.0.4
     *
     * @param Request $request The request; the route `id` is the review ID.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The review.
     */
    public function show(Request $request)
    {
        $review = $this->review_service->find_with_replies_or_fail($request->int('id'));

        return response()->json([
            'data' => AdminReviewResource::make($review),
            'message' => __('Review retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Set the status of one review.
     *
     * @since 1.0.4
     *
     * @param ReviewStatusRequest      $request The new status; the route `id` is the review ID.
     * @param ChangeReviewStatusAction $action  Saves the status.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The review.
     */
    public function update_status(ReviewStatusRequest $request, ChangeReviewStatusAction $action)
    {
        $validated = $request->validated();

        $action->execute($request->int('id'), $validated['status']);

        return response()->json([
            'data' => AdminReviewResource::make($this->review_service->find_with_replies_or_fail($request->int('id'))),
            'message' => __('Review status updated successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Apply one action to a list of reviews in one step.
     *
     * @since 1.0.4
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
     * Delete one review of any status, with its replies.
     *
     * @since 1.0.4
     *
     * @param Request            $request The request; the route `id` is the review ID.
     * @param DeleteReviewAction $action  Deletes the review.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Success response.
     */
    public function delete(Request $request, DeleteReviewAction $action)
    {
        $action->execute($request->int('id'));

        return response()->json([
            'data' => true,
            'message' => __('Review deleted successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Add a store reply to a review.
     *
     * @since 1.0.4
     *
     * @param ReviewReplyRequest      $request The reply text; the route `id` is the review ID.
     * @param CreateReviewReplyAction $action  Stores the reply.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reply with a 201 status.
     */
    public function add_reply(ReviewReplyRequest $request, CreateReviewReplyAction $action)
    {
        $validated = $request->validated();

        $reply = $action->execute($request->int('id'), user()->get_id(), $validated['content']);

        return response()->json([
            'data' => AdminReviewReplyResource::make($reply),
            'message' => __('Reply added successfully.', 'kirki-ecommerce'),
        ], Response::CREATED);
    }

    /**
     * Change the text of a reply.
     *
     * @since 1.0.4
     *
     * @param ReviewReplyRequest $request The reply text; the route `id` is the review ID and `reply_id` the reply ID.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reply.
     */
    public function update_reply(ReviewReplyRequest $request)
    {
        $validated = $request->validated();

        $reply = $this->reply_service->update($request->int('id'), $request->int('reply_id'), $validated['content']);

        return response()->json([
            'data' => AdminReviewReplyResource::make($reply),
            'message' => __('Reply updated successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Delete a reply. The other replies of the review stay.
     *
     * @since 1.0.4
     *
     * @param Request $request The request; the route `id` is the review ID and `reply_id` the reply ID.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Success response.
     */
    public function delete_reply(Request $request)
    {
        $this->reply_service->delete($request->int('id'), $request->int('reply_id'));

        return response()->json([
            'data' => true,
            'message' => __('Reply deleted successfully.', 'kirki-ecommerce'),
        ]);
    }
}
