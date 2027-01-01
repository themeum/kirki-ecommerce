<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundItemType;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundType;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundDTO;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundItemDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\App\Payment\PaymentProvider;

use function Kirki\Ecommerce\Framework\collection;

/**
 * Stores refunds and calculates what can be refunded on an order. All amounts are in minor units.
 *
 * A method with a `$currency` parameter returns the amount in the base or in the invoiced currency of the order.
 *
 * @since 1.1.1
 */
class RefundService
{
    const BASE = 'base';
    const INVOICED = 'invoiced';

    /**
     * Create a refund with its entries.
     *
     * @since 1.1.1
     *
     * @param CreateRefundDTO $dto Refund data.
     * @return Refund
     */
    public function create_refund(CreateRefundDTO $dto)
    {
        $refund = Refund::create($dto->except(['items']));

        foreach ($dto->items as $item) {
            $refund->items()->create($item->to_array());
        }

        return $refund;
    }

    /**
     * Get the money that can still be refunded: the order total minus all pending and completed refunds.
     *
     * @since 1.1.1
     *
     * @param Order  $order    Order.
     * @param string $currency Either static::BASE or static::INVOICED.
     * @return int
     */
    public function get_refundable_total(Order $order, string $currency): int
    {
        return max(0, (int) $order->{$currency . '_total'} - $this->get_completed_total($order, $currency) - $this->get_pending_total($order, $currency));
    }

    /**
     * Get the money of the completed refunds.
     *
     * @since 1.1.1
     *
     * @param Order  $order    Order.
     * @param string $currency Either static::BASE or static::INVOICED.
     * @return int
     */
    public function get_completed_total(Order $order, string $currency): int
    {
        return (int) $this->get_refunds($order, [RefundStatus::COMPLETED])->sum(fn($refund) => (int) $refund->{$currency . '_amount'});
    }

    /**
     * Get the money of the pending refunds.
     *
     * @since 1.1.1
     *
     * @param Order  $order    Order.
     * @param string $currency Either static::BASE or static::INVOICED.
     * @return int
     */
    public function get_pending_total(Order $order, string $currency): int
    {
        return (int) $this->get_refunds($order, [RefundStatus::PENDING])->sum(fn($refund) => (int) $refund->{$currency . '_amount'});
    }

    /**
     * Check whether a new refund can be made: the order is paid, partially refunded or refunded, and money is left.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return bool
     */
    public function is_refundable(Order $order): bool
    {
        return $this->has_refundable_status($order)
            && $this->get_refundable_total($order, static::BASE) > 0
            && $this->get_refundable_total($order, static::INVOICED) > 0;
    }

    /**
     * Check whether the payment status allows a refund. The fulfillment status does not matter.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return bool
     */
    public function has_refundable_status(Order $order): bool
    {
        return in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIALLY_REFUNDED, PaymentStatus::REFUNDED], true);
    }

    /**
     * Get the payment status that the completed refunds give to a paid order.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return string PaymentStatus::PAID, PARTIALLY_REFUNDED or REFUNDED.
     */
    public function get_payment_status(Order $order): string
    {
        if ($this->is_fully_refunded($order)) {
            return PaymentStatus::REFUNDED;
        }

        return $this->get_completed_total($order, static::BASE) > 0 ? PaymentStatus::PARTIALLY_REFUNDED : PaymentStatus::PAID;
    }

    /**
     * Check whether completed refunds pay back all items of the order.
     *
     * Shipping is optional: a refunded shipping amount does not count. A custom amount counts as item money.
     * When the items cost nothing, the refunds must reach the order total.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return bool
     */
    public function is_fully_refunded(Order $order): bool
    {
        return $this->covers_all_items($order, [RefundStatus::COMPLETED]);
    }

    /**
     * Get the type of a new refund: full when it covers the last item money of the order.
     *
     * @since 1.1.1
     *
     * @param Order                 $order Order without the new refund.
     * @param CreateRefundItemDTO[] $items Entries of the new refund.
     * @return string A RefundType value.
     */
    public function get_refund_type(Order $order, array $items): string
    {
        $statuses = [RefundStatus::PENDING, RefundStatus::COMPLETED];

        return !$this->covers_all_items($order, $statuses) && $this->covers_all_items($order, $statuses, $items)
            ? RefundType::FULL
            : RefundType::PARTIAL;
    }

    /**
     * Check whether the refunds with the given statuses pay back all items of the order. Compares base amounts.
     *
     * @since 1.1.1
     *
     * @param Order                 $order     Order.
     * @param string[]              $statuses  Refund statuses to count.
     * @param CreateRefundItemDTO[] $new_items Entries of a refund that is not saved yet, to count too.
     * @return bool
     */
    protected function covers_all_items(Order $order, array $statuses, array $new_items = []): bool
    {
        $refunds = $this->get_refunds($order, $statuses);
        $refunded_total = (int) $refunds->sum(fn($refund) => (int) $refund->base_amount) + array_sum(array_column($new_items, 'base_amount'));
        $items_total = (int) $order->base_total - (int) $order->base_shipping_total;

        if ($refunded_total <= 0) {
            return false;
        }

        if ($items_total <= 0) {
            return $refunded_total >= (int) $order->base_total;
        }

        $refunded_shipping_total = (int) $refunds->sum(
            fn($refund) => $refund->items
                ->filter(fn($entry) => $entry->type === RefundItemType::SHIPPING)
                ->sum(fn($entry) => (int) $entry->base_amount)
        );

        foreach ($new_items as $item) {
            $refunded_shipping_total += $item->type === RefundItemType::SHIPPING ? $item->base_amount : 0;
        }

        return $refunded_total - $refunded_shipping_total >= $items_total;
    }

    /**
     * Get how many units of an order item are in a pending or completed refund.
     *
     * @since 1.1.1
     *
     * @param Order     $order Order.
     * @param OrderItem $item  Item of the order.
     * @return int
     */
    public function get_refunded_quantity(Order $order, OrderItem $item): int
    {
        return (int) $this->get_active_refunds($order)->sum(
            fn($refund) => $refund->items
                ->filter(fn($entry) => $entry->type === RefundItemType::ORDER_ITEM && (int) $entry->order_item_id === (int) $item->id)
                ->sum(fn($entry) => (int) $entry->quantity)
        );
    }

    /**
     * Get the price of the next units of an order item, as the customer paid it.
     *
     * The price is the difference between two rounded totals, so the prices of all units always add up to
     * the paid total of the item.
     *
     * @since 1.1.1
     *
     * @param Order     $order    Order.
     * @param OrderItem $item     Item of the order.
     * @param int       $quantity Units to refund.
     * @param string    $currency Either static::BASE or static::INVOICED.
     * @return int
     */
    public function get_item_amount(Order $order, OrderItem $item, int $quantity, string $currency): int
    {
        $refunded_quantity = $this->get_refunded_quantity($order, $item);

        return $this->get_share($item, $refunded_quantity + $quantity, $currency) - $this->get_share($item, $refunded_quantity, $currency);
    }

    /**
     * Check whether the shipping can be refunded: the customer paid for it, and it is not in a refund yet.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return bool
     */
    public function is_shipping_refundable(Order $order): bool
    {
        return (int) $order->invoiced_shipping_total > 0
            && !$this->get_active_refunds($order)->some(
                fn($refund) => $refund->items->some(fn($entry) => $entry->type === RefundItemType::SHIPPING)
            );
    }

    /**
     * Get the gateway that processes the refunds of an order.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return PaymentProvider|null Null when the merchant must send the money: no gateway payment, or a gateway without refund support.
     */
    public function get_refund_provider(Order $order): ?PaymentProvider
    {
        $provider = Payment::get_provider($order->payment_provider);

        return $provider && !empty($order->payment_transaction_id) && $provider->supports_refund() ? $provider : null;
    }

    /**
     * Get the refunds that use up refundable money: pending and completed ones.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return \Kirki\Ecommerce\Framework\Collections\Collection<Refund>
     */
    protected function get_active_refunds(Order $order)
    {
        return $this->get_refunds($order, [RefundStatus::PENDING, RefundStatus::COMPLETED]);
    }

    /**
     * Get the refunds of an order with the given statuses.
     *
     * @since 1.1.1
     *
     * @param Order    $order    Order.
     * @param string[] $statuses Refund statuses.
     * @return \Kirki\Ecommerce\Framework\Collections\Collection<Refund>
     */
    protected function get_refunds(Order $order, array $statuses)
    {
        return ($order->refunds ?: collection())->filter(fn($refund) => in_array($refund->status, $statuses, true));
    }

    /**
     * Get the rounded price of the first units of an order item.
     *
     * @since 1.1.1
     *
     * @param OrderItem $item     Order item.
     * @param int       $quantity Number of units.
     * @param string    $currency Either static::BASE or static::INVOICED.
     * @return int
     */
    protected function get_share(OrderItem $item, int $quantity, string $currency): int
    {
        $ordered_quantity = max(1, (int) $item->quantity);

        return intdiv(2 * (int) $item->{$currency . '_total'} * $quantity + $ordered_quantity, 2 * $ordered_quantity);
    }
}
