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

use Kirki\Ecommerce\App\Actions\Review\CreateReviewReplyAction;
use Kirki\Ecommerce\App\Actions\Review\CreateReviewsAction;
use Kirki\Ecommerce\App\Actions\Review\DeleteReviewAction;
use Kirki\Ecommerce\App\Actions\Review\UpdateReviewAction;
use Kirki\Ecommerce\App\Constants\Pagination;
use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\DTO\Review\ReviewListFilterDTO;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewListRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewReplyRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewsCreateRequest;
use Kirki\Ecommerce\App\Http\Requests\Review\ReviewUpdateRequest;
use Kirki\Ecommerce\App\Resources\Review\OwnReviewResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewableItemResource;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Resources\Review\ReviewListResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewReplyResource;
use Kirki\Ecommerce\App\Services\ProductService;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewReplyService;
use Kirki\Ecommerce\App\Services\ReviewService;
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
            'message' => array_filter($reviews, fn($review) => $review->status === ReviewStatus::PENDING)
                ? __('Thank you. Your review is waiting for approval.', 'kirki-ecommerce')
                : __('Thank you. Your review is published.', 'kirki-ecommerce'),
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
     * Add a customer reply under the logged-in user's own published review.
     *
     * @since 1.1.0
     *
     * @param ReviewReplyRequest      $request The reply text; the route `id` is the review ID.
     * @param CreateReviewReplyAction $action  Stores the reply and fires the reply hook.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reply and its rendered HTML, with a 201 status.
     */
    public function add_reply(ReviewReplyRequest $request, CreateReviewReplyAction $action)
    {
        $reply = $action->execute_as_customer($request->int('id'), (int) user()->get_id(), $request->validated()['content']);

        return response()->json([
            'data' => $this->reply_payload($reply, $this->review_service->find_or_fail((int) $reply->review_id)),
            'message' => __('Reply posted.', 'kirki-ecommerce'),
        ], Response::CREATED);
    }

    /**
     * Change the text of a customer reply under the logged-in user's own review.
     *
     * @since 1.1.0
     *
     * @param ReviewReplyRequest $request       The reply text; the route `id` is the review ID and `reply_id` the reply ID.
     * @param ReviewReplyService $reply_service Changes the reply.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse The reply and its rendered HTML.
     */
    public function update_reply(ReviewReplyRequest $request, ReviewReplyService $reply_service)
    {
        $review = $this->review_service->find_owned_or_fail($request->int('id'), (int) user()->get_id());
        $reply = $reply_service->update($review->id, $request->int('reply_id'), $request->validated()['content'], ReviewReplyAuthor::CUSTOMER);

        return response()->json([
            'data' => $this->reply_payload($reply, $review),
            'message' => __('Reply updated.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Delete a customer reply under the logged-in user's own review. The other replies stay.
     *
     * @since 1.1.0
     *
     * @param Request            $request       The request; the route `id` is the review ID and `reply_id` the reply ID.
     * @param ReviewReplyService $reply_service Deletes the reply.
     * @return \Kirki\Ecommerce\Framework\Http\JsonResponse Success response.
     */
    public function delete_reply(Request $request, ReviewReplyService $reply_service)
    {
        $review = $this->review_service->find_owned_or_fail($request->int('id'), (int) user()->get_id());
        $reply_service->delete($review->id, $request->int('reply_id'), ReviewReplyAuthor::CUSTOMER);

        return response()->json([
            'data' => true,
            'message' => __('Reply deleted.', 'kirki-ecommerce'),
        ]);
    }

    /**
     * Get the public shape of a customer reply and its HTML, as the review author sees it.
     *
     * @since 1.1.0
     *
     * @param ReviewReply $reply  The reply.
     * @param Review      $review The review it answers.
     * @return array<string, mixed> Keys `reply` and `html`.
     */
    protected function reply_payload(ReviewReply $reply, Review $review)
    {
        $data = ReviewReplyResource::make($reply, (string) $review->author_name);

        ob_start();
        include_view('site.reviews.reply', ['reply' => $data, 'is_own' => true]);

        return ['reply' => $data, 'html' => (string) ob_get_clean()];
    }
}
