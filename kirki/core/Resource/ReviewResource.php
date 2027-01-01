<?php

/** Product reviews from the kirki-ecommerce plugin. */

namespace Kirki\EcommerceElements\Resource;

use Kirki\Ecommerce\App\Constants\Review\ReviewIneligibleReason;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\ReviewListFilterDTO;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\Url;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Supports\Facades\Date;

use function Kirki\Ecommerce\Framework\app;

defined('ABSPATH') || exit;

/**
 * Approved reviews of a product, its rating summary, and what the visitor may do. The shapes follow the
 * plugin's public review API (GET /products/{id}/reviews, POST /account/reviews).
 *
 * @phpstan-type Reply array{
 *     id: int,
 *     content: string,
 *     author_name: string,            // the store's name
 *     created_at: string,
 * }
 * @phpstan-type Review array{
 *     id: int,
 *     rating: int,                    // 1..5
 *     title: string,
 *     content: string,
 *     author_name: string,
 *     is_verified: bool,
 *     created_at: string,             // e.g. '2026-12-01 10:00:00'
 *     time_ago: string,               // e.g. '3 days ago'
 *     is_mine: bool,                  // written by the logged-in visitor
 *     status: string,                 // ReviewStatus; only the visitor's own review is not always approved
 *     is_pending: bool,               // waits for the store's approval (the "Waiting for approval" badge)
 *     has_reply: bool,
 *     reply_content: string,          // the first reply; '' without one
 *     reply_author: string,
 *     reply_created_at: string,       // date of the first reply; '' without one
 *     reply_time_ago: string,         // e.g. '2 days ago'; '' without a reply
 *     replies: list<Reply>,
 * }
 * @phpstan-type Summary array{
 *     count: int,
 *     average: float|null,            // one decimal; null without reviews
 *     breakdown: array<int, int>,     // 5..1 => count
 *     verified_count: int,
 * }
 */
class ReviewResource
{
    /** Sort key => [sort_by, sort_order] of ReviewService. */
    public const SORTS = [
        'newest'  => ['created_at', 'desc'],
        'oldest'  => ['created_at', 'asc'],
        'highest' => ['rating', 'desc'],
        'lowest'  => ['rating', 'asc'],
    ];

    /** The highest rating of a "Critical" review, as in the plugin's review section. */
    protected const CRITICAL_MAX_RATING = 2;

    /**
     * True when the plugin's review service is loaded and reviews are on.
     *
     * @return bool
     */
    public static function is_available(): bool
    {
        return class_exists(ReviewService::class) && app(ReviewService::class)->is_enabled();
    }

    /**
     * True when the store shows star ratings: when reviews are on. The admin has no separate star ratings
     * setting, so the stored product.is_enabled_star_ratings is not read.
     *
     * @return bool
     */
    public static function shows_stars(): bool
    {
        return static::is_available();
    }

    /**
     * One page of a product's approved reviews.
     *
     * @param int    $product_id
     * @param string $filter     An id of filter_options() or a star value '1'..'5'; others list all.
     * @param string $sort       A key of SORTS; others sort newest first.
     * @param int    $page       1-based.
     * @param int    $limit      Reviews per page.
     * @return array{0: list<Review>, 1: int} The page's reviews and the total of all pages.
     */
    public static function paginate(int $product_id, string $filter, string $sort, int $page, int $limit): array
    {
        if (!$product_id || !static::is_available()) {
            return [[], 0];
        }

        [$sort_by, $sort_order] = static::SORTS[$sort] ?? static::SORTS['newest'];
        $filters                = ReviewListFilterDTO::from_array(
            [
                'rating'     => in_array($filter, ['1', '2', '3', '4', '5'], true) ? (int) $filter : null,
                'max_rating' => 'critical' === $filter ? static::CRITICAL_MAX_RATING : null,
                'verified'   => 'verified' === $filter,
                'sort_by'    => $sort_by,
                'sort_order' => $sort_order,
                'page'       => max(1, $page),
                'limit'      => max(1, $limit),
            ]
        );
        // The visitor's own review comes first on page 1 (own_item()), so the list leaves it out.
        $result                 = app(ReviewService::class)->paginated_for_product($product_id, $filters, get_current_user_id());

        return [array_map([static::class, 'to_array'], $result->items()->all()), $result->total()];
    }

    /**
     * One approved review, by id.
     *
     * @param int $id
     * @return Review|null null when it does not exist or is not approved.
     */
    public static function find(int $id): ?array
    {
        if (!$id || !class_exists(ReviewService::class)) {
            return null;
        }

        try {
            $review = app(ReviewService::class)->find_or_fail($id);
            $review->load('replies');
        } catch (NotFoundException $exception) {
            return null;
        }

        return ReviewStatus::APPROVED === (string) $review->status ? static::to_array($review) : null;
    }

    /**
     * The logged-in visitor's review of a product at any status, as the plugin shows it above the list: also
     * while it waits for approval, with the edit and delete buttons (is_mine).
     *
     * @param int $product_id
     * @return Review|null null for a guest, without one, or when reviews are off.
     */
    public static function own_item(int $product_id): ?array
    {
        $own = static::find_own_review($product_id);

        return $own ? static::to_array($own) : null;
    }

    /**
     * @param int $product_id
     * @return Summary Zero counts without reviews or when reviews are off.
     */
    public static function summary(int $product_id): array
    {
        $service = class_exists(ReviewService::class) ? app(ReviewService::class) : null;
        if (!$service) {
            return ['count' => 0, 'average' => null, 'breakdown' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0], 'verified_count' => 0];
        }

        $summary = $product_id && $service->is_enabled() ? $service->summary($product_id) : $service->empty_summary();

        return [
            'count'          => (int) $summary['count'],
            'average'        => null === $summary['average'] ? null : (float) $summary['average'],
            'breakdown'      => array_map('intval', (array) $summary['breakdown']),
            'verified_count' => (int) $summary['verified_count'],
        ];
    }

    /**
     * The fixed filters of the plugin's review section (resources/views/site/reviews/section.php), with the
     * product's review counts.
     *
     * @param int $product_id
     * @return array[] [['id' => 'all', 'title' => 'All', 'count' => 12], ...]
     */
    public static function filter_options(int $product_id): array
    {
        $summary   = static::summary($product_id);
        $breakdown = $summary['breakdown'];

        return [
            ['id' => 'all', 'title' => __('All', 'kirki-ecommerce'), 'count' => $summary['count']],
            ['id' => 'verified', 'title' => __('Verified', 'kirki-ecommerce'), 'count' => $summary['verified_count']],
            // The id of the breakdown's 5 star row (FilterRatingItems), so both show it picked.
            ['id' => '5', 'title' => __('5 stars', 'kirki-ecommerce'), 'count' => $breakdown[5]],
            ['id' => 'critical', 'title' => __('Critical', 'kirki-ecommerce'), 'count' => $breakdown[1] + $breakdown[2]],
        ];
    }

    /**
     * What the current visitor may do on a product's reviews.
     *
     * @param int $product_id
     * @return array{can_review: bool, reason: string, message: string, has_own_review: bool, open_order: array{order_number: string, url: string}|null}
     *               reason: '' when allowed, else the plugin's ReviewIneligibleReason (login_required, ...).
     *               message: the plugin's translated text of the reason, '' when allowed.
     *               open_order: with reason purchase_required, the visitor's newest order of the product that is
     *               not delivered yet (the plugin's "You can review this once your order is delivered").
     */
    public static function eligibility(int $product_id): array
    {
        static $cache = [];
        $answer = ['can_review' => false, 'reason' => 'disabled', 'message' => '', 'has_own_review' => false, 'open_order' => null];
        if (!$product_id || !class_exists(ReviewEligibilityService::class)) {
            return $answer;
        }
        if (isset($cache[$product_id])) {
            return $cache[$product_id];
        }

        $service = app(ReviewEligibilityService::class);
        $result  = $service->check($product_id, get_current_user_id());
        $reason  = $result->can_review ? '' : (string) $result->reason;
        $order   = ReviewIneligibleReason::PURCHASE_REQUIRED === $reason ? $service->find_open_order($product_id, get_current_user_id()) : null;

        return $cache[$product_id] = [
            'can_review'            => (bool) $result->can_review,
            'reason'                => $reason,
            'message'               => (string) (ReviewIneligibleReason::get_messages()[$reason] ?? ''),
            'has_own_review'        => !empty($result->own_review),
            'open_order'            => $order ? ['order_number' => (string) $order->order_number, 'url' => Url::get_account_url('orders/' . $order->uuid)] : null,
        ];
    }

    /**
     * The logged-in visitor's review of a product, any status, for the edit form.
     *
     * @param int $product_id
     * @return array{id: int, rating: int, title: string, content: string, status: string}|null null for a guest
     *         or without one.
     */
    public static function own_review(int $product_id): ?array
    {
        $own = static::find_own_review($product_id);

        return $own ? [
            'id'      => (int) $own->id,
            'rating'  => (int) $own->rating,
            'title'   => (string) $own->title,
            'content' => (string) $own->content,
            'status'  => (string) $own->status,
        ] : null;
    }

    /**
     * @param int $product_id
     * @return object|null The visitor's Review model with its replies, any status; null for a guest or without one.
     */
    protected static function find_own_review(int $product_id)
    {
        static $cache = [];
        if (!$product_id || !is_user_logged_in() || !class_exists(ReviewEligibilityService::class)) {
            return null;
        }
        if (!array_key_exists($product_id, $cache)) {
            $cache[$product_id] = app(ReviewEligibilityService::class)->check($product_id, get_current_user_id())->own_review ?: null;
        }

        return $cache[$product_id];
    }

    /** The author of a store reply: the store name, never the administrator who wrote it. */
    public static function store_name(): string
    {
        return (string) Settings::get('general.store_name', '');
    }

    /** A UTC datetime the given number of days ago, in the format of the stored dates (editor samples). */
    public static function days_ago(int $days): string
    {
        return Date::now('UTC')->sub_days($days)->to_date_time_string();
    }

    /** "3 days ago" for a stored datetime; '' without one. */
    public static function time_ago(string $datetime): string
    {
        $timestamp = $datetime ? strtotime($datetime) : false;

        /* translators: %s: time span, e.g. "3 days" */
        return $timestamp ? sprintf(__('%s ago', 'kirki-ecommerce'), human_time_diff($timestamp)) : '';
    }

    /**
     * @param object $review A Review model with its replies loaded.
     * @return Review
     */
    protected static function to_array($review): array
    {
        $store_name = static::store_name();
        $replies    = [];
        foreach ($review->replies ?: [] as $reply) {
            $replies[] = [
                'id'          => (int) $reply->id,
                'content'     => wp_strip_all_tags((string) $reply->content),
                'author_name' => $store_name,
                'created_at'  => (string) $reply->created_at,
            ];
        }

        $created_at       = (string) $review->created_at;
        $reply_created_at = $replies[0]['created_at'] ?? '';

        return [
            'id'            => (int) $review->id,
            'rating'        => (int) $review->rating,
            'title'         => wp_strip_all_tags((string) $review->title),
            'content'       => wp_strip_all_tags((string) $review->content),
            'author_name'   => wp_strip_all_tags((string) $review->author_name),
            'is_verified'   => (bool) $review->is_verified,
            'created_at'    => $created_at,
            'time_ago'      => static::time_ago($created_at),
            'is_mine'       => is_user_logged_in() && (int) $review->user_id === get_current_user_id(),
            'status'        => (string) ($review->status ?: ReviewStatus::APPROVED),
            'is_pending'    => ReviewStatus::PENDING === (string) $review->status,
            'has_reply'     => !empty($replies),
            'reply_content' => $replies[0]['content'] ?? '',
            'reply_author'  => $replies[0]['author_name'] ?? '',
            'reply_created_at' => $reply_created_at,
            'reply_time_ago'   => static::time_ago($reply_created_at),
            'replies'       => $replies,
        ];
    }
}
