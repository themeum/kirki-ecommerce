<?php

namespace Kirki\Ecommerce\Database\Seeders;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\Framework\Database\Seeder;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;

/**
 * Seeds product reviews in every status, most of them from buyers in the seeded orders, with store replies.
 *
 * The rows are written straight to the tables, so the dates can be in the past and no review hook fires.
 *
 * @since 1.1.0
 */
class ReviewSeeder extends Seeder
{
    /**
     * Fixed random seed, so every run gives the same mix of reviews.
     */
    const RANDOM_SEED = 20261215;

    /**
     * Slug of the product that has POPULAR_COUNT reviews.
     */
    const POPULAR_PRODUCT = 'wireless-headphones';

    const POPULAR_COUNT = 60;

    /**
     * Published products that get no review. The drafts of ProductSeeder have none either.
     */
    const WITHOUT_REVIEWS = 8;

    /**
     * Parts of all reviews. The rest is published. The authors without an order include the spam authors.
     */
    const SPAM_SHARE = 0.06;

    const HIDDEN_SHARE = 0.04;

    const PENDING_SHARE = 0.1;

    const WITHOUT_ORDER_SHARE = 0.15;

    /**
     * Part of the published reviews that have a store reply.
     */
    const REPLY_SHARE = 0.35;

    /**
     * Rows per INSERT statement.
     */
    const INSERT_CHUNK = 200;

    /** @var array<int, array<string, bool>> Texts already used, keyed by product ID and text key. */
    protected $used_texts = [];

    /**
     * Create the reviews and their replies.
     *
     * @since 1.1.0
     *
     * @return void
     */
    public function run(): void
    {
        mt_srand(static::RANDOM_SEED);

        $now = time();
        $reviews = $this->build_reviews($now);

        $this->insert(Review::class, $reviews);
        $this->insert(ReviewReply::class, $this->build_replies($reviews, $now));

        Log::info(sprintf('ReviewSeeder created %d reviews', count($reviews)));
    }

    /**
     * Build every review, oldest first.
     *
     * @since 1.1.0
     *
     * @param int $now Current time, as a UTC timestamp.
     * @return array<int, array<string, mixed>>
     */
    protected function build_reviews(int $now)
    {
        $products = $this->plan_products();
        $buyers = $this->load_buyers($now);
        $total = count($products);
        $spam_end = (int) round($total * static::SPAM_SHARE);
        $hidden_end = $spam_end + (int) round($total * static::HIDDEN_SHARE);
        $strangers_end = $hidden_end + (int) round($total * static::WITHOUT_ORDER_SHARE) - $spam_end;
        $reviews = [];

        foreach ($products as $index => $product) {
            $status = ReviewStatus::APPROVED;

            if ($index < $spam_end) {
                $status = ReviewStatus::SPAM;
            } elseif ($index < $hidden_end) {
                $status = ReviewStatus::HIDDEN;
            }

            $needs_buyer = $status === ReviewStatus::HIDDEN || $index >= $strangers_end;
            $buyer = $needs_buyer && !empty($buyers[$product->id]) ? array_pop($buyers[$product->id]) : null;

            $reviews[] = $this->build_review($product, $status, $buyer, $index, $now);
        }

        usort($reviews, fn($first, $second) => $first['created_at'] <=> $second['created_at']);

        $this->hold_back_newest($reviews, (int) round($total * static::PENDING_SHARE));

        $next_id = (int) Review::query()->max('id') + 1;

        foreach ($reviews as $index => $review) {
            $reviews[$index]['id'] = $next_id + $index;
        }

        return $reviews;
    }

    /**
     * List the product of each review, in random order.
     *
     * @since 1.1.0
     *
     * @return Product[] One entry per review.
     */
    protected function plan_products()
    {
        $planned = [];
        $left_out = 0;

        foreach (Product::query()->where('status', ProductStatus::PUBLISHED)->order_by('id')->get() as $index => $product) {
            if ($product->slug === static::POPULAR_PRODUCT) {
                $count = static::POPULAR_COUNT;
            } elseif ($index % 8 === 7 && $left_out < static::WITHOUT_REVIEWS) {
                $left_out++;
                continue;
            } else {
                $count = mt_rand(2, 8);
            }

            array_push($planned, ...array_fill(0, $count, $product));
        }

        shuffle($planned);

        return $planned;
    }

    /**
     * Get the buyers of each product whose order was delivered in the last year, in random order.
     *
     * A shopper is listed once per product, with the latest delivery.
     *
     * @since 1.1.0
     *
     * @param int $now Current time, as a UTC timestamp.
     * @return array<int, array<int, array<string, mixed>>> Buyers keyed by product ID.
     */
    protected function load_buyers(int $now)
    {
        $orders = Order::query()
            ->where('fulfillment_status', FulfillmentStatus::DELIVERED)
            ->where('delivered_at', '>=', gmdate('Y-m-d H:i:s', $now - YEAR_IN_SECONDS))
            ->where('delivered_at', '<=', gmdate('Y-m-d H:i:s', $now - DAY_IN_SECONDS))
            ->with('items')
            ->order_by('delivered_at')
            ->get();
        $buyers = [];

        foreach ($orders as $order) {
            $email = strtolower((string) $order->customer_email);

            foreach ($order->items as $item) {
                $buyers[(int) $item->product_id][$email] = [
                    'name' => trim($order->customer_first_name . ' ' . $order->customer_last_name),
                    'email' => $email,
                    'order_item_id' => (int) $item->id,
                    'delivered_at' => strtotime($order->delivered_at . ' UTC'),
                ];
            }
        }

        foreach ($buyers as $product_id => $entries) {
            shuffle($entries);
            $buyers[$product_id] = $entries;
        }

        return $buyers;
    }

    /**
     * Build one review row.
     *
     * @since 1.1.0
     *
     * @param Product                   $product Reviewed product.
     * @param string                    $status  Review status.
     * @param array<string, mixed>|null $buyer   Buyer from a delivered order, or null for an invented author.
     * @param int                       $index   Number of the review, for a unique invented email.
     * @param int                       $now     Current time, as a UTC timestamp.
     * @return array<string, mixed>
     */
    protected function build_review(Product $product, string $status, $buyer, int $index, int $now)
    {
        $names = SeedCatalog::get_reviewer_names();
        $rating = $this->pick_rating($status);
        [$title, $content] = $this->pick_text($product, $status, $rating);
        $time = $buyer === null
            ? $now - mt_rand(HOUR_IN_SECONDS, YEAR_IN_SECONDS)
            : mt_rand($buyer['delivered_at'] + DAY_IN_SECONDS, min($now, $buyer['delivered_at'] + 21 * DAY_IN_SECONDS));

        return [
            'product_id' => (int) $product->id,
            'user_id' => null,
            'order_item_id' => $buyer['order_item_id'] ?? null,
            'author_name' => $buyer['name'] ?? $names[$index % count($names)],
            'author_email' => $buyer['email'] ?? sprintf('reviewer%d@example.com', $index + 1),
            'rating' => $rating,
            'title' => $title,
            'content' => $content,
            'is_verified' => $buyer === null ? 0 : 1,
            'status' => $status,
            'created_at' => gmdate('Y-m-d H:i:s', $time),
            'updated_at' => gmdate('Y-m-d H:i:s', $time),
        ];
    }

    /**
     * Pick a rating that fits the status: mostly 4 and 5 stars, and poor ratings for hidden reviews.
     *
     * @since 1.1.0
     *
     * @param string $status Review status.
     * @return int
     */
    protected function pick_rating(string $status)
    {
        $roll = mt_rand(1, 100);

        if ($status === ReviewStatus::HIDDEN) {
            return $roll <= 70 ? 1 : 2;
        }

        if ($status === ReviewStatus::SPAM) {
            return $roll <= 80 ? 5 : 1;
        }

        foreach ([5 => 52, 4 => 78, 3 => 88, 2 => 94] as $rating => $limit) {
            if ($roll <= $limit) {
                return $rating;
            }
        }

        return 1;
    }

    /**
     * Pick a text that the product does not have yet.
     *
     * A text is used again only when the product has used all texts of its group.
     *
     * @since 1.1.0
     *
     * @param Product $product Reviewed product.
     * @param string  $status  Review status.
     * @param int     $rating  Review rating.
     * @return array{0: string|null, 1: string|null} Title and content.
     */
    protected function pick_text(Product $product, string $status, int $rating)
    {
        $group = in_array($status, [ReviewStatus::SPAM, ReviewStatus::HIDDEN], true) ? $status : $rating;
        $texts = SeedCatalog::get_review_texts()[$group];
        $free = array_filter(array_keys($texts), fn($key) => !isset($this->used_texts[$product->id]["$group:$key"]));
        $keys = array_values($free ?: array_keys($texts));
        $key = $keys[mt_rand(0, count($keys) - 1)];
        [$title, $content] = $texts[$key];

        $this->used_texts[$product->id]["$group:$key"] = true;

        // The sample titles end with a note for merchants, such as "Linen Shirt · With variants".
        $name = explode(' · ', $product->title)[0];

        return [$title, $content === null ? null : str_replace('{product}', $name, $content)];
    }

    /**
     * Set some of the newest published reviews to pending.
     *
     * @since 1.1.0
     *
     * @param array<int, array<string, mixed>> $reviews Reviews, oldest first.
     * @param int                              $count   Number of pending reviews.
     * @return void
     */
    protected function hold_back_newest(array &$reviews, int $count)
    {
        $published = array_keys(array_column($reviews, 'status'), ReviewStatus::APPROVED, true);
        $newest = array_slice($published, -2 * $count);
        shuffle($newest);

        foreach (array_slice($newest, 0, $count) as $index) {
            $reviews[$index]['status'] = ReviewStatus::PENDING;
        }
    }

    /**
     * Build the store replies to a part of the published reviews.
     *
     * @since 1.1.0
     *
     * @param array<int, array<string, mixed>> $reviews Reviews with their IDs.
     * @param int                              $now     Current time, as a UTC timestamp.
     * @return array<int, array<string, mixed>>
     */
    protected function build_replies(array $reviews, int $now)
    {
        $published = array_filter($reviews, fn($review) => $review['status'] === ReviewStatus::APPROVED);
        $count = (int) round(count($published) * static::REPLY_SHARE);
        $old_enough = array_filter($published, fn($review) => strtotime($review['created_at'] . ' UTC') <= $now - DAY_IN_SECONDS);
        shuffle($old_enough);

        $admin_ids = get_users(['role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'fields' => 'ID']);
        $texts = SeedCatalog::get_review_replies();
        $replies = [];

        foreach (array_slice($old_enough, 0, $count) as $review) {
            $group = $texts[$review['rating'] >= 4 ? 'good' : 'poor'];
            $review_time = strtotime($review['created_at'] . ' UTC');
            $time = gmdate('Y-m-d H:i:s', mt_rand($review_time + DAY_IN_SECONDS, min($now, $review_time + 3 * DAY_IN_SECONDS)));

            $replies[] = [
                'review_id' => $review['id'],
                'user_id' => $admin_ids[0] ?? null,
                'content' => $group[mt_rand(0, count($group) - 1)],
                'created_at' => $time,
                'updated_at' => $time,
            ];
        }

        return $replies;
    }

    /**
     * Insert rows in chunks.
     *
     * @since 1.1.0
     *
     * @param string                           $model Model class of the table.
     * @param array<int, array<string, mixed>> $rows  Rows to insert.
     * @return void
     */
    protected function insert(string $model, array $rows)
    {
        foreach (array_chunk($rows, static::INSERT_CHUNK) as $chunk) {
            $model::query()->insert($chunk);
        }
    }
}
