<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Concerns\HasSortableColumns;
use Kirki\Ecommerce\App\Constants\Pagination;
use Kirki\Ecommerce\App\Constants\Review\ReviewIneligibleReason;
use Kirki\Ecommerce\App\Constants\Review\ReviewModeration;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\AdminReviewListFilterDTO;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\DTO\Review\ReviewListFilterDTO;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Resources\Review\ReviewEligibilityResource;
use Kirki\Ecommerce\App\Resources\Review\ReviewResource;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\ListPaginator;
use Kirki\Ecommerce\Framework\Collections\Collection;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\UniqueConstraintViolationException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Stores, changes and removes product reviews.
 *
 * This service only talks to the database. The actions that call it fire the developer hooks.
 *
 * @since 1.1.0
 */
class ReviewService
{
    use HasSortableColumns;

    /**
     * Reviews the product page shows first, and adds with each "Load more reviews".
     *
     * @var int
     */
    const STOREFRONT_PAGE_SIZE = 5;

    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    protected function sortable_columns()
    {
        return [
            'created_at' => 'created_at',
            'rating' => 'rating',
        ];
    }

    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    protected function default_sort_by()
    {
        return 'created_at';
    }

    /**
     * Get a page of the approved reviews of a product, with their replies.
     *
     * Filters by rating, by highest rating and by verified. Sorts by creation time or rating, and falls back to newest first for
     * any other field. In a sort by creation time, reviews with no title and no text come after the written ones. Reviews with
     * an equal sort value are newest first. The replies of the whole page load in one query, oldest reply first.
     *
     * @since 1.1.0
     *
     * @param int                 $product_id     Product ID.
     * @param ReviewListFilterDTO $filters        Filters, sort and page.
     * @param int                 $except_user_id User whose own review is left out; 0 leaves out nothing.
     * @return Paginator
     */
    public function paginated_for_product(int $product_id, ReviewListFilterDTO $filters, int $except_user_id = 0)
    {
        $query = Review::query()
            ->approved()
            ->where('product_id', $product_id)
            ->with(['replies' => function ($replies) {
                $replies->order_by('id', 'asc');
            }]);

        if ($filters->rating) {
            $query->where('rating', $filters->rating);
        }

        if ($filters->max_rating) {
            $query->where('rating', '<=', $filters->max_rating);
        }

        if ($except_user_id > 0) {
            $query->where(fn($reviews) => $reviews->where_null('user_id')->or_where('user_id', '!=', $except_user_id));
        }

        if ($filters->verified) {
            $query->where('is_verified', 1);
        }

        if ($filters->sort_by !== 'rating') {
            $query->order_by_raw('(title IS NULL AND content IS NULL)');
        }

        $query = $this->apply_sorting($query, $filters);

        if ($filters->sort_by === 'rating') {
            $query->order_by('created_at', 'desc');
        }

        return $query->order_by('id', 'desc')->paginate($filters->limit ?? Pagination::LIMIT, $filters->page ?? 1);
    }

    /**
     * Get the data of the Customer Reviews section on the product page.
     *
     * The visitor's own review is apart from the list, also when it is not published.
     *
     * @since 1.1.0
     *
     * @param Product $product The product of the page, with its media.
     * @param int     $user_id WordPress user ID; 0 for a guest.
     * @return array<string, mixed>|null Null when reviews are off.
     */
    public function storefront_section(Product $product, int $user_id = 0)
    {
        if (!$this->is_enabled()) {
            return null;
        }

        $product_id = (int) $product->id;
        $eligibility = app(ReviewEligibilityService::class);
        $viewer = $eligibility->check($product_id, $user_id);
        $filters = new ReviewListFilterDTO();
        $filters->limit = static::STOREFRONT_PAGE_SIZE;
        $reviews = $this->paginated_for_product($product_id, $filters, $user_id);
        $open_order = $viewer->reason === ReviewIneligibleReason::PURCHASE_REQUIRED ? $eligibility->find_open_order($product_id, $user_id) : null;
        $order_item = $viewer->order_item_id ? OrderItem::with('order')->find($viewer->order_item_id) : null;

        return [
            'product' => $eligibility->product_summary($product),
            'summary' => $this->summary($product_id),
            'reviews' => ReviewResource::collection($reviews->items()->all()),
            'page_size' => static::STOREFRONT_PAGE_SIZE,
            'total' => $reviews->total(),
            'has_more' => $reviews->total() > static::STOREFRONT_PAGE_SIZE,
            'viewer' => ReviewEligibilityResource::make($viewer),
            'own_review' => $viewer->own_review ? ReviewResource::make($viewer->own_review) + ['status' => $viewer->own_review->status] : null,
            'open_order' => $open_order ? ['uuid' => $open_order->uuid, 'order_number' => $open_order->order_number] : null,
            'purchase' => $order_item ? $eligibility->purchase_summary($order_item->order, $order_item) : null,
        ];
    }

    /**
     * Get the summary of a product that shows no reviews: count 0, average null and every rating at 0.
     *
     * @since 1.1.0
     *
     * @return array<string, mixed> Same keys as summary().
     */
    public function empty_summary()
    {
        return [
            'count' => 0,
            'average' => null,
            'breakdown' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
            'verified_count' => 0,
        ];
    }

    /**
     * Get the rating summary of a product from all of its approved reviews.
     *
     * One aggregate query gives the count, the average rounded to one decimal place, the count of each rating
     * and the count of verified reviews. The average is null when there is no approved review.
     *
     * @since 1.1.0
     *
     * @param int $product_id Product ID.
     * @return array<string, mixed> Keys `count`, `average`, `breakdown` (rating => count) and `verified_count`.
     */
    public function summary(int $product_id)
    {
        return $this->rating_summary(Review::query()->approved()->where('product_id', $product_id));
    }

    /**
     * Get the rating summary of the whole store from all approved reviews, with the two admin work counters.
     *
     * `pending_count` is the number of reviews that wait to be published. `needs_reply_count` is the number
     * of approved reviews, at any rating, that have no reply or whose newest reply is from the customer.
     *
     * @since 1.1.0
     *
     * @return array<string, mixed> Same keys as summary(), plus `pending_count` and `needs_reply_count`.
     */
    public function store_summary()
    {
        $summary = $this->rating_summary(Review::query()->approved());

        $summary['pending_count'] = Review::where('status', ReviewStatus::PENDING)->count();
        $summary['needs_reply_count'] = Review::query()->needs_reply()->count();

        return $summary;
    }

    /**
     * Get a page of reviews of all products for the admin list.
     *
     * Without a status filter every status except spam is listed. The need-a-reply filter lists approved reviews
     * with no reply or with a customer reply as the newest reply, and overrides the status filter. The filters combine with the search over
     * the title, text, author name and author email. Each review has its product, its order and its replies.
     * Reviews with an equal sort value are newest first.
     *
     * @since 1.1.0
     *
     * @param AdminReviewListFilterDTO $filters Status, need a reply, rating, product, search, sort and page.
     * @return Paginator
     */
    public function paginated(AdminReviewListFilterDTO $filters)
    {
        $query = Review::query()
            ->with('product.media', 'order_item.order')
            ->with(['replies' => function ($replies) {
                $replies->order_by('id', 'asc');
            }])
            ->when($filters->needs_reply, function (QueryBuilder $query) {
                return $query->needs_reply();
            }, function (QueryBuilder $query) use ($filters) {
                return $filters->status
                    ? $query->where('status', $filters->status)
                    : $query->where_not('status', ReviewStatus::SPAM);
            })
            ->when($filters->rating, function (QueryBuilder $query, $rating) {
                return $query->where('rating', $rating);
            })
            ->when($filters->product_id, function (QueryBuilder $query, $product_id) {
                return $query->where('product_id', $product_id);
            })
            ->when($filters->search, function (QueryBuilder $query, $search) {
                return $query->where_any(['title', 'content', 'author_name', 'author_email'], 'like', '%' . $search . '%');
            });

        $query = $this->apply_sorting($query, $filters);

        if ($filters->sort_by === 'rating') {
            $query->order_by('created_at', 'desc');
        }

        $page = $query->order_by('id', 'desc')->paginate($filters->limit ?? Pagination::LIMIT, $filters->page ?? 1);

        return ListPaginator::from($page, Review::query());
    }

    /**
     * Count the reviews of the store by status.
     *
     * The numbers do not depend on any list filter. `all` is every status except spam.
     *
     * @since 1.1.0
     *
     * @return array<string, int> Keys `all`, `pending`, `approved`, `spam` and `hidden`.
     */
    public function status_counts()
    {
        $totals = Review::query()
            ->select_raw('status, COUNT(*) AS total')
            ->group_by('status')
            ->pluck('total', 'status')
            ->map(fn($total) => (int) $total)
            ->all();

        $counts = array_merge(array_fill_keys(ReviewStatus::get_constant_values(), 0), $totals);

        return array_merge(
            ['all' => $counts[ReviewStatus::PENDING] + $counts[ReviewStatus::APPROVED] + $counts[ReviewStatus::HIDDEN]],
            $counts
        );
    }

    /**
     * Run the aggregate query that gives the rating summary of the reviews a query selects.
     *
     * One query gives the count, the average rounded to one decimal place, the count of each rating and the
     * count of verified reviews. The average is null when the query selects no review.
     *
     * @since 1.1.0
     *
     * @param QueryBuilder $query A review query already limited to the approved reviews to summarize.
     * @return array<string, mixed> Keys `count`, `average`, `breakdown` (rating => count) and `verified_count`.
     */
    protected function rating_summary(QueryBuilder $query)
    {
        $row = $query
            ->select_raw(
                'COUNT(*) AS review_count, AVG(rating) AS rating_average, '
                    . 'COALESCE(SUM(rating = 5), 0) AS rating_5, COALESCE(SUM(rating = 4), 0) AS rating_4, '
                    . 'COALESCE(SUM(rating = 3), 0) AS rating_3, COALESCE(SUM(rating = 2), 0) AS rating_2, '
                    . 'COALESCE(SUM(rating = 1), 0) AS rating_1, COALESCE(SUM(is_verified), 0) AS verified_count'
            )
            ->first();

        $count = (int) ($row->review_count ?? 0);

        return [
            'count' => $count,
            'average' => $count > 0 ? round((float) $row->rating_average, 1) : null,
            'breakdown' => [
                5 => (int) ($row->rating_5 ?? 0),
                4 => (int) ($row->rating_4 ?? 0),
                3 => (int) ($row->rating_3 ?? 0),
                2 => (int) ($row->rating_2 ?? 0),
                1 => (int) ($row->rating_1 ?? 0),
            ],
            'verified_count' => (int) ($row->verified_count ?? 0),
        ];
    }

    /**
     * Get the number of approved reviews of a product from the aggregates that the product and wishlist lists load.
     *
     * The number is 0 when the aggregates were not loaded, so a product that comes from another list, or a store
     * with reviews off, shows no reviews.
     *
     * @since 1.1.0
     *
     * @param object $product The product model.
     * @return int
     */
    public function review_count($product)
    {
        return (int) $product->approved_reviews_count;
    }

    /**
     * Get the average rating of a product from the aggregates that the product and wishlist lists load.
     *
     * @since 1.1.0
     *
     * @param object $product The product model.
     * @return float|null The average to one decimal place, or null when there is no approved review.
     */
    public function rating_average($product)
    {
        return $this->review_count($product) > 0 ? round((float) $product->approved_reviews_avg_rating, 1) : null;
    }

    /**
     * Check whether reviews are turned on.
     *
     * @since 1.1.0
     *
     * @return bool
     */
    public function is_enabled()
    {
        return (bool) Settings::get('product.is_enabled_reviews', false);
    }

    /**
     * Get the status a new review gets, from the moderation setting.
     *
     * Anything but `auto` holds a review with a title or text as pending, so an unknown stored value is the safe choice.
     * A rating with no title and no text has nothing to check, so it is approved under any setting.
     *
     * @since 1.1.0
     *
     * @param bool $has_text Whether the review has a title or text.
     * @return string One of ReviewStatus.
     */
    public function initial_status(bool $has_text = true)
    {
        $moderation = (string) Settings::get('product.review_moderation', ReviewModeration::MANUAL);

        return $moderation === ReviewModeration::AUTO || !$has_text ? ReviewStatus::APPROVED : ReviewStatus::PENDING;
    }

    /**
     * Find a review by ID.
     *
     * @since 1.1.0
     *
     * @param int $id Review ID.
     * @return Review
     * @throws NotFoundException When the review does not exist.
     */
    public function find_or_fail(int $id)
    {
        $review = Review::find($id);

        throw_if(!$review, __('Review not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $review;
    }

    /**
     * Find the reviews that match a list of IDs.
     *
     * An ID that matches no review is left out.
     *
     * @since 1.1.0
     *
     * @param int[] $ids Review IDs.
     * @return Collection Collection of Review models.
     */
    public function find_many(array $ids)
    {
        return Review::where_in('id', array_values(array_unique(array_map('intval', $ids))))->get();
    }

    /**
     * Find a review by ID that belongs to a user.
     *
     * A review of another user answers the same 404 as a missing one.
     *
     * @since 1.1.0
     *
     * @param int $id      Review ID.
     * @param int $user_id WordPress user ID.
     * @return Review
     * @throws NotFoundException When the review does not exist or belongs to someone else.
     */
    public function find_owned_or_fail(int $id, int $user_id)
    {
        $review = $user_id > 0 ? Review::where(['id' => $id, 'user_id' => $user_id])->first() : null;

        throw_if(!$review, __('Review not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $review;
    }

    /**
     * Store a new review.
     *
     * The first status follows the moderation setting, and a rating with no title and no text is approved at once.
     * The caller has already checked who may review.
     *
     * @since 1.1.0
     *
     * @param CreateReviewDTO $dto         Review data with the author name and email already resolved.
     * @param bool            $is_verified Whether the author has a delivered purchase of the product.
     * @return Review
     * @throws HttpException When the shopper already reviewed the product, even when two requests race.
     */
    public function create(CreateReviewDTO $dto, bool $is_verified = false)
    {
        $title = $this->nullable_text($dto->title);
        $content = $this->nullable_text($dto->content);

        try {
            return Review::create([
                'product_id' => (int) $dto->product_id,
                'user_id' => $dto->user_id > 0 ? (int) $dto->user_id : null,
                'order_item_id' => $dto->order_item_id ?: null,
                'author_name' => (string) $dto->author_name,
                'author_email' => $this->normalize_email((string) $dto->author_email),
                'rating' => (int) $dto->rating,
                'title' => $title,
                'content' => $content,
                'is_verified' => $is_verified,
                'status' => $this->initial_status($title !== null || $content !== null),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw_if(true, __('You have already reviewed this product.', 'kirki-ecommerce'), HttpException::class, Response::CONFLICT);
        }
    }

    /**
     * Change the rating, title and text of a review.
     *
     * Under manual moderation a changed title or text sends the review back to pending, unless the merchant rejected it.
     * A review that has no title and no text after the change is approved, as a new rating-only review is.
     * A save that changes nothing stores nothing, so `updated_at` is the time of the author's last change. The verified flag does not change.
     *
     * @since 1.1.0
     *
     * @param UpdateReviewDTO $dto The review ID and the new values.
     * @return Review The saved review.
     * @throws NotFoundException When the review does not exist.
     */
    public function update(UpdateReviewDTO $dto)
    {
        $review = $this->find_or_fail($dto->id);

        $values = [
            'rating' => (int) $dto->rating,
            'title' => $this->nullable_text($dto->title),
            'content' => $this->nullable_text($dto->content),
        ];

        $is_text_changed = $values['title'] !== $review->title || $values['content'] !== $review->content;

        if (!$is_text_changed && $values['rating'] === $review->rating) {
            return $review;
        }

        if ($is_text_changed && !$review->is_rejected() && $this->initial_status() !== ReviewStatus::APPROVED) {
            $values['status'] = $this->initial_status($values['title'] !== null || $values['content'] !== null);
        }

        $review->update($values);

        return $review;
    }

    /**
     * Set the status of a review.
     *
     * It leaves `updated_at` as it is, because the storefront shows that time as the author's last edit.
     *
     * @since 1.1.0
     *
     * @param int    $id     Review ID.
     * @param string $status One of ReviewStatus.
     * @return Review The saved review.
     * @throws NotFoundException When the review does not exist.
     */
    public function set_status(int $id, string $status)
    {
        $review = $this->find_or_fail($id);

        if ($review->status !== $status) {
            // A query update does not touch the timestamps; a model update does.
            Review::where('id', $review->id)->update(['status' => $status]);
            $review->status = $status;
        }

        return $review;
    }

    /**
     * Delete a review; its replies go with it.
     *
     * @since 1.1.0
     *
     * @param int $id Review ID.
     * @return bool Always true; failure is signalled by an exception.
     * @throws NotFoundException When the review does not exist.
     */
    public function delete(int $id)
    {
        $this->find_or_fail($id)->delete();

        return true;
    }

    /**
     * Trim and lower-case an email, so one address cannot hold two reviews by changing letter case.
     *
     * @since 1.1.0
     *
     * @param string $email The email.
     * @return string
     */
    protected function normalize_email(string $email)
    {
        return strtolower(trim($email));
    }

    /**
     * Trim a text value and turn an empty one into null.
     *
     * @since 1.1.0
     *
     * @param string|null $value The text.
     * @return string|null
     */
    protected function nullable_text($value)
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
