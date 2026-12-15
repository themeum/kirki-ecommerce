<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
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
     * Write the reply of a review through the admin route.
     *
     * @param int                  $review_id Review ID.
     * @param array<string, mixed> $body      Request body.
     * @return mixed The response.
     * @since 1.1.0
     */
    protected function put_reply(int $review_id, array $body)
    {
        return $this->request('PUT', "reviews/{$review_id}/reply", $body);
    }

    /**
     * An administrator adds the reply with 201, and the hook fires once with the reply and the review.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_admin_adds_a_reply(): void
    {
        $review = $this->make_review($this->published_product());

        $payload = $this->assert_api_success($this->put_reply($review->id, ['content' => 'Thank you for the review.']), 201);

        $this->assertSame('Thank you for the review.', $payload['data']['content']);
        $this->assertEquals(get_current_user_id(), $payload['data']['user_id']);
        $this->assertSame(1, ReviewReply::where('review_id', $review->id)->count());
        $this->assertCount(1, $this->reply_hook_calls);
        $this->assertSame((int) $payload['data']['id'], (int) $this->reply_hook_calls[0][0]->id);
        $this->assertSame((int) $review->id, (int) $this->reply_hook_calls[0][1]->id);
    }

    /**
     * Writing the reply again replaces its text with 200; the review keeps one reply and the hook does not fire again.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_writing_again_updates_the_one_reply(): void
    {
        $review = $this->make_review($this->published_product());

        $first = $this->assert_api_success($this->put_reply($review->id, ['content' => 'First']), 201);
        $second = $this->assert_api_success($this->put_reply($review->id, ['content' => 'Edited']), 200);

        $this->assertSame($first['data']['id'], $second['data']['id']);
        $this->assertSame('Edited', $second['data']['content']);
        $this->assertSame(1, ReviewReply::where('review_id', $review->id)->count());
        $this->assertCount(1, $this->reply_hook_calls);
    }

    /**
     * Old data with two replies: the write changes the oldest reply only.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_write_changes_the_oldest_reply_of_old_data(): void
    {
        $review = $this->make_review($this->published_product());
        $oldest = ReviewReply::create(['review_id' => $review->id, 'content' => 'Oldest']);
        $newer = ReviewReply::create(['review_id' => $review->id, 'content' => 'Newer']);

        $this->assert_api_success($this->put_reply($review->id, ['content' => 'Edited']), 200);

        $this->assertSame('Edited', ReviewReply::find($oldest->id)->content);
        $this->assertSame('Newer', ReviewReply::find($newer->id)->content);
    }

    /**
     * Empty, blank, too long and missing text answer 422 and store nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_invalid_reply_text_answers_422(): void
    {
        $review = $this->make_review($this->published_product());

        foreach ([['content' => ''], ['content' => '   '], ['content' => str_repeat('a', 1501)], []] as $body) {
            $this->assert_validation_error($this->put_reply($review->id, $body));
        }

        $this->assert_api_success($this->put_reply($review->id, ['content' => str_repeat('a', 1500)]), 201);
        $this->assertSame(1, ReviewReply::where('review_id', $review->id)->count());
        $this->assertCount(1, $this->reply_hook_calls);
    }

    /**
     * A reply to a review that does not exist answers 404.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reply_to_a_missing_review_answers_404(): void
    {
        $this->assert_api_error($this->put_reply(99999999, ['content' => 'Hello']), 404);
        $this->assert_api_error($this->request('DELETE', 'reviews/99999999/reply'), 404);
        $this->assertCount(0, $this->reply_hook_calls);
    }

    /**
     * The reply routes answer 401 to a guest and 403 to a customer, and change nothing.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_reply_routes_are_for_administrators_only(): void
    {
        $review = $this->make_review($this->published_product());
        $reply = ReviewReply::create(['review_id' => $review->id, 'content' => 'Original']);
        $routes = [
            ['PUT', "reviews/{$review->id}/reply"],
            ['DELETE', "reviews/{$review->id}/reply"],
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
     * Deleting the reply removes it, and deleting again answers 404.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_delete_the_reply(): void
    {
        $review = $this->make_review($this->published_product());
        $this->assert_api_success($this->put_reply($review->id, ['content' => 'Soon gone']), 201);

        $this->assert_api_success($this->request('DELETE', "reviews/{$review->id}/reply"));
        $this->assertSame(0, ReviewReply::where('review_id', $review->id)->count());

        $this->assert_api_error($this->request('DELETE', "reviews/{$review->id}/reply"), 404);
    }

    /**
     * The old reply routes with a reply ID are not served any more.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_removed_reply_routes(): void
    {
        $review = $this->make_review($this->published_product());
        $reply = ReviewReply::create(['review_id' => $review->id, 'content' => 'Original']);

        $this->assert_api_error($this->request('POST', "reviews/{$review->id}/replies", ['content' => 'New']), 404);
        $this->assert_api_error($this->request('PUT', "reviews/{$review->id}/replies/{$reply->id}", ['content' => 'New']), 404);
        $this->assert_api_error($this->request('DELETE', "reviews/{$review->id}/replies/{$reply->id}"), 404);
        $this->assertSame('Original', ReviewReply::find($reply->id)->content);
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

        $this->assert_api_success($this->put_reply($review->id, ['content' => 'First answer']), 201);
        ReviewReply::create(['review_id' => $review->id, 'user_id' => $admin_id, 'content' => 'Second answer']);

        $response = $this->request('GET', "products/{$product_id}/reviews");
        $json = wp_json_encode($response->get_data());
        $replies = $this->public_list($product_id)['reviews']['results'][0]['replies'];

        $this->assertSame(['First answer', 'Second answer'], array_column($replies, 'content'));
        $this->assertSame(['Acme', 'Acme'], array_column($replies, 'author_name'));
        $this->assertStringNotContainsString('Secret Admin', $json);
        $this->assertStringNotContainsString('secret-admin@example.com', $json);
        $this->assertSame(['id', 'content', 'author_name', 'created_at'], array_keys($replies[0]));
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
}
