<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Resources\Product\ProductResource;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class ReviewProductRatingsTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Keys that the shop card had before reviews were added.
     *
     * @var string[]
     * @since 1.1.0
     */
    protected $existing_card_keys = [
        'id', 'product_id', 'title', 'slug', 'product_url', 'image_url', 'category_name', 'ribbon_text',
        'ribbon_color', 'display_price', 'formatted_regular_price', 'in_sale', 'show_incl_tax', 'out_of_stock',
        'has_variants', 'variant_id', 'cart_url', 'is_wishlisted',
    ];

    /**
     * Turn reviews on.
     *
     * @return void
     * @since 1.1.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->configure_reviews();
    }

    /**
     * Create a published product and return its ID.
     *
     * @return int
     * @since 1.1.0
     */
    protected function published_product(): int
    {
        return (int) $this->create_product(['status' => ProductStatus::PUBLISHED])['id'];
    }

    /**
     * Get the shop cards of a page, keyed by product ID.
     *
     * @param array<string, mixed> $params Query parameters.
     * @return array<int, array<string, mixed>>
     * @since 1.1.0
     */
    protected function shop_cards(array $params = []): array
    {
        $items = $this->assert_api_success($this->request('GET', 'shop/products', $params))['data']['items'];

        return array_column($items, null, 'product_id');
    }

    /**
     * Count the queries that touch the review tables while a callback runs.
     *
     * @param callable $callback Code to run.
     * @return int
     * @since 1.1.0
     */
    protected function count_review_queries(callable $callback): int
    {
        global $wpdb;

        $count = 0;
        $listener = function ($query) use (&$count, $wpdb) {
            if (strpos($query, $wpdb->prefix . 'kirki_ecommerce_review') !== false) {
                $count++;
            }

            return $query;
        };

        add_filter('query', $listener);
        $callback();
        remove_filter('query', $listener);

        return $count;
    }

    /**
     * Shop cards carry the count and average of approved reviews only.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_shop_cards_have_count_and_average(): void
    {
        $rated = $this->published_product();
        $plain = $this->published_product();
        $this->make_review($rated, ['rating' => 5]);
        $this->make_review($rated, ['rating' => 4]);
        $this->make_review($rated, ['rating' => 4]);
        $this->make_review($rated, ['rating' => 1, 'status' => ReviewStatus::PENDING]);
        $this->make_review($rated, ['rating' => 1, 'status' => ReviewStatus::SPAM]);

        $cards = $this->shop_cards();

        $this->assertSame(3, $cards[$rated]['review_count']);
        $this->assertEquals(4.3, $cards[$rated]['rating_average']);
        $this->assertSame(0, $cards[$plain]['review_count']);
        $this->assertNull($cards[$plain]['rating_average']);
    }

    /**
     * Every pre-existing card field keeps its name, and the rating fields are additions.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_existing_card_fields_are_kept(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id);

        $card = $this->shop_cards()[$product_id];

        foreach ($this->existing_card_keys as $key) {
            $this->assertArrayHasKey($key, $card);
        }

        $this->assertEqualsCanonicalizing(
            array_merge($this->existing_card_keys, ['review_count', 'rating_average']),
            array_keys($card)
        );
        $this->assertSame($product_id, (int) $card['id']);
        $this->assertSame('Test Product', $card['title']);
    }

    /**
     * With reviews off every card has 0 and null, and no review query runs.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reviews_off_gives_zero_and_no_review_query(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id);
        $this->configure_reviews(['is_enabled_reviews' => false]);

        $cards = [];
        $queries = $this->count_review_queries(function () use (&$cards) {
            $cards = $this->shop_cards();
        });

        $this->assertSame(0, $cards[$product_id]['review_count']);
        $this->assertNull($cards[$product_id]['rating_average']);
        $this->assertSame(0, $queries);
    }

    /**
     * The shop list runs the same number of review queries for one product and for many.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_review_queries_do_not_grow_with_the_page(): void
    {
        $first = $this->published_product();
        $this->make_review($first);
        $this->shop_cards();

        $small = $this->count_review_queries(function () {
            $this->shop_cards();
        });

        for ($index = 0; $index < 5; $index++) {
            $this->make_review($this->published_product(), ['rating' => 3]);
        }

        $cards = [];
        $large = $this->count_review_queries(function () use (&$cards) {
            $cards = $this->shop_cards();
        });

        $this->assertGreaterThanOrEqual(6, count($cards));
        $this->assertSame($small, $large);
        $this->assertGreaterThan(0, $small);
    }

    /**
     * The storefront single product query gives the product resource its rating.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_single_product_resource_has_rating(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id, ['rating' => 5]);
        $this->make_review($product_id, ['rating' => 4]);

        $query = Product::with(['brand', 'categories', 'tags', 'collections', 'attributes', 'attribute_values', 'variants.attribute_values', 'media'])
            ->where('id', $product_id);
        $product = $query->with_count('approved_reviews')->with_avg('approved_reviews', 'rating')->first();

        $data = ProductResource::make($product);

        $this->assertSame(2, $data['review_count']);
        $this->assertEquals(4.5, $data['rating_average']);
        $this->assertSame('Test Product', $data['title']);
        $this->assertArrayHasKey('variants', $data);
    }

    /**
     * A product read without the aggregates still gets the true numbers, and reviews off give 0 and null.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_single_product_resource_falls_back_to_a_lookup(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id, ['rating' => 2]);

        $payload = $this->assert_api_success($this->request('GET', 'products/' . $product_id))['data'];
        $this->assertSame(1, $payload['review_count']);
        $this->assertEquals(2.0, $payload['rating_average']);

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $payload = $this->assert_api_success($this->request('GET', 'products/' . $product_id))['data'];
        $this->assertSame(0, $payload['review_count']);
        $this->assertNull($payload['rating_average']);
    }

    /**
     * Wishlist cards show the rating of their product, with one query for all cards, and none with reviews off.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_wishlist_cards_show_product_ratings(): void
    {
        $rated = $this->published_product();
        $unrated = $this->published_product();
        $this->make_review($rated, ['rating' => 5]);
        $this->make_review($rated, ['rating' => 4]);
        $this->make_review($rated, ['rating' => 1, 'status' => ReviewStatus::PENDING]);

        wp_set_current_user(static::factory()->user->create(['role' => 'subscriber']));
        $this->assert_api_success($this->request('POST', 'account/wishlist', ['product_id' => $rated]), 201);
        $this->assert_api_success($this->request('POST', 'account/wishlist', ['product_id' => $unrated]), 201);

        $cards = [];
        $queries = $this->count_review_queries(function () use (&$cards) {
            $items = $this->assert_api_success($this->request('GET', 'account/wishlist'))['data']['items'];
            $cards = array_column($items, null, 'product_id');
        });

        $this->assertSame(1, $queries);
        $this->assertSame(2, $cards[$rated]['review_count']);
        $this->assertSame(4.5, $cards[$rated]['rating_average']);
        $this->assertSame(0, $cards[$unrated]['review_count']);
        $this->assertNull($cards[$unrated]['rating_average']);

        $html = $this->assert_api_success($this->request('GET', 'account/wishlist', ['format' => 'html']))['data']['items'];
        $this->assertSame(1, substr_count($html, 'class="kecom-rating"'));

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $items = $this->assert_api_success($this->request('GET', 'account/wishlist'))['data']['items'];
        $this->assertSame([0, 0], array_column($items, 'review_count'));
    }
}
