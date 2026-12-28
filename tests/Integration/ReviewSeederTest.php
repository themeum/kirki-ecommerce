<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\Database\Seeders\ReviewSeeder;
use Kirki\Ecommerce\Database\Seeders\SeedCatalog;
use WP_UnitTestCase;

/**
 * Covers the developer seeder for product reviews.
 */
class ReviewSeederTest extends WP_UnitTestCase
{
    /**
     * Create 16 products, one of them popular, with 70 delivered orders that hold all of them.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Other test classes can leave products, and the seeder reviews every product.
        Product::query()->delete();
        $product_ids = [];

        for ($number = 1; $number <= 16; $number++) {
            $product_ids[] = Product::create([
                'title' => "Product $number · Simple product",
                'slug' => $number === 3 ? ReviewSeeder::POPULAR_PRODUCT : "product-$number",
                'status' => $number === 16 ? ProductStatus::DRAFT : ProductStatus::PUBLISHED,
            ])->id;
        }

        for ($number = 1; $number <= 70; $number++) {
            $order = Order::create([
                'order_number' => 'SEED-' . $number,
                'currency_code' => 'USD',
                'base_currency_code' => 'USD',
                'customer_first_name' => 'Buyer',
                'customer_last_name' => (string) $number,
                'customer_email' => "Buyer$number@example.com",
                'fulfillment_status' => FulfillmentStatus::DELIVERED,
                'delivered_at' => gmdate('Y-m-d H:i:s', time() - (2 + $number * 4) * DAY_IN_SECONDS),
            ]);

            OrderItem::query()->insert(array_map(fn($product_id) => [
                'order_id' => $order->id,
                'product_id' => $product_id,
                'product_name' => 'Product',
                'invoiced_price' => 1000,
                'base_price' => 1000,
                'quantity' => 1,
            ], $product_ids));
        }

        (new ReviewSeeder())->run();
    }

    public function test_every_status_and_rating_is_present(): void
    {
        $statuses = array_count_values(Review::query()->get()->pluck('status')->all());

        foreach ([ReviewStatus::PENDING, ReviewStatus::SPAM, ReviewStatus::HIDDEN] as $status) {
            $this->assertGreaterThan(0, $statuses[$status] ?? 0, $status);
        }

        $this->assertGreaterThan(array_sum($statuses) * 0.7, $statuses[ReviewStatus::APPROVED]);

        $ratings = array_unique(Review::query()->get()->pluck('rating')->all());
        $this->assertEqualsCanonicalizing([1, 2, 3, 4, 5], array_values($ratings));
    }

    public function test_products_get_the_planned_number_of_reviews(): void
    {
        $counts = array_count_values(Review::query()->get()->pluck('product_id')->all());

        foreach (Product::query()->get() as $product) {
            $count = $counts[$product->id] ?? 0;

            if ($product->slug === ReviewSeeder::POPULAR_PRODUCT) {
                $this->assertSame(60, $count);
            } elseif (in_array($product->slug, ['product-8', 'product-16'], true)) {
                $this->assertSame(0, $count, $product->slug);
            } else {
                $this->assertGreaterThanOrEqual(2, $count, $product->slug);
                $this->assertLessThanOrEqual(8, $count, $product->slug);
            }
        }
    }

    public function test_verified_reviews_come_from_a_delivered_item_of_the_product(): void
    {
        $now = gmdate('Y-m-d H:i:s');

        foreach (Review::query()->get() as $review) {
            $this->assertLessThanOrEqual($now, (string) $review->created_at);

            if (!$review->is_verified) {
                $this->assertNull($review->order_item_id);
                continue;
            }

            $item = OrderItem::find($review->order_item_id);
            $order = Order::find($item->order_id);

            $this->assertNotSame(ReviewStatus::SPAM, $review->status);
            $this->assertSame($review->product_id, (int) $item->product_id);
            $this->assertSame($review->author_email, strtolower($order->customer_email));
            $this->assertGreaterThan($order->delivered_at, (string) $review->created_at);
        }
    }

    public function test_a_text_is_used_once_per_product_and_names_it(): void
    {
        foreach (Product::query()->where('slug', '!=', ReviewSeeder::POPULAR_PRODUCT)->get() as $product) {
            $texts = array_filter(Review::query()->where('product_id', $product->id)->get()->pluck('content')->all());

            $this->assertSame(array_unique($texts), $texts, $product->slug);
        }

        $all = implode(' ', Review::query()->get()->pluck('content')->all());
        $this->assertStringNotContainsString('{product}', $all);
        $this->assertStringNotContainsString('Simple product', $all);
    }

    public function test_only_published_reviews_have_a_later_reply(): void
    {
        $replies = ReviewReply::query()->get();

        $this->assertGreaterThan(0, count($replies->all()));
        $this->assertSame(count($replies->all()), count(array_unique($replies->pluck('review_id')->all())));

        foreach ($replies as $reply) {
            $review = Review::find($reply->review_id);

            $this->assertSame(ReviewStatus::APPROVED, $review->status);
            $this->assertGreaterThan((string) $review->created_at, (string) $reply->created_at);
        }
    }

    public function test_the_text_pool_holds_the_edge_cases(): void
    {
        $texts = SeedCatalog::get_review_texts();
        $published = array_merge(...array_values(array_intersect_key($texts, array_flip([1, 2, 3, 4, 5]))));
        $contents = array_column($published, 1);
        $all = implode(' ', array_filter($contents));

        $this->assertContains([null, null], $published);
        $this->assertNotEmpty(array_filter($published, fn($text) => $text[0] === null && $text[1] !== null));
        $this->assertGreaterThan(800, max(array_map('mb_strlen', array_filter($contents))));
        $this->assertMatchesRegularExpression('/\p{Bengali}/u', $all);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $all);
        $this->assertMatchesRegularExpression('/[\x{1F600}-\x{1F64F}]/u', $all);
    }
}
