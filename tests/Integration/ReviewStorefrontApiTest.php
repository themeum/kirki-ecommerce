<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Framework\RateLimiting\RateLimiter;

use function Kirki\Ecommerce\Framework\app;

class ReviewStorefrontApiTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Turn reviews on for logged-in customers with automatic approval, and act as a guest.
     *
     * @return void
     * @since 1.1.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->configure_reviews();
        $this->logout();
    }

    /**
     * Create a published product and return its ID.
     *
     * @return int
     * @since 1.1.0
     */
    protected function published_product(): int
    {
        return $this->product_with_status(ProductStatus::PUBLISHED);
    }

    /**
     * Create a product through the admin API, then go back to the user who was logged in.
     *
     * @param string $status Product status.
     * @return int
     * @since 1.1.0
     */
    protected function product_with_status(string $status): int
    {
        $previous_user = get_current_user_id();
        $this->login_as_admin();
        $product_id = (int) $this->create_product(['status' => $status])['id'];
        wp_set_current_user($previous_user);

        return $product_id;
    }

    /**
     * Log in as a new shopper.
     *
     * @return int User ID.
     * @since 1.1.0
     */
    protected function login_as_shopper(): int
    {
        $user_id = $this->create_shopper();
        wp_set_current_user($user_id);

        return $user_id;
    }

    /**
     * Build one valid review entry.
     *
     * @param int                  $product_id Product ID.
     * @param array<string, mixed> $overrides  Values to change.
     * @return array<string, mixed>
     * @since 1.1.0
     */
    protected function entry(int $product_id, array $overrides = []): array
    {
        return array_merge([
            'product_id' => $product_id,
            'rating' => 4,
            'title' => 'Good value',
            'content' => 'This product works as described and arrived quickly.',
        ], $overrides);
    }

    /**
     * Send the submit request.
     *
     * @param array<int, array<string, mixed>> $entries The review entries.
     * @param array<string, mixed>             $extra   Other body fields, such as `website`.
     * @return mixed The response.
     * @since 1.1.0
     */
    protected function submit(array $entries, array $extra = [])
    {
        return $this->request('POST', 'account/reviews', array_merge(['reviews' => $entries], $extra));
    }

    /**
     * Get the public review list of a product.
     *
     * @param int                  $product_id Product ID.
     * @param array<string, mixed> $params     Query parameters.
     * @return array<string, mixed> The `data` part of the response.
     * @since 1.1.0
     */
    protected function list_reviews(int $product_id, array $params = []): array
    {
        return $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews", $params))['data'];
    }

    /**
     * The list holds approved reviews only, with pagination, summary and flags.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_list_returns_approved_reviews_with_summary(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id, ['rating' => 5]);
        $this->make_review($product_id, ['rating' => 5]);
        $this->make_review($product_id, ['rating' => 4]);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::PENDING]);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::SPAM]);

        $data = $this->list_reviews($product_id);

        $this->assertCount(3, $data['reviews']['results']);
        $this->assertSame(3, $data['reviews']['total']);
        $this->assertSame(3, $data['summary']['count']);
        $this->assertEquals(4.7, $data['summary']['average']);
        $this->assertEquals([5 => 2, 4 => 1, 3 => 0, 2 => 0, 1 => 0], array_map('intval', $data['summary']['breakdown']));
        $this->assertTrue($data['is_enabled_reviews']);
        $this->assertArrayNotHasKey('is_enabled_star_ratings', $data);
        $this->assertSame(['can_review', 'reason', 'would_be_verified', 'own_review'], array_keys($data['viewer']));
    }

    /**
     * No public review output carries the author email or a status.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_public_output_has_no_email_and_no_admin_data(): void
    {
        Settings::update('general.store_name', 'Corner Shop');
        $product_id = $this->published_product();
        $review = $this->make_review($product_id, ['author_email' => 'secret@example.com']);
        $admin_id = $this->create_shopper(['role' => 'administrator', 'display_name' => 'Hidden Admin', 'user_email' => 'admin-secret@example.com']);
        ReviewReply::create(['review_id' => $review->id, 'user_id' => $admin_id, 'content' => 'Thank you for the feedback.']);

        $response = $this->request('GET', "products/{$product_id}/reviews");
        $json = wp_json_encode($response->get_data());
        $data = $this->list_reviews($product_id);

        $this->assertStringNotContainsString('secret@example.com', $json);
        $this->assertStringNotContainsString('admin-secret@example.com', $json);
        $this->assertStringNotContainsString('Hidden Admin', $json);
        $this->assertArrayNotHasKey('author_email', $data['reviews']['results'][0]);
        $this->assertArrayNotHasKey('status', $data['reviews']['results'][0]);
        $this->assertArrayNotHasKey('user_id', $data['reviews']['results'][0]);
        $this->assertCount(1, $data['reviews']['results'][0]['replies']);
        $this->assertSame('Corner Shop', $data['reviews']['results'][0]['replies'][0]['author_name']);
        $this->assertArrayNotHasKey('user_id', $data['reviews']['results'][0]['replies'][0]);
    }

    /**
     * The rating and verified filters narrow the list, and the summary ignores them.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_filters_narrow_the_list_but_not_the_summary(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id, ['rating' => 5, 'is_verified' => true]);
        $this->make_review($product_id, ['rating' => 5]);
        $this->make_review($product_id, ['rating' => 3, 'is_verified' => true]);

        $by_rating = $this->list_reviews($product_id, ['rating' => 5]);
        $this->assertCount(2, $by_rating['reviews']['results']);
        $this->assertSame(3, $by_rating['summary']['count']);

        $verified = $this->list_reviews($product_id, ['verified' => 1]);
        $this->assertCount(2, $verified['reviews']['results']);
        $this->assertSame(2, $verified['summary']['verified_count']);
    }

    /**
     * A highest rating keeps the low reviews only, the summary ignores it, and a value above 5 answers 422.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_max_rating_lists_low_ratings_only(): void
    {
        $product_id = $this->published_product();

        foreach ([5, 3, 2, 1] as $rating) {
            $this->make_review($product_id, ['rating' => $rating]);
        }

        $data = $this->list_reviews($product_id, ['max_rating' => 2, 'sort_by' => 'rating', 'sort_order' => 'desc']);

        $this->assertSame([2, 1], array_column($data['reviews']['results'], 'rating'));
        $this->assertSame(4, $data['summary']['count']);
        $this->assert_validation_error($this->request('GET', "products/{$product_id}/reviews", ['max_rating' => 6]));
    }

    /**
     * Sorting by rating puts the best first and breaks ties with the newest review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_sort_by_rating_breaks_ties_by_newest(): void
    {
        $product_id = $this->published_product();
        $old_five = $this->make_review($product_id, ['rating' => 5, 'created_at' => '2026-01-01 10:00:00']);
        $new_five = $this->make_review($product_id, ['rating' => 5, 'created_at' => '2026-02-01 10:00:00']);
        $three = $this->make_review($product_id, ['rating' => 3, 'created_at' => '2026-03-01 10:00:00']);

        $ids = array_column($this->list_reviews($product_id, ['sort_by' => 'rating', 'sort_order' => 'desc'])['reviews']['results'], 'id');
        $this->assertEquals([$new_five->id, $old_five->id, $three->id], $ids);

        $ids = array_column($this->list_reviews($product_id, ['sort_by' => 'rating', 'sort_order' => 'asc'])['reviews']['results'], 'id');
        $this->assertEquals([$three->id, $new_five->id, $old_five->id], $ids);
    }

    /**
     * An unknown sort field or direction falls back to newest first, with no error.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_unknown_sort_falls_back_to_newest_first(): void
    {
        $product_id = $this->published_product();
        $old = $this->make_review($product_id, ['created_at' => '2026-01-01 10:00:00']);
        $new = $this->make_review($product_id, ['created_at' => '2026-02-01 10:00:00']);

        foreach ([['sort_by' => 'author_email'], ['sort_by' => 'id; DROP', 'sort_order' => 'sideways'], []] as $params) {
            $ids = array_column($this->list_reviews($product_id, $params)['reviews']['results'], 'id');
            $this->assertEquals([$new->id, $old->id], $ids);
        }
    }

    /**
     * The page size has a default of 10 and a maximum of 50; a larger value answers 422.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_page_size_default_and_custom(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id);

        $this->assertSame(10, (int) $this->list_reviews($product_id)['reviews']['per_page']);
        $this->assertSame(500, (int) $this->list_reviews($product_id, ['limit' => 500])['reviews']['per_page']);
        $this->assertSame(5, (int) $this->list_reviews($product_id, ['limit' => 5])['reviews']['per_page']);
        $this->assert_validation_error($this->request('GET', "products/{$product_id}/reviews", ['limit' => 0]));
    }

    /**
     * The list answers 404 for a missing or unpublished product.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_list_of_unavailable_product_answers_404(): void
    {
        $draft = $this->product_with_status(ProductStatus::DRAFT);

        $this->assert_api_error($this->request('GET', "products/{$draft}/reviews"), 404);
        $this->assert_api_error($this->request('GET', 'products/99999999/reviews'), 404);
    }

    /**
     * With reviews off the list is empty, the summary is zero and the flag says so.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_list_is_empty_when_reviews_are_off(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id);
        $this->configure_reviews(['is_enabled_reviews' => false]);

        $data = $this->list_reviews($product_id);

        $this->assertSame([], $data['reviews']['results']);
        $this->assertFalse($data['is_enabled_reviews']);
        $this->assertSame(0, $data['summary']['count']);
        $this->assertNull($data['summary']['average']);
        $this->assertSame(0, $data['reviews']['total']);
        $this->assertFalse($data['viewer']['can_review']);
        $this->assertSame('disabled', $data['viewer']['reason']);
    }

    /**
     * The number of queries for a page of reviews with replies does not grow with the page.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_query_count_does_not_grow_with_the_page(): void
    {
        $product_id = $this->published_product();
        $first = $this->make_review($product_id);
        ReviewReply::create(['review_id' => $first->id, 'content' => 'Reply']);
        $this->list_reviews($product_id);

        $small = $this->count_review_queries(function () use ($product_id) {
            $this->list_reviews($product_id);
        });

        for ($index = 0; $index < 8; $index++) {
            $review = $this->make_review($product_id);
            ReviewReply::create(['review_id' => $review->id, 'content' => 'Reply ' . $index]);
        }

        $large = $this->count_review_queries(function () use ($product_id) {
            $this->assertCount(9, $this->list_reviews($product_id)['reviews']['results']);
        });

        $this->assertSame($small, $large);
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
     * The viewer block answers for a guest, a buyer, a customer with no purchase and an author.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_viewer_block_cases(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();

        $viewer = $this->list_reviews($product_id)['viewer'];
        $this->assertFalse($viewer['can_review']);
        $this->assertSame('login_required', $viewer['reason']);

        $this->login_as_shopper();
        $this->assertSame('purchase_required', $this->list_reviews($product_id)['viewer']['reason']);

        $buyer = $this->login_as_shopper();
        $this->create_order_for_user($buyer, [$product_id]);
        $viewer = $this->list_reviews($product_id)['viewer'];
        $this->assertTrue($viewer['can_review']);
        $this->assertNull($viewer['reason']);
        $this->assertTrue($viewer['would_be_verified']);
        $this->assertNull($viewer['own_review']);

        $review = $this->make_review($product_id, ['user_id' => $buyer, 'status' => ReviewStatus::PENDING]);
        $viewer = $this->list_reviews($product_id)['viewer'];
        $this->assertSame('already_reviewed', $viewer['reason']);
        $this->assertEquals($review->id, $viewer['own_review']['id']);
        $this->assertSame(ReviewStatus::PENDING, $viewer['own_review']['status']);
    }

    /**
     * A guest gets 401 under both permissions and stores nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_guest_submit_answers_401(): void
    {
        $product_id = $this->published_product();

        foreach (['logged_in', 'verified_buyers'] as $permission) {
            $this->configure_reviews(['review_permission' => $permission]);
            $this->assertSame('login_required', $this->list_reviews($product_id)['viewer']['reason']);
            $this->assert_api_error($this->submit([$this->entry($product_id)]), 401);
        }

        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * The removed submit and eligibility routes are not served any more.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_removed_storefront_routes(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->login_as_shopper();
        $order = $this->create_order_for_user($user_id, [$product_id]);

        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", ['rating' => 5]), 404);
        $this->assert_api_error($this->request('GET', "products/{$product_id}/reviews/eligibility"), 404);
        $this->assert_api_error($this->request('POST', "account/orders/{$order->id}/reviews", ['reviews' => [$this->entry($product_id)]]), 404);
        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * A customer's review is stored with the account email, and its response shows the status and no email.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_customer_submits_one_review(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper(['user_email' => 'Reader@Example.com']);
        wp_set_current_user($user_id);

        $payload = $this->assert_api_success($this->submit([$this->entry($product_id, ['author_email' => 'fake@example.com'])]), 201);

        $this->assertCount(1, $payload['data']);
        $this->assertSame(ReviewStatus::APPROVED, $payload['data'][0]['status']);
        $this->assertArrayNotHasKey('author_email', $payload['data'][0]);
        $this->assertStringContainsString('published', $payload['message']);
        $this->assertSame('reader@example.com', Review::where('product_id', $product_id)->first()->author_email);
    }

    /**
     * Manual moderation stores the review as pending and says it waits for approval.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_manual_moderation_response_says_waiting(): void
    {
        $this->configure_reviews(['review_moderation' => 'manual']);
        $product_id = $this->published_product();
        $this->login_as_shopper();

        $payload = $this->assert_api_success($this->submit([$this->entry($product_id)]), 201);

        $this->assertSame(ReviewStatus::PENDING, $payload['data'][0]['status']);
        $this->assertStringContainsString('waiting for approval', $payload['message']);
        $this->assertCount(0, $this->list_reviews($product_id)['reviews']['results']);
    }

    /**
     * Under manual moderation a rating-only entry is published, and the message waits when any entry is pending.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_manual_moderation_publishes_rating_only_entries(): void
    {
        $this->configure_reviews(['review_moderation' => 'manual']);
        $rating_only_id = $this->published_product();
        $written_id = $this->published_product();
        $this->login_as_shopper();
        $rating_only = ['title' => null, 'content' => null];

        $payload = $this->assert_api_success($this->submit([array_merge($this->entry($rating_only_id), $rating_only), $this->entry($written_id)]), 201);

        $this->assertSame([ReviewStatus::APPROVED, ReviewStatus::PENDING], array_column($payload['data'], 'status'));
        $this->assertStringContainsString('waiting for approval', $payload['message']);
        $this->assertCount(1, $this->list_reviews($rating_only_id)['reviews']['results']);

        $other_id = $this->published_product();
        $payload = $this->assert_api_success($this->submit([array_merge($this->entry($other_id), $rating_only)]), 201);
        $this->assertStringContainsString('is published', $payload['message']);
    }

    /**
     * Every text and number limit, a missing list and a repeated product answer 422 and store nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_submit_limits_answer_422(): void
    {
        $product_id = $this->published_product();
        $other_id = $this->published_product();
        $this->login_as_shopper();
        $invalid = [
            'rating zero' => [$this->entry($product_id, ['rating' => 0])],
            'rating six' => [$this->entry($product_id, ['rating' => 6])],
            'rating decimal' => [$this->entry($product_id, ['rating' => 3.5])],
            'rating text' => [$this->entry($product_id, ['rating' => 'good'])],
            'rating missing' => [$this->entry($product_id, ['rating' => null])],
            'product missing' => [$this->entry($product_id, ['product_id' => null])],
            'title too long' => [$this->entry($product_id, ['title' => str_repeat('a', 151)])],
            'content too short' => [$this->entry($product_id, ['content' => str_repeat('a', 19)])],
            'content too long' => [$this->entry($product_id, ['content' => str_repeat('a', 1501)])],
            'empty list' => [],
            'same product twice' => [$this->entry($product_id), $this->entry($product_id, ['rating' => 1])],
            'one bad entry of two' => [$this->entry($product_id), $this->entry($other_id, ['rating' => 0])],
        ];

        foreach ($invalid as $label => $entries) {
            // Every attempt counts toward the submit rate limit, so start each one with a fresh window.
            app(RateLimiter::class)->cache()->flush();
            $this->assertEquals(422, $this->submit($entries)->get_status(), $label);
        }

        app(RateLimiter::class)->cache()->flush();
        $this->assertEquals(422, $this->request('POST', 'account/reviews', [])->get_status(), 'list missing');
        $this->assertSame(0, Review::where_in('product_id', [$product_id, $other_id])->count());
    }

    /**
     * The limits at the edge are accepted, and a rating needs no text.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_submit_limits_accept_the_edge_values(): void
    {
        $this->login_as_shopper();
        $edges = [
            ['title' => str_repeat('a', 150), 'content' => str_repeat('b', 20)],
            ['content' => str_repeat('b', 1500)],
            ['title' => null, 'content' => null, 'rating' => 1],
        ];

        foreach ($edges as $override) {
            $this->assert_api_success($this->submit([$this->entry($this->published_product(), $override)]), 201);
        }
    }

    /**
     * A filled honeypot stores nothing and the response looks like a success.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_honeypot_stores_nothing_and_looks_like_success(): void
    {
        $product_id = $this->published_product();
        $this->login_as_shopper();

        $this->assert_api_success($this->submit([$this->entry($product_id)], ['website' => 'https://spam.example']), 201);

        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * A refused submit answers the status of its reason.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_refused_submit_answers_the_status_of_the_reason(): void
    {
        $product_id = $this->published_product();
        $draft = $this->product_with_status(ProductStatus::DRAFT);
        $this->login_as_shopper();

        $this->assert_api_error($this->submit([$this->entry($draft)]), 404);

        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $this->assert_api_error($this->submit([$this->entry($product_id)]), 403);

        $this->configure_reviews(['review_permission' => 'logged_in', 'is_enabled_reviews' => false]);
        $this->assert_api_error($this->submit([$this->entry($product_id)]), 403);
        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * A second review of one product by one user answers 409.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_second_review_answers_409(): void
    {
        $product_id = $this->published_product();
        $this->login_as_shopper();
        $this->assert_api_success($this->submit([$this->entry($product_id)]), 201);

        $this->assert_api_error($this->submit([$this->entry($product_id, ['rating' => 1])]), 409);
        $this->assertSame(1, Review::where('product_id', $product_id)->count());
    }

    /**
     * A logged-in verified buyer's review is verified and uses the account name.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_logged_in_buyer_review_is_verified(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();
        $user_id = $this->login_as_shopper();
        $this->create_order_for_user($user_id, [$product_id]);

        $payload = $this->assert_api_success($this->submit([['product_id' => $product_id, 'rating' => 5, 'author_name' => 'Ignored']]), 201);

        $this->assertTrue($payload['data'][0]['is_verified']);
        $this->assertNotSame('Ignored', Review::where('user_id', $user_id)->first()->author_name);
    }

    /**
     * Submitting is rate limited per visitor.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_submit_is_rate_limited(): void
    {
        $product_id = $this->published_product();
        $this->login_as_shopper();

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->assertNotEquals(429, $this->submit([$this->entry($product_id)], ['website' => 'bot'])->get_status());
        }

        $this->assert_api_error($this->submit([$this->entry($product_id)], ['website' => 'bot']), 429);
    }

    /**
     * The account routes answer 401 to a guest.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_account_routes_need_a_login(): void
    {
        $this->assert_api_error($this->request('GET', 'account/reviewable-items'), 401);
        $this->assert_api_error($this->request('POST', 'account/reviews', ['reviews' => []]), 401);
        $this->assert_api_error($this->request('PUT', 'account/reviews/1', ['rating' => 3]), 401);
        $this->assert_api_error($this->request('DELETE', 'account/reviews/1'), 401);
    }

    /**
     * Two items are reviewed in one request; an entry refused by the rules stores none.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_many_entries_are_all_or_none(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        [$a, $b, $c] = [$this->published_product(), $this->published_product(), $this->published_product()];
        $user_id = $this->login_as_shopper();
        $this->create_order_for_user($user_id, [$a, $b, $c]);
        $this->make_review($c, ['user_id' => $user_id]);

        $this->assert_api_error($this->submit([$this->entry($a), $this->entry($c)]), 409);
        $this->assertSame(0, Review::where(['user_id' => $user_id, 'product_id' => $a])->count());

        $payload = $this->assert_api_success($this->submit([$this->entry($a, ['rating' => 5]), $this->entry($b)]), 201);

        $this->assertCount(2, $payload['data']);
        $this->assertSame(2, Review::where(['user_id' => $user_id, 'is_verified' => 1])->count());
    }

    /**
     * Delivered items that wait for a review are listed for the customer.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reviewable_items_lists_delivered_products(): void
    {
        [$a, $b] = [$this->published_product(), $this->published_product()];
        $user_id = $this->login_as_shopper();
        $order = $this->create_order_for_user($user_id, [$a, $b]);
        $this->make_review($b, ['user_id' => $user_id]);

        $data = $this->assert_api_success($this->request('GET', 'account/reviewable-items'))['data'];

        $this->assertCount(1, $data);
        $this->assertEquals($order->id, $data[0]['order_id']);
        $this->assertEquals($a, $data[0]['product']['id']);
    }

    /**
     * An author edits and deletes their own review, and another user gets 404.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_author_edits_and_deletes_own_review(): void
    {
        $product_id = $this->published_product();
        $owner = $this->login_as_shopper();
        $review = $this->make_review($product_id, ['user_id' => $owner]);

        $payload = $this->assert_api_success($this->request('PUT', "account/reviews/{$review->id}", ['rating' => 2, 'title' => 'Changed']));
        $this->assertSame(2, $payload['data']['rating']);
        $this->assertSame('Changed', $payload['data']['title']);

        $this->assert_validation_error($this->request('PUT', "account/reviews/{$review->id}", ['rating' => 9]));

        $this->login_as_shopper();
        $this->assert_api_error($this->request('PUT', "account/reviews/{$review->id}", ['rating' => 1]), 404);
        $this->assert_api_error($this->request('DELETE', "account/reviews/{$review->id}"), 404);

        wp_set_current_user($owner);
        $this->assert_api_success($this->request('DELETE', "account/reviews/{$review->id}"));
        $this->assertNull(Review::find($review->id));
    }
}
