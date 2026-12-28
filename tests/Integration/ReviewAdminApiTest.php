<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Actions\Review\BulkReviewAction;
use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class ReviewAdminApiTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Calls recorded by the hook listener, keyed by hook name.
     *
     * @var array<string, array<int, array>>
     * @since 1.1.0
     */
    protected $hook_calls = [];

    /**
     * Turn reviews on and listen to the review hooks.
     *
     * @return void
     * @since 1.1.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->hook_calls = [];
        foreach ([DevHookNames::REVIEW_STATUS_CHANGED, DevHookNames::REVIEW_DELETED] as $hook) {
            add_action($hook, function (...$args) use ($hook) {
                $this->hook_calls[$hook][] = $args;
            }, 10, 3);
        }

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
     * Get the admin list.
     *
     * @param array<string, mixed> $params Query parameters.
     * @return array<string, mixed> The `data` part of the response.
     * @since 1.1.0
     */
    protected function admin_list(array $params = []): array
    {
        return $this->assert_api_success($this->request('GET', 'reviews', $params))['data'];
    }

    /**
     * Get the IDs of the reviews on an admin list.
     *
     * @param array<string, mixed> $params Query parameters.
     * @return int[]
     * @since 1.1.0
     */
    protected function admin_ids(array $params = []): array
    {
        return array_map('intval', array_column($this->admin_list($params)['reviews']['results'], 'id'));
    }

    /**
     * Every admin route answers 401 to a guest and 403 to a customer.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_admin_routes_are_for_administrators_only(): void
    {
        $routes = [
            ['GET', 'reviews'],
            ['GET', 'reviews/summary'],
            ['POST', 'reviews/bulk'],
            ['POST', 'reviews/1/replies'],
            ['PUT', 'reviews/1/replies/1'],
            ['DELETE', 'reviews/1/replies/1'],
        ];

        $this->logout();
        foreach ($routes as [$method, $path]) {
            $this->assert_api_error($this->request($method, $path), 401);
        }

        wp_set_current_user($this->create_shopper());
        foreach ($routes as [$method, $path]) {
            $this->assert_api_error($this->request($method, $path), 403);
        }
    }

    /**
     * The list shows reviews of every product with product and customer data.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_list_shows_all_products_with_customer_data(): void
    {
        [$a, $b] = [$this->published_product(), $this->published_product()];
        $first = $this->make_review($a, ['author_name' => 'Ann', 'author_email' => 'ann@example.com', 'is_verified' => true]);
        $this->make_review($b);
        ReviewReply::create(['review_id' => $first->id, 'content' => 'Thanks']);
        ReviewReply::create(['review_id' => $first->id, 'content' => 'Again']);

        $data = $this->admin_list();
        $entries = array_column($data['reviews']['results'], null, 'id');

        $this->assertCount(2, $data['reviews']['results']);
        $entry = $entries[$first->id];
        $this->assertSame('ann@example.com', $entry['customer']['email']);
        $this->assertSame('Ann', $entry['customer']['name']);
        $this->assertTrue($entry['is_verified']);
        $this->assertSame('approved', $entry['status']);
        $this->assertEquals($a, $entry['product']['id']);
        $this->assertSame('Test Product', $entry['product']['title']);
        $this->assertArrayHasKey('slug', $entry['product']);
        $this->assertTrue($entry['has_reply']);
        $this->assertSame(['Thanks', 'Again'], array_column($entry['replies'], 'content'));
        $this->assertNull($entry['order']);
        $this->assertArrayNotHasKey('reply_count', $entry);
    }

    /**
     * Each review shows the first image of its product, or null when the product has none.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_list_shows_the_product_image(): void
    {
        $image = (int) static::factory()->attachment->create_object('lamp.jpg', 0, ['post_mime_type' => 'image/jpeg']);
        wp_update_attachment_metadata($image, ['width' => 1200, 'height' => 630, 'file' => 'lamp.jpg', 'sizes' => []]);
        $with_image = (int) $this->create_product(['status' => ProductStatus::PUBLISHED, 'media' => [$image]])['id'];
        $without_image = $this->published_product();
        $first = $this->make_review($with_image);
        $second = $this->make_review($without_image);

        $entries = array_column($this->admin_list()['reviews']['results'], null, 'id');

        $this->assertEquals($image, $entries[$first->id]['product']['image']['id']);
        $this->assertStringContainsString('lamp.jpg', $entries[$first->id]['product']['image']['url']);
        $this->assertNull($entries[$second->id]['product']['image']);
    }

    /**
     * A review verified against an order shows that order, and a review with no reply has a null reply.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_list_shows_the_order_of_a_verified_review(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$product_id]);
        $review = $this->make_review($product_id, [
            'user_id' => $user_id,
            'is_verified' => true,
            'order_item_id' => $this->order_item_of($order, $product_id)->id,
        ]);

        $entry = array_column($this->admin_list()['reviews']['results'], null, 'id')[$review->id];

        $this->assertEquals($order->id, $entry['order']['id']);
        $this->assertSame($order->order_number, $entry['order']['order_number']);
        $this->assertFalse($entry['has_reply']);
        $this->assertSame([], $entry['replies']);
    }

    /**
     * The need-a-reply filter lists approved reviews with no reply at any rating, whatever the status filter.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_needs_reply_filter(): void
    {
        $product_id = $this->published_product();
        $five = $this->make_review($product_id, ['rating' => 5]);
        $one = $this->make_review($product_id, ['rating' => 1]);
        $replied = $this->make_review($product_id, ['rating' => 1]);
        ReviewReply::create(['review_id' => $replied->id, 'content' => 'Sorry']);
        $this->make_review($product_id, ['status' => ReviewStatus::PENDING]);
        $this->make_review($product_id, ['status' => ReviewStatus::HIDDEN]);

        $ids = $this->admin_ids(['needs_reply' => 1]);
        sort($ids);
        $expected = [(int) $five->id, (int) $one->id];
        sort($expected);

        $this->assertSame($expected, $ids);
        $this->assertSame($ids, (function () {
            $ids = $this->admin_ids(['needs_reply' => 1, 'status' => 'pending']);
            sort($ids);
            return $ids;
        })());
    }

    /**
     * Need a reply follows the newest reply: no reply and a customer reply last count; a store reply last does not.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_needs_reply_follows_the_newest_reply_author(): void
    {
        $product_id = $this->published_product();
        $reply = function (Review $review, string $author_type) {
            ReviewReply::create(['review_id' => $review->id, 'author_type' => $author_type, 'content' => 'Text']);
        };

        $none = $this->make_review($product_id);
        $store_only = $this->make_review($product_id);
        $reply($store_only, ReviewReplyAuthor::STORE);
        $customer_last = $this->make_review($product_id);
        $reply($customer_last, ReviewReplyAuthor::STORE);
        $reply($customer_last, ReviewReplyAuthor::CUSTOMER);
        $customer_only = $this->make_review($product_id);
        $reply($customer_only, ReviewReplyAuthor::CUSTOMER);
        $store_after_customer = $this->make_review($product_id);
        $reply($store_after_customer, ReviewReplyAuthor::CUSTOMER);
        $reply($store_after_customer, ReviewReplyAuthor::STORE);

        $ids = $this->admin_ids(['needs_reply' => 1]);
        sort($ids);
        $expected = [(int) $none->id, (int) $customer_last->id, (int) $customer_only->id];
        sort($expected);

        $this->assertSame($expected, $ids);
        $this->assertSame(3, $this->assert_api_success($this->request('GET', 'reviews/summary'))['data']['needs_reply_count']);

        $entries = array_column($this->assert_api_success($this->request('GET', 'reviews'))['data']['reviews']['results'], 'has_reply', 'id');
        $this->assertFalse($entries[$customer_only->id]);
        $this->assertTrue($entries[$customer_last->id]);
    }

    /**
     * Without a status filter spam is hidden, and a status filter shows only that status.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_default_hides_spam_and_status_filter_works(): void
    {
        $product_id = $this->published_product();
        $pending = $this->make_review($product_id, ['status' => ReviewStatus::PENDING]);
        $approved = $this->make_review($product_id);
        $spam = $this->make_review($product_id, ['status' => ReviewStatus::SPAM]);
        $hidden = $this->make_review($product_id, ['status' => ReviewStatus::HIDDEN]);

        $this->assertEqualsCanonicalizing([$pending->id, $approved->id, $hidden->id], $this->admin_ids());
        $this->assertSame([$hidden->id], $this->admin_ids(['status' => 'hidden']));
        $this->assertSame([$pending->id], $this->admin_ids(['status' => 'pending']));
        $this->assertSame([$spam->id], $this->admin_ids(['status' => 'spam']));
    }

    /**
     * An unknown status value answers 422.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_unknown_status_filter_answers_422(): void
    {
        $this->assert_validation_error($this->request('GET', 'reviews', ['status' => 'trash']));
    }

    /**
     * The page size has a default of 10 and a maximum of 100; a larger value answers 422.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_page_size_default_and_custom(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id);

        $this->assertSame(10, (int) $this->admin_list()['reviews']['per_page']);
        $this->assertSame(500, (int) $this->admin_list(['limit' => 500])['reviews']['per_page']);
        $this->assertSame(5, (int) $this->admin_list(['limit' => 5])['reviews']['per_page']);
        $this->assert_validation_error($this->request('GET', 'reviews', ['limit' => 0]));
    }

    /**
     * `has_records` ignores the filters, so an empty search differs from an empty table.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_has_records_ignores_the_filters(): void
    {
        $this->assertFalse($this->admin_list()['reviews']['has_records']);

        $this->make_review($this->published_product(), ['status' => ReviewStatus::SPAM]);

        $list = $this->admin_list(['search' => 'no review has this text']);

        $this->assertSame(0, (int) $list['reviews']['total']);
        $this->assertTrue($list['reviews']['has_records']);
    }

    /**
     * The product, rating and search filters work alone and together.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_filters_and_search_combine(): void
    {
        [$a, $b] = [$this->published_product(), $this->published_product()];
        $one_a = $this->make_review($a, ['rating' => 1, 'title' => 'Broke quickly', 'author_email' => 'buyer.one@example.com']);
        $five_a = $this->make_review($a, ['rating' => 5, 'content' => 'Works perfectly for me every day']);
        $one_b = $this->make_review($b, ['rating' => 1, 'author_name' => 'Zed Zebra']);

        $this->assertEqualsCanonicalizing([$one_a->id, $one_b->id], $this->admin_ids(['rating' => 1]));
        $this->assertSame([$one_a->id], $this->admin_ids(['product_id' => $a, 'rating' => 1]));
        $this->assertSame([$one_a->id], $this->admin_ids(['search' => 'buyer.one']));
        $this->assertSame([$one_a->id], $this->admin_ids(['search' => 'Broke']));
        $this->assertSame([$five_a->id], $this->admin_ids(['search' => 'perfectly']));
        $this->assertSame([$one_b->id], $this->admin_ids(['search' => 'Zebra']));
        $this->assertSame([$one_b->id], $this->admin_ids(['search' => 'Zebra', 'rating' => 1, 'status' => 'approved']));
        $this->assertSame([], $this->admin_ids(['search' => 'Zebra', 'product_id' => $a]));
    }

    /**
     * Records current behaviour: the search text goes to LIKE as it is, so `_` is a wildcard.
     *
     * The framework `where_any()` does not escape `%` and `_`. Change this test when the framework does.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_search_does_not_escape_like_wildcards(): void
    {
        $product_id = $this->published_product();
        $match = $this->make_review($product_id, ['title' => 'abc']);
        $this->make_review($product_id, ['title' => 'xyz']);

        $this->assertSame([$match->id], $this->admin_ids(['search' => 'a_c']));
    }

    /**
     * The status counts do not change with the filters and the search.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_counts_ignore_filters(): void
    {
        $product_id = $this->published_product();
        $this->make_review($product_id, ['rating' => 5]);
        $this->make_review($product_id, ['rating' => 4, 'status' => ReviewStatus::PENDING]);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::PENDING]);
        $this->make_review($product_id, ['rating' => 2, 'status' => ReviewStatus::SPAM]);
        $this->make_review($product_id, ['rating' => 3, 'status' => ReviewStatus::HIDDEN]);

        $expected = ['all' => 4, 'pending' => 2, 'approved' => 1, 'spam' => 1, 'hidden' => 1];

        $this->assertEquals($expected, $this->admin_list()['counts']);
        $this->assertEquals($expected, $this->admin_list(['rating' => 5, 'search' => 'Reviewer'])['counts']);
        $this->assertEquals($expected, $this->admin_list(['status' => 'spam'])['counts']);
    }

    /**
     * Sorting by rating orders the page, and an unknown field falls back to newest first.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_sort_by_rating_and_fallback(): void
    {
        $product_id = $this->published_product();
        $old_five = $this->make_review($product_id, ['rating' => 5, 'created_at' => '2026-01-01 10:00:00']);
        $new_two = $this->make_review($product_id, ['rating' => 2, 'created_at' => '2026-03-01 10:00:00']);
        $mid_five = $this->make_review($product_id, ['rating' => 5, 'created_at' => '2026-02-01 10:00:00']);

        $this->assertSame([$mid_five->id, $old_five->id, $new_two->id], $this->admin_ids(['sort_by' => 'rating']));
        $this->assertSame([$new_two->id, $mid_five->id, $old_five->id], $this->admin_ids(['sort_by' => 'rating', 'sort_order' => 'asc']));
        $this->assertSame([$new_two->id, $mid_five->id, $old_five->id], $this->admin_ids(['sort_by' => 'author_email']));
        $this->assertSame([$new_two->id, $mid_five->id, $old_five->id], $this->admin_ids());
    }

    /**
     * The summary counts approved reviews only and gives the work counters.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_summary_counters(): void
    {
        $product_id = $this->published_product();
        $other_id = $this->published_product();
        $this->make_review($product_id, ['rating' => 5]);
        $this->make_review($other_id, ['rating' => 4]);
        $low = $this->make_review($product_id, ['rating' => 2]);
        $this->make_review($other_id, ['rating' => 1]);
        $replied = $this->make_review($other_id, ['rating' => 1]);
        ReviewReply::create(['review_id' => $replied->id, 'content' => 'Sorry about that']);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::PENDING]);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::PENDING]);
        $this->make_review($product_id, ['rating' => 1, 'status' => ReviewStatus::SPAM]);

        $data = $this->assert_api_success($this->request('GET', 'reviews/summary'))['data'];

        $this->assertSame(5, $data['count']);
        $this->assertEquals(2.6, $data['average']);
        $this->assertEquals([5 => 1, 4 => 1, 3 => 0, 2 => 1, 1 => 2], array_map('intval', $data['breakdown']));
        $this->assertSame(2, $data['pending_count']);
        $this->assertSame(4, $data['needs_reply_count']);

        ReviewReply::create(['review_id' => $low->id, 'content' => 'We are looking into it']);
        $data = $this->assert_api_success($this->request('GET', 'reviews/summary'))['data'];
        $this->assertSame(3, $data['needs_reply_count']);
    }

    /**
     * An empty store has a zero summary.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_summary_of_an_empty_store(): void
    {
        $data = $this->assert_api_success($this->request('GET', 'reviews/summary'))['data'];

        $this->assertSame(0, $data['count']);
        $this->assertNull($data['average']);
        $this->assertSame(0, $data['pending_count']);
        $this->assertSame(0, $data['needs_reply_count']);
    }

    /**
     * Approving one review through bulk makes it public, and hiding or marking spam hides it again.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_single_review_status_change_through_bulk(): void
    {
        $product_id = $this->published_product();
        $review = $this->make_review($product_id, ['status' => ReviewStatus::PENDING]);
        $public = function () use ($product_id) {
            return $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews"))['data'];
        };

        $this->assertSame(0, $public()['summary']['count']);

        $payload = $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'approve', 'ids' => [$review->id]]));
        $this->assertSame(1, $payload['data']['affected']);
        $this->assertSame(1, $public()['summary']['count']);
        $this->assertCount(1, $this->hook_calls[DevHookNames::REVIEW_STATUS_CHANGED]);
        $this->assertSame('pending', $this->hook_calls[DevHookNames::REVIEW_STATUS_CHANGED][0][1]);

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'hide', 'ids' => [$review->id]]));
        $this->assertSame(0, $public()['summary']['count']);
        $this->assertContains((int) $review->id, $this->admin_ids(['status' => 'hidden']));

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'spam', 'ids' => [$review->id]]));
        $this->assertCount(0, $public()['reviews']['results']);
    }

    /**
     * Status changes and replies keep `updated_at`, so the storefront shows "Edited on" only for an edit by the author.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_merchant_actions_keep_the_edit_date(): void
    {
        $product_id = $this->published_product();
        $written_at = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
        $review = $this->make_review($product_id, ['title' => 'Soft fabric', 'status' => ReviewStatus::PENDING, 'created_at' => $written_at]);

        foreach (['approve', 'hide', 'spam', 'unapprove', 'approve'] as $action) {
            $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => $action, 'ids' => [$review->id]]));
        }

        $reply_id = (int) $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'Thank you.']), 201)['data']['id'];
        $this->assert_api_success($this->request('PUT', "reviews/{$review->id}/replies/{$reply_id}", ['content' => 'Thank you again.']));
        $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'One more note.']), 201);
        $this->assert_api_success($this->request('DELETE', "reviews/{$review->id}/replies/{$reply_id}"));

        $this->assertSame($written_at, (string) Review::find($review->id)->updated_at);

        $html = $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews", ['format' => 'html']))['data']['reviews']['results'];
        $this->assertStringContainsString('Soft fabric', $html);
        $this->assertStringNotContainsString('Edited on', $html);
    }

    /**
     * Setting the status a review already has succeeds and fires no hook.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_same_status_changes_nothing(): void
    {
        $review = $this->make_review($this->published_product());

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'approve', 'ids' => [$review->id]]));

        $this->assertArrayNotHasKey(DevHookNames::REVIEW_STATUS_CHANGED, $this->hook_calls);
    }

    /**
     * The removed single-review routes are not served any more.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_removed_single_review_routes(): void
    {
        $review = $this->make_review($this->published_product());

        $this->assert_api_error($this->request('GET', "reviews/{$review->id}"), 404);
        $this->assert_api_error($this->request('PATCH', "reviews/{$review->id}/status", ['status' => 'spam']), 404);
        $this->assert_api_error($this->request('DELETE', "reviews/{$review->id}"), 404);
        $this->assertSame('approved', Review::find($review->id)->status);
    }

    /**
     * Approve, unapprove and spam work on many reviews, and unknown IDs are ignored.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_bulk_status_actions(): void
    {
        $product_id = $this->published_product();
        $reviews = [];
        for ($index = 0; $index < 5; $index++) {
            $reviews[] = $this->make_review($product_id, ['status' => ReviewStatus::PENDING]);
        }
        $ids = array_map(function ($review) {
            return (int) $review->id;
        }, $reviews);

        $payload = $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'approve', 'ids' => array_merge($ids, [99999999])]));
        $this->assertSame(5, $payload['data']['affected']);
        $this->assertSame(5, Review::where_in('id', $ids)->where('status', 'approved')->count());
        $this->assertCount(5, $this->hook_calls[DevHookNames::REVIEW_STATUS_CHANGED]);

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'unapprove', 'ids' => array_slice($ids, 0, 2)]));
        $this->assertSame(2, Review::where_in('id', $ids)->where('status', 'pending')->count());

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'spam', 'ids' => [$ids[4]]]));
        $this->assertSame('spam', Review::find($ids[4])->status);

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'hide', 'ids' => [$ids[3]]]));
        $this->assertSame('hidden', Review::find($ids[3])->status);
    }

    /**
     * Bulk delete removes the reviews and their replies.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_bulk_delete_removes_reviews_and_replies(): void
    {
        $product_id = $this->published_product();
        $ids = [];
        for ($index = 0; $index < 3; $index++) {
            $review = $this->make_review($product_id);
            ReviewReply::create(['review_id' => $review->id, 'content' => 'Reply ' . $index]);
            $ids[] = (int) $review->id;
        }
        $kept = $this->make_review($product_id);

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'delete', 'ids' => $ids]));

        $this->assertSame(0, Review::where_in('id', $ids)->count());
        $this->assertSame(0, ReviewReply::where_in('review_id', $ids)->count());
        $this->assertNotNull(Review::find($kept->id));
        $this->assertCount(3, $this->hook_calls[DevHookNames::REVIEW_DELETED]);
    }

    /**
     * An unknown action and an empty or missing ID list answer 422 and change nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_bulk_validation(): void
    {
        $review = $this->make_review($this->published_product());

        $this->assert_validation_error($this->request('POST', 'reviews/bulk', ['action' => 'archive', 'ids' => [$review->id]]));
        $this->assert_validation_error($this->request('POST', 'reviews/bulk', ['action' => 'delete', 'ids' => []]));
        $this->assert_validation_error($this->request('POST', 'reviews/bulk', ['action' => 'delete']));
        $this->assert_validation_error($this->request('POST', 'reviews/bulk', ['ids' => [$review->id]]));
        $this->assertNotNull(Review::find($review->id));
    }

    /**
     * A bulk action that fails half way changes nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_failed_bulk_changes_nothing(): void
    {
        $product_id = $this->published_product();
        $first = $this->make_review($product_id, ['status' => ReviewStatus::PENDING]);
        $second = $this->make_review($product_id, ['status' => ReviewStatus::PENDING]);

        $failing = new class extends ReviewService {
            /** @var int */
            public $calls = 0;

            /**
             * Fail on the second call.
             *
             * @param int    $id     The review ID.
             * @param string $status The status.
             * @return Review
             */
            public function set_status(int $id, string $status)
            {
                if (++$this->calls > 1) {
                    throw new \RuntimeException('Database error');
                }

                return parent::set_status($id, $status);
            }
        };

        try {
            (new BulkReviewAction($failing))->execute('approve', [(int) $first->id, (int) $second->id]);
            $this->fail('The action must fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Database error', $exception->getMessage());
        }

        $this->assertSame('pending', Review::find($first->id)->status);
        $this->assertSame('pending', Review::find($second->id)->status);
        $this->assertArrayNotHasKey(DevHookNames::REVIEW_STATUS_CHANGED, $this->hook_calls);
    }

    /**
     * An administrator deletes one review of any status through bulk, and the author may review again.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_delete_one_review_through_bulk(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->make_review($product_id, ['user_id' => $user_id, 'status' => ReviewStatus::SPAM]);
        $reply = ReviewReply::create(['review_id' => $review->id, 'content' => 'Gone soon']);

        $payload = $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'delete', 'ids' => [$review->id]]));

        $this->assertSame(1, $payload['data']['affected']);
        $this->assertNull(Review::find($review->id));
        $this->assertNull(ReviewReply::find($reply->id));
        $this->assertCount(1, $this->hook_calls[DevHookNames::REVIEW_DELETED]);
        $this->assertFalse(Review::where(['product_id' => $product_id, 'user_id' => $user_id])->exists());
    }
}
