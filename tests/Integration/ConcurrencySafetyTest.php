<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Coupon\DiscountType;
use Kirki\Ecommerce\App\Constants\Coupon\EligibleItemType;
use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\OrderAction;
use Kirki\Ecommerce\App\Constants\Order\OrderActivityType;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Facades\Order as OrderFacade;
use Kirki\Ecommerce\App\Jobs\SendInventoryMailJob;
use Kirki\Ecommerce\App\Managers\OrderManager;
use Kirki\Ecommerce\App\Models\Coupon;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderActivity;
use Kirki\Ecommerce\App\Models\OrderCoupon;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Models\Variant;
use Kirki\Ecommerce\App\Services\AvailabilityService;
use Kirki\Ecommerce\App\Services\CouponService;
use Kirki\Ecommerce\App\Services\InventoryService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\OrderNumberGenerator;
use Kirki\Ecommerce\Framework\Supports\Facades\Date;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\Payments\Afterpay;
use Kirki\Ecommerce\Payments\Amazonpay;
use Kirki\Ecommerce\Payments\AmazonpayClient;
use Kirki\Ecommerce\Payments\AmazonpaySigner;
use Kirki\Ecommerce\Payments\Billplz;
use Kirki\Ecommerce\Payments\Braintree;
use Kirki\Ecommerce\Payments\BraintreeClient;
use Kirki\Ecommerce\Payments\Globalpayments;
use Kirki\Ecommerce\Payments\Mercadopago;
use Kirki\Ecommerce\Payments\MercadopagoClient;
use Kirki\Ecommerce\Payments\Paytabs;
use Kirki\Ecommerce\Payments\PaytabsClient;
use Kirki\Ecommerce\Payments\Revolut;
use Kirki\Ecommerce\Payments\RevolutClient;
use Kirki\Ecommerce\Payments\Splitit;
use Kirki\Ecommerce\Payments\SplititClient;
use Kirki\Ecommerce\Payments\SplititTransactionBuilder;
use Kirki\Ecommerce\Payments\Xendit;
use Kirki\Ecommerce\Payments\XenditClient;
use Kirki\Ecommerce\Payments\XenditTransactionBuilder;
use Kirki\Ecommerce\Payments\Bkash;
use Kirki\Ecommerce\Payments\BkashRejectedException;
use Kirki\Ecommerce\Payments\Clearpay;
use Kirki\Ecommerce\Payments\Omise;
use Kirki\Ecommerce\Payments\Sslcommerz;
use Kirki\Ecommerce\Payments\SslcommerzClient;
use Kirki\Ecommerce\Framework\Supports\Facades\Option;
use Kirki\Ecommerce\Framework\Wordpress\Models\Option as OptionModel;
use Kirki\Ecommerce\Framework\Supports\Facades\Queue;
use Kirki\Ecommerce\Framework\Queue\QueueManager;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\EnablesPaymentProviders;
use Kirki\Ecommerce\Tests\Support\Racing\RacingCouponService;
use Kirki\Ecommerce\Tests\Support\Racing\RacingOrderService;
use Kirki\Ecommerce\Tests\Support\Racing\StaleVariantService;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\SeedsTestShipping;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\with_prefix;

/**
 * Proves the guards that keep stock, coupons, refunds and order state correct when requests race.
 *
 * One PHP process has one database connection, so two requests cannot run at the
 * same instant here. Each test lets a competing change land after the operation
 * has read its data, which is the exact moment the old read-then-write code broke.
 *
 * @since 1.0.0
 */
class ConcurrencySafetyTest extends RestTestCase
{
    use CreatesTestProducts;
    use EnablesPaymentProviders;
    use SeedsTestShipping;

    /**
     * Variant id for the current test.
     *
     * @var int
     */
    protected $variant_id;

    /**
     * Seed an orderable product before each test.
     *
     * @return void
     * @since 1.0.0
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->enable_payment_provider();
        $this->seed_base_currency();
        $this->seed_shipping_settings();

        $this->variant_id = $this->default_variant_id($this->create_product());
        $this->queue = Queue::fake();
    }

    /**
     * Drop every container instance a test replaced.
     *
     * @return void
     * @since 1.0.0
     */
    protected function tearDown(): void
    {
        foreach ([OrderService::class, CouponService::class, OrderManager::class, QueueManager::class] as $abstract) {
            static::forget_singleton($abstract);
        }

        parent::tearDown();
    }

    /**
     * The fake queue recording dispatched jobs.
     *
     * @var \Kirki\Ecommerce\Framework\Queue\QueueFake
     */
    protected $queue;

    /**
     * Reserving stock another request already took fails and changes nothing.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_reserve_stock_fails_when_the_last_unit_was_taken_after_the_read(): void
    {
        $this->stock(1);
        $stale = Variant::find($this->variant_id);
        Variant::where('id', $this->variant_id)->update(['available_quantity' => 0]);

        try {
            $this->inventory_over($stale)->reserve_stock($this->variant_id, 1);
            $this->fail('Reserving taken stock must fail.');
        } catch (ValidationException $e) {
            $this->assertSame('Insufficient stock to reserve.', $e->getMessage());
        }

        $variant = Variant::find($this->variant_id);
        $this->assertSame(0, (int) $variant->available_quantity);
        $this->assertSame(0, (int) $variant->committed_quantity);
    }

    /**
     * Decreasing stock another request already took fails and changes nothing.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_decrement_stock_fails_when_the_last_unit_was_taken_after_the_read(): void
    {
        $this->stock(1);
        $stale = Variant::find($this->variant_id);
        Variant::where('id', $this->variant_id)->update(['available_quantity' => 0]);

        try {
            $this->inventory_over($stale)->decrement_stock($this->variant_id, 1);
            $this->fail('Decreasing taken stock must fail.');
        } catch (ValidationException $e) {
            $this->assertSame('Insufficient stock.', $e->getMessage());
        }

        $this->assertSame(0, (int) Variant::find($this->variant_id)->available_quantity);
    }

    /**
     * A back-order variant may go below zero.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_reserve_stock_allows_a_back_order_variant_to_go_negative(): void
    {
        $this->stock(1);
        Variant::where('id', $this->variant_id)->update(['allow_back_order' => true]);

        $this->assertTrue($this->inventory()->reserve_stock($this->variant_id, 3));

        $variant = Variant::find($this->variant_id);
        $this->assertSame(-2, (int) $variant->available_quantity);
        $this->assertSame(3, (int) $variant->committed_quantity);
    }

    /**
     * An untracked variant is never limited and never changed.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_reserve_stock_ignores_an_untracked_variant(): void
    {
        $this->stock(1);
        Variant::where('id', $this->variant_id)->update(['track_inventory' => false]);

        $this->assertTrue($this->inventory()->reserve_stock($this->variant_id, 5));

        $variant = Variant::find($this->variant_id);
        $this->assertSame(1, (int) $variant->available_quantity);
        $this->assertSame(0, (int) $variant->committed_quantity);
    }

    /**
     * Releasing stock never takes more than is committed now, even when the read was stale.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_release_reserved_stock_clamps_to_the_committed_quantity_now(): void
    {
        $this->stock(10);
        Variant::where('id', $this->variant_id)->update(['committed_quantity' => 3]);
        $stale = Variant::find($this->variant_id);
        Variant::where('id', $this->variant_id)->update(['available_quantity' => 12, 'committed_quantity' => 1]);

        $this->inventory_over($stale)->release_reserved_stock($this->variant_id, 3);

        $variant = Variant::find($this->variant_id);
        $this->assertSame(0, (int) $variant->committed_quantity);
        $this->assertSame(13, (int) $variant->available_quantity);
    }

    /**
     * Confirming stock never takes more than is committed now, even when the read was stale.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_confirm_reserved_stock_clamps_to_the_committed_quantity_now(): void
    {
        $this->stock(10);
        Variant::where('id', $this->variant_id)->update(['committed_quantity' => 3]);
        $stale = Variant::find($this->variant_id);
        Variant::where('id', $this->variant_id)->update(['committed_quantity' => 1]);

        $this->inventory_over($stale)->confirm_reserved_stock($this->variant_id, 3);

        $variant = Variant::find($this->variant_id);
        $this->assertSame(0, (int) $variant->committed_quantity);
        $this->assertSame(10, (int) $variant->available_quantity);
    }

    /**
     * A release asks for more than is committed and moves only what is committed.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_release_reserved_stock_moves_only_what_is_committed(): void
    {
        $this->stock(10);
        Variant::where('id', $this->variant_id)->update(['committed_quantity' => 3]);

        $this->inventory()->release_reserved_stock($this->variant_id, 5);

        $variant = Variant::find($this->variant_id);
        $this->assertSame(0, (int) $variant->committed_quantity);
        $this->assertSame(13, (int) $variant->available_quantity);
    }

    /**
     * Two releases for the same committed stock move it once, never below zero.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_releases_for_the_same_committed_stock_move_it_once(): void
    {
        $this->stock(10);
        Variant::where('id', $this->variant_id)->update(['committed_quantity' => 2]);

        $this->inventory()->release_reserved_stock($this->variant_id, 2);
        $this->inventory()->release_reserved_stock($this->variant_id, 2);

        $variant = Variant::find($this->variant_id);
        $this->assertSame(0, (int) $variant->committed_quantity);
        $this->assertSame(12, (int) $variant->available_quantity);
    }

    /**
     * A confirm asks for more than is committed and leaves available stock alone.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_confirm_reserved_stock_removes_only_what_is_committed(): void
    {
        $this->stock(10);
        Variant::where('id', $this->variant_id)->update(['committed_quantity' => 3]);

        $this->inventory()->confirm_reserved_stock($this->variant_id, 5);

        $variant = Variant::find($this->variant_id);
        $this->assertSame(0, (int) $variant->committed_quantity);
        $this->assertSame(10, (int) $variant->available_quantity);
    }

    /**
     * A reserve moves one quantity between both columns in a single step.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_reserve_stock_moves_the_quantity_from_available_to_committed(): void
    {
        $this->stock(5);

        $this->assertTrue($this->inventory()->reserve_stock($this->variant_id, 2));

        $variant = Variant::find($this->variant_id);
        $this->assertSame(3, (int) $variant->available_quantity);
        $this->assertSame(2, (int) $variant->committed_quantity);
    }

    /**
     * A losing reserve raises no low-stock or out-of-stock alert.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_failed_reserve_raises_no_stock_alert(): void
    {
        $this->stock(6);
        Variant::where('id', $this->variant_id)->update(['low_stock_threshold' => 5]);
        $stale = Variant::find($this->variant_id);
        Variant::where('id', $this->variant_id)->update(['available_quantity' => 0]);
        $this->queue->clear();

        try {
            $this->inventory_over($stale)->reserve_stock($this->variant_id, 6);
        } catch (ValidationException $e) {
            // Expected: the stock is gone.
        }

        $this->assertCount(0, $this->queue->pushed(SendInventoryMailJob::class));
    }

    /**
     * An order that loses the race for the last coupon use fails and leaves nothing behind.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_order_fails_when_another_order_takes_the_last_coupon_use(): void
    {
        $coupon = $this->create_limited_coupon(['has_usage_limit' => true, 'usage_limit' => 1]);
        $this->stock(10);

        $racing = new RacingCouponService();
        $racing->before_count = fn() => Coupon::where('id', $coupon->id)->update(['current_usage_count' => 1]);
        app()->instance(CouponService::class, $racing);

        $orders_before = Order::query()->count();
        $response = $this->request('POST', 'orders', $this->order_payload(['coupon_codes' => [$coupon->code]]));

        $this->assertGreaterThanOrEqual(400, $response->get_status());
        // The failed request rolls back, taking the simulated competitor's write with it.
        $this->assertLessThanOrEqual(1, (int) Coupon::find($coupon->id)->current_usage_count);
        $this->assertSame($orders_before, Order::query()->count());
        $this->assertSame(0, (int) Variant::find($this->variant_id)->committed_quantity);
    }

    /**
     * A coupon without a limit is counted for every order.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_coupon_without_a_limit_is_counted_for_every_order(): void
    {
        $coupon = $this->create_limited_coupon([]);

        $this->assert_api_success($this->request('POST', 'orders', $this->order_payload(['coupon_codes' => [$coupon->code]])), 201);
        $this->assert_api_success($this->request('POST', 'orders', $this->order_payload(['coupon_codes' => [$coupon->code]])), 201);

        $this->assertSame(2, (int) Coupon::find($coupon->id)->current_usage_count);
    }

    /**
     * Counting a coupon use stops at the usage limit.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_claim_usage_stops_at_the_usage_limit(): void
    {
        $coupon = $this->create_limited_coupon(['has_usage_limit' => true, 'usage_limit' => 2]);
        $service = new CouponService();

        $this->assertTrue($service->claim_usage($coupon->id));
        $this->assertTrue($service->claim_usage($coupon->id));
        $this->assertFalse($service->claim_usage($coupon->id));
        $this->assertSame(2, (int) Coupon::find($coupon->id)->current_usage_count);
    }

    /**
     * A coupon without a limit can always be counted.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_claim_usage_has_no_limit_for_an_unlimited_coupon(): void
    {
        $coupon = $this->create_limited_coupon([]);
        $service = new CouponService();

        $this->assertTrue($service->claim_usage($coupon->id));
        $this->assertTrue($service->claim_usage($coupon->id));
        $this->assertSame(2, (int) Coupon::find($coupon->id)->current_usage_count);
    }

    /**
     * Giving back a coupon use never takes the count below zero.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_release_usage_never_goes_below_zero(): void
    {
        $coupon = $this->create_limited_coupon(['current_usage_count' => 1]);
        $service = new CouponService();

        $this->assertTrue($service->release_usage($coupon->id));
        $this->assertFalse($service->release_usage($coupon->id));
        $this->assertSame(0, (int) Coupon::find($coupon->id)->current_usage_count);
    }

    /**
     * Two orders from one buyer cannot both pass a per-customer limit of one.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_order_fails_when_the_buyer_used_the_coupon_after_the_check(): void
    {
        $coupon = $this->create_limited_coupon(['has_customer_limit' => true, 'customer_limit' => 1]);
        $competing_order = $this->create_order();
        $orders_before = Order::query()->count();

        $racing = new RacingCouponService();
        $racing->before_count = fn() => OrderCoupon::create([
            'order_id' => $competing_order['id'],
            'coupon_id' => $coupon->id,
            'code' => $coupon->code,
            'title' => $coupon->title,
            'discount_type' => $coupon->discount_type,
        ]);
        app()->instance(CouponService::class, $racing);

        $response = $this->request('POST', 'orders', $this->order_payload(['coupon_codes' => [$coupon->code]]));

        $this->assertGreaterThanOrEqual(400, $response->get_status());
        $this->assertSame($orders_before, Order::query()->count());
    }

    /**
     * A second refund request cannot refund what a competing refund already covers.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_refund_fails_when_a_competing_refund_covers_the_amount_after_the_read(): void
    {
        $order = $this->create_order();
        $this->make_refundable($order['id']);
        $refundable = $this->refundable_minor($order['id']);

        $racing = new RacingOrderService();
        $racing->after_read = fn() => Refund::create([
            'order_id' => $order['id'],
            'status' => RefundStatus::PENDING,
            'invoiced_amount' => $refundable,
            'reason' => 'Competing request',
        ]);
        app()->instance(OrderService::class, $racing);

        $response = $this->request('POST', 'orders/' . $order['id'] . '/refunds', [
            'order_id' => $order['id'],
            'invoiced_amount' => $refundable / 100,
            'reason' => 'Customer request',
        ]);

        $error = $this->assert_api_error($response, 422);
        $this->assertSame('Refund amount exceeds refundable amount.', $error['message']);
    }

    /**
     * A bKash customer return and a scheduled check settle one payment once.
     *
     * The second request holds an order that it read before the first one committed, as
     * it would while it waited for the row lock.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_bkash_settlements_of_one_payment_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['paymentId' => 'TR001']));
        $stale = Order::find($id);
        $payment = [
            'trxId' => 'TRX123',
            'transactionStatus' => 'Completed',
            'amount' => number_format($stale->invoiced_total / 100, 2, '.', ''),
            'currency' => $stale->currency_code,
        ];
        $provider = $this->bkash_provider();

        $this->assertSame('paid', $provider->settle($id, $payment));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $payment));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('TRX123', Order::find($id)->payment_transaction_id);
        $this->assertSame('TR001', Order::find($id)->payment_metadata['gateway']['paymentId']);
        $this->assertSame(1, $this->payment_completed_count($id));

        $provider->reject($stale);

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
    }

    /**
     * Make a bKash provider that exposes its settlement and rejection paths.
     *
     * @return Bkash
     * @since 1.0.0
     */
    protected function bkash_provider()
    {
        foreach (['BkashConstant', 'BkashRejectedException', 'BkashUnknownResultException', 'BkashClient', 'BkashTransactionBuilder', 'BkashPaymentCheckJob', 'Bkash'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-bkash/src/' . $class . '.php';
        }

        return new class extends Bkash {
            public function settle(int $order_id, array $payment): string
            {
                return $this->apply_settlement($order_id, 'TR001', $payment);
            }

            public function reject(Order $order): string
            {
                return $this->fail_order($order, 'TR001', new BkashRejectedException('Insufficient Balance', '2023'));
            }
        };
    }

    /**
     * An SSLCommerz customer return and an IPN settle one payment once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_sslcommerz_settlements_of_one_payment_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['tran_id' => $id . '-9f3ac17e2b00']));
        $payment = $this->sslcommerz_payment($id, '0');
        $provider = $this->sslcommerz_provider();

        $this->assertSame('paid', $provider->settle($id, $payment));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $payment));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('BANK-1', Order::find($id)->payment_transaction_id);
        $this->assertSame($id . '-9f3ac17e2b00', Order::find($id)->payment_metadata['gateway']['tran_id']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * A risky SSLCommerz payment ends paid and on hold, from a pending and from a failed order.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_risky_sslcommerz_payment_ends_paid_and_on_hold(): void
    {
        $pending = $this->create_order()['id'];
        $failed = $this->create_order()['id'];
        OrderFacade::mark_payment_as_failed($failed);

        foreach ([$pending, $failed] as $id) {
            OrderFacade::set_payment_metadata($id, wp_json_encode(['tran_id' => $id . '-9f3ac17e2b00']));

            $this->assertSame('paid', $this->sslcommerz_provider()->settle($id, $this->sslcommerz_payment($id, '1')));
            $this->assertSame(OrderStatus::ON_HOLD_PAID, Order::find($id)->order_status);
            $this->assertSame('1', Order::find($id)->payment_metadata['gateway']['risk_level']);
        }
    }

    /**
     * An accepted SSLCommerz refund stays pending with its reference, and a check completes it.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_sslcommerz_refund_stays_pending_until_a_check_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        $order = Order::find($id);
        $order->payment_transaction_id = 'BANK-1';
        $amount = $this->refundable_minor($id);
        $provider = $this->sslcommerz_provider();

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::PENDING, $stored->status);
        $this->assertSame('REF-1', $stored->refund_id);

        $provider->run_refund_check($id, (int) $stored->id, 0);

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::COMPLETED, $stored->status);
        $this->assertSame('REF-1', $stored->refund_id);
    }

    /**
     * Make an SSLCommerz provider that exposes its settlement path.
     *
     * @return Sslcommerz
     * @since 1.0.0
     */
    protected function sslcommerz_provider()
    {
        foreach (['SslcommerzConstant', 'SslcommerzRejectedException', 'SslcommerzUnknownResultException', 'SslcommerzClient', 'SslcommerzTransactionBuilder', 'SslcommerzPaymentCheckJob', 'SslcommerzRefundCheckJob', 'Sslcommerz'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-sslcommerz/src/' . $class . '.php';
        }

        return new class extends Sslcommerz {
            public function settle(int $order_id, array $payment): string
            {
                return $this->apply_settlement($order_id, 'VAL-1', $payment);
            }

            protected function get_client(): SslcommerzClient
            {
                return new class('store', 'password', true) extends SslcommerzClient {
                    public function refund(array $payload): array
                    {
                        return ['status' => 'success', 'refund_ref_id' => 'REF-1'];
                    }

                    public function query_refund(string $refund_ref_id): array
                    {
                        return ['status' => 'refunded'];
                    }
                };
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void {}
        };
    }

    /**
     * Make an SSLCommerz validation response that matches an order.
     *
     * @param int    $order_id   Order ID.
     * @param string $risk_level The risk level.
     * @return array<string, string>
     * @since 1.0.0
     */
    protected function sslcommerz_payment(int $order_id, string $risk_level): array
    {
        $order = Order::find($order_id);

        return [
            'val_id' => 'VAL-1',
            'bank_tran_id' => 'BANK-1',
            'currency_amount' => number_format($order->invoiced_total / 100, 2, '.', ''),
            'currency_type' => $order->currency_code,
            'risk_level' => $risk_level,
            'risk_title' => 'Title',
        ];
    }

    /**
     * Two Global Payments confirmations of one captured transaction settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_globalpayments_settlements_of_one_payment_apply_once(): void
    {
        $id = $this->create_order()['id'];
        Order::where('id', $id)->update(['payment_provider' => 'global-payments']);
        OrderFacade::set_payment_metadata($id, wp_json_encode(['attempt' => $id . '-a1b2c3d4e5f6']));
        $order = Order::find($id);
        $transaction = ['id' => 'TRN_1', 'status' => 'CAPTURED', 'amount' => (string) (int) $order->invoiced_total, 'currency' => $order->currency_code];
        $provider = $this->globalpayments_provider();

        $this->assertSame('global-payments', $provider->id());
        $this->assertSame('paid', $provider->settle($id, 'TRN_1', $transaction));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, 'TRN_1', $transaction));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('TRN_1', Order::find($id)->payment_transaction_id);
        $this->assertSame($id . '-a1b2c3d4e5f6', Order::find($id)->payment_metadata['gateway']['attempt']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * Make a Global Payments provider that exposes its settlement path.
     *
     * @return Globalpayments
     * @since 1.0.0
     */
    protected function globalpayments_provider()
    {
        foreach (['GlobalpaymentsConstant', 'Globalpayments'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-global-payments/src/' . $class . '.php';
        }

        return new class extends Globalpayments {
            public function settle(int $order_id, string $transaction_id, array $transaction): string
            {
                return $this->apply_settlement($order_id, $transaction_id, $transaction);
            }
        };
    }

    /**
     * The real Amazon Pay provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_amazon_pay_provider_has_its_id(): void
    {
        $provider = $this->amazon_pay_provider();

        $this->assertSame('amazon-pay', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Two Amazon Pay confirmations of one captured charge settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_amazon_pay_settlements_of_one_charge_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['attempt' => 'ATTEMPT-1']));
        $charge = $this->amazon_pay_charge($id, null);
        $provider = $this->amazon_pay_provider();

        $this->assertSame('paid', $provider->settle($id, $charge));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $charge));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('C-1', Order::find($id)->payment_transaction_id);
        $this->assertSame('ATTEMPT-1', Order::find($id)->payment_metadata['gateway']['attempt']);
        $this->assertSame('C-1', Order::find($id)->payment_metadata['gateway']['chargeId']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * An Amazon Pay charge flagged as atypical ends paid and on hold, from a pending and from a failed order.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_atypical_amazon_pay_charge_ends_paid_and_on_hold(): void
    {
        $pending = $this->create_order()['id'];
        $failed = $this->create_order()['id'];
        OrderFacade::mark_payment_as_failed($failed);

        foreach ([$pending, $failed] as $id) {
            $this->assertSame('paid', $this->amazon_pay_provider()->settle($id, $this->amazon_pay_charge($id, 'StopShipmentAtypicalAuth')));
            $this->assertSame(OrderStatus::ON_HOLD_PAID, Order::find($id)->order_status);
        }
    }

    /**
     * An accepted Amazon Pay refund stays pending with its reference, and a check completes it.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_amazon_pay_refund_stays_pending_until_a_check_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        $order = Order::find($id);
        $order->payment_transaction_id = 'C-1';
        $amount = $this->refundable_minor($id);
        $provider = $this->amazon_pay_provider();

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::PENDING, $stored->status);
        $this->assertSame('R-1', $stored->refund_id);

        $provider->run_refund_check($id, (int) $stored->id, 0);

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::COMPLETED, $stored->status);
        $this->assertSame('R-1', $stored->refund_id);
    }

    /**
     * Make an Amazon Pay provider that exposes its settlement path and answers refunds itself.
     *
     * @return Amazonpay
     * @since 1.0.0
     */
    protected function amazon_pay_provider()
    {
        foreach (['AmazonpayConstant', 'AmazonpayRejectedException', 'AmazonpayUnknownResultException', 'AmazonpaySigner', 'AmazonpayClient', 'AmazonpayTransactionBuilder', 'AmazonpayNotificationVerifier', 'AmazonpayPaymentCheckJob', 'AmazonpayRefundCheckJob', 'Amazonpay'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-amazon-pay/src/' . $class . '.php';
        }

        return new class extends Amazonpay {
            public function settle(int $order_id, array $charge): string
            {
                return $this->apply_settlement($order_id, 'S-1', $charge);
            }

            protected function get_client(): AmazonpayClient
            {
                return new class(new AmazonpaySigner('PK', ''), 'us', true, 'PK') extends AmazonpayClient {
                    public function create_refund(array $payload, string $idempotency_key): array
                    {
                        return ['refundId' => 'R-1', 'statusDetails' => ['state' => 'RefundInitiated']];
                    }

                    public function get_refund(string $refund_id): array
                    {
                        return ['refundId' => $refund_id, 'statusDetails' => ['state' => 'Refunded']];
                    }
                };
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void {}
        };
    }

    /**
     * Make an Amazon Pay captured charge that matches an order.
     *
     * @param int         $order_id    Order ID.
     * @param string|null $reason_code The charge reason code.
     * @return array<string, mixed>
     * @since 1.0.0
     */
    protected function amazon_pay_charge(int $order_id, ?string $reason_code): array
    {
        $order = Order::find($order_id);

        return [
            'chargeId' => 'C-1',
            'chargePermissionId' => 'P-1',
            'captureAmount' => ['amount' => number_format($order->invoiced_total / 100, 2, '.', ''), 'currencyCode' => $order->currency_code],
            'statusDetails' => ['state' => 'Captured', 'reasonCode' => $reason_code],
            'releaseEnvironment' => 'Sandbox',
        ];
    }

    /**
     * The real Afterpay provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_afterpay_provider_has_its_id(): void
    {
        $provider = $this->afterpay_provider();

        $this->assertSame('afterpay', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertSame('Afterpay', $provider->title());
    }

    /**
     * Two Afterpay confirmations of one approved payment settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_afterpay_settlements_of_one_payment_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['token' => 'TOKEN-1', 'started' => time()]));
        $order = Order::find($id);
        $payment = [
            'id' => 'AP-1',
            'token' => 'TOKEN-1',
            'status' => 'APPROVED',
            'paymentState' => 'CAPTURED',
            'originalAmount' => ['amount' => number_format($order->invoiced_total / 100, 2, '.', ''), 'currency' => $order->currency_code],
        ];
        $provider = $this->afterpay_provider();

        $this->assertSame('paid', $provider->settle($id, $payment));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $payment));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('AP-1', Order::find($id)->payment_transaction_id);
        $this->assertSame('TOKEN-1', Order::find($id)->payment_metadata['gateway']['token']);
        $this->assertSame('CAPTURED', Order::find($id)->payment_metadata['gateway']['paymentState']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * Make an Afterpay provider that exposes its settlement path.
     *
     * @return Afterpay
     * @since 1.0.0
     */
    protected function afterpay_provider()
    {
        foreach (['AfterpayConstant', 'AfterpayRejectedException', 'AfterpayUnknownResultException', 'AfterpayClient', 'AfterpayTransactionBuilder', 'AfterpayPaymentCheckJob', 'AfterpayRefundCheckJob', 'Afterpay'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-afterpay/src/' . $class . '.php';
        }

        return new class extends Afterpay {
            public function settle(int $order_id, array $payment): string
            {
                return $this->apply_settlement($order_id, (string) $payment['token'], $payment);
            }

            public function settings_key(): string
            {
                return (string) $this->settings_key;
            }
        };
    }

    /**
     * The real Clearpay provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_clearpay_provider_has_its_id(): void
    {
        $provider = $this->clearpay_provider();

        $this->assertSame('clearpay', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertSame('Clearpay', $provider->title());
        $this->assertSame(['GBP'], $provider->supported_currencies());
    }

    /**
     * Two Clearpay confirmations of one approved payment settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_clearpay_settlements_of_one_payment_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['token' => 'TOKEN-1', 'started' => time()]));
        $order = Order::find($id);
        $payment = [
            'id' => 'CP-1',
            'token' => 'TOKEN-1',
            'status' => 'APPROVED',
            'paymentState' => 'CAPTURED',
            'originalAmount' => ['amount' => number_format($order->invoiced_total / 100, 2, '.', ''), 'currency' => $order->currency_code],
        ];
        $provider = $this->clearpay_provider();

        $this->assertSame('paid', $provider->settle($id, $payment));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $payment));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('CP-1', Order::find($id)->payment_transaction_id);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * With both add-ons loaded, each provider has its own class and settings key.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_afterpay_and_clearpay_load_together_with_their_own_settings(): void
    {
        $afterpay = $this->afterpay_provider();
        $clearpay = $this->clearpay_provider();

        $this->assertInstanceOf(Afterpay::class, $afterpay);
        $this->assertNotInstanceOf(Clearpay::class, $afterpay);
        $this->assertInstanceOf(Clearpay::class, $clearpay);
        $this->assertNotInstanceOf(Afterpay::class, $clearpay);
        $this->assertSame('afterpay', $afterpay->settings_key());
        $this->assertSame('clearpay', $clearpay->settings_key());
    }

    /**
     * Make a Clearpay provider that exposes its settlement path.
     *
     * @return Clearpay
     * @since 1.0.0
     */
    protected function clearpay_provider()
    {
        foreach (['ClearpayConstant', 'ClearpayRejectedException', 'ClearpayUnknownResultException', 'ClearpayClient', 'ClearpayTransactionBuilder', 'ClearpayPaymentCheckJob', 'ClearpayRefundCheckJob', 'Clearpay'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-clearpay/src/' . $class . '.php';
        }

        return new class extends Clearpay {
            public function settle(int $order_id, array $payment): string
            {
                return $this->apply_settlement($order_id, (string) $payment['token'], $payment);
            }

            public function settings_key(): string
            {
                return (string) $this->settings_key;
            }
        };
    }

    /**
     * The real Omise provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_omise_provider_has_its_id(): void
    {
        $provider = $this->omise_provider();

        $this->assertSame('omise', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Two Omise confirmations of one successful charge settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_omise_settlements_of_one_charge_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['attempt' => 'ATTEMPT-1']));
        $charge = $this->omise_charge($id);
        $provider = $this->omise_provider();

        $this->assertSame('paid', $provider->settle($id, $charge));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $charge));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('chrg_test_1', Order::find($id)->payment_transaction_id);
        $this->assertSame('ATTEMPT-1', Order::find($id)->payment_metadata['gateway']['attempt']);
        $this->assertSame('chrg_test_1', Order::find($id)->payment_metadata['gateway']['charge_id']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * Make an Omise provider that exposes its settlement path.
     *
     * @return Omise
     * @since 1.0.0
     */
    protected function omise_provider()
    {
        foreach (['OmiseConstant', 'OmiseRejectedException', 'OmiseUnknownResultException', 'OmiseClient', 'OmiseTransactionBuilder', 'OmiseApplePay', 'OmiseQrPopup', 'Omise', 'OmiseMethodProvider'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-omise/src/' . $class . '.php';
        }

        return new class extends Omise {
            public function settle(int $order_id, array $charge): string
            {
                return $this->apply_settlement($order_id, $charge);
            }
        };
    }

    /**
     * Make an Omise successful charge that matches an order.
     *
     * @param int $order_id Order ID.
     * @return array<string, mixed>
     * @since 1.0.0
     */
    protected function omise_charge(int $order_id): array
    {
        $order = Order::find($order_id);

        return [
            'id' => 'chrg_test_1',
            'status' => 'successful',
            'paid' => true,
            'amount' => (int) $order->invoiced_total,
            'currency' => strtolower($order->currency_code),
            'metadata' => ['order_id' => (string) $order_id, 'attempt' => 'ATTEMPT-1'],
        ];
    }

    /**
     * The real Braintree provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_braintree_provider_has_its_id(): void
    {
        $provider = $this->braintree_provider();

        $this->assertSame('braintree', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Two Braintree confirmations of one captured transaction settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_braintree_settlements_of_one_transaction_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['attempt' => $id . '-a1b2c3d4e5f6']));
        $transaction = $this->braintree_transaction($id, 'APPROVE');
        $provider = $this->braintree_provider();

        $this->assertSame('paid', $provider->settle($id, $transaction));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $transaction));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('dHJhbnNhY3Rpb25fMQ', Order::find($id)->payment_transaction_id);
        $this->assertSame($id . '-a1b2c3d4e5f6', Order::find($id)->payment_metadata['gateway']['attempt']);
        $this->assertSame('dHJhbnNhY3Rpb25fMQ', Order::find($id)->payment_metadata['gateway']['transaction_id']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * A Braintree transaction under fraud review ends paid and on hold, from a pending and from a failed order.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_reviewed_braintree_transaction_ends_paid_and_on_hold(): void
    {
        $pending = $this->create_order()['id'];
        $failed = $this->create_order()['id'];
        OrderFacade::mark_payment_as_failed($failed);

        foreach ([$pending, $failed] as $id) {
            $this->assertSame('paid', $this->braintree_provider()->settle($id, $this->braintree_transaction($id, 'REVIEW')));
            $this->assertSame(OrderStatus::ON_HOLD_PAID, Order::find($id)->order_status);
        }
    }

    /**
     * An accepted Braintree refund stays pending with its reference, and a check completes it.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_braintree_refund_stays_pending_until_a_check_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        $order = Order::find($id);
        $order->payment_transaction_id = 'dHJhbnNhY3Rpb25fMQ';
        $amount = $this->refundable_minor($id);
        $provider = $this->braintree_provider();

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::PENDING, $stored->status);
        $this->assertSame('cmVmdW5kXzE', $stored->refund_id);

        $provider->run_refund_check($id, (int) $stored->id, 0);

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::COMPLETED, $stored->status);
        $this->assertSame('cmVmdW5kXzE', $stored->refund_id);
    }

    /**
     * Make a Braintree provider that exposes its settlement path and answers refunds itself.
     *
     * @return Braintree
     * @since 1.0.0
     */
    protected function braintree_provider()
    {
        foreach (['BraintreeConstant', 'BraintreeQuery', 'BraintreeRejectedException', 'BraintreeUnknownResultException', 'BraintreeClient', 'BraintreeTransactionBuilder', 'BraintreeCheckout', 'BraintreeWebhookVerifier', 'BraintreePaymentCheckJob', 'BraintreeRefundCheckJob', 'Braintree'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-braintree/src/' . $class . '.php';
        }

        return new class extends Braintree {
            public function settle(int $order_id, array $transaction): string
            {
                return $this->apply_settlement($order_id, $transaction);
            }

            protected function get_client(): BraintreeClient
            {
                return new class('PK', 'SK', true) extends BraintreeClient {
                    public function reverse_transaction(array $input): array
                    {
                        return ['__typename' => 'Refund', 'id' => 'cmVmdW5kXzE', 'status' => 'SUBMITTED_FOR_SETTLEMENT'];
                    }

                    public function refund_transaction(array $input): array
                    {
                        return ['id' => 'cmVmdW5kXzE', 'status' => 'SUBMITTED_FOR_SETTLEMENT'];
                    }

                    protected function send(string $document, array $variables = []): array
                    {
                        throw new \RuntimeException('The test client makes no HTTP call.');
                    }

                    public function get_node(string $id): ?array
                    {
                        return ['__typename' => 'Refund', 'id' => $id, 'status' => 'SETTLED'];
                    }
                };
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void {}
        };
    }

    /**
     * Make a Braintree captured transaction that matches an order.
     *
     * @param int    $order_id      Order ID.
     * @param string $risk_decision The Braintree risk decision.
     * @return array<string, mixed>
     * @since 1.0.0
     */
    protected function braintree_transaction(int $order_id, string $risk_decision): array
    {
        $order = Order::find($order_id);

        return [
            'id' => 'dHJhbnNhY3Rpb25fMQ',
            'legacyId' => 'abc123',
            'status' => 'SUBMITTED_FOR_SETTLEMENT',
            'orderId' => $order_id . '-a1b2c3d4e5f6',
            'amount' => ['value' => number_format($order->invoiced_total / 100, 2, '.', ''), 'currencyCode' => $order->currency_code],
            'riskData' => ['decision' => $risk_decision],
            'paymentMethodSnapshot' => ['__typename' => 'CreditCardTransactionDetails', 'creditCard' => ['brandCode' => 'VISA', 'last4' => '1111']],
        ];
    }

    /**
     * The real Mercado Pago provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_mercado_pago_provider_has_its_id(): void
    {
        $provider = $this->mercado_pago_provider();

        $this->assertSame('mercado-pago', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Two Mercado Pago confirmations of one approved payment settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_mercado_pago_settlements_of_one_payment_apply_once(): void
    {
        $id = $this->create_order()['id'];
        OrderFacade::set_payment_metadata($id, wp_json_encode(['reference' => $id . '-a1b2c3d4e5f6']));
        $order = Order::find($id);
        $payment = [
            'id' => 123456789,
            'status' => 'approved',
            'external_reference' => $id . '-a1b2c3d4e5f6',
            'transaction_amount' => (float) number_format($order->invoiced_total / 100, 2, '.', ''),
            'currency_id' => $order->currency_code,
            'live_mode' => false,
        ];
        $provider = $this->mercado_pago_provider();

        $this->assertSame('paid', $provider->settle($id, $payment));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $payment));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('123456789', Order::find($id)->payment_transaction_id);
        $this->assertSame($id . '-a1b2c3d4e5f6', Order::find($id)->payment_metadata['gateway']['reference']);
        $this->assertSame('123456789', Order::find($id)->payment_metadata['gateway']['payment_id']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * An accepted Mercado Pago refund stays pending with its reference, and a check completes it.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_mercado_pago_refund_stays_pending_until_a_check_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        OrderFacade::set_transaction_id($id, '123456789');
        $order = Order::find($id);
        $amount = $this->refundable_minor($id);
        $provider = $this->mercado_pago_provider();

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::PENDING, $stored->status);
        $this->assertSame('9001', $stored->refund_id);

        $provider->run_refund_check($id, (int) $stored->id, 0);

        $this->assertSame(RefundStatus::COMPLETED, Order::find($id)->refunds->first()->status);
    }

    /**
     * Make a Mercado Pago provider that exposes its settlement path and answers refunds itself.
     *
     * @return Mercadopago
     * @since 1.0.0
     */
    protected function mercado_pago_provider()
    {
        foreach (['MercadopagoConstant', 'MercadopagoRejectedException', 'MercadopagoUnknownResultException', 'MercadopagoClient', 'MercadopagoTransactionBuilder', 'MercadopagoSignature', 'MercadopagoPaymentCheckJob', 'MercadopagoRefundCheckJob', 'Mercadopago'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-mercado-pago/src/' . $class . '.php';
        }

        return new class extends Mercadopago {
            public function settle(int $order_id, array $payment): string
            {
                return $this->apply_settlement($order_id, $payment);
            }

            protected function get_client(): MercadopagoClient
            {
                return new class('TOKEN') extends MercadopagoClient {
                    public function create_refund(string $payment_id, ?string $amount, string $idempotency_key): array
                    {
                        return ['id' => 9001, 'status' => 'approved'];
                    }

                    public function get_refund(string $payment_id, string $refund_id): array
                    {
                        return ['id' => (int) $refund_id, 'status' => 'approved'];
                    }
                };
            }

            protected function dispatch_refund_check(int $order_id, int $refund_id, int $check, int $delay): void {}
        };
    }

    /**
     * The real Revolut provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_revolut_provider_has_its_id(): void
    {
        $provider = $this->revolut_provider();

        $this->assertSame('revolut', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Two Revolut confirmations of one completed Revolut order settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_revolut_settlements_of_one_payment_apply_once(): void
    {
        $id = $this->create_order()['id'];
        $revolut_order_id = '6516e61c-d279-a454-a837-bc52ce55ed49';
        OrderFacade::set_payment_metadata($id, wp_json_encode(['reference' => $id . '-a1b2c3d4e5f6', 'revolut_order_id' => $revolut_order_id]));
        $order = Order::find($id);
        $revolut_order = [
            'id' => $revolut_order_id,
            'type' => 'payment',
            'state' => 'completed',
            'amount' => (int) $order->invoiced_total,
            'currency' => $order->currency_code,
            'payments' => [['id' => 'payment-1', 'state' => 'captured', 'payment_method' => ['type' => 'card']]],
        ];
        $provider = $this->revolut_provider();

        $this->assertSame('paid', $provider->settle($id, $revolut_order));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $revolut_order));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame($revolut_order_id, Order::find($id)->payment_transaction_id);
        $this->assertSame($id . '-a1b2c3d4e5f6', Order::find($id)->payment_metadata['gateway']['reference']);
        $this->assertSame('payment-1', Order::find($id)->payment_metadata['gateway']['payment_id']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * An accepted Revolut refund stays pending with its refund order ID, and its webhook completes it.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_revolut_refund_stays_pending_until_its_webhook_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        OrderFacade::set_transaction_id($id, '6516e61c-d279-a454-a837-bc52ce55ed49');
        Order::where('id', $id)->update(['payment_provider' => 'revolut']);
        $order = Order::find($id);
        $amount = $this->refundable_minor($id);
        $provider = $this->revolut_provider();

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::PENDING, $stored->status);
        $this->assertSame('6852e9a6-5cf0-ac65-8182-6a9c251011ce', $stored->refund_id);

        $body = wp_json_encode(['event' => 'ORDER_COMPLETED', 'order_id' => $stored->refund_id, 'merchant_order_ext_ref' => $id . '-r-' . str_repeat('a', 24)]);
        $this->assertTrue($provider->handle_notification($body, '', ''));

        $this->assertSame(RefundStatus::COMPLETED, Order::find($id)->refunds->first()->status);
    }

    /**
     * Make a Revolut provider that exposes its settlement path and answers refunds itself.
     *
     * @return Revolut
     * @since 1.0.0
     */
    protected function revolut_provider()
    {
        foreach (['RevolutConstant', 'RevolutRejectedException', 'RevolutUnknownResultException', 'RevolutClient', 'RevolutTransactionBuilder', 'Revolut'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-revolut/src/' . $class . '.php';
        }

        return new class extends Revolut {
            public function settle(int $order_id, array $revolut_order): string
            {
                return $this->apply_settlement($order_id, $revolut_order);
            }

            protected function get_client(): RevolutClient
            {
                return new class('sk_test', true) extends RevolutClient {
                    public function create_refund(string $order_id, array $payload, string $idempotency_key): array
                    {
                        return ['id' => '6852e9a6-5cf0-ac65-8182-6a9c251011ce', 'type' => 'refund', 'state' => 'processing', 'payments' => [['state' => 'refund_validated']]];
                    }

                    public function get_order(string $order_id): array
                    {
                        return ['id' => $order_id, 'type' => 'refund', 'state' => 'completed'];
                    }
                };
            }
        };
    }

    /**
     * A Flutterwave return and webhook for one payment settle the order once, and an accepted refund
     * stays pending until the refund webhook completes it.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_flutterwave_payment_settles_once_and_its_webhook_completes_the_refund(): void
    {
        $id = $this->create_order()['id'];
        Order::where('id', $id)->update(['payment_provider' => 'flutterwave']);
        $reference = $id . '-a1b2c3d4e5f6';
        OrderFacade::set_payment_metadata($id, wp_json_encode(['reference' => $reference]));
        $order = Order::find($id);
        $transaction = [
            'id' => 285959875,
            'tx_ref' => $reference,
            'status' => 'successful',
            'amount' => $order->invoiced_total / 100,
            'currency' => $order->currency_code,
        ];
        $provider = $this->flutterwave_provider($transaction);
        $this->assertSame('flutterwave', $provider->id());

        $provider->handle_browser_return($reference, '285959875');
        $this->assertTrue($provider->handle_notification(wp_json_encode(['event' => 'charge.completed', 'data' => $transaction]), 'test-hash'));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertSame('285959875', Order::find($id)->payment_transaction_id);
        $this->assertSame(1, $this->payment_completed_count($id));

        $this->make_refundable($id);
        $order = Order::find($id);

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $this->refundable_minor($id), 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $this->assertSame(RefundStatus::PENDING, Order::find($id)->refunds->first()->status);

        $this->assertTrue($provider->handle_notification(wp_json_encode(['id' => 75923, 'status' => 'completed', 'TransactionId' => 285959875]), 'test-hash'));

        $this->assertSame(RefundStatus::COMPLETED, Order::find($id)->refunds->first()->status);
    }

    /**
     * Make a real Flutterwave provider whose API answers come from the test.
     *
     * @param array $transaction The transaction that the verify call returns.
     * @return \Kirki\Ecommerce\Payments\Flutterwave
     * @since 1.0.0
     */
    protected function flutterwave_provider(array $transaction)
    {
        foreach (['FlutterwaveConstant', 'FlutterwaveRejectedException', 'FlutterwaveUnknownResultException', 'FlutterwaveClient', 'FlutterwaveTransactionBuilder', 'Flutterwave'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-flutterwave/src/' . $class . '.php';
        }

        return new class($transaction) extends \Kirki\Ecommerce\Payments\Flutterwave {
            protected $transaction;

            public function __construct(array $transaction)
            {
                parent::__construct();

                $this->transaction = $transaction;
                $this->settings = ['secret_key' => 'FLWSECK_TEST-x', 'webhook_secret' => 'test-hash'];
            }

            protected function get_client(): \Kirki\Ecommerce\Payments\FlutterwaveClient
            {
                return new class($this->transaction) extends \Kirki\Ecommerce\Payments\FlutterwaveClient {
                    protected $transaction;

                    public function __construct(array $transaction)
                    {
                        $this->transaction = $transaction;
                    }

                    public function verify_transaction(string $transaction_id): array
                    {
                        return $this->transaction;
                    }

                    public function refund_transaction(string $transaction_id, string $amount): array
                    {
                        return ['id' => 75923, 'status' => 'completed'];
                    }
                };
            }
        };
    }

    /**
     * A PayTabs return and webhook of one authorised transaction settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_a_paytabs_return_and_webhook_settle_one_payment_once(): void
    {
        $id = $this->create_order()['id'];
        $reference = $id . '-a1b2c3d4e5f6';
        Order::where('id', $id)->update(['payment_provider' => 'paytabs']);
        OrderFacade::set_payment_metadata($id, wp_json_encode(['reference' => $reference, 'tran_ref' => 'TST1']));
        $order = Order::find($id);
        $provider = $this->paytabs_provider([
            'TST1' => [
                'tran_ref' => 'TST1',
                'tran_type' => 'Sale',
                'cart_id' => $reference,
                'cart_currency' => $order->currency_code,
                'cart_amount' => (string) Money::from_minor((int) $order->invoiced_total, $order->currency_code)->getAmount(),
                'payment_result' => ['response_status' => 'A'],
            ],
        ]);

        $provider->handle_browser_return(['cartId' => $reference, 'tranRef' => 'TST1']);
        $paid_at = Order::find($id)->paid_at;
        $body = wp_json_encode(['tran_ref' => 'TST1', 'cart_id' => $reference]);
        $this->assertTrue($provider->handle_notification($body, hash_hmac('sha256', $body, 'server-key')));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('TST1', Order::find($id)->payment_transaction_id);
        $this->assertSame($reference, Order::find($id)->payment_metadata['gateway']['reference']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * An accepted PayTabs refund stays pending with its reference, and its webhook completes it.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_paytabs_refund_stays_pending_until_its_webhook_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        OrderFacade::set_transaction_id($id, 'TST1');
        Order::where('id', $id)->update(['payment_provider' => 'paytabs']);
        $order = Order::find($id);
        $amount = $this->refundable_minor($id);
        $reference = sprintf('R%d-0-%d', $id, $amount);
        $provider = $this->paytabs_provider([
            'TST2' => ['tran_ref' => 'TST2', 'tran_type' => 'Refund', 'cart_id' => $reference, 'payment_result' => ['response_status' => 'A']],
        ]);

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $this->assertSame(RefundStatus::PENDING, Order::find($id)->refunds->first()->status);
        $this->assertSame('TST2', Order::find($id)->refunds->first()->refund_id);

        $body = wp_json_encode(['tran_ref' => 'TST2', 'cart_id' => $reference]);
        $this->assertTrue($provider->handle_notification($body, hash_hmac('sha256', $body, 'server-key')));

        $this->assertSame(RefundStatus::COMPLETED, Order::find($id)->refunds->first()->status);
    }

    /**
     * Make a PayTabs provider whose API answers from the given transactions. A refund request
     * answers with the first one.
     *
     * @param array<string, array<string, mixed>> $transactions Transactions by their reference.
     * @return Paytabs
     * @since 1.0.0
     */
    protected function paytabs_provider(array $transactions)
    {
        foreach (['PaytabsConstant', 'PaytabsRejectedException', 'PaytabsUnknownResultException', 'PaytabsClient', 'PaytabsTransactionBuilder', 'Paytabs'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-paytabs/src/' . $class . '.php';
        }

        return new class($transactions) extends Paytabs {
            protected $transactions;

            public function __construct(array $transactions)
            {
                parent::__construct();

                $this->transactions = $transactions;
            }

            protected function server_key(): string
            {
                return 'server-key';
            }

            protected function get_client(): PaytabsClient
            {
                return new class($this->transactions) extends PaytabsClient {
                    protected $transactions;

                    public function __construct(array $transactions)
                    {
                        $this->transactions = $transactions;
                    }

                    public function request(array $payload): array
                    {
                        return reset($this->transactions);
                    }

                    public function query_transaction(string $tran_ref): array
                    {
                        return $this->transactions[$tran_ref];
                    }
                };
            }
        };
    }

    /**
     * The real Billplz provider registers under its own ID as an online provider with no webhook to set up.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_billplz_provider_has_its_id(): void
    {
        $provider = $this->billplz_provider();

        $this->assertSame('billplz', $provider->id());
        $this->assertFalse($provider->is_offline());
        $this->assertFalse($provider->has_webhook());
        $this->assertSame(['MYR'], $provider->supported_currencies());
    }

    /**
     * Two Billplz confirmations of one paid bill settle the order once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_two_billplz_settlements_of_one_bill_apply_once(): void
    {
        $id = $this->create_order()['id'];
        $bill_id = 'e04e986d8f7bfaad';
        Order::where('id', $id)->update(['currency_code' => 'MYR', 'payment_provider' => 'billplz']);
        OrderFacade::set_transaction_id($id, 'billplz:' . $bill_id);
        OrderFacade::set_payment_metadata($id, wp_json_encode(['bill_id' => $bill_id, 'collection_id' => 'testcollection']));
        $order = Order::find($id);
        $bill = [
            'id' => $bill_id,
            'collection_id' => 'testcollection',
            'paid' => true,
            'state' => 'paid',
            'amount' => (int) $order->invoiced_total,
            'paid_amount' => (int) $order->invoiced_total,
            'paid_at' => '2026-12-17T15:15:09.000+08:00',
        ];
        $provider = $this->billplz_provider();

        $this->assertSame('paid', $provider->settle($id, $bill));
        $paid_at = Order::find($id)->paid_at;
        $this->assertSame('already_paid', $provider->settle($id, $bill));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame($bill_id, Order::find($id)->payment_transaction_id);
        $this->assertSame($bill_id, Order::find($id)->payment_metadata['gateway']['bill_id']);
        $this->assertSame('paid', Order::find($id)->payment_metadata['gateway']['state']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * Make a Billplz provider that exposes its settlement path.
     *
     * @return Billplz
     * @since 1.0.0
     */
    protected function billplz_provider()
    {
        foreach (['BillplzConstant', 'BillplzRejectedException', 'BillplzUnknownResultException', 'BillplzClient', 'BillplzTransactionBuilder', 'Billplz'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-billplz/src/' . $class . '.php';
        }

        return new class extends Billplz {
            public function settle(int $order_id, array $bill): string
            {
                return $this->apply_settlement($order_id, $bill);
            }
        };
    }

    /**
     * Count the payment completed activities of an order.
     *
     * @param int $order_id Order ID.
     * @return int
     * @since 1.0.0
     */
    protected function payment_completed_count(int $order_id): int
    {
        return OrderActivity::where('order_id', $order_id)->where('activity_type', OrderActivityType::PAYMENT_COMPLETED)->count();
    }

    /**
     * Two partial refunds that fit together are both recorded.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_partial_refunds_that_fit_together_are_both_recorded(): void
    {
        $order = $this->create_order();
        $this->make_refundable($order['id']);
        $half = intdiv($this->refundable_minor($order['id']), 2);

        foreach ([1, 2] as $attempt) {
            $this->assert_api_success($this->request('POST', 'orders/' . $order['id'] . '/refunds', [
                'order_id' => $order['id'],
                'invoiced_amount' => $half / 100,
                'reason' => 'Part ' . $attempt,
            ]));
        }

        $this->assertSame(2, Refund::where('order_id', $order['id'])->count());
    }

    /**
     * Two partial refunds that do not fit together record only the first.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_second_partial_refund_fails_when_both_do_not_fit(): void
    {
        $order = $this->create_order();
        $this->make_refundable($order['id']);
        $part = intdiv($this->refundable_minor($order['id']) * 6, 10);

        $this->assert_api_success($this->request('POST', 'orders/' . $order['id'] . '/refunds', [
            'order_id' => $order['id'],
            'invoiced_amount' => $part / 100,
            'reason' => 'First',
        ]));
        $this->assert_api_error($this->request('POST', 'orders/' . $order['id'] . '/refunds', [
            'order_id' => $order['id'],
            'invoiced_amount' => $part / 100,
            'reason' => 'Second',
        ]), 422);

        $this->assertSame(1, Refund::where('order_id', $order['id'])->count());
    }

    /**
     * A refund the payment gateway rejects leaves no refund record.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_refund_rejected_by_the_gateway_leaves_no_refund(): void
    {
        $order = $this->create_order();
        $this->make_refundable($order['id']);
        Order::where('id', $order['id'])->update(['payment_provider' => 'paypal', 'payment_transaction_id' => 'CAPTURE-1']);
        $http_failure = fn() => new \WP_Error('http_request_failed', 'Gateway unreachable');
        add_filter('pre_http_request', $http_failure);

        try {
            $response = $this->request('POST', 'orders/' . $order['id'] . '/refunds', [
                'order_id' => $order['id'],
                'invoiced_amount' => 1,
                'reason' => 'Customer request',
            ]);
        } finally {
            remove_filter('pre_http_request', $http_failure);
        }

        $this->assertGreaterThanOrEqual(400, $response->get_status());
        $this->assertSame(0, Refund::where('order_id', $order['id'])->count());
        $this->assertNotSame(OrderStatus::REFUND_REQUESTED, Order::find($order['id'])->order_status);
    }

    /**
     * A cancel that loses the race changes no stock, coupon or status.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_cancel_that_loses_the_race_releases_stock_only_once(): void
    {
        $this->stock(10);
        $first = $this->create_order(['items' => [['variant_id' => $this->variant_id, 'quantity' => 1]]]);
        $this->create_order(['items' => [['variant_id' => $this->variant_id, 'quantity' => 2]]]);
        $this->assertSame(3, (int) Variant::find($this->variant_id)->committed_quantity);

        $winner = app(OrderManager::class);
        $racing = new RacingOrderService();
        $racing->after_read = fn() => $winner->mark_as_cancel($first['id']);
        app()->instance(OrderService::class, $racing);
        static::forget_singleton(OrderManager::class);
        $loser = app(OrderManager::class);

        $this->assertFalse($loser->mark_as_cancel($first['id']));

        $variant = Variant::find($this->variant_id);
        $this->assertSame(2, (int) $variant->committed_quantity);
        $this->assertSame(8, (int) $variant->available_quantity);
        $this->assertSame(OrderStatus::UNPAID_CANCELLED, Order::find($first['id'])->order_status);
    }

    /**
     * A cancel request that arrives after another cancel finished is rejected.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_cancel_action_that_waits_for_another_cancel_is_rejected(): void
    {
        $this->stock(10);
        $first = $this->create_order(['items' => [['variant_id' => $this->variant_id, 'quantity' => 1]]]);
        $this->create_order(['items' => [['variant_id' => $this->variant_id, 'quantity' => 2]]]);

        $winner = app(OrderManager::class);
        $racing = new RacingOrderService();
        $racing->after_read = fn() => $winner->mark_as_cancel($first['id']);
        app()->instance(OrderService::class, $racing);

        $response = $this->request('PATCH', 'orders/' . $first['id'] . '/action', ['action' => OrderAction::CANCEL_ORDER]);

        // The winner ran inside this request's transaction here, so only the rejection is checked.
        $error = $this->assert_api_error($response, 422);
        $this->assertSame("This action is not available for the order's current status.", $error['message']);
    }

    /**
     * A cancel that loses the race gives back the coupon use only once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_cancel_that_loses_the_race_reverses_the_coupon_use_only_once(): void
    {
        $coupon = $this->create_limited_coupon(['has_usage_limit' => true, 'usage_limit' => 5]);
        $first = $this->create_order(['coupon_codes' => [$coupon->code]]);
        $this->create_order(['coupon_codes' => [$coupon->code]]);
        $this->assertSame(2, (int) Coupon::find($coupon->id)->current_usage_count);

        $winner = app(OrderManager::class);
        $racing = new RacingOrderService();
        $racing->after_read = fn() => $winner->mark_as_cancel($first['id']);
        app()->instance(OrderService::class, $racing);
        static::forget_singleton(OrderManager::class);

        app(OrderManager::class)->mark_as_cancel($first['id']);

        $this->assertSame(1, (int) Coupon::find($coupon->id)->current_usage_count);
    }

    /**
     * A transition from a status the order already left is not applied.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_transition_is_not_applied_when_the_order_left_the_status(): void
    {
        $order = $this->create_order();
        $status_before = Order::find($order['id'])->order_status;
        Order::where('id', $order['id'])->update(['order_status' => OrderStatus::UNPAID_CANCELLED]);

        $is_applied = app(OrderService::class)->apply_order_action($order['id'], $status_before, OrderAction::MARK_AS_PROCESSING);

        $this->assertFalse($is_applied);
        $this->assertSame(OrderStatus::UNPAID_CANCELLED, Order::find($order['id'])->order_status);
    }

    /**
     * A mark-as-paid that loses the race confirms reserved stock only once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_mark_as_paid_that_loses_the_race_confirms_stock_only_once(): void
    {
        $this->stock(10);
        $first = $this->create_order(['items' => [['variant_id' => $this->variant_id, 'quantity' => 1]]]);
        $this->create_order(['items' => [['variant_id' => $this->variant_id, 'quantity' => 2]]]);
        Order::where('id', $first['id'])->update([
            'order_status' => OrderStatus::DELIVERED_UNPAID,
            'fulfillment_status' => FulfillmentStatus::DELIVERED,
            'payment_status' => PaymentStatus::UNPAID,
        ]);

        $winner = app(OrderManager::class);
        $racing = new RacingOrderService();
        $racing->after_read = fn() => $winner->mark_payment_as_paid($first['id']);
        app()->instance(OrderService::class, $racing);
        static::forget_singleton(OrderManager::class);

        $this->assertFalse(app(OrderManager::class)->mark_payment_as_paid($first['id']));

        $this->assertSame(2, (int) Variant::find($this->variant_id)->committed_quantity);
    }

    /**
     * An edit that works from stale items reserves only the real difference.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_edit_with_stale_items_reserves_only_the_real_difference(): void
    {
        $this->stock(10);
        $order = $this->create_order();
        $this->assertSame(1, (int) Variant::find($this->variant_id)->committed_quantity);

        $edit = fn() => $this->order_payload([
            'id' => $order['id'],
            'items' => [['id' => $order['items'][0]['id'] ?? null, 'variant_id' => $this->variant_id, 'quantity' => 3]],
        ]);

        $racing = new RacingOrderService();
        $racing->after_read = fn() => $this->assert_api_success($this->request('PUT', 'orders/' . $order['id'], $edit()));
        app()->instance(OrderService::class, $racing);

        $this->assert_api_success($this->request('PUT', 'orders/' . $order['id'], $edit()));

        $variant = Variant::find($this->variant_id);
        $this->assertSame(3, (int) $variant->committed_quantity);
        $this->assertSame(7, (int) $variant->available_quantity);
    }

    /**
     * The first invoice number of a store is the configured starting sequence.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_first_invoice_number_is_the_starting_sequence(): void
    {
        $this->use_invoice_settings(['sequence' => '000100']);

        $this->assertSame('000100', OrderNumberGenerator::generate_invoice_number());
        $this->assertSame('000101', OrderNumberGenerator::generate_invoice_number());
    }

    /**
     * A counter row a competing first order created is counted on, never reset.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_invoice_counter_row_created_by_a_competitor_is_not_overwritten(): void
    {
        $this->use_invoice_settings(['sequence' => '000100']);

        // A competing first order created the row and took number 100 before this request seeded it.
        OptionModel::create(['option_name' => with_prefix(OptionKeys::LAST_INVOICE_NUMBER), 'option_value' => 100, 'autoload' => 'no']);

        $this->assertSame('000101', OrderNumberGenerator::generate_invoice_number());
    }

    /**
     * Every order gets a different invoice number.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_invoice_numbers_of_consecutive_orders_are_unique(): void
    {
        $this->use_invoice_settings([]);

        $numbers = [];

        foreach (range(1, 4) as $index) {
            $numbers[] = $this->create_order()['invoice_number'];
        }

        $this->assertSame($numbers, array_values(array_unique($numbers)));
    }

    /**
     * An order that fails and rolls back gives its invoice number back.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_failed_order_leaves_no_gap_in_invoice_numbers(): void
    {
        $this->use_invoice_settings([]);
        $this->stock(1);

        $first = (int) $this->create_order()['invoice_number'];
        $failed = $this->request('POST', 'orders', $this->order_payload(['items' => [['variant_id' => $this->variant_id, 'quantity' => 5]]]));
        $this->assertGreaterThanOrEqual(400, $failed->get_status());
        $this->stock(10);

        $this->assertSame($first + 1, (int) $this->create_order()['invoice_number']);
    }

    /**
     * The first invoice after a year change resets the counter once.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_invoice_counter_resets_once_when_the_year_changes(): void
    {
        $this->use_invoice_settings(['sequence' => '000001', 'apply_year_prefix' => true, 'reset_sequence_every_year' => true]);
        $year = date('y') . '-';

        $this->assertSame($year . '000001', OrderNumberGenerator::generate_invoice_number());
        $this->assertSame($year . '000002', OrderNumberGenerator::generate_invoice_number());

        // Turn the stored reset year back: the next request is the first of a new year.
        OptionModel::query()->where('option_name', with_prefix(OptionKeys::LAST_INVOICE_NUMBER_RESET_YEAR))->update(['option_value' => (int) gmdate('Y') - 1]);
        Option::set(OptionKeys::LAST_INVOICE_NUMBER_RESET_YEAR, (int) gmdate('Y') - 1);

        $this->assertSame($year . '000001', OrderNumberGenerator::generate_invoice_number());
        $this->assertSame($year . '000002', OrderNumberGenerator::generate_invoice_number());
    }

    /**
     * A reset already done for the current year is not repeated by a later request.
     *
     * @return void
     * @since 1.0.0
     */
    public function test_invoice_counter_is_not_reset_again_by_a_request_that_read_the_old_year(): void
    {
        $this->use_invoice_settings(['sequence' => '000001', 'apply_year_prefix' => true, 'reset_sequence_every_year' => true]);
        $year = date('y') . '-';
        OrderNumberGenerator::generate_invoice_number();
        OrderNumberGenerator::generate_invoice_number();

        // Another request already moved the stored year to the current one.
        Option::set(OptionKeys::LAST_INVOICE_NUMBER_RESET_YEAR, (int) gmdate('Y') - 1);
        OptionModel::query()->where('option_name', with_prefix(OptionKeys::LAST_INVOICE_NUMBER_RESET_YEAR))->update(['option_value' => (int) gmdate('Y')]);

        $this->assertSame($year . '000003', OrderNumberGenerator::generate_invoice_number());
    }

    /**
     * Apply invoice number settings that count from a fixed starting point.
     *
     * @param array<string, mixed> $overrides Setting overrides.
     * @return void
     * @since 1.0.0
     */
    protected function use_invoice_settings(array $overrides): void
    {
        // An earlier order in the run may have committed a counter row; start from a store with none.
        foreach ([OptionKeys::LAST_INVOICE_NUMBER, OptionKeys::LAST_INVOICE_NUMBER_RESET_YEAR] as $key) {
            OptionModel::query()->where('option_name', with_prefix($key))->delete();
        }
        wp_cache_flush();

        Settings::update('general.invoice_number', array_merge([
            'prefix' => '',
            'suffix' => '',
            'sequence' => '000001',
            'apply_year_prefix' => false,
            'reset_sequence_every_year' => false,
        ], $overrides));
    }

    /**
     * Put a tracked variant at a known available quantity with nothing committed.
     *
     * @param int $available_quantity Available quantity.
     * @return void
     * @since 1.0.0
     */
    protected function stock(int $available_quantity): void
    {
        Variant::find($this->variant_id)->update([
            'available_quantity' => $available_quantity,
            'committed_quantity' => 0,
            'track_inventory' => true,
            'allow_back_order' => false,
        ]);
    }

    /**
     * Build an inventory service that sees an earlier snapshot of a variant.
     *
     * @param Variant $snapshot Variant as read before the competing change.
     * @return InventoryService
     * @since 1.0.0
     */
    protected function inventory_over(Variant $snapshot): InventoryService
    {
        return new InventoryService(new StaleVariantService($snapshot), app(AvailabilityService::class));
    }

    /**
     * Resolve the inventory service.
     *
     * @return InventoryService
     * @since 1.0.0
     */
    protected function inventory(): InventoryService
    {
        return app(InventoryService::class);
    }

    /**
     * Create a free-shipping coupon with the given limits.
     *
     * @param array<string, mixed> $attributes Coupon attribute overrides.
     * @return Coupon
     * @since 1.0.0
     */
    protected function create_limited_coupon(array $attributes): Coupon
    {
        return Coupon::create(array_merge([
            'title' => 'Limited',
            'code' => 'LIMIT' . wp_generate_password(6, false),
            'discount_type' => DiscountType::FREE_SHIPPING,
            'eligible_item_type' => EligibleItemType::ALL_PRODUCTS,
            'is_active' => true,
        ], $attributes));
    }

    /**
     * Move an order into the state a refund is accepted from.
     *
     * @param int $order_id Order ID.
     * @return void
     * @since 1.0.0
     */
    protected function make_refundable(int $order_id): void
    {
        Order::where('id', $order_id)->update([
            'payment_status' => PaymentStatus::PAID,
            'fulfillment_status' => FulfillmentStatus::DELIVERED,
        ]);
    }

    /**
     * Get the minor-unit amount still refundable on an order with no refunds.
     *
     * @param int $order_id Order ID.
     * @return int
     * @since 1.0.0
     */
    protected function refundable_minor(int $order_id): int
    {
        $order = Order::find($order_id);

        return (int) ($order->invoiced_total - $order->invoiced_shipping_total);
    }

    /**
     * Place a manual order through the API.
     *
     * @param array<string, mixed> $overrides Payload overrides.
     * @return array<string, mixed>
     * @since 1.0.0
     */
    protected function create_order(array $overrides = []): array
    {
        return $this->assert_api_success($this->request('POST', 'orders', $this->order_payload($overrides)), 201)['data'];
    }

    /**
     * Build a manual order payload for the current variant.
     *
     * @param array<string, mixed> $overrides Payload overrides.
     * @return array<string, mixed>
     * @since 1.0.0
     */
    protected function order_payload(array $overrides = []): array
    {
        return array_merge([
            'items' => [['variant_id' => $this->variant_id, 'quantity' => 1]],
            'currency_code' => 'USD',
            'payment_provider' => 'paypal',
            'shipping_method' => 'method-0001',
            'is_manual' => true,
            'customer_first_name' => 'John',
            'customer_last_name' => 'Doe',
            'customer_email' => 'buyer@example.com',
            'shipping_first_name' => 'John',
            'shipping_last_name' => 'Doe',
            'shipping_address_line1' => '123 Main St',
            'shipping_city' => 'New York',
            'shipping_state' => 'NY',
            'shipping_postal_code' => '10001',
            'shipping_country' => 'US',
            'billing_first_name' => 'John',
            'billing_last_name' => 'Doe',
            'billing_address_line1' => '123 Main St',
            'billing_city' => 'New York',
            'billing_state' => 'NY',
            'billing_postal_code' => '10001',
            'billing_country' => 'US',
        ], $overrides);
    }

    /**
     * The real Xendit provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_xendit_provider_has_its_id(): void
    {
        $provider = $this->xendit_provider();

        $this->assertSame('xendit', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Two Xendit confirmations of one completed Xendit session settle the order once.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_two_xendit_confirmations_of_one_session_apply_once(): void
    {
        $id = $this->create_order()['id'];
        Order::where('id', $id)->update(['payment_provider' => 'xendit']);
        $order = Order::find($id);
        $reference = $id . '-a1b2c3d4e5f6';
        OrderFacade::set_payment_metadata($id, wp_json_encode([
            'reference' => $reference,
            'session_id' => 'ps-123',
            'amount' => (int) $order->invoiced_total,
            'currency' => $order->currency_code,
        ]));
        $session = [
            'payment_session_id' => 'ps-123',
            'status' => 'COMPLETED',
            'reference_id' => $reference,
            'amount' => XenditTransactionBuilder::decimal_amount((int) $order->invoiced_total, (string) $order->currency_code),
            'currency' => $order->currency_code,
            'payment_id' => 'py-456',
        ];
        $provider = $this->xendit_provider($session);
        $body = wp_json_encode(['event' => 'payment_session.completed', 'data' => ['payment_session_id' => 'ps-123', 'reference_id' => $reference]]);

        $this->assertTrue($provider->handle_notification($body));
        $paid_at = Order::find($id)->paid_at;
        $this->assertTrue($provider->handle_notification($body));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('py-456', Order::find($id)->payment_transaction_id);
        $this->assertSame($reference, Order::find($id)->payment_metadata['gateway']['reference']);
        $this->assertSame('ps-123', Order::find($id)->payment_metadata['gateway']['session_id']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * An accepted Xendit refund stays pending with its refund ID, and its webhook completes it.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_xendit_refund_stays_pending_until_its_webhook_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        OrderFacade::set_transaction_id($id, 'py-456');
        Order::where('id', $id)->update(['payment_provider' => 'xendit']);
        $order = Order::find($id);
        $amount = $this->refundable_minor($id);
        $provider = $this->xendit_provider();

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::PENDING, $stored->status);
        $this->assertSame('rfd-123', $stored->refund_id);

        $body = wp_json_encode(['event' => 'refund.succeeded', 'data' => ['refund_id' => $stored->refund_id, 'reference_id' => $id . '-r-' . str_repeat('a', 24)]]);
        $this->assertTrue($provider->handle_notification($body));

        $this->assertSame(RefundStatus::COMPLETED, Order::find($id)->refunds->first()->status);
    }

    /**
     * Make a Xendit provider with a fake client that answers sessions and refunds itself.
     *
     * @param array<string, mixed> $session The session that the fake client returns.
     * @return Xendit
     * @since 1.0.4
     */
    protected function xendit_provider(array $session = [])
    {
        foreach (['XenditConstant', 'XenditRejectedException', 'XenditUnknownResultException', 'XenditClient', 'XenditTransactionBuilder', 'Xendit'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-xendit/src/' . $class . '.php';
        }

        return new class($session) extends Xendit {
            /** @var array<string, mixed> */
            protected array $fake_session;

            public function __construct(array $session)
            {
                $this->fake_session = $session;

                parent::__construct();

                $this->settings['secret_key'] = 'sk_test';
            }

            protected function make_client(string $secret_key): XenditClient
            {
                $session = $this->fake_session;

                return new class($secret_key, $session) extends XenditClient {
                    /** @var array<string, mixed> */
                    protected array $session;

                    public function __construct(string $secret_key, array $session)
                    {
                        parent::__construct($secret_key);

                        $this->session = $session;
                    }

                    public function get_session(string $session_id): array
                    {
                        return $this->session;
                    }

                    public function create_refund(array $payload): array
                    {
                        return ['id' => 'rfd-123', 'status' => 'PENDING'];
                    }

                    public function get_refund(string $refund_id): array
                    {
                        return ['id' => $refund_id, 'status' => 'SUCCEEDED'];
                    }
                };
            }
        };
    }

    /**
     * The real Splitit provider registers under its own ID as an online provider.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_splitit_provider_has_its_id(): void
    {
        $provider = $this->splitit_provider();

        $this->assertSame('splitit', $provider->id());
        $this->assertFalse($provider->is_offline());
    }

    /**
     * Two Splitit confirmations of one authorized plan settle the order once. The webhook finds the
     * order by the plan number that the order carries as its transaction ID.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_two_splitit_confirmations_of_one_plan_apply_once(): void
    {
        $id = $this->create_order()['id'];
        Order::where('id', $id)->update(['payment_provider' => 'splitit']);
        $order = Order::find($id);
        $reference = $id . '-a1b2c3d4e5f6';
        OrderFacade::set_payment_metadata($id, wp_json_encode([
            'reference' => $reference,
            'plan_number' => 'SPLITITPLAN00000001',
            'amount' => (int) $order->invoiced_total,
            'currency' => $order->currency_code,
        ]));
        OrderFacade::set_transaction_id($id, 'splitit-plan:SPLITITPLAN00000001');
        $plan = [
            'InstallmentPlanNumber' => 'SPLITITPLAN00000001',
            'MerchantOrderReference' => $reference,
            'Status' => 'InProgress',
            'Authorization' => ['Status' => 'Succeeded'],
            'PurchaseAmount' => (float) SplititTransactionBuilder::decimal_amount((int) $order->invoiced_total, (string) $order->currency_code),
            'Currency' => $order->currency_code,
        ];
        $provider = $this->splitit_provider($plan);
        $body = wp_json_encode(['InstallmentPlanEventType' => 'PlanCreatedSucceeded', 'InstallmentPlan' => ['InstallmentPlanNumber' => 'SPLITITPLAN00000001']]);

        $this->assertTrue($provider->handle_notification($body));
        $paid_at = Order::find($id)->paid_at;
        $this->assertTrue($provider->handle_notification($body));

        $this->assertSame(PaymentStatus::PAID, Order::find($id)->payment_status);
        $this->assertEquals($paid_at, Order::find($id)->paid_at);
        $this->assertSame('SPLITITPLAN00000001', Order::find($id)->payment_transaction_id);
        $this->assertSame($reference, Order::find($id)->payment_metadata['gateway']['reference']);
        $this->assertSame(1, $this->payment_completed_count($id));
    }

    /**
     * An accepted Splitit refund stays pending with its refund ID, and its webhook completes it once.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_splitit_refund_stays_pending_until_its_webhook_completes_it(): void
    {
        $id = $this->create_order()['id'];
        $this->make_refundable($id);
        OrderFacade::set_transaction_id($id, 'SPLITITPLAN00000002');
        OrderFacade::set_payment_metadata($id, wp_json_encode(['reference' => $id . '-a1b2c3d4e5f6', 'plan_number' => 'SPLITITPLAN00000002']));
        Order::where('id', $id)->update(['payment_provider' => 'splitit']);
        $order = Order::find($id);
        $amount = $this->refundable_minor($id);
        $provider = $this->splitit_provider();

        DB::begin_transaction();
        $refund = $order->refunds()->create(['invoiced_amount' => $amount, 'reason' => 'Test', 'refund_type' => 'full', 'created_at' => Date::now()]);
        $this->assertTrue($provider->refund($order, $refund));
        DB::commit();

        $stored = Order::find($id)->refunds->first();
        $this->assertSame(RefundStatus::PENDING, $stored->status);
        $this->assertSame('splitit-refund-1', $stored->refund_id);

        $body = wp_json_encode([
            'InstallmentPlanEventType' => 'RefundCompleted',
            'RefundId' => 'splitit-refund-1',
            'InstallmentPlanNumber' => 'SPLITITPLAN00000002',
            'ReferenceId' => $id . '-0-' . $amount,
        ]);
        $this->assertTrue($provider->handle_notification($body));
        $this->assertTrue($provider->handle_notification($body));

        $this->assertSame(RefundStatus::COMPLETED, Order::find($id)->refunds->first()->status);
    }

    /**
     * Make a Splitit provider with a fake client that answers plans and refunds itself.
     *
     * @param array<string, mixed> $plan The plan that the fake client returns.
     * @return Splitit
     * @since 1.0.4
     */
    protected function splitit_provider(array $plan = [])
    {
        foreach (['SplititConstant', 'SplititRejectedException', 'SplititUnknownResultException', 'SplititClient', 'SplititTransactionBuilder', 'Splitit'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-splitit/src/' . $class . '.php';
        }

        return new class($plan) extends Splitit {
            /** @var array<string, mixed> */
            protected array $fake_plan;

            public function __construct(array $plan)
            {
                $this->fake_plan = $plan;

                parent::__construct();

                $this->settings['client_id'] = 'client';
                $this->settings['client_secret'] = 'secret';
                $this->settings['api_key'] = 'key';
            }

            protected function make_client(string $client_id, string $client_secret, string $api_key, bool $sandbox): SplititClient
            {
                $plan = $this->fake_plan;

                return new class($client_id, $client_secret, $api_key, $sandbox, $plan) extends SplititClient {
                    /** @var array<string, mixed> */
                    protected array $plan;

                    public function __construct(string $client_id, string $client_secret, string $api_key, bool $sandbox, array $plan)
                    {
                        parent::__construct($client_id, $client_secret, $api_key, $sandbox);

                        $this->plan = $plan;
                    }

                    public function get_plan(string $plan_number): array
                    {
                        if ($this->plan) {
                            return $this->plan;
                        }

                        return ['InstallmentPlanNumber' => $plan_number, 'Refunds' => [['RefundId' => 'splitit-refund-1', 'Status' => 'Success']]];
                    }

                    public function create_refund(string $plan_number, array $payload, string $idempotency_key): array
                    {
                        return ['RefundId' => 'splitit-refund-1'];
                    }
                };
            }
        };
    }
}
