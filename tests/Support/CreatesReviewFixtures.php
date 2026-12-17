<?php

namespace Kirki\Ecommerce\Tests\Support;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Customer;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Supports\Facades\Option;

/**
 * Test helpers that set up review settings, shoppers, delivered orders and review rows.
 */
trait CreatesReviewFixtures
{
    /**
     * Whether the test saved review settings that must be removed afterwards.
     *
     * @var bool
     * @since 1.1.0
     */
    protected $has_saved_review_settings = false;

    /**
     * Remove the product settings the test saved, so the next test class reads the defaults.
     *
     * The test database runs with autocommit off, and the framework's own transactions commit
     * everything the test wrote so far, the saved option included. A plain delete would be rolled
     * back by WordPress, so the test's uncommitted rows are rolled back first and the delete is
     * then committed on its own.
     *
     * @return void
     * @since 1.1.0
     */
    protected function tearDown(): void
    {
        if ($this->has_saved_review_settings) {
            global $wpdb;

            $wpdb->query('ROLLBACK');
            Option::delete(OptionKeys::PRODUCT_SETTINGS);
            $wpdb->query('COMMIT');
            wp_cache_flush();
            $this->has_saved_review_settings = false;
        }

        parent::tearDown();
    }

    /**
     * Turn reviews on and set the review settings.
     *
     * @param array<string, mixed> $overrides Product settings to change, such as `review_permission`.
     * @return void
     * @since 1.1.0
     */
    protected function configure_reviews(array $overrides = []): void
    {
        $this->has_saved_review_settings = true;

        foreach (array_merge([
            'is_enabled_reviews' => true,
            'review_permission' => 'logged_in',
            'review_moderation' => 'auto',
        ], $overrides) as $key => $value) {
            Settings::update('product.' . $key, $value);
        }
    }

    /**
     * Create a subscriber user.
     *
     * @param array<string, mixed> $overrides User fields.
     * @return int User ID.
     * @since 1.1.0
     */
    protected function create_shopper(array $overrides = []): int
    {
        return (int) static::factory()->user->create(array_merge(['role' => 'subscriber'], $overrides));
    }

    /**
     * Create the customer record that is linked to a user.
     *
     * @param int $user_id User ID.
     * @return Customer
     * @since 1.1.0
     */
    protected function create_customer_for_user(int $user_id): Customer
    {
        $existing = Customer::where('user_id', $user_id)->first();

        if ($existing) {
            return $existing;
        }

        $user = get_userdata($user_id);

        return Customer::create([
            'user_id' => $user_id,
            'first_name' => 'Shopper',
            'last_name' => (string) $user_id,
            'email' => $user->user_email,
        ]);
    }

    /**
     * Create an order of a user's customer with one item per product.
     *
     * @param int                  $user_id     User ID.
     * @param int[]                $product_ids Products to put in the order, one item each.
     * @param array<string, mixed> $overrides   Order fields.
     * @return Order
     * @since 1.1.0
     */
    protected function create_order_for_user(int $user_id, array $product_ids, array $overrides = []): Order
    {
        $customer = $this->create_customer_for_user($user_id);

        $order = Order::create(array_merge([
            'customer_id' => $customer->id,
            'order_number' => 'R-' . wp_generate_password(8, false),
            'currency_code' => 'USD',
            'base_currency_code' => 'USD',
            'payment_status' => PaymentStatus::PAID,
            'fulfillment_status' => FulfillmentStatus::DELIVERED,
            'delivered_at' => gmdate('Y-m-d H:i:s'),
        ], $overrides));

        foreach ($product_ids as $product_id) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product_id,
                'product_name' => 'Product ' . $product_id,
                'invoiced_price' => 1000,
                'base_price' => 1000,
                'quantity' => 1,
            ]);
        }

        return $order;
    }

    /**
     * Get the first order item of an order for a product.
     *
     * @param Order $order      The order.
     * @param int   $product_id Product ID.
     * @return OrderItem
     * @since 1.1.0
     */
    protected function order_item_of(Order $order, int $product_id): OrderItem
    {
        return OrderItem::where(['order_id' => $order->id, 'product_id' => $product_id])->first();
    }

    /**
     * Create a review row with sensible defaults.
     *
     * @param int                  $product_id Product ID.
     * @param array<string, mixed> $overrides  Column overrides; `created_at` is accepted too.
     * @return Review
     * @since 1.1.0
     */
    protected function make_review(int $product_id, array $overrides = []): Review
    {
        static $counter = 0;
        $counter++;

        $created_at = $overrides['created_at'] ?? null;
        unset($overrides['created_at']);

        $review = Review::create(array_merge([
            'product_id' => $product_id,
            'author_name' => 'Reviewer ' . $counter,
            'author_email' => 'reviewer' . $counter . '@example.com',
            'rating' => 5,
            'status' => ReviewStatus::APPROVED,
        ], $overrides));

        if ($created_at) {
            // The times are not fillable, so they are set with a query.
            Review::where('id', $review->id)->update(['created_at' => $created_at, 'updated_at' => $created_at]);
            $review = Review::find($review->id);
        }

        return $review;
    }
}
