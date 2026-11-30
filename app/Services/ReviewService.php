<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Concerns\HasSortableColumns;
use Kirki\Ecommerce\App\Constants\Pagination;
use Kirki\Ecommerce\App\Constants\Review\ReviewModeration;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\AdminReviewListFilterDTO;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\DTO\Review\ReviewListFilterDTO;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\ListPaginator;
use Kirki\Ecommerce\Framework\Database\Query\Paginator;
use Kirki\Ecommerce\Framework\Database\Query\QueryBuilder;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\UniqueConstraintViolationException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Stores, changes and removes product reviews.
 *
 * This service only talks to the database. The actions that call it fire the developer hooks.
 *
 * @since 1.0.3
 */
class ReviewService
{
    use HasSortableColumns;

    /**
     * @inheritDoc
     *
     * @since 1.0.3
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
     * @since 1.0.3
     */
    protected function default_sort_by()
    {
        return 'created_at';
    }

    /**
     * Get a page of the approved reviews of a product, with their replies.
     *
     * Filters by rating and by verified. Sorts by creation time or rating, and falls back to newest first for
     * any other field. Reviews with an equal sort value are newest first. The replies of the whole page load
     * in one query, oldest reply first.
     *
     * @since 1.0.3
     *
     * @param int                 $product_id Product ID.
     * @param ReviewListFilterDTO $filters    Filters, sort and page.
     * @return Paginator
     */
    public function paginated_for_product(int $product_id, ReviewListFilterDTO $filters)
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

        if ($filters->verified) {
            $query->where('is_verified', 1);
        }

        $query = $this->apply_sorting($query, $filters);

        if ($filters->sort_by === 'rating') {
            $query->order_by('created_at', 'desc');
        }

        return $query->order_by('id', 'desc')->paginate($filters->limit ?? Pagination::LIMIT, $filters->page ?? 1);
    }

    /**
     * Get the summary of a product that shows no reviews: count 0, average null and every rating at 0.
     *
     * @since 1.0.3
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
     * @since 1.0.3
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
     * of approved reviews with rating 1 or 2 that have no reply.
     *
     * @since 1.0.3
     *
     * @return array<string, mixed> Same keys as summary(), plus `pending_count` and `needs_reply_count`.
     */
    public function store_summary()
    {
        $summary = $this->rating_summary(Review::query()->approved());

        $summary['pending_count'] = Review::where('status', ReviewStatus::PENDING)->count();
        $summary['needs_reply_count'] = Review::query()
            ->approved()
            ->where('rating', '<=', 2)
            ->where_not_has('replies')
            ->count();

        return $summary;
    }

    /**
     * Get a page of reviews of all products for the admin list.
     *
     * Without a status filter every status except spam is listed. The filters combine with the search over
     * the title, text, author name and author email. Each review has its product and its reply count.
     * Reviews with an equal sort value are newest first.
     *
     * @since 1.0.3
     *
     * @param AdminReviewListFilterDTO $filters Status, rating, product, search, sort and page.
     * @return Paginator
     */
    public function paginated(AdminReviewListFilterDTO $filters)
    {
        $query = Review::query()
            ->with('product')
            ->with_count('replies')
            ->when($filters->status, function (QueryBuilder $query, $status) {
                return $query->where('status', $status);
            }, function (QueryBuilder $query) {
                return $query->where_not('status', ReviewStatus::SPAM);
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
     * @since 1.0.3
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
     * @since 1.0.3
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
     * Load the approved review count and average rating into a product query.
     *
     * This adds two select subqueries, so a page of products needs no extra query. It does nothing when
     * reviews are off, so a store with reviews off pays nothing.
     *
     * @since 1.0.3
     *
     * @param QueryBuilder $query A product query.
     * @return QueryBuilder
     */
    public function with_ratings(QueryBuilder $query)
    {
        if (!$this->is_enabled()) {
            return $query;
        }

        return $query->with_count('approved_reviews')->with_avg('approved_reviews', 'rating');
    }

    /**
     * Get the rating fields of a product response: `review_count` and `rating_average`.
     *
     * The values come from the aggregates that with_ratings() loaded. Reviews off give 0 and null. When
     * the aggregates were not loaded, the values are 0 and null, unless `$allow_lookup` is true: then they
     * are read with one summary query, which is right for one product and wrong for a list.
     *
     * @since 1.0.3
     *
     * @param object $product      The product model.
     * @param bool   $allow_lookup Whether to read the summary when the aggregates are not loaded.
     * @return array{review_count: int, rating_average: float|null}
     */
    public function rating_fields($product, bool $allow_lookup = false)
    {
        $empty = ['review_count' => 0, 'rating_average' => null];

        if (!$this->is_enabled()) {
            return $empty;
        }

        if ($product->approved_reviews_count !== null) {
            $count = (int) $product->approved_reviews_count;

            return [
                'review_count' => $count,
                'rating_average' => $count > 0 ? round((float) $product->approved_reviews_avg_rating, 1) : null,
            ];
        }

        if (!$allow_lookup) {
            return $empty;
        }

        $summary = $this->summary((int) $product->id);

        return ['review_count' => $summary['count'], 'rating_average' => $summary['average']];
    }

    /**
     * Check whether reviews are turned on.
     *
     * @since 1.0.3
     *
     * @return bool
     */
    protected function is_enabled()
    {
        return (bool) Settings::get('product.is_enabled_reviews', false);
    }

    /**
     * Get the status a new review gets, from the moderation setting.
     *
     * Anything but `auto` holds the review as pending, so an unknown stored value is the safe choice.
     *
     * @since 1.0.3
     *
     * @return string One of ReviewStatus.
     */
    public function initial_status()
    {
        $moderation = (string) Settings::get('product.review_moderation', ReviewModeration::MANUAL);

        return $moderation === ReviewModeration::AUTO ? ReviewStatus::APPROVED : ReviewStatus::PENDING;
    }

    /**
     * Find a review by ID.
     *
     * @since 1.0.3
     *
     * @param int $id Review ID.
     * @return Review
     * @throws NotFoundException When the review does not exist.
     */
    public function find(int $id)
    {
        $review = Review::find($id);

        throw_if(!$review, __('Review not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $review;
    }

    /**
     * Find a review by ID with its product and its replies, oldest reply first.
     *
     * @since 1.0.3
     *
     * @param int $id Review ID.
     * @return Review
     * @throws NotFoundException When the review does not exist.
     */
    public function find_with_replies(int $id)
    {
        $review = Review::query()
            ->with('product')
            ->with(['replies' => function ($replies) {
                $replies->order_by('id', 'asc');
            }])
            ->where('id', $id)
            ->first();

        throw_if(!$review, __('Review not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $review;
    }

    /**
     * Find a review by ID that belongs to a user.
     *
     * A review of another user answers the same 404 as a missing one.
     *
     * @since 1.0.3
     *
     * @param int $id      Review ID.
     * @param int $user_id WordPress user ID.
     * @return Review
     * @throws NotFoundException When the review does not exist or belongs to someone else.
     */
    public function find_owned(int $id, int $user_id)
    {
        $review = $user_id > 0 ? Review::where(['id' => $id, 'user_id' => $user_id])->first() : null;

        throw_if(!$review, __('Review not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $review;
    }

    /**
     * Check whether a product already has a review written with an email.
     *
     * The comparison ignores letter case.
     *
     * @since 1.0.3
     *
     * @param int    $product_id Product ID.
     * @param string $email      Author email.
     * @return bool
     */
    public function email_has_reviewed(int $product_id, string $email)
    {
        return Review::where(['product_id' => $product_id, 'author_email' => $this->normalize_email($email)])->exists();
    }

    /**
     * Store a new review.
     *
     * The first status follows the moderation setting. The caller has already checked who may review.
     *
     * @since 1.0.3
     *
     * @param CreateReviewDTO $dto         Review data with the author name and email already resolved.
     * @param bool            $is_verified Whether the author has a delivered purchase of the product.
     * @return Review
     * @throws HttpException When the shopper already reviewed the product, even when two requests race.
     */
    public function create(CreateReviewDTO $dto, bool $is_verified = false)
    {
        try {
            return Review::create([
                'product_id' => (int) $dto->product_id,
                'user_id' => $dto->user_id > 0 ? (int) $dto->user_id : null,
                'order_item_id' => $dto->order_item_id ?: null,
                'author_name' => (string) $dto->author_name,
                'author_email' => $this->normalize_email((string) $dto->author_email),
                'rating' => (int) $dto->rating,
                'title' => $this->nullable_text($dto->title),
                'content' => $this->nullable_text($dto->content),
                'is_verified' => $is_verified,
                'status' => $this->initial_status(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            throw_if(true, __('You have already reviewed this product.', 'kirki-ecommerce'), HttpException::class, Response::CONFLICT);
        }
    }

    /**
     * Change the rating, title and text of a review.
     *
     * Under manual moderation an edited review goes back to pending, unless it is spam. The verified flag does not change.
     *
     * @since 1.0.3
     *
     * @param UpdateReviewDTO $dto The review ID and the new values.
     * @return Review The saved review.
     * @throws NotFoundException When the review does not exist.
     */
    public function update(UpdateReviewDTO $dto)
    {
        $review = $this->find($dto->id);

        $values = [
            'rating' => (int) $dto->rating,
            'title' => $this->nullable_text($dto->title),
            'content' => $this->nullable_text($dto->content),
        ];

        if (!in_array($review->status, [ReviewStatus::SPAM, ReviewStatus::HIDDEN], true) && $this->initial_status() !== ReviewStatus::APPROVED) {
            $values['status'] = ReviewStatus::PENDING;
        }

        $review->update($values);

        return $review;
    }

    /**
     * Set the status of a review.
     *
     * @since 1.0.3
     *
     * @param int    $id     Review ID.
     * @param string $status One of ReviewStatus.
     * @return Review The saved review.
     * @throws NotFoundException When the review does not exist.
     */
    public function set_status(int $id, string $status)
    {
        $review = $this->find($id);

        if ($review->status !== $status) {
            $review->update(['status' => $status]);
        }

        return $review;
    }

    /**
     * Delete a review; its replies go with it.
     *
     * @since 1.0.3
     *
     * @param int $id Review ID.
     * @return bool Always true; failure is signalled by an exception.
     * @throws NotFoundException When the review does not exist.
     */
    public function delete(int $id)
    {
        $this->find($id)->delete();

        return true;
    }

    /**
     * Trim and lower-case an email, so one address cannot hold two reviews by changing letter case.
     *
     * @since 1.0.3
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
     * @since 1.0.3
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
