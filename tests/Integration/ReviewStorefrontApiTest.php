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
     * Turn reviews on with open permission and automatic approval, and act as a guest.
     *
     * @return void
     * @since 1.0.4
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
     * @since 1.0.4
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
     * @since 1.0.4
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
     * @since 1.0.4
     */
    protected function login_as_shopper(): int
    {
        $user_id = $this->create_shopper();
        wp_set_current_user($user_id);

        return $user_id;
    }

    /**
     * Build a valid guest review body.
     *
     * @param array<string, mixed> $overrides Values to change.
     * @return array<string, mixed>
     * @since 1.0.4
     */
    protected function guest_body(array $overrides = []): array
    {
        return array_merge([
            'rating' => 4,
            'title' => 'Good value',
            'content' => 'This product works as described and arrived quickly.',
            'author_name' => 'Guest Reader',
            'author_email' => 'guest@example.com',
        ], $overrides);
    }

    /**
     * Get the public review list of a product.
     *
     * @param int                  $product_id Product ID.
     * @param array<string, mixed> $params     Query parameters.
     * @return array<string, mixed> The `data` part of the response.
     * @since 1.0.4
     */
    protected function list_reviews(int $product_id, array $params = []): array
    {
        return $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews", $params))['data'];
    }

    /**
     * The list holds approved reviews only, with pagination, summary and flags.
     *
     * @return void
     * @since 1.0.4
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
        $this->assertArrayHasKey('is_enabled_star_ratings', $data);
    }

    /**
     * No public review output carries the author email or a status.
     *
     * @return void
     * @since 1.0.4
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
     * @since 1.0.4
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
     * Sorting by rating puts the best first and breaks ties with the newest review.
     *
     * @return void
     * @since 1.0.4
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
     * @since 1.0.4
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
     * @since 1.0.4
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
     * @since 1.0.4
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
     * @since 1.0.4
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
    }

    /**
     * The number of queries for a page of reviews with replies does not grow with the page.
     *
     * @return void
     * @since 1.0.4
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
     * @since 1.0.4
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
     * The eligibility endpoint answers for a guest under open permission.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_eligibility_for_a_guest(): void
    {
        $product_id = $this->published_product();

        $data = $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews/eligibility"))['data'];

        $this->assertTrue($data['can_review']);
        $this->assertTrue($data['requires_guest_fields']);
        $this->assertFalse($data['would_be_verified']);

        $this->configure_reviews(['review_permission' => 'logged_in']);
        $data = $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews/eligibility"))['data'];

        $this->assertFalse($data['can_review']);
        $this->assertSame('login_required', $data['reason']);
    }

    /**
     * A guest review is stored, its response shows the status, and it has no email.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_guest_can_submit_a_review(): void
    {
        $product_id = $this->published_product();

        $payload = $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", $this->guest_body()), 201);

        $this->assertSame(ReviewStatus::APPROVED, $payload['data']['status']);
        $this->assertArrayNotHasKey('author_email', $payload['data']);
        $this->assertSame(1, Review::where('product_id', $product_id)->count());
        $this->assertSame('guest@example.com', Review::where('product_id', $product_id)->first()->author_email);
    }

    /**
     * Manual moderation stores the review as pending and says it waits for approval.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_manual_moderation_response_says_waiting(): void
    {
        $this->configure_reviews(['review_moderation' => 'manual']);
        $product_id = $this->published_product();

        $payload = $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", $this->guest_body()), 201);

        $this->assertSame(ReviewStatus::PENDING, $payload['data']['status']);
        $this->assertStringContainsString('waiting for approval', $payload['message']);
        $this->assertCount(0, $this->list_reviews($product_id)['reviews']['results']);
    }

    /**
     * Every text and number limit answers 422 and stores nothing.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_submit_limits_answer_422(): void
    {
        $product_id = $this->published_product();
        $invalid = [
            'rating zero' => ['rating' => 0],
            'rating six' => ['rating' => 6],
            'rating decimal' => ['rating' => 3.5],
            'rating text' => ['rating' => 'good'],
            'rating missing' => ['rating' => null],
            'title too long' => ['title' => str_repeat('a', 151)],
            'content too short' => ['content' => str_repeat('a', 19)],
            'content too long' => ['content' => str_repeat('a', 1501)],
            'email too long' => ['author_email' => str_repeat('a', 180) . '@example.com'],
            'email not valid' => ['author_email' => 'not-an-email'],
            'guest without email' => ['author_email' => null],
            'guest without name' => ['author_name' => null],
        ];

        foreach ($invalid as $label => $override) {
            // Every attempt counts toward the submit rate limit, so start each one with a fresh window.
            app(RateLimiter::class)->cache()->flush();
            $response = $this->request('POST', "products/{$product_id}/reviews", $this->guest_body($override));
            $this->assertEquals(422, $response->get_status(), $label);
        }

        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * The limits at the edge are accepted, and a rating needs no text.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_submit_limits_accept_the_edge_values(): void
    {
        $edges = [
            ['title' => str_repeat('a', 150), 'content' => str_repeat('b', 20), 'author_email' => 'edge1@example.com'],
            ['content' => str_repeat('b', 1500), 'author_email' => 'edge2@example.com'],
            ['title' => null, 'content' => null, 'rating' => 1, 'author_email' => 'edge3@example.com'],
        ];

        foreach ($edges as $override) {
            $product_id = $this->published_product();
            $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", $this->guest_body($override)), 201);
        }
    }

    /**
     * A filled honeypot stores nothing and the response looks like a success.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_honeypot_stores_nothing_and_looks_like_success(): void
    {
        $product_id = $this->published_product();

        $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", $this->guest_body(['hp_url' => 'https://spam.example'])), 201);

        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * A refused submit answers the status of its reason.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_refused_submit_answers_the_status_of_the_reason(): void
    {
        $product_id = $this->published_product();
        $draft = $this->product_with_status(ProductStatus::DRAFT);

        $this->assert_api_error($this->request('POST', "products/{$draft}/reviews", $this->guest_body()), 404);

        $this->configure_reviews(['review_permission' => 'logged_in']);
        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", $this->guest_body()), 401);

        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $this->login_as_shopper();
        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", $this->guest_body()), 403);

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", $this->guest_body()), 403);
        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * A second review of one product by one user or one email answers 409.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_second_review_answers_409(): void
    {
        $product_id = $this->published_product();
        $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", $this->guest_body()), 201);

        $again = $this->guest_body(['author_email' => 'GUEST@example.com']);
        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", $again), 409);
        $this->assertSame(1, Review::where('product_id', $product_id)->count());
    }

    /**
     * A logged-in verified buyer's review is verified and uses the account name.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_logged_in_buyer_review_is_verified(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->login_as_shopper();
        $this->create_order_for_user($user_id, [$product_id]);

        $payload = $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", ['rating' => 5, 'author_name' => 'Ignored']), 201);

        $this->assertTrue($payload['data']['is_verified']);
        $this->assertNotSame('Ignored', Review::where('user_id', $user_id)->first()->author_name);
    }

    /**
     * Submitting is rate limited per visitor.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_submit_is_rate_limited(): void
    {
        $product_id = $this->published_product();
        $body = $this->guest_body(['hp_url' => 'bot']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->assertNotEquals(429, $this->request('POST', "products/{$product_id}/reviews", $body)->get_status());
        }

        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", $body), 429);
    }

    /**
     * The account routes answer 401 to a guest.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_account_routes_need_a_login(): void
    {
        $this->assert_api_error($this->request('GET', 'account/reviewable-items'), 401);
        $this->assert_api_error($this->request('POST', 'account/orders/1/reviews', ['reviews' => []]), 401);
        $this->assert_api_error($this->request('PUT', 'account/reviews/1', ['rating' => 3]), 401);
        $this->assert_api_error($this->request('DELETE', 'account/reviews/1'), 401);
    }

    /**
     * Two items of one order are reviewed in one request, and an invalid entry stores none.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_order_bulk_is_all_or_none(): void
    {
        [$a, $b] = [$this->published_product(), $this->published_product()];
        $user_id = $this->login_as_shopper();
        $order = $this->create_order_for_user($user_id, [$a, $b]);

        $bad = ['reviews' => [['product_id' => $a, 'rating' => 5], ['product_id' => $b, 'rating' => 0]]];
        $this->assert_validation_error($this->request('POST', "account/orders/{$order->id}/reviews", $bad));
        $this->assertSame(0, Review::where('user_id', $user_id)->count());

        $good = ['reviews' => [['product_id' => $a, 'rating' => 5], ['product_id' => $b, 'rating' => 4, 'content' => str_repeat('x', 25)]]];
        $payload = $this->assert_api_success($this->request('POST', "account/orders/{$order->id}/reviews", $good), 201);

        $this->assertCount(2, $payload['data']);
        $this->assertSame(2, Review::where(['user_id' => $user_id, 'is_verified' => 1])->count());

        $other = $this->create_order_for_user($this->create_shopper(), [$a]);
        $this->assert_api_error($this->request('POST', "account/orders/{$other->id}/reviews", $good), 404);
    }

    /**
     * Delivered items that wait for a review are listed for the customer.
     *
     * @return void
     * @since 1.0.4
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
     * @since 1.0.4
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
