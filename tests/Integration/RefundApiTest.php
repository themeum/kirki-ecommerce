<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\OrderActivityType;
use Kirki\Ecommerce\App\Constants\Order\OrderListStatus;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundItemType;
use Kirki\Ecommerce\App\Constants\Order\RefundReasonType;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Facades\Order as OrderManager;
use Kirki\Ecommerce\App\Facades\OrderActivity;
use Kirki\Ecommerce\App\Jobs\SendRefundToGatewayJob;
use Kirki\Ecommerce\App\Models\Customer;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderActivity as OrderActivityModel;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Models\RefundItem;
use Kirki\Ecommerce\App\Models\Variant;
use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\App\Payment\Providers\PayPal;
use Kirki\Ecommerce\App\Resources\Site\Order\OrderResource as CustomerOrderResource;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\Database\Migrations\AddBaseAmountAndReasonTypeToRefundsTable;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\EnablesPaymentProviders;
use Kirki\Ecommerce\Payments\Billplz;
use Kirki\Ecommerce\Payments\Stripe;
use Kirki\Ecommerce\Tests\Support\RefundingPaymentProvider;
use Kirki\Ecommerce\Tests\Support\RestTestCase;
use Kirki\Ecommerce\Tests\Support\SeedsTestShipping;
use Kirki\Ecommerce\Framework\Queue\QueueManager;
use Kirki\Ecommerce\Framework\Queue\Worker;
use Kirki\Ecommerce\Framework\Supports\Facades\Queue;

use function Kirki\Ecommerce\Framework\app;

/**
 * Covers the refund life cycle through the admin API. Spec: order-refunds.
 *
 * The test order has 2 units worth 100.00 in total and shipping of 10.00.
 */
class RefundApiTest extends RestTestCase
{
    use CreatesTestProducts;
    use EnablesPaymentProviders;
    use SeedsTestShipping;

    /** @var int */
    protected $variant_id;

    /** @var int */
    protected $order_id;

    /** @var int */
    protected $item_id;

    /** @var RefundingPaymentProvider|null */
    protected $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enable_payment_provider();
        $this->seed_base_currency();
        $this->seed_shipping_settings();

        $this->variant_id = $this->default_variant_id($this->create_product());
        Variant::where('id', $this->variant_id)->update(['track_inventory' => true, 'available_quantity' => 100, 'committed_quantity' => 0]);

        $this->order_id = $this->create_order();
        $this->item_id = (int) OrderItem::where('order_id', $this->order_id)->first()->id;
    }

    /**
     * Create an order and set its state and totals.
     *
     * @param string $fulfillment_status Fulfillment status.
     * @param string $payment_status     Payment status.
     * @param int    $quantity           Units of the test variant.
     * @return int Order ID.
     */
    protected function create_order(string $fulfillment_status = FulfillmentStatus::UNFULFILLED, string $payment_status = PaymentStatus::PAID, int $quantity = 2): int
    {
        $address = ['first_name' => 'John', 'last_name' => 'Doe', 'address_line1' => '123 Main St', 'city' => 'New York', 'state' => 'NY', 'postal_code' => '10001', 'country' => 'US'];
        $payload = [
            'items' => [['variant_id' => $this->variant_id, 'quantity' => $quantity]],
            'currency_code' => 'USD',
            'payment_provider' => 'paypal',
            'shipping_method' => 'method-0001',
            'is_manual' => true,
            'customer_first_name' => 'John',
            'customer_last_name' => 'Doe',
            'customer_email' => 'buyer@example.com',
        ];

        foreach ($address as $field => $value) {
            $payload['shipping_' . $field] = $value;
            $payload['billing_' . $field] = $value;
        }

        $id = (int) $this->assert_api_success($this->request('POST', 'orders', $payload), 201)['data']['id'];

        Order::where('id', $id)->update([
            'fulfillment_status' => $fulfillment_status,
            'payment_status' => $payment_status,
            'order_status' => OrderStatus::find_by_pair($fulfillment_status, $payment_status),
            'base_shipping_total' => 1000,
            'base_total' => 11000,
            'invoiced_shipping_total' => 1000,
            'invoiced_total' => 11000,
        ]);
        OrderItem::where('order_id', $id)->update(['base_total' => 10000, 'invoiced_total' => 10000]);

        return $id;
    }

    protected function set_order(array $attributes): void
    {
        Order::where('id', $this->order_id)->update($attributes);
    }

    protected function order(): Order
    {
        return OrderManager::find($this->order_id);
    }

    /** Pay the test order with a gateway that supports refunds. */
    protected function use_gateway(): RefundingPaymentProvider
    {
        $this->gateway = new RefundingPaymentProvider();
        $this->pay_with($this->gateway);

        return $this->gateway;
    }

    protected function pay_with(PaymentProvider $provider): void
    {
        add_filter('kirki_ecommerce_payment_providers', fn($providers) => array_merge($providers, [$provider]));
        Payment::init_registry();
        $this->assertSame($provider, Payment::get_provider($provider->id()));
        $this->set_order(['payment_provider' => $provider->id(), 'payment_transaction_id' => 'PAY-' . $this->order_id]);
    }

    /**
     * Pay the test order with the Stripe add-on. Its client keeps the refunds in `$stripe->refunds->stored`.
     *
     * @return object Fake Stripe client.
     */
    protected function use_stripe()
    {
        foreach (['WebhookEventType', 'Stripe'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-stripe/src/' . $class . '.php';
        }

        $client = (object) ['refunds' => new class {
            /** @var array<string, object> */
            public $stored = [];

            /** @var string */
            public $new_status = 'pending';

            public function create(array $payload)
            {
                $id = 're_' . (count($this->stored) + 1);

                return $this->stored[$id] = (object) ['id' => $id, 'status' => $this->new_status, 'amount' => $payload['amount'], 'payment_intent' => $payload['payment_intent'], 'metadata' => (object) $payload['metadata']];
            }

            public function all(array $query)
            {
                return (object) ['data' => array_reverse(array_values($this->stored))];
            }

            public function retrieve(string $id)
            {
                return $this->stored[$id];
            }

            public function cancel(string $id)
            {
                if ($this->stored[$id]->status !== 'requires_action') {
                    throw new \Exception('Only refunds that require action can be canceled.');
                }

                $this->stored[$id]->status = 'canceled';

                return $this->stored[$id];
            }
        }];

        $this->pay_with(new class ($client) extends Stripe {
            /** @var object */
            protected $fake_client;

            public function __construct($client)
            {
                $this->fake_client = $client;
                parent::__construct();
            }

            protected function get_client()
            {
                return $this->fake_client;
            }

            public function send_event(string $handler, $object): void
            {
                $this->{$handler}($object);
            }
        });

        return $client;
    }

    protected function refund_statuses(): array
    {
        return Refund::where('order_id', $this->order_id)->order_by('id')->get()->map(fn($refund) => $refund->status)->values()->all();
    }

    protected function post_refund(array $body)
    {
        return $this->request('POST', "orders/{$this->order_id}/refunds", $body);
    }

    /** Run the queued gateway calls. */
    protected function run_refund_jobs(): void
    {
        app(Worker::class)->run(['queues' => ['refunds']]);
    }

    /** Request a refund, run its gateway call and return the stored one. */
    protected function create_refund(array $body): Refund
    {
        $this->assert_api_success($this->post_refund($body));
        $this->run_refund_jobs();

        return Refund::with('items')->where('order_id', $this->order_id)->order_by('id', 'desc')->first();
    }

    protected function item_refund(int $quantity, bool $should_restock = false, bool $include_shipping = false): array
    {
        return ['items' => [['order_item_id' => $this->item_id, 'quantity' => $quantity]], 'should_restock' => $should_restock, 'include_shipping' => $include_shipping];
    }

    protected function refund_action(int $refund_id, string $action)
    {
        return $this->request('PATCH', "orders/{$this->order_id}/refunds/{$refund_id}/action", ['action' => $action]);
    }

    protected function complete(Refund $refund): array
    {
        return $this->assert_api_success($this->refund_action($refund->id, 'complete'))['data'];
    }

    protected function stock(): array
    {
        $variant = Variant::find($this->variant_id);

        return [(int) $variant->available_quantity, (int) $variant->committed_quantity];
    }

    protected function assert_stock(int $available, int $committed): void
    {
        $this->assertSame([$available, $committed], $this->stock());
    }

    protected function assert_statuses(string $order_status, string $payment_status, string $fulfillment_status): void
    {
        $order = $this->order();

        $this->assertSame([$order_status, $payment_status, $fulfillment_status], [$order->order_status, $order->payment_status, $order->fulfillment_status]);
    }

    /** @return string[] Refund activity types of the order, oldest first. */
    protected function refund_activities(): array
    {
        return OrderActivityModel::where('order_id', $this->order_id)->order_by('id')->get()
            ->filter(fn($activity) => strpos($activity->activity_type, 'refund') !== false)->pluck('activity_type')->values()->all();
    }

    protected function last_activity(): OrderActivityModel
    {
        return OrderActivityModel::where('order_id', $this->order_id)->order_by('id', 'desc')->first();
    }

    // Data model

    public function test_refund_entries_are_deleted_with_their_refund(): void
    {
        $refund = $this->create_refund($this->item_refund(1, true, true));

        $this->assertSame([RefundItemType::ORDER_ITEM, RefundItemType::SHIPPING], $refund->items->pluck('type')->all());
        $this->assertSame([$refund->items[0]->id], OrderItem::find($this->item_id)->refund_items->pluck('id')->all());

        $refund->delete();
        $this->assertSame(0, RefundItem::where('refund_id', $refund->id)->count());
    }

    // Refundable data

    public function test_refundable_data(): void
    {
        $this->complete($this->create_refund(['base_amount' => 20]));
        $this->create_refund($this->item_refund(1));

        $data = $this->assert_api_success($this->request('GET', "orders/{$this->order_id}/refundable"))['data'];

        $this->assertTrue($data['is_refundable']);
        $this->assertFalse($data['is_gateway_refund']);
        $this->assertTrue($data['can_restock']);
        $this->assertEquals([110, 20, 50, 40], [
            $data['invoiced_total_money_object']['raw'],
            $data['invoiced_refunded_money_object']['raw'],
            $data['invoiced_pending_money_object']['raw'],
            $data['invoiced_refundable_money_object']['raw'],
        ]);
        $this->assertSame([2, 1, 1], [$data['items'][0]['quantity'], $data['items'][0]['refunded_quantity'], $data['items'][0]['refundable_quantity']]);
        $this->assertEquals(50, $data['items'][0]['invoiced_refundable_money_object']['raw']);
        $this->assertTrue($data['shipping']['is_refundable']);
        $this->assertEquals(10, $data['shipping']['invoiced_total_money_object']['raw']);
    }

    public function test_refundable_data_tells_when_a_gateway_processes_the_refund(): void
    {
        $this->use_gateway();
        $this->assertTrue($this->assert_api_success($this->request('GET', "orders/{$this->order_id}/refundable"))['data']['is_gateway_refund']);
    }

    public function test_refundable_data_of_an_unknown_order_is_not_found(): void
    {
        $this->assert_api_error($this->request('GET', 'orders/999999/refundable'), 404);
    }

    // Request

    /**
     * @dataProvider refused_bodies
     *
     * @param array<string, mixed> $body Request body. ITEM stands for the ID of the order item.
     */
    public function test_a_wrong_request_is_refused(array $body): void
    {
        array_walk_recursive($body, function (&$value) {
            $value = $value === 'ITEM' ? $this->item_id : $value;
        });

        $this->assert_api_error($this->post_refund($body), 422);
        $this->assertSame(0, Refund::where('order_id', $this->order_id)->count());
    }

    public function refused_bodies(): array
    {
        $item = ['order_item_id' => 'ITEM', 'quantity' => 1];

        return [
            'empty' => [[]],
            'both kinds' => [['base_amount' => 10, 'items' => [$item]]],
            'amount and shipping' => [['base_amount' => 10, 'include_shipping' => true]],
            'no items' => [['items' => [], 'include_shipping' => false]],
            'zero amount' => [['base_amount' => 0]],
            'negative amount' => [['base_amount' => -5]],
            'amount that is not a number' => [['base_amount' => 'abc']],
            'amount too high' => [['base_amount' => 110.01]],
            'custom amount with restock' => [['base_amount' => 10, 'should_restock' => true]],
            'zero quantity' => [['items' => [['order_item_id' => 'ITEM', 'quantity' => 0]]]],
            'quantity too high' => [['items' => [['order_item_id' => 'ITEM', 'quantity' => 3]]]],
            'item without quantity' => [['items' => [['order_item_id' => 'ITEM']]]],
            'item without ID' => [['items' => [['quantity' => 1]]]],
            'same item twice' => [['items' => [$item, $item]]],
            'reason other without text' => [['base_amount' => 10, 'reason_type' => 'other']],
            'reason other with an empty text' => [['base_amount' => 10, 'reason_type' => 'other', 'reason' => '']],
            'unknown reason type' => [['base_amount' => 10, 'reason_type' => 'bored']],
            'item of another order' => [['items' => [['order_item_id' => 999999, 'quantity' => 1]]]],
        ];
    }

    public function test_custom_amount_refund_is_pending_and_changes_nothing_else(): void
    {
        $refund = $this->create_refund(['order_id' => $this->order_id, 'base_amount' => 10, 'reason' => 'Goodwill']);

        $this->assertSame([RefundStatus::PENDING, 1000, 'Goodwill', 'partial'], [$refund->status, $refund->invoiced_amount, $refund->reason, $refund->refund_type]);
        $this->assertSame([[RefundItemType::CUSTOM, 1000]], $refund->items->map(fn($entry) => [$entry->type, $entry->invoiced_amount])->all());
        $this->assert_statuses(OrderStatus::PAID_UNFULFILLED, PaymentStatus::PAID, FulfillmentStatus::UNFULFILLED);
        $this->assertTrue($this->order()->is_refund_initiated);
        $this->assert_stock(98, 2);
    }

    /** Make the test order an order in another currency than its base currency. */
    protected function use_currency(string $currency_code, float $exchange_rate, int $invoiced_items, int $invoiced_shipping): void
    {
        $this->set_order(['currency_code' => $currency_code, 'exchange_rate' => $exchange_rate, 'invoiced_shipping_total' => $invoiced_shipping, 'invoiced_total' => $invoiced_items + $invoiced_shipping]);
        OrderItem::where('id', $this->item_id)->update(['invoiced_total' => $invoiced_items]);
    }

    /** @return int[] Base and invoiced amount. */
    protected function amounts($record): array
    {
        return [$record->base_amount, $record->invoiced_amount];
    }

    /**
     * The test store has no EUR or JPY currency, so these conversions can use only the rate of the order.
     *
     * @dataProvider converted_amounts
     */
    public function test_a_custom_amount_is_converted_with_the_rate_of_the_order(string $currency_code, float $exchange_rate, int $invoiced_items, int $invoiced_shipping, int $expected): void
    {
        $this->use_currency($currency_code, $exchange_rate, $invoiced_items, $invoiced_shipping);
        $gateway = $this->use_gateway();
        $refund = $this->create_refund(['base_amount' => 10]);

        $this->assertSame([1000, $expected], $this->amounts($refund));
        $this->assertSame([1000, $expected], $this->amounts($refund->items[0]));
        $this->assertSame([$expected], $gateway->refunded_amounts);
    }

    public function converted_amounts(): array
    {
        return [
            'EUR' => ['EUR', 0.9, 9000, 900, 900],
            'JPY, no decimals' => ['JPY', 150, 15000, 1500, 1500],
        ];
    }

    public function test_a_custom_amount_is_read_in_the_base_currency_of_the_order(): void
    {
        // The store uses USD now. The order was placed with the base currency JPY.
        $this->set_order(['base_currency_code' => 'JPY', 'currency_code' => 'JPY']);

        $this->assertSame([500, 500], $this->amounts($this->create_refund(['base_amount' => 500])));
    }

    public function test_items_and_shipping_use_the_stored_amounts_of_each_currency(): void
    {
        $this->use_currency('EUR', 0.9, 9001, 899);
        $refund = $this->create_refund($this->item_refund(1, false, true));

        $this->assertSame([[5000, 4501], [1000, 899]], $refund->items->map(fn($entry) => $this->amounts($entry))->all());
        $this->assertSame([6000, 5400], $this->amounts($refund));
    }

    public function test_several_refunds_end_at_exactly_both_totals(): void
    {
        $this->use_currency('EUR', 0.927, 9270, 927);

        foreach ([33.33, 33.33, 11.11, 0.05] as $amount) {
            $this->create_refund(['base_amount' => $amount]);
        }

        $last = $this->create_refund($this->item_refund(2, false, true));
        $refunds = Refund::where('order_id', $this->order_id)->get();

        $this->assertSame([11000, 10197], [$refunds->sum(fn($refund) => $refund->base_amount), $refunds->sum(fn($refund) => $refund->invoiced_amount)]);
        $this->assertSame($last->invoiced_amount, $last->items->sum(fn($entry) => $entry->invoiced_amount));
        $this->assertSame('full', $last->refund_type);
    }

    public function test_the_response_shows_both_currencies(): void
    {
        $this->use_currency('EUR', 0.9, 9000, 900);
        $data = $this->complete($this->create_refund(['base_amount' => 10]));
        $raw = fn(array $source, string $key) => [$source['base_' . $key . '_money_object']['raw'], $source['invoiced_' . $key . '_money_object']['raw']];

        $this->assertEquals([10, 9], $raw($data['refunds'][0], 'amount'));
        $this->assertEquals([10, 9], $raw($data['refunds'][0]['items'][0], 'amount'));
        $this->assertSame('USD', $data['refunds'][0]['base_amount_money_object']['currency']['code']);
        $this->assertEquals([10, 9], $raw($data['refund_summary'], 'refunded'));
        $this->assertEquals([0, 0], $raw($data['refund_summary'], 'pending'));
        $this->assertEquals([100, 90], $raw($data['refund_summary'], 'refundable'));
        $this->assertEquals([100, 90], $raw($data['refund_summary'], 'net_payment'));

        $refundable = $this->assert_api_success($this->request('GET', "orders/{$this->order_id}/refundable"))['data'];
        $this->assertSame('USD', $refundable['base_currency_code']);
        $this->assertEquals([110, 99], $raw($refundable, 'total'));
        $this->assertEquals([10, 9], $raw($refundable, 'refunded'));
        $this->assertEquals([100, 90], $raw($refundable, 'refundable'));
        $this->assertEquals([100, 90], $raw($refundable['items'][0], 'refundable'));
        $this->assertEquals([10, 9], $raw($refundable['shipping'], 'total'));
    }

    // Reasons

    public function test_a_preset_reason_needs_no_text(): void
    {
        $refund = $this->create_refund(['base_amount' => 10, 'reason_type' => RefundReasonType::CHANGED_MIND]);

        $this->assertSame(RefundReasonType::CHANGED_MIND, $refund->reason_type);
        $this->assertSame(RefundReasonType::CHANGED_MIND, $this->assert_api_success($this->request('GET', "orders/{$this->order_id}"))['data']['refunds'][0]['reason_type']);
    }

    public function test_the_reason_other_keeps_its_text(): void
    {
        $refund = $this->create_refund(['base_amount' => 10, 'reason_type' => RefundReasonType::OTHER, 'reason' => 'Goodwill']);

        $this->assertSame([RefundReasonType::OTHER, 'Goodwill'], [$refund->reason_type, $refund->reason]);
    }

    public function test_the_reason_is_optional(): void
    {
        $this->assertNull($this->create_refund(['base_amount' => 10])->reason_type);
    }

    // Limits

    public function test_an_item_refund_is_capped_to_what_is_left(): void
    {
        $this->create_refund(['base_amount' => 30]);
        $refund = $this->create_refund($this->item_refund(2));

        $this->assertSame([8000, 2, 'full'], [$refund->invoiced_amount, $refund->items[0]->quantity, $refund->refund_type]);
        $this->assert_api_error($this->post_refund(['include_shipping' => true]), 422);
    }

    public function test_the_cap_goes_through_the_entries_with_the_shipping_last(): void
    {
        $this->create_refund(['base_amount' => 30]);
        $refund = $this->create_refund($this->item_refund(1, true, true));
        $this->assertSame([5000, 1000], $refund->items->map(fn($entry) => $entry->base_amount)->all());

        $refund = $this->create_refund($this->item_refund(1, true));
        $this->assertSame([2000, 1, true], [$refund->items[0]->base_amount, $refund->items[0]->quantity, $refund->items[0]->should_restock]);
    }

    public function test_shipping_is_refunded_once(): void
    {
        $this->assertSame([1000, 1000], $this->amounts($this->create_refund(['include_shipping' => true])));
        $this->assertSame('The shipping of this order cannot be refunded.', $this->assert_api_error($this->post_refund(['include_shipping' => true]), 422)['message']);
    }

    public function test_the_removed_routes_do_not_exist(): void
    {
        $refund = $this->create_refund(['base_amount' => 10]);
        $path = "orders/{$this->order_id}/refunds/{$refund->id}";

        $this->assert_api_error($this->request('PUT', $path, ['status' => 'completed']), 404);
        $this->assert_api_error($this->request('DELETE', $path), 404);
        $this->assertSame(RefundStatus::PENDING, Refund::find($refund->id)->status);
    }

    // Migration

    public function test_the_migration_fills_the_base_amount_of_old_refunds(): void
    {
        $refund_of = function (array $order, int $invoiced_amount): int {
            $this->order_id = $this->create_order();
            $this->set_order($order);
            $refund = Refund::create(['order_id' => $this->order_id, 'status' => RefundStatus::COMPLETED, 'invoiced_amount' => $invoiced_amount]);
            Refund::query()->where('id', $refund->id)->update(['updated_at' => '2026-01-02 03:04:05']);

            return $refund->id;
        };
        $expected = [
            $refund_of(['currency_code' => 'EUR', 'base_total' => 10000, 'invoiced_total' => 9000], 1800) => 2000,
            $refund_of(['base_total' => 3, 'invoiced_total' => 2], 1) => 2,
            // WooCommerce import of a JPY order in a USD store: the same number, without exchange.
            $refund_of(['currency_code' => 'JPY', 'base_total' => 100000, 'invoiced_total' => 1000], 1000) => 100000,
            $refund_of(['base_total' => 0, 'invoiced_total' => 0], 500) => 0,
        ];
        $new = $this->create_order();
        $this->order_id = $new;
        $expected[$this->create_refund(['base_amount' => 10])->id] = 1000;

        foreach (['first run', 'second run'] as $run) {
            (new AddBaseAmountAndReasonTypeToRefundsTable())->up();

            foreach ($expected as $id => $base_amount) {
                $this->assertSame($base_amount, Refund::find($id)->base_amount, $run);
            }
        }

        $this->assertSame('2026-01-02 03:04:05', (string) Refund::find(array_key_first($expected))->updated_at);
    }

    /**
     * @dataProvider payment_statuses_without_refund
     */
    public function test_an_unpaid_order_cannot_be_refunded(string $payment_status): void
    {
        $this->set_order(['payment_status' => $payment_status]);

        $this->assertSame('Invalid order status for refund.', $this->assert_api_error($this->post_refund(['base_amount' => 10]), 422)['message']);
    }

    public function payment_statuses_without_refund(): array
    {
        return [[PaymentStatus::UNPAID], [PaymentStatus::FAILED], [PaymentStatus::PENDING]];
    }

    public function test_a_refund_of_an_unknown_order_is_not_found(): void
    {
        $this->assert_api_error($this->request('POST', 'orders/999999/refunds', ['base_amount' => 10]), 404);
    }

    // Gateways

    public function test_the_gateway_gets_the_refund_and_a_webhook_completes_it_once(): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->create_refund($this->item_refund(1, true));

        $this->assertSame([5000], $gateway->refunded_amounts);
        $this->assertSame([RefundStatus::PENDING, 'GATEWAY-' . $refund->id], [$refund->status, $refund->refund_id]);

        $this->logout();
        $gateway->send_webhook($this->order_id, $refund->id);
        $gateway->send_webhook($this->order_id, $refund->id);

        $this->assertSame(RefundStatus::COMPLETED, Refund::find($refund->id)->status);
        $this->assertSame('GATEWAY-' . $refund->id, Refund::find($refund->id)->refund_id);
        $this->assertSame([OrderActivityType::REFUND_REQUESTED, OrderActivityType::PARTIALLY_REFUNDED], $this->refund_activities());
        $this->assertNull($this->last_activity()->created_by);
        $this->assert_stock(99, 1);
    }

    public function test_a_job_is_queued_only_for_a_gateway_that_supports_refunds(): void
    {
        $queue = Queue::fake();

        try {
            $this->assert_api_success($this->post_refund(['base_amount' => 10]));
            $this->assertCount(0, $queue->pushed(SendRefundToGatewayJob::class));

            $this->use_gateway();
            $this->assert_api_success($this->post_refund(['base_amount' => 10]));
            $this->assertCount(1, $queue->pushed(SendRefundToGatewayJob::class));
        } finally {
            static::forget_singleton(QueueManager::class);
        }
    }

    public function test_the_request_does_not_wait_for_the_gateway(): void
    {
        $gateway = $this->use_gateway();
        $data = $this->assert_api_success($this->post_refund(['base_amount' => 10]))['data'];

        $this->assertSame(RefundStatus::PENDING, $data['refunds'][0]['status']);
        $this->assertSame([], $gateway->refunded_amounts);

        $this->run_refund_jobs();
        $this->run_refund_jobs();
        $this->assertSame([1000], $gateway->refunded_amounts);
    }

    /**
     * @dataProvider failed_gateway_calls
     */
    public function test_a_failed_gateway_call_fails_the_refund($error, string $message): void
    {
        $gateway = $this->use_gateway();
        $gateway->refund_result = $error;
        $refund = $this->create_refund(['base_amount' => 10]);

        $this->assertSame(RefundStatus::FAILED, $refund->status);
        $this->assertFalse($this->order()->is_refund_initiated);
        $this->assertSame([OrderActivityType::REFUND_REQUESTED, OrderActivityType::REFUND_FAILED], $this->refund_activities());
        $this->assertSame('Refund of $10.00 failed. ' . $message, OrderActivity::describe($this->last_activity()));

        // The amount is free again, and the call is not repeated.
        $gateway->refund_result = true;
        $this->run_refund_jobs();
        $this->assertSame([], $gateway->refunded_amounts);
        $this->create_refund(['base_amount' => 110]);
    }

    public function failed_gateway_calls(): array
    {
        return [
            'exception' => [new \Exception('Card expired'), 'Card expired'],
            'WP_Error' => [new \WP_Error('refund', 'No balance'), 'No balance'],
            'false' => [false, 'The payment gateway refused the refund.'],
        ];
    }

    public function test_a_gateway_that_finishes_at_once_completes_the_refund(): void
    {
        $this->use_gateway()->refund_result = RefundStatus::COMPLETED;
        $refund = $this->create_refund($this->item_refund(2, true));

        $this->assertSame(RefundStatus::COMPLETED, $refund->status);
        $this->assert_statuses(OrderStatus::REFUNDED_UNFULFILLED, PaymentStatus::REFUNDED, FulfillmentStatus::UNFULFILLED);
        $this->assert_stock(100, 0);
    }

    public function test_a_refund_cancelled_before_its_job_is_not_sent(): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->assert_api_success($this->post_refund(['base_amount' => 10]))['data']['refunds'][0];
        $this->assert_api_success($this->refund_action($refund['id'], 'cancel'));
        $this->run_refund_jobs();

        $this->assertSame([], $gateway->refunded_amounts);
        $this->assertSame('Refund of $10.00 cancelled.', OrderActivity::describe($this->last_activity()));
    }

    public function test_a_gateway_failure_fails_the_refund(): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->create_refund(['base_amount' => 10]);
        $gateway->send_webhook($this->order_id, $refund->id, RefundStatus::FAILED);
        $gateway->send_webhook($this->order_id, $refund->id, RefundStatus::FAILED);

        $this->assertSame([RefundStatus::FAILED], $this->refund_statuses());
        $this->assertSame([OrderActivityType::REFUND_REQUESTED, OrderActivityType::REFUND_FAILED], $this->refund_activities());
    }

    /**
     * @dataProvider refund_transitions
     */
    public function test_a_gateway_result_changes_the_status(string $from, string $to, string $expected): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->create_refund($this->item_refund(1, true));
        $refund->update(['status' => $from]);

        $gateway->send_webhook($this->order_id, $refund->id, $to);

        $this->assertSame([$expected], $this->refund_statuses());
        $this->assertSame($expected === RefundStatus::COMPLETED && $from !== $expected ? 1 : 0, (int) RefundItem::where('refund_id', $refund->id)->first()->restocked_quantity);
        $this->assertSame(in_array($expected, [RefundStatus::PENDING, RefundStatus::COMPLETED], true), $this->order()->is_refund_initiated);
    }

    public function refund_transitions(): array
    {
        [$pending, $completed, $cancelled, $failed] = [RefundStatus::PENDING, RefundStatus::COMPLETED, RefundStatus::CANCELLED, RefundStatus::FAILED];

        return [
            [$pending, $completed, $completed], [$pending, $failed, $failed], [$pending, $cancelled, $cancelled],
            [$completed, $completed, $completed], [$completed, $failed, $failed], [$completed, $cancelled, $cancelled], [$completed, $pending, $completed],
        ];
    }

    /**
     * @dataProvider late_results
     */
    public function test_a_late_gateway_result_updates_a_closed_refund(string $from, string $to, string $expected): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->create_refund($this->item_refund(2, true));
        $gateway->send_webhook($this->order_id, $refund->id, $from);
        $this->assertFalse($this->order()->is_refund_initiated);
        $gateway->send_webhook($this->order_id, $refund->id, $to);

        $this->assertSame([$expected], $this->refund_statuses());
        $this->assertSame($expected === RefundStatus::COMPLETED, $this->order()->payment_status === PaymentStatus::REFUNDED);
        $this->assertSame($expected === RefundStatus::COMPLETED, $this->order()->is_refund_initiated);
        $expected === RefundStatus::COMPLETED ? $this->assert_stock(100, 0) : $this->assert_stock(98, 2);
    }

    public function late_results(): array
    {
        return [
            'success after a cancel' => [RefundStatus::CANCELLED, RefundStatus::COMPLETED, RefundStatus::COMPLETED],
            'failure after a cancel' => [RefundStatus::CANCELLED, RefundStatus::FAILED, RefundStatus::FAILED],
            'success after a failure' => [RefundStatus::FAILED, RefundStatus::COMPLETED, RefundStatus::COMPLETED],
            'cancel after a failure' => [RefundStatus::FAILED, RefundStatus::CANCELLED, RefundStatus::FAILED],
        ];
    }

    public function test_a_late_success_does_not_restock_units_twice(): void
    {
        $gateway = $this->use_gateway();
        $this->create_order(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID, 5);
        $first = $this->create_refund($this->item_refund(1, true));
        $gateway->send_webhook($this->order_id, $first->id, RefundStatus::FAILED);
        $second = $this->create_refund(array_merge($this->item_refund(2, true)));
        $second->items[0]->update(['quantity' => 2, 'restocked_quantity' => 2]);
        $gateway->send_webhook($this->order_id, $first->id);

        $this->assert_stock(93, 7);
        $this->assertSame(0, (int) RefundItem::where('refund_id', $first->id)->first()->restocked_quantity);
    }

    // A completed refund that the gateway takes back

    /**
     * @dataProvider reversed_full_refunds
     */
    public function test_a_completed_refund_that_fails_gives_back_its_changes(string $fulfillment_status, string $kind, string $result): void
    {
        $order_status = OrderStatus::find_by_pair($fulfillment_status, PaymentStatus::PAID);
        $this->set_order(['fulfillment_status' => $fulfillment_status, 'order_status' => $order_status]);
        $this->create_order(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID, 5);
        $before = $this->stock();

        $gateway = $this->use_gateway();
        $refund = $this->create_refund($kind === 'custom' ? ['base_amount' => 100] : $this->item_refund(2, $kind === 'restock'));
        $gateway->send_webhook($this->order_id, $refund->id);
        $completed = $this->stock();
        $this->assert_statuses(OrderStatus::find_by_pair($fulfillment_status, PaymentStatus::REFUNDED), PaymentStatus::REFUNDED, $fulfillment_status);

        $gateway->send_webhook($this->order_id, $refund->id, $result);
        $gateway->send_webhook($this->order_id, $refund->id, $result);

        $this->assertSame([$result], $this->refund_statuses());
        $this->assert_statuses($order_status, PaymentStatus::PAID, $fulfillment_status);
        $this->assertFalse($this->order()->is_refund_initiated);
        $this->assert_stock(...$before);
        $this->assertCount(3, $this->refund_activities());

        // The gateway pays it after all.
        $gateway->send_webhook($this->order_id, $refund->id);
        $this->assert_statuses(OrderStatus::find_by_pair($fulfillment_status, PaymentStatus::REFUNDED), PaymentStatus::REFUNDED, $fulfillment_status);
        $this->assert_stock(...$completed);
    }

    public function reversed_full_refunds(): array
    {
        $cases = [];

        foreach ([FulfillmentStatus::UNFULFILLED, FulfillmentStatus::PROCESSING, FulfillmentStatus::ON_HOLD, FulfillmentStatus::SHIPPED, FulfillmentStatus::DELIVERED] as $fulfillment_status) {
            foreach (['custom', 'restock', 'no restock'] as $kind) {
                $cases["{$fulfillment_status}, {$kind}"] = [$fulfillment_status, $kind, RefundStatus::FAILED];
            }
        }

        return $cases + ['cancelled by the gateway' => [FulfillmentStatus::UNFULFILLED, 'restock', RefundStatus::CANCELLED]];
    }

    public function test_only_the_failed_refund_of_a_refunded_order_is_taken_back(): void
    {
        $gateway = $this->use_gateway();
        $first = $this->create_refund($this->item_refund(1, true));
        $gateway->send_webhook($this->order_id, $first->id);
        $this->assert_stock(99, 1);
        $second = $this->create_refund($this->item_refund(1, true));
        $gateway->send_webhook($this->order_id, $second->id);
        $this->assert_stock(100, 0);

        $gateway->send_webhook($this->order_id, $first->id, RefundStatus::FAILED);

        $this->assertSame([RefundStatus::FAILED, RefundStatus::COMPLETED], $this->refund_statuses());
        $this->assert_statuses(OrderStatus::PARTIALLY_REFUNDED_UNFULFILLED, PaymentStatus::PARTIALLY_REFUNDED, FulfillmentStatus::UNFULFILLED);
        $this->assertTrue($this->order()->is_refund_initiated);
        $this->assert_stock(99, 1);
        $this->assertSame('Refund of $50.00 failed. 1 item taken out of stock again.', OrderActivity::describe($this->last_activity()));
    }

    public function test_a_failed_refund_of_units_that_were_sold_again_is_still_saved(): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->create_refund($this->item_refund(1, true));
        $gateway->send_webhook($this->order_id, $refund->id);
        Variant::where('id', $this->variant_id)->update(['available_quantity' => 0]);

        $gateway->send_webhook($this->order_id, $refund->id, RefundStatus::FAILED);

        $this->assertSame([RefundStatus::FAILED], $this->refund_statuses());
        $this->assert_stock(-1, 2);
    }

    public function test_a_failed_refund_of_a_cancelled_order_does_not_change_the_stock(): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->create_refund($this->item_refund(1, true));
        $gateway->send_webhook($this->order_id, $refund->id);
        $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'cancel-order']));
        $this->assert_stock(100, 0);

        $gateway->send_webhook($this->order_id, $refund->id, RefundStatus::FAILED);

        $this->assertSame([RefundStatus::FAILED], $this->refund_statuses());
        $this->assert_stock(100, 0);
    }

    // Refunds made in the gateway dashboard

    public function test_a_dashboard_refund_is_recorded_once(): void
    {
        $this->use_gateway();
        $this->logout();
        OrderManager::record_gateway_refund($this->order(), 'DASH-1', 2000);
        OrderManager::record_gateway_refund($this->order(), 'DASH-1', 2000);

        $refunds = Refund::with('items')->where('order_id', $this->order_id)->get();
        $this->assertCount(1, $refunds);
        $this->assertSame([RefundStatus::COMPLETED, 'DASH-1', 'partial', null], [$refunds[0]->status, $refunds[0]->refund_id, $refunds[0]->refund_type, $refunds[0]->created_by]);
        $this->assertSame([2000, 2000], $this->amounts($refunds[0]));
        $this->assertSame([RefundItemType::CUSTOM], $refunds[0]->items->pluck('type')->all());
        $this->assertTrue($this->order()->is_refund_initiated);
        $this->assertSame([OrderActivityType::PARTIALLY_REFUNDED], $this->refund_activities());
        $this->assertNull($this->last_activity()->created_by);
        $this->assert_stock(98, 2);
    }

    public function test_a_full_dashboard_refund_marks_the_order_and_is_limited_to_what_is_left(): void
    {
        $this->use_currency('EUR', 0.927, 9270, 927);
        $this->use_gateway();
        OrderManager::record_gateway_refund($this->order(), 'DASH-1', 1000);
        OrderManager::record_gateway_refund($this->order(), 'DASH-2', 99999);
        OrderManager::record_gateway_refund($this->order(), 'DASH-3', 100);

        $refunds = Refund::where('order_id', $this->order_id)->order_by('id')->get();
        $this->assertSame([[1079, 1000], [9921, 9197]], $refunds->map(fn($refund) => $this->amounts($refund))->all());
        $this->assert_statuses(OrderStatus::REFUNDED_UNFULFILLED, PaymentStatus::REFUNDED, FulfillmentStatus::UNFULFILLED);
        $this->assert_stock(100, 0);
    }

    public function test_a_gateway_refund_completes_the_refund_of_the_store(): void
    {
        $this->use_gateway();
        $sent = $this->create_refund($this->item_refund(1, true));
        OrderManager::record_gateway_refund($this->order(), $sent->refund_id, 5000);

        $this->assertSame([RefundStatus::COMPLETED], $this->refund_statuses());
        $this->assert_stock(99, 1);
    }

    public function test_the_result_of_an_unclear_gateway_call_completes_the_failed_refund(): void
    {
        $this->use_gateway()->refund_result = false;
        $refund = $this->create_refund($this->item_refund(1, true));
        OrderManager::record_gateway_refund($this->order(), 'LATE-1', 5000);

        $this->assertSame([RefundStatus::COMPLETED], $this->refund_statuses());
        $this->assertSame('LATE-1', Refund::find($refund->id)->refund_id);
        $this->assert_stock(99, 1);
    }

    // Complete

    public function test_a_merchant_completes_a_manual_refund_once(): void
    {
        $refund = $this->create_refund($this->item_refund(1, true));
        $this->complete($refund);
        $data = $this->complete($refund);

        $this->assertSame(RefundStatus::COMPLETED, $data['refunds'][0]['status']);
        $this->assertSame([OrderActivityType::REFUND_REQUESTED, OrderActivityType::PARTIALLY_REFUNDED], $this->refund_activities());
        $this->assertSame(get_current_user_id(), (int) $this->last_activity()->created_by);
        $this->assertSame('Partial refund of $50.00 issued. 1 item restocked.', OrderActivity::describe($this->last_activity()));
        $this->assert_stock(99, 1);
        $this->assert_statuses(OrderStatus::PARTIALLY_REFUNDED_UNFULFILLED, PaymentStatus::PARTIALLY_REFUNDED, FulfillmentStatus::UNFULFILLED);
    }

    public function test_a_merchant_cannot_change_a_cancelled_or_failed_refund(): void
    {
        foreach ([RefundStatus::CANCELLED, RefundStatus::FAILED] as $status) {
            $refund = $this->create_refund(['base_amount' => 10]);
            $refund->update(['status' => $status]);

            $this->assert_api_error($this->refund_action($refund->id, 'complete'), 422);
            $this->assert_api_error($this->refund_action($refund->id, 'cancel'), 422);
            $this->assertSame($status, Refund::find($refund->id)->status);
        }
    }

    /**
     * @dataProvider fulfillment_statuses
     */
    public function test_a_full_refund_keeps_the_fulfillment_status(string $fulfillment_status): void
    {
        $this->order_id = $this->create_order($fulfillment_status);
        $this->item_id = (int) OrderItem::where('order_id', $this->order_id)->first()->id;

        $data = $this->complete($this->create_refund($this->item_refund(2)));

        $this->assert_statuses(OrderStatus::find_by_pair($fulfillment_status, PaymentStatus::REFUNDED), PaymentStatus::REFUNDED, $fulfillment_status);
        $this->assertNull($this->order()->cancelled_at);
        $this->assertSame('full', $data['refund_summary']['refund_status']);
        $this->assertContains(OrderActivityType::REFUNDED, $this->refund_activities());
    }

    public function fulfillment_statuses(): array
    {
        return [[FulfillmentStatus::UNFULFILLED], [FulfillmentStatus::PROCESSING], [FulfillmentStatus::ON_HOLD], [FulfillmentStatus::SHIPPED], [FulfillmentStatus::DELIVERED], [FulfillmentStatus::CANCELLED]];
    }

    public function test_shipping_does_not_make_a_full_refund_and_can_follow_one(): void
    {
        $this->complete($this->create_refund(['base_amount' => 90]));
        $this->complete($this->create_refund(['include_shipping' => true]));
        $this->assert_statuses(OrderStatus::PARTIALLY_REFUNDED_UNFULFILLED, PaymentStatus::PARTIALLY_REFUNDED, FulfillmentStatus::UNFULFILLED);

        $this->complete($this->create_refund($this->item_refund(2)));
        $this->assert_statuses(OrderStatus::REFUNDED_UNFULFILLED, PaymentStatus::REFUNDED, FulfillmentStatus::UNFULFILLED);
        $this->assert_api_error($this->post_refund(['base_amount' => 1]), 422);
    }

    public function test_shipping_can_be_refunded_after_a_full_refund(): void
    {
        $this->complete($this->create_refund($this->item_refund(2, true)));
        $data = $this->complete($this->create_refund(['include_shipping' => true]));

        $this->assertEquals(0, $data['refund_summary']['invoiced_net_payment_money_object']['raw']);
        $this->assert_statuses(OrderStatus::REFUNDED_UNFULFILLED, PaymentStatus::REFUNDED, FulfillmentStatus::UNFULFILLED);
        $this->assert_stock(100, 0);
    }

    public function test_a_refunded_order_is_not_on_its_way_to_the_customer(): void
    {
        $user_id = static::factory()->user->create();
        $customer = Customer::create(['user_id' => $user_id, 'first_name' => 'John', 'email' => 'john@example.com']);
        $this->set_order(['customer_id' => $customer->id]);
        $product_id = (int) OrderItem::find($this->item_id)->product_id;
        $eligibility = app(ReviewEligibilityService::class);

        $this->assertNotNull($eligibility->find_open_order($product_id, $user_id));
        $this->complete($this->create_refund($this->item_refund(2)));
        $this->assertNull($eligibility->find_open_order($product_id, $user_id));
    }

    // Order actions

    public function test_a_partially_refunded_order_can_be_shipped(): void
    {
        $this->complete($this->create_refund(['base_amount' => 10]));
        $this->create_refund(['base_amount' => 10]);

        $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'mark-as-shipped']));
        $this->assert_statuses(OrderStatus::PARTIALLY_REFUNDED_SHIPPED, PaymentStatus::PARTIALLY_REFUNDED, FulfillmentStatus::SHIPPED);
    }

    public function test_a_refunded_order_can_only_be_archived(): void
    {
        $this->complete($this->create_refund($this->item_refund(2)));

        foreach (['mark-as-shipped', 'cancel-order', 'mark-as-delivered', 'add-tracking', 'remove-tracking'] as $action) {
            $this->assert_api_error($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => $action, 'carrier' => 'DHL', 'tracking_number' => '1']), 422);
        }

        $this->assertNull($this->order()->shipped_at);
        $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'archive-order']));
        $this->assertNotEmpty($this->order()->archived_at);
    }

    /**
     * @dataProvider fulfillment_statuses
     */
    public function test_a_partial_refund_keeps_the_fulfillment_status_and_can_be_taken_back(string $fulfillment_status): void
    {
        $paid = OrderStatus::find_by_pair($fulfillment_status, PaymentStatus::PAID);
        $this->set_order(['fulfillment_status' => $fulfillment_status, 'order_status' => $paid]);
        $gateway = $this->use_gateway();
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assert_statuses($paid, PaymentStatus::PAID, $fulfillment_status);

        $gateway->send_webhook($this->order_id, $refund->id);
        $this->assert_statuses(OrderStatus::find_by_pair($fulfillment_status, PaymentStatus::PARTIALLY_REFUNDED), PaymentStatus::PARTIALLY_REFUNDED, $fulfillment_status);

        $gateway->send_webhook($this->order_id, $refund->id, RefundStatus::FAILED);
        $this->assert_statuses($paid, PaymentStatus::PAID, $fulfillment_status);
    }

    public function test_a_partial_refund_does_not_pay_an_order_that_became_unpaid(): void
    {
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->set_order(['payment_status' => PaymentStatus::UNPAID, 'order_status' => OrderStatus::PENDING]);
        $this->complete($refund);

        $this->assert_statuses(OrderStatus::PENDING, PaymentStatus::UNPAID, FulfillmentStatus::UNFULFILLED);
    }

    public function test_an_order_with_the_old_refunded_status_is_paid_again_when_its_refund_fails(): void
    {
        $gateway = $this->use_gateway();
        $refund = $this->create_refund($this->item_refund(2, true));
        $gateway->send_webhook($this->order_id, $refund->id);
        $this->set_order(['order_status' => OrderStatus::REFUNDED]);

        $data = $this->assert_api_success($this->request('GET', "orders/{$this->order_id}"))['data'];
        $this->assertSame(OrderStatus::REFUNDED, $data['status']);
        $this->assert_api_error($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'archive-order']), 422);

        $gateway->send_webhook($this->order_id, $refund->id, RefundStatus::FAILED);
        $this->assert_statuses(OrderStatus::PAID_UNFULFILLED, PaymentStatus::PAID, FulfillmentStatus::UNFULFILLED);
        $this->assert_stock(98, 2);
    }

    public function test_a_partially_refunded_order_is_delivered_and_cancelled_like_a_paid_order(): void
    {
        $this->complete($this->create_refund(['base_amount' => 10]));
        $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'mark-as-delivered']));
        $this->assert_statuses(OrderStatus::PARTIALLY_REFUNDED_DELIVERED, PaymentStatus::PARTIALLY_REFUNDED, FulfillmentStatus::DELIVERED);
        $this->assert_stock(98, 0);

        $this->order_id = $this->create_order();
        $this->complete($this->create_refund(['base_amount' => 10]));
        $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'cancel-order']));
        $this->assert_statuses(OrderStatus::PARTIALLY_REFUNDED_CANCELLED, PaymentStatus::PARTIALLY_REFUNDED, FulfillmentStatus::CANCELLED);
        $this->assert_stock(98, 0);
    }

    /**
     * @dataProvider refunded_amounts
     */
    public function test_late_payment_messages_do_not_change_a_refunded_order(int $amount): void
    {
        $this->set_order(['paid_at' => '2026-01-01 10:00:00']);
        $this->complete($this->create_refund(['base_amount' => $amount]));
        $before = Order::find($this->order_id);
        $activities = $before->activities()->count();

        $this->assertFalse(OrderManager::mark_payment_as_paid($this->order_id));
        $this->assertFalse(OrderManager::mark_payment_as_unpaid($this->order_id));
        $this->assertFalse(OrderManager::mark_payment_as_failed($this->order_id));

        $after = Order::find($this->order_id);
        $this->assertSame([$before->order_status, $before->payment_status, (string) $before->paid_at], [$after->order_status, $after->payment_status, (string) $after->paid_at]);
        $this->assertSame($activities, $after->activities()->count());
    }

    public function refunded_amounts(): array
    {
        return ['partial' => [10], 'full' => [100]];
    }

    public function test_an_imported_order_with_a_partial_refund_takes_actions(): void
    {
        Refund::create(['order_id' => $this->order_id, 'status' => RefundStatus::COMPLETED, 'invoiced_amount' => 1000, 'base_amount' => 1000, 'refund_type' => 'partial']);
        $this->set_order(['is_refund_initiated' => true, 'payment_metadata' => wp_json_encode(['source' => 'woocommerce'])]);

        $data = $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'mark-as-shipped']))['data'];

        $this->assertSame([], $data['refunds'][0]['items']);
        $this->assertSame('partial', $data['refund_summary']['refund_status']);
    }

    /** The timeline shows the base amount, and each entry keeps both amounts with their currencies. */
    public function test_the_timeline_shows_the_base_amount_of_a_foreign_currency_order(): void
    {
        $this->use_currency('EUR', 0.9, 9000, 900);
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assert_base_activity('Refund of $10.00 requested');
        $this->assert_api_success($this->refund_action($refund->id, 'cancel'));
        $this->assert_base_activity('Refund of $10.00 cancelled.');
        $this->complete($this->create_refund(['base_amount' => 10]));
        $this->assert_base_activity('Partial refund of $10.00 issued.');
    }

    protected function assert_base_activity(string $description): void
    {
        $activity = $this->last_activity();
        $amounts = array_intersect_key($activity->metadata, array_flip(['amount', 'base_amount', 'base_currency_code', 'invoiced_amount', 'currency_code']));

        $this->assertStringStartsWith($description, OrderActivity::describe($activity));
        $this->assertEquals(['base_amount' => 1000, 'base_currency_code' => 'USD', 'invoiced_amount' => 900, 'currency_code' => 'EUR'], $amounts);
    }

    // Cancel

    public function test_a_merchant_cancels_a_manual_refund(): void
    {
        $refund = $this->create_refund($this->item_refund(2, true));
        $data = $this->assert_api_success($this->refund_action($refund->id, 'cancel'))['data'];

        $this->assertSame([RefundStatus::CANCELLED, 1], [$data['refunds'][0]['status'], count($data['refunds'][0]['items'])]);
        $this->assertFalse($data['is_refund_initiated']);
        $this->assertEquals(110, $data['refund_summary']['invoiced_refundable_money_object']['raw']);
        $this->assertSame('Refund of $100.00 cancelled.', OrderActivity::describe($this->last_activity()));
        $this->assertSame(get_current_user_id(), (int) $this->last_activity()->created_by);
        $this->assert_stock(98, 2);
        $this->create_refund($this->item_refund(2));
    }

    public function test_the_order_list_reads_the_refunds_and_not_the_old_column(): void
    {
        $listed = fn() => array_column($this->assert_api_success($this->request('GET', 'orders'))['data']['results'], 'is_refund_initiated', 'id')[$this->order_id];
        $this->set_order(['is_refund_initiated' => true]);
        $this->assertFalse($listed());

        $this->set_order(['is_refund_initiated' => false]);
        $this->create_refund(['base_amount' => 10]);
        $this->assertTrue($listed());
    }

    public function test_a_completed_refund_cannot_be_cancelled(): void
    {
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->complete($refund);

        $this->assert_api_error($this->refund_action($refund->id, 'cancel'), 422);
        $this->assertSame(RefundStatus::COMPLETED, Refund::find($refund->id)->status);
    }

    /**
     * @dataProvider gateway_cancel_answers
     */
    public function test_a_sent_refund_is_cancelled_with_or_without_the_gateway(?string $error, string $description): void
    {
        $this->use_gateway()->cancel_error = $error;
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assert_api_success($this->refund_action($refund->id, 'cancel'));

        $this->assertSame([RefundStatus::CANCELLED], $this->refund_statuses());
        $this->assertSame($description, OrderActivity::describe($this->last_activity()));
    }

    public function gateway_cancel_answers(): array
    {
        return [
            'cancelled' => [null, 'Refund of $10.00 cancelled.'],
            'cannot cancel' => ['unsupported', 'Refund of $10.00 cancelled. Refunding Pay cannot cancel a refund that it already received. The payment gateway can still pay this refund. Check it in the gateway dashboard.'],
        ];
    }

    public function test_a_refund_that_completes_during_the_cancel_stays(): void
    {
        $this->use_gateway()->webhook_status_during_cancel = RefundStatus::COMPLETED;
        $refund = $this->create_refund(['base_amount' => 10]);

        $this->assert_api_error($this->refund_action($refund->id, 'cancel'), 422);
        $this->assertSame(RefundStatus::COMPLETED, Refund::find($refund->id)->status);
    }

    public function test_a_webhook_that_cancels_the_refund_during_the_cancel_is_a_success(): void
    {
        $this->use_gateway()->webhook_status_during_cancel = RefundStatus::CANCELLED;
        $refund = $this->create_refund(['base_amount' => 10]);

        $this->assert_api_success($this->refund_action($refund->id, 'cancel'));
        $this->assertSame([OrderActivityType::REFUND_REQUESTED, OrderActivityType::REFUND_CANCELLED], $this->refund_activities());
    }

    public function test_a_sent_refund_of_a_removed_gateway_is_cancelled_with_a_warning(): void
    {
        $this->set_order(['payment_provider' => 'removed-gateway', 'payment_transaction_id' => 'PAY-' . $this->order_id]);
        $sent = $this->create_refund(['base_amount' => 10]);
        $sent->update(['refund_id' => 'R-1']);

        $this->assert_api_success($this->refund_action($sent->id, 'cancel'));
        $this->assertStringContainsString('can still pay this refund', OrderActivity::describe($this->last_activity()));
    }

    public function test_the_action_endpoint_refuses_a_wrong_action_and_a_wrong_order(): void
    {
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assert_api_error($this->refund_action($refund->id, 'approve'), 422);

        $other_order_id = $this->create_order();

        foreach (['complete', 'cancel'] as $action) {
            $this->assert_api_error($this->request('PATCH', "orders/{$other_order_id}/refunds/{$refund->id}/action", ['action' => $action]), 404);
        }
    }

    // Stock. The order reserves 2 of 100 units; a second order reserves 5 more in the tests that compare.

    public function test_restock_of_a_delivered_order_adds_to_available(): void
    {
        $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'mark-as-delivered']));
        $this->create_order(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID, 5);
        $this->assert_stock(93, 5);

        $refund = $this->create_refund($this->item_refund(1, true));
        $this->complete($refund);

        $this->assert_stock(94, 5);
        $this->assertSame(1, RefundItem::where('refund_id', $refund->id)->first()->restocked_quantity);
    }

    public function test_a_cancelled_order_is_not_restocked_again(): void
    {
        $refund = $this->create_refund($this->item_refund(2, true));
        $this->assert_api_success($this->request('PATCH', "orders/{$this->order_id}/action", ['action' => 'cancel-order']));
        $this->assert_stock(100, 0);
        $this->complete($refund);

        $this->assert_stock(100, 0);
        $this->assertSame(0, RefundItem::where('refund_id', $refund->id)->first()->restocked_quantity);
        $this->assert_statuses(OrderStatus::REFUNDED_CANCELLED, PaymentStatus::REFUNDED, FulfillmentStatus::CANCELLED);
    }

    public function test_untracked_and_deleted_variants_are_not_restocked(): void
    {
        $refund = $this->create_refund($this->item_refund(1, true));
        Variant::where('id', $this->variant_id)->update(['track_inventory' => false]);
        $this->complete($refund);
        $this->assert_stock(98, 2);

        $refund = $this->create_refund($this->item_refund(1, true));
        OrderItem::where('id', $this->item_id)->update(['variant_id' => null]);
        $this->complete($refund);
        $this->assert_stock(98, 2);
    }

    /**
     * @dataProvider ends_of_an_order_after_a_partial_restock
     *
     * @param string $method    HTTP method.
     * @param string $path      Path after the order.
     * @param array  $body      Request body.
     * @param int    $available Expected available quantity.
     */
    public function test_a_partial_restock_keeps_the_reservation_of_other_orders(string $method, string $path, array $body, int $available): void
    {
        $this->create_order(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID, 5);
        $this->assert_stock(93, 7);
        $this->complete($this->create_refund($this->item_refund(1, true)));
        $this->assert_stock(94, 6);

        $this->assert_api_success($this->request($method, "orders/{$this->order_id}{$path}", $body));
        $this->assert_stock($available, 5);
    }

    public function ends_of_an_order_after_a_partial_restock(): array
    {
        return [
            'cancel' => ['PATCH', '/action', ['action' => 'cancel-order'], 95],
            'deliver' => ['PATCH', '/action', ['action' => 'mark-as-delivered'], 94],
            'delete' => ['DELETE', '', [], 95],
        ];
    }

    /**
     * @dataProvider reservations_after_a_full_refund
     *
     * @param string $fulfillment_status Fulfillment status.
     * @param string $kind               Kind of refund.
     * @param int    $available          Expected available quantity.
     */
    public function test_a_refunded_order_holds_no_reserved_stock(string $fulfillment_status, string $kind, int $available): void
    {
        $this->set_order(['fulfillment_status' => $fulfillment_status, 'order_status' => OrderStatus::find_by_pair($fulfillment_status, PaymentStatus::PAID)]);
        $this->create_order(FulfillmentStatus::UNFULFILLED, PaymentStatus::PAID, 5);

        $this->complete($this->create_refund($kind === 'custom' ? ['base_amount' => 100] : $this->item_refund(2, $kind === 'restock')));
        $this->assert_stock($available, 5);

        // Deleting the refunded order must not touch the stock again.
        $this->assert_api_success($this->request('DELETE', "orders/{$this->order_id}"));
        $this->assert_stock($available, 5);
    }

    public function reservations_after_a_full_refund(): array
    {
        return [
            'unfulfilled, custom amount' => [FulfillmentStatus::UNFULFILLED, 'custom', 95],
            'unfulfilled, restock' => [FulfillmentStatus::UNFULFILLED, 'restock', 95],
            'unfulfilled, no restock' => [FulfillmentStatus::UNFULFILLED, 'no restock', 93],
            'shipped, custom amount' => [FulfillmentStatus::SHIPPED, 'custom', 93],
            'shipped, restock' => [FulfillmentStatus::SHIPPED, 'restock', 95],
            'shipped, no restock' => [FulfillmentStatus::SHIPPED, 'no restock', 93],
        ];
    }

    public function test_units_released_by_a_full_refund_are_not_restocked_again(): void
    {
        $this->complete($this->create_refund(['base_amount' => 100]));
        $this->assert_stock(100, 0);

        $this->assertFalse($this->assert_api_success($this->request('GET', "orders/{$this->order_id}/refundable"))['data']['can_restock']);
        $refund = $this->create_refund($this->item_refund(2, true));
        $this->assertSame(1000, $refund->invoiced_amount);
        $this->complete($refund);
        $this->assert_stock(100, 0);
    }

    // Order response, customer view and list

    public function test_order_response_shows_entries_and_summary(): void
    {
        $this->complete($this->create_refund($this->item_refund(1, true, true)));
        $this->create_refund(['base_amount' => 5]);

        $data = $this->assert_api_success($this->request('GET', "orders/{$this->order_id}"))['data'];
        $summary = $data['refund_summary'];

        $this->assertSame('partial', $summary['refund_status']);
        $this->assertEquals([60, 5, 45, 50], [
            $summary['invoiced_refunded_money_object']['raw'],
            $summary['invoiced_pending_money_object']['raw'],
            $summary['invoiced_refundable_money_object']['raw'],
            $summary['invoiced_net_payment_money_object']['raw'],
        ]);
        $this->assertSame([RefundItemType::ORDER_ITEM, $this->item_id, 1, true, 1], [
            $data['refunds'][0]['items'][0]['type'],
            $data['refunds'][0]['items'][0]['order_item_id'],
            $data['refunds'][0]['items'][0]['quantity'],
            $data['refunds'][0]['items'][0]['should_restock'],
            $data['refunds'][0]['items'][0]['restocked_quantity'],
        ]);
        $this->assertSame(RefundItemType::SHIPPING, $data['refunds'][0]['items'][1]['type']);
    }

    public function test_the_customer_sees_no_refund_entries_or_activities(): void
    {
        $refund = $this->create_refund($this->item_refund(1));
        $this->complete($refund);

        $data = json_decode(wp_json_encode(CustomerOrderResource::make($this->order())), true);

        $this->assertArrayNotHasKey('refund_summary', $data);
        $this->assertArrayNotHasKey('items', $data['refunds'][0]);
        $this->assertSame([], array_filter(OrderActivityType::customer_visible(), fn($type) => strpos($type, 'refund') !== false));
    }

    public function test_the_refund_requested_filter_lists_orders_with_a_pending_refund(): void
    {
        $listed = fn() => in_array($this->order_id, array_column($this->assert_api_success($this->request('GET', 'orders', ['status' => OrderListStatus::REFUND_REQUESTED]))['data']['results'], 'id'));
        $this->assertFalse($listed());

        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assertTrue($listed());

        $this->complete($refund);
        $this->assertFalse($listed());
    }

    public function test_a_partially_refunded_order_counts_as_paid_for_the_customer(): void
    {
        $customer = Customer::create(['first_name' => 'John', 'email' => 'spent@example.com']);
        $this->set_order(['customer_id' => $customer->id]);
        $spent = fn() => array_column($this->assert_api_success($this->request('GET', 'customers', ['limit' => 50]))['data']['results'], 'base_amount_spent', 'id')[$customer->id];
        $this->assertEquals(110, $spent());

        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assertEquals(110, $spent());

        $this->complete($refund);
        $this->assertEquals(100, $spent());
        $this->assertNull((new CustomerOrderResource($this->order()))->resolve_payment_next_step());
    }

    public function test_the_customer_amount_spent_leaves_out_completed_refunds(): void
    {
        $customer = Customer::create(['first_name' => 'Jane', 'email' => 'net-spent@example.com']);
        $other = Customer::create(['first_name' => 'Joe', 'email' => 'other-spent@example.com']);
        $add_order = function (Customer $buyer, string $payment_status, int $base_total, array $refunds = []) {
            $order = Order::create(['customer_id' => $buyer->id, 'currency_code' => 'USD', 'base_currency_code' => 'USD', 'payment_status' => $payment_status, 'base_total' => $base_total]);

            foreach ($refunds as [$status, $amount]) {
                Refund::create(['order_id' => $order->id, 'status' => $status, 'base_amount' => $amount, 'invoiced_amount' => $amount]);
            }
        };

        // 100 - 20 - 10 = 70. Pending, failed and cancelled refunds do not count.
        $add_order($customer, PaymentStatus::PARTIALLY_REFUNDED, 10000, [
            [RefundStatus::COMPLETED, 2000],
            [RefundStatus::COMPLETED, 1000],
            [RefundStatus::PENDING, 500],
            [RefundStatus::FAILED, 500],
            [RefundStatus::CANCELLED, 500],
        ]);
        // All items are refunded, and the shipping of 10 is kept.
        $add_order($customer, PaymentStatus::REFUNDED, 6000, [[RefundStatus::COMPLETED, 5000]]);
        // Imported without a refund record.
        $add_order($customer, PaymentStatus::REFUNDED, 4000);
        $add_order($customer, PaymentStatus::UNPAID, 3000);
        $add_order($other, PaymentStatus::PAID, 7500);

        $spent = function (string $direction) use ($customer, $other) {
            $results = $this->assert_api_success($this->request('GET', 'customers', ['limit' => 50, 'sort_by' => 'base_amount_spent', 'sort_order' => $direction]))['data']['results'];

            return array_intersect_key(array_column($results, 'base_amount_spent', 'id'), [$customer->id => true, $other->id => true]);
        };

        $this->assertEquals([$customer->id => 80, $other->id => 75], $spent('desc'));
        $this->assertSame([$customer->id, $other->id], array_keys($spent('desc')));
        $this->assertSame([$other->id, $customer->id], array_keys($spent('asc')));
    }

    public function test_the_refund_state_and_its_filters(): void
    {
        $listed = fn(array $query) => array_column($this->assert_api_success($this->request('GET', 'orders', $query))['data']['results'], 'refund_state', 'id');
        $assert_state = function (?string $state) use ($listed) {
            $this->assertSame($state, $listed([])[$this->order_id]);
            $this->assertSame($state, $this->assert_api_success($this->request('GET', "orders/{$this->order_id}"))['data']['refund_state']);
            $this->assertSame($state === RefundStatus::FAILED, array_key_exists($this->order_id, $listed(['status' => OrderListStatus::REFUND_FAILED])));
        };
        $assert_state(null);

        $failed = $this->create_refund(['base_amount' => 10]);
        $assert_state(RefundStatus::PENDING);
        $failed->update(['status' => RefundStatus::FAILED]);
        $assert_state(RefundStatus::FAILED);

        $second = $this->create_refund(['base_amount' => 10]);
        $assert_state(RefundStatus::PENDING);
        $this->complete($second);
        $assert_state(null);

        $this->assertArrayHasKey($this->order_id, $listed(['status' => OrderListStatus::PARTIALLY_REFUNDED]));
        $this->assertArrayHasKey($this->order_id, $listed(['payment_status' => PaymentStatus::PARTIALLY_REFUNDED]));
        $this->assertArrayNotHasKey($this->order_id, $listed(['status' => OrderListStatus::REFUNDED]));

        $this->complete($this->create_refund(['base_amount' => 90]));
        $this->assertArrayHasKey($this->order_id, $listed(['status' => OrderListStatus::REFUNDED]));
        $this->assertArrayNotHasKey($this->order_id, $listed(['status' => OrderListStatus::PARTIALLY_REFUNDED]));
    }

    public function test_the_order_list_runs_the_same_number_of_queries_for_more_orders(): void
    {
        $count = function (): int {
            global $wpdb;
            $before = $wpdb->num_queries;
            $this->assert_api_success($this->request('GET', 'orders'));

            return $wpdb->num_queries - $before;
        };
        $this->create_refund(['base_amount' => 10]);
        $count();
        $single = $count();

        for ($i = 0; $i < 4; $i++) {
            $this->order_id = $this->create_order();
            $this->create_refund(['base_amount' => 10]);
        }

        $count();
        $this->assertSame($single, $count());
    }

    // Gateway add-ons.

    public function test_stripe_confirms_every_refund_of_a_charge(): void
    {
        $stripe = $this->use_stripe();
        $first = $this->create_refund(['base_amount' => 10]);
        $this->create_refund(['base_amount' => 20]);
        $this->assertSame('re_1', $first->refund_id);

        // A refund from the Stripe dashboard has no request ID.
        $stripe->refunds->stored['re_3'] = (object) ['id' => 're_3', 'status' => 'succeeded', 'amount' => 100, 'metadata' => (object) []];
        $stripe->refunds->stored['re_1']->status = 'succeeded';
        $stripe->refunds->stored['re_2']->status = 'succeeded';
        $charge = (object) ['id' => 'ch_1', 'payment_intent' => 'PAY-' . $this->order_id];
        Payment::get_provider('stripe')->send_event('handle_refunded', $charge);
        $activities = count($this->refund_activities());
        Payment::get_provider('stripe')->send_event('handle_refunded', $charge);

        $this->assertSame([RefundStatus::COMPLETED, RefundStatus::COMPLETED, RefundStatus::COMPLETED], $this->refund_statuses());
        $this->assertCount($activities, $this->refund_activities());
        $dashboard_refund = Refund::where('refund_id', 're_3')->first();
        $this->assertSame(100, (int) $dashboard_refund->invoiced_amount);
        $this->assertSame([RefundItemType::CUSTOM], RefundItem::where('refund_id', $dashboard_refund->id)->get()->map(fn($item) => $item->type)->all());
    }

    public function test_stripe_takes_back_a_completed_refund(): void
    {
        $stripe = $this->use_stripe();
        $this->create_refund(['base_amount' => 10]);
        $stripe->refunds->stored['re_9'] = (object) ['id' => 're_9', 'status' => 'succeeded', 'amount' => 100, 'metadata' => (object) []];
        $stripe->refunds->stored['re_1']->status = 'succeeded';
        $charge = (object) ['id' => 'ch_1', 'payment_intent' => 'PAY-' . $this->order_id];
        Payment::get_provider('stripe')->send_event('handle_refunded', $charge);
        $this->assertSame([RefundStatus::COMPLETED, RefundStatus::COMPLETED], $this->refund_statuses());

        $stripe->refunds->stored['re_1']->status = 'failed';
        $stripe->refunds->stored['re_9']->status = 'failed';
        Payment::get_provider('stripe')->send_event('handle_refunded', $charge);

        $this->assertSame([RefundStatus::FAILED, RefundStatus::FAILED], $this->refund_statuses());
    }

    /**
     * @dataProvider stripe_refund_results
     */
    public function test_stripe_reports_the_result_of_a_pending_refund(string $status, array $expected): void
    {
        $stripe = $this->use_stripe();
        $this->create_refund(['base_amount' => 10]);
        $event_object = clone $stripe->refunds->stored['re_1'];
        $stripe->refunds->stored['re_1']->status = $status;

        Payment::get_provider('stripe')->send_event('handle_refund_updated', $event_object);

        $this->assertSame($expected, $this->refund_statuses());
    }

    public function stripe_refund_results(): array
    {
        return [
            'succeeded' => ['succeeded', [RefundStatus::COMPLETED]],
            'failed' => ['failed', [RefundStatus::FAILED]],
            'canceled' => ['canceled', [RefundStatus::CANCELLED]],
            'pending' => ['pending', [RefundStatus::PENDING]],
            'requires action' => ['requires_action', [RefundStatus::PENDING]],
        ];
    }

    public function test_stripe_cancels_a_refund_that_waits_for_the_customer(): void
    {
        $stripe = $this->use_stripe();
        $stripe->refunds->new_status = 'requires_action';
        $refund = $this->create_refund(['base_amount' => 10]);

        $this->assert_api_success($this->refund_action($refund->id, 'cancel'));

        $this->assertSame('canceled', $stripe->refunds->stored['re_1']->status);
        $this->assertSame([RefundStatus::CANCELLED], $this->refund_statuses());
    }

    public function test_a_refund_that_stripe_does_not_cancel_is_cancelled_and_can_still_succeed(): void
    {
        $stripe = $this->use_stripe();
        $refund = $this->create_refund(['base_amount' => 10]);

        $this->assert_api_success($this->refund_action($refund->id, 'cancel'));
        $this->assertSame([RefundStatus::CANCELLED], $this->refund_statuses());

        $stripe->refunds->stored['re_1']->status = 'succeeded';
        Payment::get_provider('stripe')->send_event('handle_refund_updated', $stripe->refunds->stored['re_1']);
        $this->assertSame([RefundStatus::COMPLETED], $this->refund_statuses());
    }

    /**
     * Pay the test order with PayPal, and answer each PayPal request.
     *
     * @param array $refund_answers PayPal answers to the refund requests, in order.
     * @return \ArrayObject The refund requests that were sent.
     */
    protected function use_paypal(array $refund_answers): \ArrayObject
    {
        $this->pay_with(new class extends PayPal {
            public function __construct()
            {
                parent::__construct();
                $this->is_enabled = true;
                $this->settings = array_merge($this->settings, ['is_enabled' => true, 'client_id' => 'client', 'client_secret' => 'secret']);
            }

            public function send_event(string $handler, array $resource): void
            {
                $this->{$handler}(['resource' => $resource]);
            }
        });
        $requests = new \ArrayObject();

        add_filter('pre_http_request', function ($response, $request, $url) use ($requests, &$refund_answers) {
            $body = ['access_token' => 'token'];

            if (strpos($url, '/refund') !== false) {
                $requests[] = $request;
                $body = array_shift($refund_answers);
            }

            return ['headers' => [], 'body' => wp_json_encode($body), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
        }, 10, 3);

        return $requests;
    }

    protected function paypal_refund(string $id, string $status, string $amount = '10.00'): array
    {
        return [
            'id' => $id,
            'status' => $status,
            'amount' => ['value' => $amount, 'currency_code' => 'USD'],
            'links' => [['rel' => 'up', 'href' => 'https://api.paypal.com/v2/payments/captures/PAY-' . $this->order_id]],
        ];
    }

    public function test_paypal_stores_the_refund_id_and_completes_the_refund_once(): void
    {
        $this->use_paypal([$this->paypal_refund('PR-1', 'PENDING')]);
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assertSame(['PR-1', RefundStatus::PENDING], [$refund->refund_id, $refund->status]);

        Payment::get_provider('paypal')->send_event('handle_payment_capture_refunded', $this->paypal_refund('PR-1', 'COMPLETED'));
        $activities = count($this->refund_activities());
        Payment::get_provider('paypal')->send_event('handle_payment_capture_refunded', $this->paypal_refund('PR-1', 'COMPLETED'));

        $this->assertSame([RefundStatus::COMPLETED], $this->refund_statuses());
        $this->assertCount($activities, $this->refund_activities());
    }

    public function test_paypal_records_a_dashboard_refund(): void
    {
        $this->use_paypal([]);

        Payment::get_provider('paypal')->send_event('handle_payment_capture_refunded', $this->paypal_refund('PR-9', 'COMPLETED', '12.50'));

        $refund = Refund::where('order_id', $this->order_id)->first();
        $this->assertSame([RefundStatus::COMPLETED, 1250, 'PR-9'], [$refund->status, (int) $refund->invoiced_amount, $refund->refund_id]);
    }

    public function test_paypal_reports_a_failed_refund(): void
    {
        $this->use_paypal([$this->paypal_refund('PR-1', 'PENDING')]);
        $this->create_refund(['base_amount' => 10]);

        Payment::get_provider('paypal')->send_event('handle_payment_refund_failed', $this->paypal_refund('PR-1', 'FAILED'));
        Payment::get_provider('paypal')->send_event('handle_payment_refund_failed', $this->paypal_refund('PR-2', 'FAILED'));

        $this->assertSame([RefundStatus::FAILED], $this->refund_statuses());
    }

    public function test_paypal_gets_the_same_key_for_a_second_try_after_a_failed_refund_only(): void
    {
        $requests = $this->use_paypal([$this->paypal_refund('PR-1', 'FAILED'), $this->paypal_refund('PR-2', 'PENDING'), $this->paypal_refund('PR-3', 'PENDING')]);

        foreach ([1, 2, 3] as $try) {
            $this->create_refund(['base_amount' => 10]);
        }

        $this->assertSame([RefundStatus::FAILED, RefundStatus::PENDING, RefundStatus::PENDING], $this->refund_statuses());
        $keys = array_map(fn($request) => $request['headers']['PayPal-Request-Id'], $requests->getArrayCopy());
        $this->assertSame($keys[0], $keys[1]);
        $this->assertNotSame($keys[1], $keys[2]);
    }

    public function test_the_merchant_settles_a_billplz_refund(): void
    {
        foreach (['BillplzConstant', 'BillplzRejectedException', 'BillplzUnknownResultException', 'BillplzClient', 'BillplzTransactionBuilder', 'Billplz'] as $class) {
            require_once dirname(__DIR__, 2) . '/payments/kirki-ecommerce-billplz/src/' . $class . '.php';
        }

        $this->pay_with(new Billplz());
        $refund = $this->create_refund(['base_amount' => 10]);
        $this->assertSame([RefundStatus::PENDING], $this->refund_statuses());

        $this->complete($refund);
        $this->assertSame([RefundStatus::COMPLETED], $this->refund_statuses());
    }
}
