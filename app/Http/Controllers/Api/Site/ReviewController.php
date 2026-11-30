<?php

/**
 * Storefront and account review API
 *
 * @package Kirki\Ecommerce\App\Http\Controllers\Api\Site
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.3
 */

namespace Kirki\Ecommerce\App\Http\Controllers\Api\Site;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Actions\Review\CreateOrderReviewsAction;
use Kirki\Ecommerce\App\Actions\Review\CreateReviewAction;
use Kirki\Ecommerce\App\Actions\Review\DeleteReviewAction;
use Kirki\Ecommerce\App\Actions\Review\UpdateReviewAction;
use Kirki\Ecommerce\App\Constants\Pagination;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\DTO\Review\ReviewListFilterDTO;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Http\Requests\Review\OrderReviewsCreateRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewCreateRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewListRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewUpdateRequest;
use Kirki\Ecommerce\App\Resources\Review\OwnReviewResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewableItemResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewEligibilityResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewListResource;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\response;
use function Kirki\Ecommerce\Framework\user;

/**
 * REST controller for product reviews on the storefront and in the customer account.
 *
 * @since 1.0.3
 */
class ReviewController
{
    /** @var ReviewService */
    protected $review_service;

    /** @var ReviewEligibilityService */
    protected $eligibility_service;

    /**
     * Create the controller with the review services.
     *
     * @since 1.0.3
     *
     * @param ReviewService            $review_service      Reads and writes reviews.
     * @param ReviewEligibilityService $eligibility_service Decides who may review.
     */
    public function __construct(ReviewService $review_service, ReviewEligibilityService $eligibility_service)
    {
        $this->review_service = $review_service;
        $this->eligibility_service = $eligibility_service;
    }

    /**
     * List the approved reviews of a published product with the rating summary.
     *
     * The route `id` is the product ID. When reviews are off the list is empty, the summary is zero, and the
     * `is_enabled_reviews` flag tells the storefront. A missing or unpublished product answers 404.
     *
     * @since 1.0.3
     *
     * @param ReviewListRequest $request         The list filters.
     * @param ProductService    $product_service Finds the published product.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reviews, pagination, summary and the two review flags.
     */
    public function index(ReviewListRequest $request, ProductService $product_service)
    {
        $product_id = $request->int('id');
        $product_service->find_published_or_fail($product_id);

        $filters = ReviewListFilterDTO::from_request($request);
        $is_enabled = $this->eligibility_service->is_enabled();

        if ($is_enabled) {
            $reviews = $this->review_service->paginated_for_product($product_id, $filters);
            $summary = $this->review_service->summary($product_id);
        } else {
            $reviews = new Paginator(new Collection([]), 0, $filters->limit ?? Pagination::LIMIT, 1);
            $summary = $this->review_service->empty_summary();
        }

        return response()->json([
            'data' => ReviewListResource::make(
                $reviews,
                $summary,
                $is_enabled,
                (bool) Settings::get('product.is_enabled_star_ratings', false)
            ),
            'message' => __('Reviews retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Tell the current visitor whether they can review a product.
     *
     * @since 1.0.3
     *
     * @param Request $request The request; the route `id` is the product ID.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The eligibility answer.
     */
    public function eligibility(Request $request)
    {
        $result = $this->eligibility_service->check($request->int('id'), (int) user()->get_id());

        return response()->json([
            'data' => ReviewEligibilityResource::make($result),
            'message' => __('Review eligibility retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Submit a review for a product.
     *
     * A filled honeypot field stores nothing and answers like a success, so a bot learns nothing.
     *
     * @since 1.0.3
     *
     * @param ReviewCreateRequest $request The review.
     * @param CreateReviewAction  $action  Writes the review.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The review with a 201 status.
     */
    public function store(ReviewCreateRequest $request, CreateReviewAction $action)
    {
        $payload = CreateReviewDTO::from_request($request);

        if ('' !== trim((string) $request->string('hp_url', ''))) {
            return response()->json([
                'data' => ['status' => ReviewStatus::PENDING],
                'message' => $this->submitted_message(ReviewStatus::PENDING),
            ], Response::CREATED);
        }

        $payload->product_id = $request->int('id');
        $payload->user_id = (int) user()->get_id();
        $payload->order_item_id = null;

        $review = $action->execute($payload);

        return response()->json([
            'data' => OwnReviewResource::make($review),
            'message' => $this->submitted_message($review->status),
        ], Response::CREATED);
    }

    /**
     * Submit reviews for several products of one order of the logged-in customer, all or none.
     *
     * @since 1.0.3
     *
     * @param OrderReviewsCreateRequest $request The entries; the route `id` is the order ID.
     * @param CreateOrderReviewsAction  $action  Writes the reviews.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reviews with a 201 status.
     */
    public function store_for_order(OrderReviewsCreateRequest $request, CreateOrderReviewsAction $action)
    {
        $request->validated();
        $data = $request->sanitized();

        $reviews = $action->execute((int) user()->get_id(), $request->int('id'), CreateReviewDTO::from_list((array) ($data['reviews'] ?? [])));
        $status = isset($reviews[0]) ? $reviews[0]->status : ReviewStatus::PENDING;

        return response()->json([
            'data' => OwnReviewResource::collection($reviews),
            'message' => $this->submitted_message($status),
        ], Response::CREATED);
    }

    /**
     * List the delivered items of the logged-in customer that wait for a review.
     *
     * @since 1.0.3
     *
     * @param Request $request The request.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The entries, empty when reviews are off.
     */
    public function reviewable_items(Request $request)
    {
        $items = $this->eligibility_service->reviewable_items((int) user()->get_id());

        return response()->json([
            'data' => ReviewableItemResource::collection($items->all()),
            'message' => __('Reviewable items retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Change the rating, title and text of the logged-in user's own review.
     *
     * @since 1.0.3
     *
     * @param ReviewUpdateRequest $request The new values; the route `id` is the review ID.
     * @param UpdateReviewAction  $action  Saves the change.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The saved review.
     */
    public function update(ReviewUpdateRequest $request, UpdateReviewAction $action)
    {
        $review = $action->execute($request->int('id'), (int) user()->get_id(), UpdateReviewDTO::from_request($request));

        return response()->json([
            'data' => OwnReviewResource::make($review),
            'message' => __('Review updated successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Delete the logged-in user's own review.
     *
     * @since 1.0.3
     *
     * @param Request            $request The request; the route `id` is the review ID.
     * @param DeleteReviewAction $action  Deletes the review.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Success response.
     */
    public function delete(Request $request, DeleteReviewAction $action)
    {
        $action->execute($request->int('id'), (int) user()->get_id());

        return response()->json([
            'data' => true,
            'message' => __('Review deleted successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Get the message for a submitted review: published at once, or waiting for approval.
     *
     * @since 1.0.3
     *
     * @param string $status Status of the new review.
     * @return string
     */
    protected function submitted_message(string $status)
    {
        return ReviewStatus::APPROVED === $status
            ? __('Thank you. Your review is published.', 'kirki-ecommerce')
            : __('Thank you. Your review is waiting for approval.', 'kirki-ecommerce');
    }
}
