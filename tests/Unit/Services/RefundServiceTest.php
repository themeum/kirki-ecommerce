<?php

namespace Kirki\Ecommerce\Tests\Unit\Services;

use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundItemType;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundType;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundItemDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Models\RefundItem;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Tests\Unit\TestCase;

use function Kirki\Ecommerce\Framework\collection;

class RefundServiceTest extends TestCase
{
    /** @var RefundService */
    protected $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RefundService();
    }

    /**
     * Make a paid order. The invoiced amounts are twice the base amounts.
     *
     * @param int                             $shipping Shipping total.
     * @param array<int, array{0: int, 1: int}> $items    Quantity and paid total, keyed by order item ID.
     * @param Refund[]                        $refunds  Refunds of the order.
     * @return Order
     */
    protected function make_order(int $shipping, array $items, array $refunds = []): Order
    {
        $order = new Order([
            'payment_status' => PaymentStatus::PAID,
            'base_shipping_total' => $shipping,
            'base_total' => $shipping + array_sum(array_column($items, 1)),
            'invoiced_shipping_total' => 2 * $shipping,
            'invoiced_total' => 2 * ($shipping + array_sum(array_column($items, 1))),
        ]);
        $order_items = [];

        foreach ($items as $id => [$quantity, $total]) {
            $item = new OrderItem(['quantity' => $quantity, 'base_total' => $total, 'invoiced_total' => 2 * $total, 'product_name' => 'Item ' . $id]);
            $item->id = $id;
            $order_items[] = $item;
        }

        $order->set_relation('items', collection($order_items));
        $order->set_relation('refunds', collection($refunds));

        return $order;
    }

    /**
     * Make a refund from its entries.
     *
     * @param array<int, array<string, mixed>> $entries Entry attributes.
     * @param string                           $status  Refund status.
     * @return Refund
     */
    protected function make_refund(array $entries, string $status = RefundStatus::COMPLETED): Refund
    {
        $refund = new Refund(['status' => $status, 'base_amount' => array_sum(array_column($entries, 'base_amount')), 'invoiced_amount' => array_sum(array_column($entries, 'invoiced_amount'))]);
        $refund->set_relation('items', collection(array_map(fn($entry) => new RefundItem($entry), $entries)));

        return $refund;
    }

    protected function custom(int $amount): array
    {
        return ['type' => RefundItemType::CUSTOM, 'base_amount' => $amount, 'invoiced_amount' => 2 * $amount];
    }

    protected function shipping(int $amount): array
    {
        return ['type' => RefundItemType::SHIPPING, 'base_amount' => $amount, 'invoiced_amount' => 2 * $amount];
    }

    protected function item(int $id, int $quantity, int $amount): array
    {
        return ['type' => RefundItemType::ORDER_ITEM, 'order_item_id' => $id, 'quantity' => $quantity, 'base_amount' => $amount, 'invoiced_amount' => 2 * $amount];
    }

    public function test_refundable_total_subtracts_pending_and_completed_refunds(): void
    {
        $order = $this->make_order(1000, [1 => [1, 9000]], [
            $this->make_refund([$this->custom(2000)]),
            $this->make_refund([$this->custom(3000)], RefundStatus::PENDING),
            $this->make_refund([$this->custom(500)], RefundStatus::CANCELLED),
            $this->make_refund([$this->custom(700)], RefundStatus::FAILED),
        ]);

        $this->assertSame(2000, $this->service->get_completed_total($order, RefundService::BASE));
        $this->assertSame(3000, $this->service->get_pending_total($order, RefundService::BASE));
        $this->assertSame(5000, $this->service->get_refundable_total($order, RefundService::BASE));
        $this->assertSame([4000, 6000, 10000], [
            $this->service->get_completed_total($order, RefundService::INVOICED),
            $this->service->get_pending_total($order, RefundService::INVOICED),
            $this->service->get_refundable_total($order, RefundService::INVOICED),
        ]);
    }

    public function test_an_order_is_refundable_while_it_is_paid_and_money_is_left(): void
    {
        $order = $this->make_order(0, [1 => [1, 1000]]);
        $this->assertTrue($this->service->is_refundable($order));

        $order->payment_status = PaymentStatus::REFUNDED;
        $this->assertTrue($this->service->is_refundable($order));

        $order->payment_status = PaymentStatus::UNPAID;
        $this->assertFalse($this->service->is_refundable($order));

        $this->assertFalse($this->service->is_refundable($this->make_order(0, [1 => [1, 1000]], [$this->make_refund([$this->custom(1000)], RefundStatus::PENDING)])));
    }

    public function test_unit_amounts_add_up_to_the_paid_total(): void
    {
        $this->assertSame(5836, $this->service->get_item_amount($this->make_order(0, [1 => [2, 11671]]), new OrderItem(['quantity' => 2, 'base_total' => 11671]), 1, RefundService::BASE));

        $order = $this->make_order(0, [1 => [2, 11671]], [$this->make_refund([$this->item(1, 1, 5836)], RefundStatus::PENDING)]);
        $this->assertSame(1, $this->service->get_refunded_quantity($order, $order->items->first()));
        $this->assertSame(5835, $this->service->get_item_amount($order, $order->items->first(), 1, RefundService::BASE));
    }

    public function test_any_split_of_the_units_adds_up_in_both_currencies(): void
    {
        foreach ([[3, 1000, 927], [7, 9999, 10001], [6, 1, 150], [5, 0, 0]] as [$quantity, $base_total, $invoiced_total]) {
            $refunds = [];
            $sums = [RefundService::BASE => 0, RefundService::INVOICED => 0];

            for ($unit = 0; $unit < $quantity; $unit++) {
                $order = $this->make_order(0, [1 => [$quantity, $base_total]], $refunds);
                $item = $order->items->first();
                $item->invoiced_total = $invoiced_total;

                foreach ($sums as $currency => $sum) {
                    $amount = $this->service->get_item_amount($order, $item, 1, $currency);
                    $this->assertGreaterThanOrEqual(0, $amount);
                    $sums[$currency] += $amount;
                }

                $refunds[] = $this->make_refund([$this->item(1, 1, 0)]);
            }

            $this->assertSame([$base_total, $invoiced_total], array_values($sums));
        }
    }

    public function test_shipping_is_refundable_once(): void
    {
        $this->assertTrue($this->service->is_shipping_refundable($this->make_order(1000, [1 => [1, 5000]])));
        $this->assertFalse($this->service->is_shipping_refundable($this->make_order(1000, [1 => [1, 5000]], [$this->make_refund([$this->shipping(1000)], RefundStatus::PENDING)])));
    }

    public function test_free_shipping_is_not_refundable(): void
    {
        $this->assertFalse($this->service->is_shipping_refundable($this->make_order(0, [1 => [1, 5000]])));
    }

    public function test_all_items_without_shipping_are_a_full_refund(): void
    {
        $refund = $this->make_refund([$this->item(1, 1, 10000)]);

        $this->assertTrue($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 10000]], [$refund])));
    }

    public function test_refunded_shipping_does_not_count_towards_a_full_refund(): void
    {
        $refund = $this->make_refund([$this->item(1, 9, 9000), $this->shipping(1000)]);

        $this->assertFalse($this->service->is_fully_refunded($this->make_order(1000, [1 => [10, 10000]], [$refund])));
    }

    public function test_a_refund_without_entries_counts_as_item_money(): void
    {
        $refund = $this->make_refund([]);
        $refund->base_amount = 10000;

        $this->assertTrue($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 10000]], [$refund])));
    }

    public function test_pending_refunds_do_not_make_a_full_refund(): void
    {
        $order = $this->make_order(0, [1 => [1, 10000]], [$this->make_refund([$this->custom(10000)], RefundStatus::PENDING)]);

        $this->assertFalse($this->service->is_fully_refunded($order));
    }

    /**
     * @dataProvider new_refunds
     *
     * @param int                               $shipping Shipping total. The items cost 10000.
     * @param int                               $refunded Custom amount of an earlier pending refund.
     * @param array<int, array<string, mixed>>  $entries  Entries of the new refund.
     * @param string                            $expected RefundType value.
     */
    public function test_the_type_of_a_new_refund(int $shipping, int $refunded, array $entries, string $expected): void
    {
        $refunds = $refunded > 0 ? [$this->make_refund([$this->custom($refunded)], RefundStatus::PENDING)] : [];

        $this->assertSame($expected, $this->service->get_refund_type($this->make_order($shipping, [1 => [1, 10000]], $refunds), CreateRefundItemDTO::from_list($entries)));
    }

    public function new_refunds(): array
    {
        return [
            'all items' => [1000, 0, [$this->item(1, 1, 10000)], RefundType::FULL],
            'a part' => [1000, 0, [$this->custom(9999)], RefundType::PARTIAL],
            'shipping does not count' => [1000, 0, [$this->custom(9000), $this->shipping(1000)], RefundType::PARTIAL],
            'the last part' => [1000, 4000, [$this->custom(6000)], RefundType::FULL],
            'after the items are covered' => [1000, 10000, [$this->shipping(1000)], RefundType::PARTIAL],
        ];
    }

    public function test_an_order_with_free_items_is_full_when_the_shipping_is_refunded(): void
    {
        $this->assertFalse($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 0]])));
        $this->assertTrue($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 0]], [$this->make_refund([$this->shipping(1000)])])));
    }
}
