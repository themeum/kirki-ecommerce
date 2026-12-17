<?php

/**
 * Storefront and account review API
 *
 * @package Kirki\Ecommerce\App\Http\Controllers\Api\Site
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.1.0
 */

namespace Kirki\Ecommerce\App\Http\Controllers\Api\Site;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Actions\Review\CreateReviewsAction;
use Kirki\Ecommerce\App\Actions\Review\DeleteReviewAction;
use Kirki\Ecommerce\App\Actions\Review\UpdateReviewAction;
use Kirki\Ecommerce\App\Constants\Pagination;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\DTO\Review\ReviewListFilterDTO;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewEmailPreferenceRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewListRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewsCreateRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewUpdateRequest;
use Kirki\Ecommerce\App\Resources\Review\OwnReviewResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewableItemResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewListResource;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\App\Supports\ReviewEmailPreference;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\include_view;
use function Kirki\Ecommerce\Framework\response;
use function Kirki\Ecommerce\Framework\user;

/**
 * REST controller for product reviews on the storefront and in the customer account.
 *
 * @since 1.1.0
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
     * @since 1.1.0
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
     * `is_enabled_reviews` flag tells the storefront. The `viewer` block tells the current visitor whether they
     * can review, also when reviews are off. With `format=html` the rows are rendered through the review view, and
     * the visitor's own review is left out, because the product page shows it apart. A missing or unpublished product answers 404.
     *
     * @since 1.1.0
     *
     * @param ReviewListRequest $request         The list filters.
     * @param ProductService    $product_service Finds the published product.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reviews, pagination, summary, reviews flag and viewer block.
     */
    public function index(ReviewListRequest $request, ProductService $product_service)
    {
        $product_id = $request->int('id');
        $product_service->find_published_or_fail($product_id);

        $filters = ReviewListFilterDTO::from_request($request);
        $is_enabled = $this->eligibility_service->is_enabled();
        $is_html = $request->string('format', 'json') === 'html';
        $user_id = (int) user()->get_id();

        if ($is_enabled) {
            $reviews = $this->review_service->paginated_for_product($product_id, $filters, $is_html ? $user_id : 0);
            $summary = $this->review_service->summary($product_id);
        } else {
            $reviews = new Paginator(new Collection([]), 0, $filters->limit ?? Pagination::LIMIT, 1);
            $summary = $this->review_service->empty_summary();
        }

        $data = ReviewListResource::make(
            $reviews,
            $summary,
            $is_enabled,
            $this->eligibility_service->check($product_id, $user_id)
        );

        if ($is_html) {
            ob_start();
            include_view('site.reviews.list', ['reviews' => $data['reviews']['results']]);
            $data['reviews']['results'] = ob_get_clean();
        }

        return response()->json([
            'data' => $data,
            'message' => __('Reviews retrieved successfully.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Submit the logged-in customer's reviews, one entry per product, all or none.
     *
     * A filled honeypot field stores nothing and answers like a success, so a bot learns nothing.
     *
     * @since 1.1.0
     *
     * @param ReviewsCreateRequest $request The entries.
     * @param CreateReviewsAction  $action  Writes the reviews.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reviews with a 201 status.
     */
    public function store(ReviewsCreateRequest $request, CreateReviewsAction $action)
    {
        $request->validated();
        $data = $request->sanitized();

        if (trim((string) ($data['website'] ?? '')) !== '') {
            return response()->json([
                'data' => [],
                'message' => __('Thank you. Your review is waiting for approval.', 'kirki-ecommerce'),
            ], Response::CREATED);
        }

        $reviews = $action->execute((int) user()->get_id(), CreateReviewDTO::from_list((array) ($data['reviews'] ?? [])));

        return response()->json([
            'data' => OwnReviewResource::collection($reviews),
            'message' => $reviews[0]->status === ReviewStatus::APPROVED
                ? __('Thank you. Your review is published.', 'kirki-ecommerce')
                : __('Thank you. Your review is waiting for approval.', 'kirki-ecommerce'),
        ], Response::CREATED);
    }

    /**
     * List the delivered items of the logged-in customer that wait for a review.
     *
     * @since 1.1.0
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
     * @since 1.1.0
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
     * @since 1.1.0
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
     * Stop or start the review request emails for the customer of a signed link.
     *
     * The signature from the email replaces the login. A wrong one answers 403 and tells nothing about the user.
     *
     * @since 1.1.0
     *
     * @param ReviewEmailPreferenceRequest $request The signed link and the choice.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse
     */
    public function update_email_preference(ReviewEmailPreferenceRequest $request)
    {
        $data = $request->sanitized();
        $user = ReviewEmailPreference::find_user($data['user_id'], $data['token']);

        if (!$user) {
            return response()->json([
                'message' => __('This link is not valid.', 'kirki-ecommerce'),
            ], Response::FORBIDDEN);
        }

        $user->set_review_emails_subscription($data['is_subscribed']);

        return response()->json([
            'data' => ['is_subscribed' => $data['is_subscribed']],
            'message' => __('Your choice is saved.', 'kirki-ecommerce'),
        ]);
    }
}
