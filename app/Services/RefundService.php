<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundItemType;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundType;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderItem;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\collection;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Calculates what can be refunded on an order. All amounts are in the order currency, in minor units.
 *
 * @since 1.1.1
 */
class RefundService
{
    /**
     * Get the money that can still be refunded: the order total minus all pending and completed refunds.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return int
     */
    public function get_refundable_total(Order $order): int
    {
        return max(0, (int) $order->invoiced_total - $this->get_completed_total($order) - $this->get_pending_total($order));
    }

    /**
     * Get the money of the completed refunds.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return int
     */
    public function get_completed_total(Order $order): int
    {
        return (int) $this->get_refunds($order, [RefundStatus::COMPLETED])->sum(fn($refund) => (int) $refund->invoiced_amount);
    }

    /**
     * Get the money of the pending refunds.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return int
     */
    public function get_pending_total(Order $order): int
    {
        return (int) $this->get_refunds($order, [RefundStatus::PENDING])->sum(fn($refund) => (int) $refund->invoiced_amount);
    }

    /**
     * Check whether a new refund can be made: the order is paid or refunded, and money is left.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return bool
     */
    public function is_refundable(Order $order): bool
    {
        return $this->has_refundable_status($order) && $this->get_refundable_total($order) > 0;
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
        return in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::REFUNDED], true);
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
     * Tell whether the newest refund of an order is the one that covers the last item money.
     *
     * @since 1.1.1
     *
     * @param Order $order_before Order without the new refund.
     * @param Order $order_after  Order with the new refund.
     * @return string A RefundType value.
     */
    public function get_refund_type(Order $order_before, Order $order_after): string
    {
        $statuses = [RefundStatus::PENDING, RefundStatus::COMPLETED];

        return !$this->covers_all_items($order_before, $statuses) && $this->covers_all_items($order_after, $statuses)
            ? RefundType::FULL
            : RefundType::PARTIAL;
    }

    /**
     * Check whether the refunds with the given statuses pay back all items of the order.
     *
     * @since 1.1.1
     *
     * @param Order    $order    Order.
     * @param string[] $statuses Refund statuses to count.
     * @return bool
     */
    protected function covers_all_items(Order $order, array $statuses): bool
    {
        $refunds = $this->get_refunds($order, $statuses);
        $refunded_total = (int) $refunds->sum(fn($refund) => (int) $refund->invoiced_amount);
        $items_total = (int) $order->invoiced_total - (int) $order->invoiced_shipping_total;

        if ($refunded_total <= 0) {
            return false;
        }

        if ($items_total <= 0) {
            return $refunded_total >= (int) $order->invoiced_total;
        }

        $refunded_shipping_total = (int) $refunds->sum(
            fn($refund) => $refund->items
                ->filter(fn($entry) => $entry->type === RefundItemType::SHIPPING)
                ->sum(fn($entry) => (int) $entry->invoiced_amount)
        );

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
     * @return int
     */
    public function get_item_amount(Order $order, OrderItem $item, int $quantity): int
    {
        $refunded_quantity = $this->get_refunded_quantity($order, $item);

        return $this->get_share($item, $refunded_quantity + $quantity) - $this->get_share($item, $refunded_quantity);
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
     * Build the entry of a custom amount refund.
     *
     * @since 1.1.1
     *
     * @param Order $order  Order.
     * @param int   $amount Amount to refund.
     * @return array<int, array<string, mixed>> Attributes of the refund entries.
     * @throws ValidationException When the amount is more than what is left.
     */
    public function build_custom_entries(Order $order, int $amount): array
    {
        throw_if($amount > $this->get_refundable_total($order), __('Refund amount exceeds refundable amount.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        return [['type' => RefundItemType::CUSTOM, 'invoiced_amount' => $amount]];
    }

    /**
     * Build the entries of an item refund, capped to what is left to refund.
     *
     * The cap goes through the entries in order, with the shipping last, so the amounts always add up to
     * the refund amount. The quantities stay as selected.
     *
     * @since 1.1.1
     *
     * @param Order                                                $order            Order.
     * @param array<int, array{order_item_id: int, quantity: int}> $items            Selected items.
     * @param bool                                                 $include_shipping Whether to refund the shipping.
     * @param bool                                                 $should_restock   Whether the units go back to stock on completion.
     * @return array<int, array<string, mixed>> Attributes of the refund entries.
     * @throws ValidationException When an item, a quantity or the shipping cannot be refunded.
     */
    public function build_selected_entries(Order $order, array $items, bool $include_shipping, bool $should_restock): array
    {
        $entries = [];
        $order_items = $order->items->key_by('id');
        $selected_ids = array_column($items, 'order_item_id');

        throw_if(count($selected_ids) !== count(array_unique($selected_ids)), __('Select each item only once.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        foreach ($items as $selected) {
            $item = $order_items[$selected['order_item_id'] ?? 0] ?? null;
            $quantity = (int) ($selected['quantity'] ?? 0);

            throw_if(empty($item), __('An item does not belong to this order.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $refundable_quantity = max(0, $item->quantity - $this->get_refunded_quantity($order, $item));

            throw_if($quantity < 1, __('Select at least one unit of each item.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            /* translators: 1: product name, 2: number of units */
            throw_if($quantity > $refundable_quantity, sprintf(__('You can refund at most %2$d of %1$s.', 'kirki-ecommerce'), $item->product_name, $refundable_quantity), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $entries[] = [
                'type' => RefundItemType::ORDER_ITEM,
                'order_item_id' => $item->id,
                'quantity' => $quantity,
                'invoiced_amount' => $this->get_item_amount($order, $item, $quantity),
                'should_restock' => $should_restock,
            ];
        }

        if ($include_shipping) {
            throw_if(!$this->is_shipping_refundable($order), __('The shipping of this order cannot be refunded.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $entries[] = ['type' => RefundItemType::SHIPPING, 'invoiced_amount' => (int) $order->invoiced_shipping_total];
        }

        $amount_left = $this->get_refundable_total($order);

        foreach ($entries as $index => $entry) {
            $entries[$index]['invoiced_amount'] = min($entry['invoiced_amount'], $amount_left);
            $amount_left -= $entries[$index]['invoiced_amount'];
        }

        return $entries;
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
     * @return int
     */
    protected function get_share(OrderItem $item, int $quantity): int
    {
        $ordered_quantity = max(1, (int) $item->quantity);

        return intdiv(2 * (int) $item->invoiced_total * $quantity + $ordered_quantity, 2 * $ordered_quantity);
    }
}
