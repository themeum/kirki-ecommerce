<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class ReviewReplyApiTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Calls recorded by the reply hook listener.
     *
     * @var array<int, array>
     * @since 1.1.0
     */
    protected $reply_hook_calls = [];

    /**
     * Turn reviews on and listen to the reply hook.
     *
     * @return void
     * @since 1.1.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->reply_hook_calls = [];
        add_action(DevHookNames::REVIEW_REPLY_CREATED, function (...$args) {
            $this->reply_hook_calls[] = $args;
        }, 10, 2);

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
     * Read the public review list of a product as a guest.
     *
     * @param int $product_id Product ID.
     * @return array<string, mixed> The `data` part of the response.
     * @since 1.1.0
     */
    protected function public_list(int $product_id): array
    {
        $previous_user = get_current_user_id();
        $this->logout();
        $data = $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews"))['data'];
        wp_set_current_user($previous_user);

        return $data;
    }

    /**
     * An administrator adds a reply, and the hook fires once with the reply and the review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_admin_adds_a_reply(): void
    {
        $review = $this->make_review($this->published_product());

        $payload = $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'Thank you for the review.']), 201);

        $this->assertSame('Thank you for the review.', $payload['data']['content']);
        $this->assertEquals(get_current_user_id(), $payload['data']['user_id']);
        $this->assertSame(1, ReviewReply::where('review_id', $review->id)->count());
        $this->assertCount(1, $this->reply_hook_calls);
        $this->assertSame((int) $payload['data']['id'], (int) $this->reply_hook_calls[0][0]->id);
        $this->assertSame((int) $review->id, (int) $this->reply_hook_calls[0][1]->id);
    }

    /**
     * A review can hold more than one reply.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_a_review_can_hold_several_replies(): void
    {
        $review = $this->make_review($this->published_product());

        $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'First']), 201);
        $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'Second']), 201);

        $this->assertSame(2, ReviewReply::where('review_id', $review->id)->count());
    }

    /**
     * An empty, too long or missing text answers 422 and stores nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_invalid_reply_text_answers_422(): void
    {
        $review = $this->make_review($this->published_product());

        foreach ([['content' => ''], ['content' => '   '], ['content' => str_repeat('a', 1501)], []] as $body) {
            $this->assert_validation_error($this->request('POST', "reviews/{$review->id}/replies", $body));
        }

        $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => str_repeat('a', 1500)]), 201);
        $this->assertSame(1, ReviewReply::where('review_id', $review->id)->count());
        $this->assertCount(1, $this->reply_hook_calls);
    }

    /**
     * A reply to a missing review answers 404.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reply_to_a_missing_review_answers_404(): void
    {
        $this->assert_api_error($this->request('POST', 'reviews/99999999/replies', ['content' => 'Hello']), 404);
        $this->assertCount(0, $this->reply_hook_calls);
    }

    /**
     * A guest gets 401 and a customer gets 403 on every reply route, and nothing is stored.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reply_routes_are_for_administrators_only(): void
    {
        $review = $this->make_review($this->published_product());
        $reply = ReviewReply::create(['review_id' => $review->id, 'content' => 'Original']);
        $routes = [
            ['POST', "reviews/{$review->id}/replies"],
            ['PUT', "reviews/{$review->id}/replies/{$reply->id}"],
            ['DELETE', "reviews/{$review->id}/replies/{$reply->id}"],
        ];

        $this->logout();
        foreach ($routes as [$method, $path]) {
            $this->assert_api_error($this->request($method, $path, ['content' => 'Hacked']), 401);
        }

        wp_set_current_user($this->create_shopper());
        foreach ($routes as [$method, $path]) {
            $this->assert_api_error($this->request($method, $path, ['content' => 'Hacked']), 403);
        }

        $this->assertSame(1, ReviewReply::where('review_id', $review->id)->count());
        $this->assertSame('Original', ReviewReply::find($reply->id)->content);
        $this->assertCount(0, $this->reply_hook_calls);
    }

    /**
     * Editing and deleting one reply leaves the other replies of the review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_edit_and_delete_one_reply(): void
    {
        $review = $this->make_review($this->published_product());
        $first = ReviewReply::create(['review_id' => $review->id, 'content' => 'First']);
        $second = ReviewReply::create(['review_id' => $review->id, 'content' => 'Second']);

        $payload = $this->assert_api_success($this->request('PUT', "reviews/{$review->id}/replies/{$first->id}", ['content' => 'Edited']));
        $this->assertSame('Edited', $payload['data']['content']);
        $this->assertSame('Second', ReviewReply::find($second->id)->content);

        $this->assert_validation_error($this->request('PUT', "reviews/{$review->id}/replies/{$first->id}", ['content' => '']));

        $this->assert_api_success($this->request('DELETE', "reviews/{$review->id}/replies/{$first->id}"));
        $this->assertNull(ReviewReply::find($first->id));
        $this->assertNotNull(ReviewReply::find($second->id));
        $this->assertCount(0, $this->reply_hook_calls);
    }

    /**
     * A reply of another review, or a missing reply, answers 404.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reply_of_another_review_answers_404(): void
    {
        $product_id = $this->published_product();
        $review = $this->make_review($product_id);
        $other = $this->make_review($product_id);
        $reply = ReviewReply::create(['review_id' => $other->id, 'content' => 'Other']);

        $this->assert_api_error($this->request('PUT', "reviews/{$review->id}/replies/{$reply->id}", ['content' => 'Mine now']), 404);
        $this->assert_api_error($this->request('DELETE', "reviews/{$review->id}/replies/{$reply->id}"), 404);
        $this->assert_api_error($this->request('DELETE', "reviews/{$review->id}/replies/99999999"), 404);
        $this->assertSame('Other', ReviewReply::find($reply->id)->content);
    }

    /**
     * A reply shows in the public list, oldest first, with the store name and no administrator data.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_public_replies_are_oldest_first_with_the_store_name(): void
    {
        Settings::update('general.store_name', 'Acme');
        $product_id = $this->published_product();
        $review = $this->make_review($product_id);
        $admin_id = get_current_user_id();
        wp_update_user(['ID' => $admin_id, 'display_name' => 'Secret Admin', 'user_email' => 'secret-admin@example.com']);

        $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'First answer']), 201);
        $this->assert_api_success($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'Second answer']), 201);

        $response = $this->request('GET', "products/{$product_id}/reviews");
        $json = wp_json_encode($response->get_data());
        $replies = $this->public_list($product_id)['reviews']['results'][0]['replies'];

        $this->assertSame(['First answer', 'Second answer'], array_column($replies, 'content'));
        $this->assertSame(['Acme', 'Acme'], array_column($replies, 'author_name'));
        $this->assertStringNotContainsString('Secret Admin', $json);
        $this->assertStringNotContainsString('secret-admin@example.com', $json);
        $this->assertSame(['id', 'content', 'author_type', 'author_name', 'created_at'], array_keys($replies[0]));
        $this->assertSame(['store', 'store'], array_column($replies, 'author_type'));
    }

    /**
     * A customer reply shows in the public list with the author name of the review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_public_customer_reply_has_the_review_author_name(): void
    {
        Settings::update('general.store_name', 'Acme');
        $product_id = $this->published_product();
        $review = $this->make_review($product_id, ['author_name' => 'Priya Shah']);
        ReviewReply::create(['review_id' => $review->id, 'content' => 'Store answer']);
        ReviewReply::create(['review_id' => $review->id, 'author_type' => ReviewReplyAuthor::CUSTOMER, 'content' => 'Follow-up']);

        $replies = $this->public_list($product_id)['reviews']['results'][0]['replies'];

        $this->assertSame(['Acme', 'Priya Shah'], array_column($replies, 'author_name'));
        $this->assertSame(['store', 'customer'], array_column($replies, 'author_type'));
    }

    /**
     * A reply under a review that is not approved is not public.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reply_under_a_hidden_review_is_not_public(): void
    {
        $product_id = $this->published_product();
        $review = $this->make_review($product_id);
        ReviewReply::create(['review_id' => $review->id, 'content' => 'Visible while approved']);
        $this->assertCount(1, $this->public_list($product_id)['reviews']['results'][0]['replies']);

        foreach ([ReviewStatus::PENDING, ReviewStatus::SPAM] as $status) {
            Review::where('id', $review->id)->update(['status' => $status]);

            $json = wp_json_encode($this->public_list($product_id));
            $this->assertSame([], $this->public_list($product_id)['reviews']['results']);
            $this->assertStringNotContainsString('Visible while approved', $json);
        }
    }

    /**
     * The replies of a whole page load with one query.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_replies_of_a_page_load_with_one_query(): void
    {
        global $wpdb;

        $product_id = $this->published_product();
        for ($index = 0; $index < 6; $index++) {
            $review = $this->make_review($product_id);
            ReviewReply::create(['review_id' => $review->id, 'content' => 'Answer ' . $index]);
        }

        $count = 0;
        $table = $wpdb->prefix . 'kirki_ecommerce_review_replies';
        $listener = function ($query) use (&$count, $table) {
            if (stripos(ltrim($query), 'SELECT') === 0 && strpos($query, $table) !== false) {
                $count++;
            }

            return $query;
        };

        add_filter('query', $listener);
        $data = $this->public_list($product_id);
        remove_filter('query', $listener);

        $this->assertCount(6, $data['reviews']['results']);
        $this->assertSame(1, $count);
    }

    /**
     * Deleting a review deletes its replies, and deleting the administrator keeps the reply.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_replies_follow_the_review_and_the_admin(): void
    {
        $product_id = $this->published_product();
        $review = $this->make_review($product_id);
        $admin_id = $this->create_shopper(['role' => 'administrator']);
        $reply = ReviewReply::create(['review_id' => $review->id, 'user_id' => $admin_id, 'content' => 'Written by a former admin']);

        wp_delete_user($admin_id);

        $kept = ReviewReply::find($reply->id);
        $this->assertNotNull($kept);
        $this->assertEmpty($kept->user_id);
        $replies = $this->public_list($product_id)['reviews']['results'][0]['replies'];
        $this->assertSame(['Written by a former admin'], array_column($replies, 'content'));

        $this->assert_api_success($this->request('POST', 'reviews/bulk', ['action' => 'delete', 'ids' => [$review->id]]));
        $this->assertSame(0, ReviewReply::where('review_id', $review->id)->count());
    }

    /**
     * Log in a new shopper and give them an approved review of a new product.
     *
     * @param array<string, mixed> $overrides Review fields.
     * @return Review
     * @since 1.1.0
     */
    protected function own_review(array $overrides = []): Review
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        wp_set_current_user($user_id);

        return $this->make_review($product_id, array_merge(['user_id' => $user_id, 'author_name' => 'Priya Shah'], $overrides));
    }

    /**
     * A customer adds, edits and deletes their own replies; the store reply stays and the hook fires.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_customer_adds_edits_and_deletes_own_reply(): void
    {
        $review = $this->own_review();
        $store = ReviewReply::create(['review_id' => $review->id, 'content' => 'Store answer']);

        $payload = $this->assert_api_success($this->request('POST', "account/reviews/{$review->id}/replies", ['content' => 'Thanks, it fits']), 201);
        $reply_id = $payload['data']['reply']['id'];
        $this->assertSame('customer', $payload['data']['reply']['author_type']);
        $this->assertSame('Priya Shah', $payload['data']['reply']['author_name']);
        $this->assertStringContainsString('Your reply', $payload['data']['html']);
        $this->assertStringContainsString('Thanks, it fits', $payload['data']['html']);
        $this->assertSame(ReviewReplyAuthor::CUSTOMER, ReviewReply::find($reply_id)->author_type);
        $this->assertSame(get_current_user_id(), (int) ReviewReply::find($reply_id)->user_id);
        $this->assertCount(1, $this->reply_hook_calls);

        $this->assert_api_success($this->request('POST', "account/reviews/{$review->id}/replies", ['content' => 'One more thing']), 201);
        $this->assertSame(3, ReviewReply::where('review_id', $review->id)->count());

        $payload = $this->assert_api_success($this->request('PUT', "account/reviews/{$review->id}/replies/{$reply_id}", ['content' => 'Edited']));
        $this->assertStringContainsString('Edited', $payload['data']['html']);
        $this->assertSame('Edited', ReviewReply::find($reply_id)->content);

        $this->assert_api_success($this->request('DELETE', "account/reviews/{$review->id}/replies/{$reply_id}"));
        $this->assertNull(ReviewReply::find($reply_id));
        $this->assertSame('Store answer', ReviewReply::find($store->id)->content);
    }

    /**
     * A customer reply needs the user's own published review, text and a login.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_customer_reply_is_refused_outside_their_own_published_review(): void
    {
        $other = $this->make_review($this->published_product());
        $review = $this->own_review(['status' => ReviewStatus::PENDING]);

        $this->assert_api_error($this->request('POST', "account/reviews/{$other->id}/replies", ['content' => 'Hi']), 404);
        $this->assert_api_error($this->request('POST', "account/reviews/{$review->id}/replies", ['content' => 'Hi']), 422);

        Review::where('id', $review->id)->update(['status' => ReviewStatus::APPROVED]);
        $this->assert_validation_error($this->request('POST', "account/reviews/{$review->id}/replies", ['content' => '   ']));

        $this->logout();
        $this->assert_api_error($this->request('POST', "account/reviews/{$review->id}/replies", ['content' => 'Hi']), 401);

        $this->assertSame(0, ReviewReply::count());
        $this->assertCount(0, $this->reply_hook_calls);
    }

    /**
     * A customer cannot change or delete a store reply, and an administrator cannot edit a customer reply but can delete it.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_each_author_keeps_to_its_own_replies(): void
    {
        $admin_id = get_current_user_id();
        $review = $this->own_review();
        $store = ReviewReply::create(['review_id' => $review->id, 'content' => 'Store answer']);
        $customer = ReviewReply::create(['review_id' => $review->id, 'author_type' => ReviewReplyAuthor::CUSTOMER, 'content' => 'Mine']);

        $this->assert_api_error($this->request('PUT', "account/reviews/{$review->id}/replies/{$store->id}", ['content' => 'Changed']), 404);
        $this->assert_api_error($this->request('DELETE', "account/reviews/{$review->id}/replies/{$store->id}"), 404);
        $this->assertSame('Store answer', ReviewReply::find($store->id)->content);

        wp_set_current_user($admin_id);
        $this->assert_api_error($this->request('PUT', "reviews/{$review->id}/replies/{$customer->id}", ['content' => 'Changed']), 404);
        $this->assertSame('Mine', ReviewReply::find($customer->id)->content);

        $this->assert_api_success($this->request('DELETE', "reviews/{$review->id}/replies/{$customer->id}"));
        $this->assertNull(ReviewReply::find($customer->id));
    }
}
