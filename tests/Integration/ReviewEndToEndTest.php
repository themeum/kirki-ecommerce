<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class ReviewEndToEndTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Read the public review list of a product as the current user.
     *
     * @param int $product_id Product ID.
     * @return array<string, mixed> The `data` part of the response.
     * @since 1.0.4
     */
    protected function public_list(int $product_id): array
    {
        return $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews"))['data'];
    }

    /**
     * Read the eligibility answer for a product as the current user.
     *
     * @param int $product_id Product ID.
     * @return array<string, mixed> The `data` part of the response.
     * @since 1.0.4
     */
    protected function eligibility(int $product_id): array
    {
        return $this->assert_api_success($this->request('GET', "products/{$product_id}/reviews/eligibility"))['data'];
    }

    /**
     * Run the whole review flow through the API and check every status code and number.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_full_review_flow(): void
    {
        // 1. The administrator turns reviews on with the strict defaults.
        $this->has_saved_review_settings = true;
        $this->assert_api_success($this->request('PUT', 'settings', [
            'key' => OptionKeys::PRODUCT_SETTINGS,
            'data' => [
                'weight_unit' => 'kg',
                'dimension_unit' => 'cm',
                'is_enabled_reviews' => true,
                'is_enabled_star_ratings' => true,
                'low_stock_threshold' => 0,
                'review_permission' => 'verified_buyers',
                'review_moderation' => 'manual',
            ],
        ]));
        Settings::update('general.store_name', 'Acme');

        // 2. A product, and a customer whose order was delivered.
        $product_id = (int) $this->create_product(['status' => ProductStatus::PUBLISHED])['id'];
        $buyer = $this->create_shopper();
        $outsider = $this->create_shopper();
        $order = $this->create_order_for_user($buyer, [$product_id]);

        // 3. A guest and a customer without a purchase cannot review.
        $this->logout();
        $this->assertSame('login_required', $this->eligibility($product_id)['reason']);
        $guest_body = ['rating' => 5, 'author_name' => 'Guest', 'author_email' => 'guest@example.com'];
        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", $guest_body), 401);

        wp_set_current_user($outsider);
        $this->assertSame('purchase_required', $this->eligibility($product_id)['reason']);
        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", ['rating' => 5]), 403);

        // 4. The buyer is eligible, verified, and sees the item waiting.
        wp_set_current_user($buyer);
        $answer = $this->eligibility($product_id);
        $this->assertTrue($answer['can_review']);
        $this->assertTrue($answer['would_be_verified']);
        $this->assertFalse($answer['requires_guest_fields']);
        $waiting = $this->assert_api_success($this->request('GET', 'account/reviewable-items'))['data'];
        $this->assertCount(1, $waiting);
        $this->assertEquals($order->id, $waiting[0]['order_id']);

        // 5. The buyer submits; manual moderation holds the review.
        $created = $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", [
            'rating' => 2,
            'title' => 'Not what I hoped',
            'content' => 'The product arrived but it did not match the photos.',
        ]), 201);
        $review_id = (int) $created['data']['id'];
        $this->assertSame('pending', $created['data']['status']);
        $this->assertTrue($created['data']['is_verified']);
        $this->assertStringContainsString('waiting for approval', $created['message']);

        $public = $this->public_list($product_id);
        $this->assertSame([], $public['reviews']['results']);
        $this->assertSame(0, $public['summary']['count']);

        // 6. The administrator sees it waiting, and approves it.
        $this->login_as_admin();
        $summary = $this->assert_api_success($this->request('GET', 'reviews/summary'))['data'];
        $this->assertSame(1, $summary['pending_count']);
        $this->assertSame(0, $summary['count']);
        $this->assertSame(['all' => 1, 'pending' => 1, 'approved' => 0, 'spam' => 0, 'hidden' => 0], array_map('intval', $this->assert_api_success($this->request('GET', 'reviews'))['data']['counts']));

        $this->assert_api_success($this->request('PATCH', "reviews/{$review_id}/status", ['status' => 'approved']));

        // 7. The review is public and counted, and the shop card shows it.
        $public = $this->public_list($product_id);
        $this->assertCount(1, $public['reviews']['results']);
        $this->assertSame(1, $public['summary']['count']);
        $this->assertEquals(2.0, $public['summary']['average']);
        $this->assertEquals([5 => 0, 4 => 0, 3 => 0, 2 => 1, 1 => 0], array_map('intval', $public['summary']['breakdown']));
        $this->assertSame(1, $public['summary']['verified_count']);
        $this->assertArrayNotHasKey('author_email', $public['reviews']['results'][0]);
        $card = array_column($this->assert_api_success($this->request('GET', 'shop/products'))['data']['items'], null, 'product_id')[$product_id];
        $this->assertSame(1, $card['review_count']);
        $this->assertEquals(2.0, $card['rating_average']);

        // 8. The 2-star review needs a reply until the administrator answers.
        $summary = $this->assert_api_success($this->request('GET', 'reviews/summary'))['data'];
        $this->assertSame(0, $summary['pending_count']);
        $this->assertSame(1, $summary['needs_reply_count']);

        $this->assert_api_success($this->request('POST', "reviews/{$review_id}/replies", ['content' => 'We are sorry. Please contact us.']), 201);
        $this->assertSame(0, $this->assert_api_success($this->request('GET', 'reviews/summary'))['data']['needs_reply_count']);
        $replies = $this->public_list($product_id)['reviews']['results'][0]['replies'];
        $this->assertSame('Acme', $replies[0]['author_name']);

        // 9. The buyer cannot review again, and edits the review; it goes back to pending.
        wp_set_current_user($buyer);
        $this->assertSame('already_reviewed', $this->eligibility($product_id)['reason']);
        $this->assertEquals($review_id, $this->eligibility($product_id)['own_review']['id']);
        $this->assert_api_error($this->request('POST', "products/{$product_id}/reviews", ['rating' => 5]), 409);
        $this->assertCount(0, $this->assert_api_success($this->request('GET', 'account/reviewable-items'))['data']);

        $edited = $this->assert_api_success($this->request('PUT', "account/reviews/{$review_id}", ['rating' => 5, 'title' => 'Better now']));
        $this->assertSame('pending', $edited['data']['status']);
        $this->assertSame([], $this->public_list($product_id)['reviews']['results']);

        // 10. Approved again, the new rating is counted and the reply is still there.
        $this->login_as_admin();
        $this->assert_api_success($this->request('PATCH', "reviews/{$review_id}/status", ['status' => 'approved']));
        $public = $this->public_list($product_id);
        $this->assertEquals(5.0, $public['summary']['average']);
        $this->assertCount(1, $public['reviews']['results'][0]['replies']);

        // 11. The buyer deletes the review; the reply goes with it and the buyer may review again.
        wp_set_current_user($buyer);
        $this->assert_api_success($this->request('DELETE', "account/reviews/{$review_id}"));
        $this->assertNull(Review::find($review_id));
        $this->assertSame(0, ReviewReply::where('review_id', $review_id)->count());
        $this->assertSame(0, $this->public_list($product_id)['summary']['count']);
        $this->assertTrue($this->eligibility($product_id)['can_review']);
        $this->assertCount(1, $this->assert_api_success($this->request('GET', 'account/reviewable-items'))['data']);
        $this->assert_api_success($this->request('POST', "products/{$product_id}/reviews", ['rating' => 4]), 201);
    }
}
