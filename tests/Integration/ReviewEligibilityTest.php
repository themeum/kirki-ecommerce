<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewIneligibleReason;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

use function Kirki\Ecommerce\Framework\app;

class ReviewEligibilityTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Get the service under test.
     *
     * @return ReviewEligibilityService
     * @since 1.0.4
     */
    protected function service(): ReviewEligibilityService
    {
        return app(ReviewEligibilityService::class);
    }

    /**
     * Create a published product and return its ID.
     *
     * @return int
     * @since 1.0.4
     */
    protected function published_product(): int
    {
        return (int) $this->create_product(['status' => ProductStatus::PUBLISHED])['id'];
    }

    /**
     * Reviews turned off give the disabled reason.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_disabled_when_reviews_are_off(): void
    {
        $this->configure_reviews(['is_enabled_reviews' => false]);

        $result = $this->service()->check($this->published_product(), 0);

        $this->assertFalse($result->can_review);
        $this->assertSame(ReviewIneligibleReason::DISABLED, $result->reason);
    }

    /**
     * A draft product gives the product unavailable reason.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_product_unavailable_for_a_draft_or_missing_product(): void
    {
        $this->configure_reviews();
        $draft = (int) $this->create_product(['status' => ProductStatus::DRAFT])['id'];

        $this->assertSame(ReviewIneligibleReason::PRODUCT_UNAVAILABLE, $this->service()->check($draft, 0)->reason);
        $this->assertSame(ReviewIneligibleReason::PRODUCT_UNAVAILABLE, $this->service()->check(999999, 0)->reason);
    }

    /**
     * A guest needs a login when the permission is logged in.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_guest_needs_login_when_permission_is_logged_in(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);

        $result = $this->service()->check($this->published_product(), 0);

        $this->assertFalse($result->can_review);
        $this->assertSame(ReviewIneligibleReason::LOGIN_REQUIRED, $result->reason);
    }

    /**
     * A guest needs a login when the permission is verified buyers.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_guest_needs_login_when_permission_is_verified_buyers(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);

        $this->assertSame(ReviewIneligibleReason::LOGIN_REQUIRED, $this->service()->check($this->published_product(), 0)->reason);
    }

    /**
     * A guest can review when anyone may, and must send name and email.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_guest_can_review_when_anyone_may(): void
    {
        $this->configure_reviews(['review_permission' => 'anyone']);

        $result = $this->service()->check($this->published_product(), 0);

        $this->assertTrue($result->can_review);
        $this->assertNull($result->reason);
        $this->assertTrue($result->requires_guest_fields);
        $this->assertFalse($result->would_be_verified);
    }

    /**
     * A logged-in user can review under the logged in permission and needs no guest fields.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_logged_in_user_can_review_when_login_is_enough(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);

        $result = $this->service()->check($this->published_product(), $this->create_shopper());

        $this->assertTrue($result->can_review);
        $this->assertFalse($result->requires_guest_fields);
        $this->assertFalse($result->would_be_verified);
    }

    /**
     * A user with no purchase gets the purchase required reason.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_user_without_a_purchase_is_refused_under_verified_buyers(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);

        $result = $this->service()->check($this->published_product(), $this->create_shopper());

        $this->assertFalse($result->can_review);
        $this->assertSame(ReviewIneligibleReason::PURCHASE_REQUIRED, $result->reason);
    }

    /**
     * A user with a delivered order can review and would be verified.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_user_with_a_delivered_order_is_a_verified_buyer(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$product_id]);

        $result = $this->service()->check($product_id, $user_id);

        $this->assertTrue($result->can_review);
        $this->assertTrue($result->would_be_verified);
        $this->assertSame((int) $this->order_item_of($order, $product_id)->id, $result->order_item_id);
    }

    /**
     * A shipped but not delivered order does not make a verified buyer.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_shipped_order_is_not_enough(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$product_id], ['fulfillment_status' => FulfillmentStatus::SHIPPED, 'delivered_at' => null]);

        $this->assertSame(ReviewIneligibleReason::PURCHASE_REQUIRED, $this->service()->check($product_id, $user_id)->reason);
    }

    /**
     * A delivered order makes a verified buyer, even when its payment failed or was refunded.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_payment_status_does_not_matter_after_delivery(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$product_id], ['payment_status' => PaymentStatus::REFUNDED]);

        $this->assertNotNull($this->service()->find_verified_order_item($product_id, $user_id));
        $this->assertTrue($this->service()->check($product_id, $user_id)->can_review);
    }

    /**
     * A delivered order for another product does not count.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_order_for_another_product_does_not_count(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $bought = $this->published_product();
        $other = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$bought]);

        $this->assertSame(ReviewIneligibleReason::PURCHASE_REQUIRED, $this->service()->check($other, $user_id)->reason);
    }

    /**
     * The most recently delivered item is the one a review is verified against.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_most_recent_delivery_wins(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$product_id], ['delivered_at' => '2026-01-01 10:00:00']);
        $newer = $this->create_order_for_user($user_id, [$product_id], ['delivered_at' => '2026-03-01 10:00:00']);

        $item = $this->service()->find_verified_order_item($product_id, $user_id);

        $this->assertSame((int) $this->order_item_of($newer, $product_id)->id, (int) $item->id);
    }

    /**
     * Another user's order does not count for this user.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_another_users_order_does_not_count(): void
    {
        $product_id = $this->published_product();
        $buyer = $this->create_shopper();
        $this->create_order_for_user($buyer, [$product_id]);

        $this->assertNull($this->service()->find_verified_order_item($product_id, $this->create_shopper()));
    }

    /**
     * A guest order merged into the account counts for the user.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_merged_guest_order_counts_for_the_user(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $email = get_userdata($user_id)->user_email;

        $order = Order::create([
            'customer_id' => null,
            'customer_email' => $email,
            'order_number' => 'G-1',
            'currency_code' => 'USD',
            'base_currency_code' => 'USD',
            'payment_status' => PaymentStatus::PAID,
            'fulfillment_status' => FulfillmentStatus::DELIVERED,
            'delivered_at' => gmdate('Y-m-d H:i:s'),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product_id,
            'product_name' => 'Guest product',
            'invoiced_price' => 1000,
            'base_price' => 1000,
            'quantity' => 1,
        ]);

        $this->assertNull($this->service()->find_verified_order_item($product_id, $user_id));

        app(OrderService::class)->merge_guest_orders($user_id);

        $this->assertNotNull($this->service()->find_verified_order_item($product_id, $user_id));
    }

    /**
     * A buyer gets the verified flag under a looser permission too.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_buyer_would_be_verified_under_a_looser_permission(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$product_id]);

        $this->assertTrue($this->service()->check($product_id, $user_id)->would_be_verified);
    }

    /**
     * A user who already reviewed gets the already reviewed reason and their review.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_user_who_already_reviewed_is_refused_with_their_review(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->make_review($product_id, ['user_id' => $user_id]);

        $result = $this->service()->check($product_id, $user_id);

        $this->assertFalse($result->can_review);
        $this->assertSame(ReviewIneligibleReason::ALREADY_REVIEWED, $result->reason);
        $this->assertSame((int) $review->id, (int) $result->own_review->id);
    }

    /**
     * A refused submit answers the status of its reason.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_assert_can_review_throws_the_status_of_the_reason(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();

        foreach ([
            [0, 401],
            [$this->create_shopper(), 403],
        ] as [$user_id, $status]) {
            try {
                $this->service()->assert_can_review($this->service()->check($product_id, $user_id));
                $this->fail('A refused visitor must stop.');
            } catch (HttpException $exception) {
                $this->assertSame($status, $exception->getCode());
            }
        }

        $this->assertSame(
            [401, 403, 404, 403, 409],
            [
                ReviewIneligibleReason::get_statuses()[ReviewIneligibleReason::LOGIN_REQUIRED],
                ReviewIneligibleReason::get_statuses()[ReviewIneligibleReason::PURCHASE_REQUIRED],
                ReviewIneligibleReason::get_statuses()[ReviewIneligibleReason::PRODUCT_UNAVAILABLE],
                ReviewIneligibleReason::get_statuses()[ReviewIneligibleReason::DISABLED],
                ReviewIneligibleReason::get_statuses()[ReviewIneligibleReason::ALREADY_REVIEWED],
            ]
        );
    }

    /**
     * An unknown stored permission falls back to the strictest rule.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_unknown_stored_permission_falls_back_to_verified_buyers(): void
    {
        $this->configure_reviews(['review_permission' => 'bogus']);

        $this->assertSame('verified_buyers', $this->service()->permission());
    }

    /**
     * Delivered unreviewed items show once per product, newest delivery first.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_reviewable_items_list_one_entry_per_product(): void
    {
        $this->configure_reviews();
        $a = $this->published_product();
        $b = $this->published_product();
        $user_id = $this->create_shopper();
        $old = $this->create_order_for_user($user_id, [$a], ['delivered_at' => '2026-01-01 10:00:00']);
        $new = $this->create_order_for_user($user_id, [$a, $b], ['delivered_at' => '2026-02-01 10:00:00']);

        $items = $this->service()->reviewable_items($user_id)->all();

        $this->assertCount(2, $items);
        $by_product = [];
        foreach ($items as $item) {
            $by_product[(int) $item['product']->id] = $item;
        }
        $this->assertSame((int) $new->id, $by_product[$a]['order_id']);
        $this->assertSame((int) $this->order_item_of($new, $a)->id, $by_product[$a]['order_item_id']);
        $this->assertNotSame((int) $old->id, $by_product[$a]['order_id']);
        $this->assertSame((int) $new->id, $by_product[$b]['order_id']);
    }

    /**
     * Reviewed, unpublished and undelivered products are left out of the list.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_reviewable_items_leave_out_reviewed_unpublished_and_undelivered(): void
    {
        $this->configure_reviews();
        $reviewed = $this->published_product();
        $draft = (int) $this->create_product(['status' => ProductStatus::DRAFT])['id'];
        $shipped = $this->published_product();
        $waiting = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$reviewed, $draft, $waiting]);
        $this->create_order_for_user($user_id, [$shipped], ['fulfillment_status' => FulfillmentStatus::SHIPPED]);
        $this->make_review($reviewed, ['user_id' => $user_id]);

        $items = $this->service()->reviewable_items($user_id)->all();

        $this->assertCount(1, $items);
        $this->assertSame($waiting, (int) $items[0]['product']->id);
    }

    /**
     * The list is empty when reviews are off or the user is a guest.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_reviewable_items_are_empty_when_reviews_are_off_or_for_a_guest(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$product_id]);

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertCount(0, $this->service()->reviewable_items($user_id)->all());

        $this->configure_reviews();
        $this->assertCount(0, $this->service()->reviewable_items(0)->all());
        $this->assertCount(1, $this->service()->reviewable_items($user_id)->all());
    }
}
