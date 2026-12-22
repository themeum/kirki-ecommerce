<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Product;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

use function Kirki\Ecommerce\Framework\app;

/**
 * Each delivered order knows which of its products the customer can still review.
 */
class ReviewOrderStatesTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /** @var int[] */
    protected $product_ids = [];

    /** @var int */
    protected $user_id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configure_reviews(['review_permission' => 'verified_buyers']);

        foreach (range(1, 3) as $ignored) {
            $this->product_ids[] = (int) $this->create_product(['status' => ProductStatus::PUBLISHED])['id'];
        }

        $this->user_id = $this->create_shopper();
        wp_set_current_user($this->user_id);
    }

    protected function states(array $orders): array
    {
        $fresh = array_map(fn($order) => Order::find($order->id), $orders);

        return app(ReviewEligibilityService::class)->order_review_states($fresh, $this->user_id);
    }

    protected function count_queries(callable $callback): int
    {
        global $wpdb;

        $before = $wpdb->num_queries;
        $callback();

        return $wpdb->num_queries - $before;
    }

    public function test_none_some_and_all_reviewed(): void
    {
        $order = $this->create_order_for_user($this->user_id, $this->product_ids);

        $state = $this->states([$order])[$order->id];
        $this->assertSame(0, $state['reviewed_count']);
        $this->assertNull($state['rating']);
        $this->assertEqualsCanonicalizing($this->product_ids, array_column($state['products'], 'id'));
        $this->assertNotEmpty($state['products'][0]['title']);
        $this->assertNotEmpty($state['products'][0]['image']);

        $this->make_review($this->product_ids[0], ['user_id' => $this->user_id, 'status' => ReviewStatus::PENDING]);
        $state = $this->states([$order])[$order->id];
        $this->assertSame(1, $state['reviewed_count']);
        $this->assertCount(2, $state['products']);

        $this->make_review($this->product_ids[1], ['user_id' => $this->user_id, 'rating' => 4]);
        $this->make_review($this->product_ids[2], ['user_id' => $this->user_id, 'rating' => 4]);
        $state = $this->states([$order])[$order->id];
        $this->assertSame(3, $state['reviewed_count']);
        $this->assertSame(4.3, $state['rating']);
        $this->assertSame([], $state['products']);
    }

    public function test_each_product_carries_the_purchase_of_its_order(): void
    {
        $order = $this->create_order_for_user($this->user_id, [$this->product_ids[0], $this->product_ids[1]], ['delivered_at' => '2026-12-12 10:00:00']);
        $this->order_item_of($order, $this->product_ids[0])->update(['variant_name' => 'Blue · L']);

        $purchases = array_column($this->states([$order])[$order->id]['products'], 'purchase', 'id');
        $delivered_on = wp_date(get_option('date_format'), strtotime('2026-12-12 10:00:00 UTC'));

        $this->assertSame(['order_number' => $order->order_number, 'delivered_on' => $delivered_on, 'variant' => 'Blue · L'], $purchases[$this->product_ids[0]]);
        $this->assertNull($purchases[$this->product_ids[1]]['variant']);
    }

    public function test_product_page_window_has_a_purchase_only_for_a_buyer(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $section = fn() => app(ReviewService::class)->storefront_section(Product::find($this->product_ids[0]), $this->user_id);

        $this->assertNull($section()['purchase']);

        $order = $this->create_order_for_user($this->user_id, [$this->product_ids[0]]);
        $this->assertSame($order->order_number, $section()['purchase']['order_number']);
    }

    public function test_repeat_order_lists_the_reviews_older_than_its_delivery(): void
    {
        $at = fn($days) => gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        $first = $this->create_order_for_user($this->user_id, [$this->product_ids[0]], ['delivered_at' => $at(30)]);
        $repeat = $this->create_order_for_user($this->user_id, [$this->product_ids[0], $this->product_ids[1]], ['delivered_at' => $at(5)]);
        $old = $this->make_review($this->product_ids[0], ['user_id' => $this->user_id, 'title' => 'Old review', 'created_at' => $at(20)]);
        $this->make_review($this->product_ids[1], ['user_id' => $this->user_id, 'created_at' => $at(2)]);

        $states = $this->states([$first, $repeat]);
        $this->assertSame([], $states[$first->id]['updatable_products']);
        $this->assertSame([$this->product_ids[0]], array_column($states[$repeat->id]['updatable_products'], 'id'));
        $this->assertSame(
            ['id' => (int) $old->id, 'rating' => 5, 'title' => 'Old review'],
            array_diff_key($states[$repeat->id]['updatable_products'][0]['review'], ['content' => 0])
        );

        Review::where('id', $old->id)->update(['updated_at' => $at(1)]);
        $this->assertSame([], $this->states([$repeat])[$repeat->id]['updatable_products']);
    }

    public function test_a_product_counts_once_and_unavailable_products_do_not_count(): void
    {
        $this->login_as_admin();
        $draft_id = (int) $this->create_product(['status' => ProductStatus::DRAFT])['id'];
        wp_set_current_user($this->user_id);

        $order = $this->create_order_for_user($this->user_id, [$this->product_ids[0], $this->product_ids[0], $draft_id, $this->product_ids[1]]);
        $this->order_item_of($order, $this->product_ids[1])->update(['product_id' => null]);
        $only_draft = $this->create_order_for_user($this->user_id, [$draft_id]);
        $states = $this->states([$order, $only_draft]);

        $this->assertSame([$this->product_ids[0]], array_column($states[$order->id]['products'], 'id'));
        $this->assertArrayNotHasKey($only_draft->id, $states);
    }

    public function test_no_state_for_undelivered_orders_guests_and_reviews_off(): void
    {
        $shipped = $this->create_order_for_user($this->user_id, $this->product_ids, ['fulfillment_status' => FulfillmentStatus::SHIPPED]);
        $delivered = $this->create_order_for_user($this->user_id, $this->product_ids);

        $this->assertSame([$delivered->id], array_keys($this->states([$shipped, $delivered])));
        $this->assertSame([], app(ReviewEligibilityService::class)->order_review_states([$delivered], 0));

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertSame([], $this->states([$delivered]));
    }

    public function test_account_orders_carry_the_state_with_a_fixed_number_of_queries(): void
    {
        $this->create_order_for_user($this->user_id, $this->product_ids);
        $read = fn() => $this->assert_api_success($this->request('GET', 'account/orders'))['data']['results'];

        $read();
        $one = $this->count_queries($read);

        foreach (range(1, 6) as $ignored) {
            $this->create_order_for_user($this->user_id, $this->product_ids);
        }

        $many = $this->count_queries(function () use ($read) {
            $orders = $read();
            $this->assertCount(7, $orders);
            $this->assertCount(3, $orders[0]['review']['products']);
        });

        $this->assertSame($one, $many);
    }
}
