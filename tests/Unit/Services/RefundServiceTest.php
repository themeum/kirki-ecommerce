<?php

namespace Kirki\Ecommerce\Tests\Unit\Services;

use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundItemType;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundType;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Models\RefundItem;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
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
     * Make a paid order.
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
            'invoiced_shipping_total' => $shipping,
            'invoiced_total' => $shipping + array_sum(array_column($items, 1)),
        ]);
        $order_items = [];

        foreach ($items as $id => [$quantity, $total]) {
            $item = new OrderItem(['quantity' => $quantity, 'invoiced_total' => $total, 'product_name' => 'Item ' . $id]);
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
        $refund = new Refund(['status' => $status, 'invoiced_amount' => array_sum(array_column($entries, 'invoiced_amount'))]);
        $refund->set_relation('items', collection(array_map(fn($entry) => new RefundItem($entry), $entries)));

        return $refund;
    }

    protected function custom(int $amount): array
    {
        return ['type' => RefundItemType::CUSTOM, 'invoiced_amount' => $amount];
    }

    protected function shipping(int $amount): array
    {
        return ['type' => RefundItemType::SHIPPING, 'invoiced_amount' => $amount];
    }

    protected function item(int $id, int $quantity, int $amount): array
    {
        return ['type' => RefundItemType::ORDER_ITEM, 'order_item_id' => $id, 'quantity' => $quantity, 'invoiced_amount' => $amount];
    }

    public function test_refundable_total_subtracts_pending_and_completed_refunds(): void
    {
        $order = $this->make_order(1000, [1 => [1, 9000]], [
            $this->make_refund([$this->custom(2000)]),
            $this->make_refund([$this->custom(3000)], RefundStatus::PENDING),
            $this->make_refund([$this->custom(500)], RefundStatus::CANCELLED),
        ]);

        $this->assertSame(2000, $this->service->get_completed_total($order));
        $this->assertSame(3000, $this->service->get_pending_total($order));
        $this->assertSame(5000, $this->service->get_refundable_total($order));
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
        $this->assertSame(5836, $this->service->get_item_amount($this->make_order(0, [1 => [2, 11671]]), new OrderItem(['quantity' => 2, 'invoiced_total' => 11671]), 1));

        $order = $this->make_order(0, [1 => [2, 11671]], [$this->make_refund([$this->item(1, 1, 5836)], RefundStatus::PENDING)]);
        $this->assertSame(1, $this->service->get_refunded_quantity($order, $order->items->first()));
        $this->assertSame(5835, $this->service->get_item_amount($order, $order->items->first(), 1));
    }

    public function test_any_split_of_the_units_adds_up(): void
    {
        foreach ([[3, 1000], [7, 9999], [6, 1], [5, 0]] as [$quantity, $total]) {
            $refunds = [];
            $sum = 0;

            for ($unit = 0; $unit < $quantity; $unit++) {
                $order = $this->make_order(0, [1 => [$quantity, $total]], $refunds);
                $amount = $this->service->get_item_amount($order, $order->items->first(), 1);
                $this->assertGreaterThanOrEqual(0, $amount);
                $refunds[] = $this->make_refund([$this->item(1, 1, $amount)]);
                $sum += $amount;
            }

            $this->assertSame($total, $sum);
        }
    }

    public function test_selected_entries_are_capped_with_an_exact_sum(): void
    {
        $order = $this->make_order(1000, [1 => [1, 6000], 2 => [1, 4000]], [$this->make_refund([$this->custom(3000)])]);
        $entries = $this->service->build_selected_entries($order, [['order_item_id' => 1, 'quantity' => 1], ['order_item_id' => 2, 'quantity' => 1]], true, true);

        $this->assertSame([6000, 2000, 0], array_column($entries, 'invoiced_amount'));
        $this->assertSame([1, 1], array_column($entries, 'quantity'));
        $this->assertSame([true, true], array_column($entries, 'should_restock'));
    }

    public function test_shipping_is_refunded_once_and_in_full(): void
    {
        $order = $this->make_order(1000, [1 => [1, 5000]]);
        $this->assertSame([1000], array_column($this->service->build_selected_entries($order, [], true, false), 'invoiced_amount'));

        $order = $this->make_order(1000, [1 => [1, 5000]], [$this->make_refund([$this->shipping(1000)], RefundStatus::PENDING)]);
        $this->assertFalse($this->service->is_shipping_refundable($order));
        $this->expectException(ValidationException::class);
        $this->service->build_selected_entries($order, [], true, false);
    }

    public function test_free_shipping_is_not_refundable(): void
    {
        $this->assertFalse($this->service->is_shipping_refundable($this->make_order(0, [1 => [1, 5000]])));
    }

    public function test_more_units_than_refundable_are_refused(): void
    {
        $order = $this->make_order(0, [1 => [2, 5000]], [$this->make_refund([$this->item(1, 1, 2500)])]);

        $this->expectException(ValidationException::class);
        $this->service->build_selected_entries($order, [['order_item_id' => 1, 'quantity' => 2]], false, false);
    }

    public function test_an_item_of_another_order_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->build_selected_entries($this->make_order(0, [1 => [2, 5000]]), [['order_item_id' => 9, 'quantity' => 1]], false, false);
    }

    public function test_an_item_selected_twice_is_refused(): void
    {
        $selected = ['order_item_id' => 1, 'quantity' => 1];

        $this->expectException(ValidationException::class);
        $this->service->build_selected_entries($this->make_order(0, [1 => [2, 5000]]), [$selected, $selected], false, false);
    }

    public function test_a_custom_amount_above_the_refundable_total_is_refused(): void
    {
        $order = $this->make_order(1000, [1 => [1, 5000]]);
        $this->assertSame(6000, $this->service->build_custom_entries($order, 6000)[0]['invoiced_amount']);

        $this->expectException(ValidationException::class);
        $this->service->build_custom_entries($order, 6001);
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
        $refund->invoiced_amount = 10000;

        $this->assertTrue($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 10000]], [$refund])));
    }

    public function test_pending_refunds_do_not_make_a_full_refund(): void
    {
        $order = $this->make_order(0, [1 => [1, 10000]], [$this->make_refund([$this->custom(10000)], RefundStatus::PENDING)]);

        $this->assertFalse($this->service->is_fully_refunded($order));
        $this->assertSame(RefundType::FULL, $this->service->get_refund_type($this->make_order(0, [1 => [1, 10000]]), $order));
        $this->assertSame(RefundType::PARTIAL, $this->service->get_refund_type($order, $order));
    }

    public function test_an_order_with_free_items_is_full_when_the_shipping_is_refunded(): void
    {
        $this->assertFalse($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 0]])));
        $this->assertTrue($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 0]], [$this->make_refund([$this->shipping(1000)])])));
    }

    public function test_a_capped_refund_of_all_items_is_a_full_refund(): void
    {
        $refunds = [$this->make_refund([$this->custom(3000)])];
        $order = $this->make_order(1000, [1 => [1, 10000]], $refunds);
        $refunds[] = $this->make_refund($this->service->build_selected_entries($order, [['order_item_id' => 1, 'quantity' => 1]], true, false));

        $this->assertTrue($this->service->is_fully_refunded($this->make_order(1000, [1 => [1, 10000]], $refunds)));
    }
}
