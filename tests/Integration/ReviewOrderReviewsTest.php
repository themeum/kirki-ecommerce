<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Actions\Review\CreateOrderReviewsAction;
use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

use function Kirki\Ecommerce\Framework\app;

/**
 * Tests for reviewing several items of one order.
 *
 * The action opens a real database transaction, which commits the test's own transaction, so these tests
 * live in their own class and do not share rows with the count-based review tests.
 */
class ReviewOrderReviewsTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Created-hook calls recorded for the current test.
     *
     * @var array<int, array>
     * @since 1.0.4
     */
    protected $created_calls = [];

    /**
     * Turn reviews on and listen to the created hook.
     *
     * @return void
     * @since 1.0.4
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->created_calls = [];
        add_action(DevHookNames::REVIEW_CREATED, function (...$args) {
            $this->created_calls[] = $args;
        }, 10, 2);

        $this->configure_reviews(['review_permission' => 'verified_buyers', 'review_moderation' => 'auto']);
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
     * Build an entry of the bulk request.
     *
     * @param int                  $product_id Product ID.
     * @param array<string, mixed> $overrides  Values to change.
     * @return CreateReviewDTO
     * @since 1.0.4
     */
    protected function entry(int $product_id, array $overrides = []): CreateReviewDTO
    {
        return CreateReviewDTO::from_array(array_merge([
            'product_id' => $product_id,
            'rating' => 5,
            'title' => 'Great',
            'content' => 'Works exactly as described and arrived quickly.',
        ], $overrides));
    }

    /**
     * Two delivered items are reviewed, each linked to its own order item and verified.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_two_items_are_reviewed_and_verified(): void
    {
        [$a, $b] = [$this->published_product(), $this->published_product()];
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$a, $b]);

        $reviews = app(CreateOrderReviewsAction::class)->execute($user_id, $order->id, [$this->entry($a), $this->entry($b, ['rating' => 4])]);

        $this->assertCount(2, $reviews);
        $this->assertSame((int) $this->order_item_of($order, $a)->id, $reviews[0]->order_item_id);
        $this->assertSame((int) $this->order_item_of($order, $b)->id, $reviews[1]->order_item_id);
        $this->assertTrue($reviews[0]->is_verified);
        $this->assertTrue($reviews[1]->is_verified);
        $this->assertCount(2, $this->created_calls);
        $this->assertSame(2, Review::where('user_id', $user_id)->count());
    }

    /**
     * A delivered order verifies the review, even when its payment was refunded.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_refunded_delivered_order_still_verifies(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$product_id], ['payment_status' => PaymentStatus::REFUNDED]);

        $reviews = app(CreateOrderReviewsAction::class)->execute($user_id, $order->id, [$this->entry($product_id)]);

        $this->assertTrue($reviews[0]->is_verified);
        $this->assertSame((int) $this->order_item_of($order, $product_id)->id, $reviews[0]->order_item_id);
    }

    /**
     * An entry whose product is not in the order stops the whole request and stores nothing.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_product_not_in_the_order_stores_nothing(): void
    {
        [$a, $outside] = [$this->published_product(), $this->published_product()];
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$a]);

        try {
            app(CreateOrderReviewsAction::class)->execute($user_id, $order->id, [$this->entry($a), $this->entry($outside)]);
            $this->fail('The request must be refused.');
        } catch (NotFoundException $exception) {
            $this->assertSame(404, (int) $exception->getCode());
        }

        $this->assertSame(0, Review::where('user_id', $user_id)->count());
        $this->assertCount(0, $this->created_calls);
    }

    /**
     * An order of another customer answers 404.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_another_customers_order_answers_404(): void
    {
        $a = $this->published_product();
        $owner = $this->create_shopper();
        $order = $this->create_order_for_user($owner, [$a]);

        try {
            app(CreateOrderReviewsAction::class)->execute($this->create_shopper(), $order->id, [$this->entry($a)]);
            $this->fail('The request must be refused.');
        } catch (NotFoundException $exception) {
            $this->assertSame(404, (int) $exception->getCode());
        }

        $this->assertSame(0, Review::where('product_id', $a)->count());
    }

    /**
     * A product already reviewed refuses the whole request with 409.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_already_reviewed_product_stores_nothing(): void
    {
        [$a, $b] = [$this->published_product(), $this->published_product()];
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$a, $b]);
        $this->make_review($b, ['user_id' => $user_id]);

        try {
            app(CreateOrderReviewsAction::class)->execute($user_id, $order->id, [$this->entry($a), $this->entry($b)]);
            $this->fail('The request must be refused.');
        } catch (HttpException $exception) {
            $this->assertSame(409, (int) $exception->getCode());
        }

        $this->assertSame(0, Review::where(['product_id' => $a])->count());
    }

    /**
     * The same product twice in one request is refused with 409 and stores nothing.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_same_product_twice_stores_nothing(): void
    {
        $a = $this->published_product();
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$a]);

        try {
            app(CreateOrderReviewsAction::class)->execute($user_id, $order->id, [$this->entry($a), $this->entry($a, ['rating' => 1])]);
            $this->fail('The request must be refused.');
        } catch (HttpException $exception) {
            $this->assertSame(409, (int) $exception->getCode());
        }

        $this->assertSame(0, Review::where('product_id', $a)->count());
    }

    /**
     * A request with no entries answers 422.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_empty_request_answers_422(): void
    {
        $user_id = $this->create_shopper();
        $order = $this->create_order_for_user($user_id, [$this->published_product()]);

        try {
            app(CreateOrderReviewsAction::class)->execute($user_id, $order->id, []);
            $this->fail('The request must be refused.');
        } catch (HttpException $exception) {
            $this->assertSame(422, (int) $exception->getCode());
        }
    }
}
