<?php

namespace Kirki\Ecommerce\App\Managers;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\OrderActivityType;
use Kirki\Ecommerce\App\Constants\ShippingMethodTypes;
use Kirki\Ecommerce\App\Events\Order\OrderNoteAddedEvent;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\OrderActivity;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Services\OrderActivityService;
use Kirki\Ecommerce\App\Services\OrderService;

use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\user;

/**
 * Records and describes order activities.
 *
 * A collaborator class recording and describing order activities. Everything
 * needed to record an order-state activity (order-placed, shipped, cancelled,
 * ...) lives on the order itself by the time it's recorded, so those all go
 * through the single log() entry point, which dispatches to a protected
 * method per type. Refund and comment activities carry data no order alone
 * has (which specific refund, the comment text), so they keep their own
 * public methods, called directly from their trigger points.
 *
 * @since 1.0.0
 */
class OrderActivityManager
{
    /** @var OrderActivityService */
    protected $order_activity_service;

    /**
     * Create the manager with the service that persists activities.
     *
     * @since 1.0.0
     *
     * @param OrderActivityService $order_activity_service
     */
    public function __construct(OrderActivityService $order_activity_service)
    {
        $this->order_activity_service = $order_activity_service;
    }

    /**
     * Record an order-state activity, dispatching to the method for the given type.
     *
     * Covers every activity type whose metadata is derivable from the order
     * alone. Refund and comment activities carry data no order alone has and
     * are recorded via their own methods.
     *
     * @since 1.0.0
     *
     * @param Order  $order
     * @param string $activity_type One of the OrderActivityType constants.
     * @return OrderActivity
     * @throws \InvalidArgumentException When the type has no order-state handler.
     */
    public function log(Order $order, string $activity_type)
    {
        switch ($activity_type) {
            case OrderActivityType::ORDER_PLACED:
                return $this->order_placed($order);
            case OrderActivityType::PAYMENT_COMPLETED:
                return $this->payment_completed($order);
            case OrderActivityType::PAYMENT_FAILED:
                return $this->payment_failed($order);
            case OrderActivityType::PROCESSING:
                return $this->processing($order);
            case OrderActivityType::FULFILLMENT_RESUMED:
                return $this->fulfillment_resumed($order);
            case OrderActivityType::SHIPPED:
                return $this->shipped($order);
            case OrderActivityType::DELIVERED:
                return $this->delivered($order);
            case OrderActivityType::CANCELLED:
                return $this->cancelled($order);
            case OrderActivityType::TRACKING_ADDED:
                return $this->tracking_added($order);
            case OrderActivityType::ARCHIVED:
                return $this->archived($order);
            case OrderActivityType::ON_HOLD:
                return $this->on_hold($order);
            default:
                throw_anyway("No order-state activity handler for type [{$activity_type}].", \InvalidArgumentException::class);
        }
    }

    /**
     * Record that an order was placed.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function order_placed(Order $order)
    {
        $metadata = [
            'order_number' => $order->order_number,
            'is_manual' => $order->is_manual,
            'item_summary' => $this->build_item_summary($order),
        ];

        return $this->record($order->id, OrderActivityType::ORDER_PLACED, $metadata, $this->resolve_author());
    }

    /**
     * Record that a payment was completed for an order.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function payment_completed(Order $order)
    {
        return $this->record($order->id, OrderActivityType::PAYMENT_COMPLETED, array_merge($this->prepare_amounts($order, $order->base_total, $order->invoiced_total), [
            'provider' => $order->payment_provider,
            'provider_name' => is_array($order->payment_metadata) ? ($order->payment_metadata['payment_provider']['name'] ?? null) : null,
        ]), $this->resolve_author());
    }

    /**
     * Record that a payment attempt failed for an order.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function payment_failed(Order $order)
    {
        return $this->record($order->id, OrderActivityType::PAYMENT_FAILED, [], $this->resolve_author());
    }

    /**
     * Record that an order was marked as processing.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function processing(Order $order)
    {
        return $this->record($order->id, OrderActivityType::PROCESSING, [], $this->resolve_author());
    }

    /**
     * Record that an order's fulfillment was resumed from hold.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function fulfillment_resumed(Order $order)
    {
        return $this->record($order->id, OrderActivityType::FULFILLMENT_RESUMED, [], $this->resolve_author());
    }

    /**
     * Record that an order was marked as shipped.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function shipped(Order $order)
    {
        return $this->record($order->id, OrderActivityType::SHIPPED, $this->prepare_shipping_info($order), $this->resolve_author());
    }

    /**
     * Record that an order was marked as delivered.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function delivered(Order $order)
    {
        return $this->record($order->id, OrderActivityType::DELIVERED, $this->prepare_shipping_info($order), $this->resolve_author());
    }

    /**
     * Record that an order was cancelled.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function cancelled(Order $order)
    {
        return $this->record($order->id, OrderActivityType::CANCELLED, [
            'reason' => $order->cancellation_reason,
        ], $this->resolve_author());
    }

    /**
     * Record that shipping/tracking details were added to an order.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function tracking_added(Order $order)
    {
        return $this->record($order->id, OrderActivityType::TRACKING_ADDED, [
            'carrier' => $order->shipping_carrier,
            'tracking_number' => $order->shipping_tracking_number,
            'tracking_url' => $order->shipping_tracking_url,
        ], $this->resolve_author());
    }

    /**
     * Record that an order was archived.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function archived(Order $order)
    {
        return $this->record($order->id, OrderActivityType::ARCHIVED, [], $this->resolve_author());
    }

    /**
     * Record that an order was put on hold.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return OrderActivity
     */
    protected function on_hold(Order $order)
    {
        return $this->record($order->id, OrderActivityType::ON_HOLD, [], $this->resolve_author());
    }

    /**
     * Record a partial refund for an order.
     *
     * @since 1.0.0
     *
     * @param Order  $order
     * @param Refund $refund
     * @param int    $restocked_quantity Units that went back to stock.
     * @return OrderActivity
     */
    public function partially_refunded(Order $order, Refund $refund, int $restocked_quantity = 0)
    {
        return $this->record($order->id, OrderActivityType::PARTIALLY_REFUNDED, array_merge($this->prepare_amounts($order, $refund->base_amount, $refund->invoiced_amount), [
            'restocked_quantity' => $restocked_quantity,
        ]), $this->resolve_author());
    }

    /**
     * Record a full refund for an order.
     *
     * @since 1.0.0
     *
     * @param Order  $order
     * @param Refund $refund
     * @param int    $restocked_quantity Units that went back to stock.
     * @return OrderActivity
     */
    public function refunded(Order $order, Refund $refund, int $restocked_quantity = 0)
    {
        return $this->record($order->id, OrderActivityType::REFUNDED, array_merge($this->prepare_amounts($order, $refund->base_amount, $refund->invoiced_amount), [
            'restocked_quantity' => $restocked_quantity,
        ]), $this->resolve_author());
    }

    /**
     * Record that a refund was requested for an order.
     *
     * @since 1.0.0
     *
     * @param Order  $order
     * @param Refund $refund
     * @return OrderActivity
     */
    public function refund_requested(Order $order, Refund $refund)
    {
        return $this->record($order->id, OrderActivityType::REFUND_REQUESTED, array_merge($this->prepare_amounts($order, $refund->base_amount, $refund->invoiced_amount), [
            'reason' => $refund->reason,
        ]), $this->resolve_author($refund->created_by));
    }

    /**
     * Record that the reason or the gateway reference of a pending refund was changed.
     *
     * @since 1.1.1
     *
     * @param Order  $order
     * @param Refund $refund
     * @return OrderActivity
     */
    public function refund_updated(Order $order, Refund $refund)
    {
        return $this->record($order->id, OrderActivityType::REFUND_UPDATED, array_merge($this->prepare_amounts($order, $refund->base_amount, $refund->invoiced_amount), [
            'reason' => $refund->reason,
        ]), $this->resolve_author());
    }

    /**
     * Record that a refund was cancelled.
     *
     * @since 1.1.1
     *
     * @param Order  $order
     * @param Refund $refund
     * @param string $message Why the gateway can still pay the refund, or an empty string.
     * @return OrderActivity
     */
    public function refund_cancelled(Order $order, Refund $refund, string $message = '')
    {
        return $this->record($order->id, OrderActivityType::REFUND_CANCELLED, array_merge($this->prepare_amounts($order, $refund->base_amount, $refund->invoiced_amount), [
            'message' => $message,
        ]), $this->resolve_author());
    }

    /**
     * Record that a refund failed.
     *
     * @since 1.1.1
     *
     * @param Order  $order
     * @param Refund $refund
     * @param string $message Reason from the gateway.
     * @return OrderActivity
     */
    public function refund_failed(Order $order, Refund $refund, string $message = '')
    {
        return $this->record($order->id, OrderActivityType::REFUND_FAILED, array_merge($this->prepare_amounts($order, $refund->base_amount, $refund->invoiced_amount), [
            'message' => $message,
        ]), $this->resolve_author());
    }

    /**
     * Add a comment activity to an order.
     *
     * When the customer is to be notified, the flag is kept in the activity's
     * metadata and the order-note email is queued with the comment's text.
     *
     * @since 1.0.0
     *
     * @param int      $order_id
     * @param string   $message         Comment text, stored verbatim as the description.
     * @param int|null $created_by      Author user ID; defaults to the current user.
     * @param bool     $notify_customer Whether to email the comment to the order's customer.
     * @return OrderActivity
     */
    public function comment(int $order_id, string $message, ?int $created_by = null, bool $notify_customer = false)
    {
        $activity = $this->order_activity_service->create(
            $order_id,
            OrderActivityType::COMMENT_ADDED,
            $message,
            $notify_customer ? ['notify_customer' => true] : null,
            $this->resolve_author($created_by)
        );

        if ($notify_customer) {
            $order = app(OrderService::class)->find_order($order_id);

            if (!empty($order)) {
                OrderNoteAddedEvent::dispatch($order, $message);
            }
        }

        return $activity;
    }

    /**
     * Build the human-readable description for an activity.
     *
     * Comment activities carry their own description verbatim. Every other
     * activity type is described here, at read time, from its stored
     * metadata, so copy can change without touching stored data.
     *
     * @since 1.0.0
     *
     * @param OrderActivity $activity
     * @return string
     */
    public function describe(OrderActivity $activity)
    {
        if ($activity->activity_type === OrderActivityType::COMMENT_ADDED) {
            return (string) $activity->description;
        }

        $metadata = $activity->metadata ?? [];

        switch ($activity->activity_type) {
            case OrderActivityType::ORDER_PLACED:
                return $this->describe_order_placed($metadata);
            case OrderActivityType::PAYMENT_COMPLETED:
                return $this->describe_payment_completed($metadata);
            case OrderActivityType::PAYMENT_FAILED:
                return __('Payment failed.', 'kirki-ecommerce');
            case OrderActivityType::PROCESSING:
                return __('Order marked as processing.', 'kirki-ecommerce');
            case OrderActivityType::FULFILLMENT_RESUMED:
                return __('Order fulfillment resumed.', 'kirki-ecommerce');
            case OrderActivityType::SHIPPED:
                if (($metadata['shipping_method_type'] ?? '') === ShippingMethodTypes::LOCAL_PICKUP) {
                    return __('Order marked as ready for pickup.', 'kirki-ecommerce');
                }

                return __('Order marked as shipped.', 'kirki-ecommerce');
            case OrderActivityType::DELIVERED:
                if (($metadata['shipping_method_type'] ?? '') === ShippingMethodTypes::LOCAL_PICKUP) {
                    return __('Order marked as picked up.', 'kirki-ecommerce');
                }

                return __('Order marked as delivered.', 'kirki-ecommerce');
            case OrderActivityType::CANCELLED:
                return $this->describe_cancelled($metadata);
            case OrderActivityType::TRACKING_ADDED:
                return $this->describe_tracking_added($metadata);
            case OrderActivityType::ARCHIVED:
                return __('Order archived.', 'kirki-ecommerce');
            case OrderActivityType::ON_HOLD:
                return __('Order put on hold.', 'kirki-ecommerce');
            case OrderActivityType::PARTIALLY_REFUNDED:
                return $this->describe_partially_refunded($metadata);
            case OrderActivityType::REFUNDED:
                return $this->describe_refunded($metadata);
            case OrderActivityType::REFUND_REQUESTED:
                return $this->describe_refund_requested($metadata);
            case OrderActivityType::REFUND_UPDATED:
                return $this->describe_refund_updated($metadata);
            case OrderActivityType::REFUND_CANCELLED:
                return $this->describe_refund_cancelled($metadata);
            case OrderActivityType::REFUND_FAILED:
                return $this->describe_refund_failed($metadata);
            default:
                return __('Order updated.', 'kirki-ecommerce');
        }
    }

    /**
     * Persist an order activity through the activity service.
     *
     * @since 1.0.0
     *
     * @param int                  $order_id
     * @param string               $type       One of the OrderActivityType constants.
     * @param array<string, mixed> $metadata   Metadata stored with the activity.
     * @param int|null             $created_by ID of the user the activity is attributed to.
     * @return OrderActivity
     */
    protected function record(int $order_id, string $type, array $metadata, ?int $created_by)
    {
        return $this->order_activity_service->create($order_id, $type, null, $metadata, $created_by);
    }

    /**
     * Resolve the ID of the user an activity is attributed to.
     *
     * Falls back to the current user, or null when nobody is logged in.
     *
     * @since 1.0.0
     *
     * @param int|null $created_by Explicit author, if any.
     * @return int|null
     */
    protected function resolve_author(?int $created_by = null)
    {
        if (!empty($created_by)) {
            return $created_by;
        }

        $user_id = user()->get_id();

        return !empty($user_id) ? $user_id : null;
    }

    /**
     * Build a short summary of the order's items for the order-placed message.
     *
     * Returns the product name for a single-item order and an item count
     * otherwise.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @return string
     */
    protected function build_item_summary(Order $order)
    {
        $items = $order->items;

        if (empty($items) || $items->count() === 0) {
            return __('items', 'kirki-ecommerce');
        }

        if ($items->count() === 1) {
            return $items->first()->product_name;
        }

        /* translators: %d: number of items */
        return sprintf(__('%d items', 'kirki-ecommerce'), $items->count());
    }

    /**
     * Describe an order-placed activity from its stored metadata.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_order_placed(array $metadata)
    {
        $order_number = $metadata['order_number'] ?? '';
        $item_summary = $metadata['item_summary'] ?? '';

        /* translators: %1$s: item summary, %2$s: order number */
        return sprintf(__('Order placed for %1$s %2$s', 'kirki-ecommerce'), $item_summary, $order_number);
    }

    /**
     * Describe a payment-completed activity from its stored metadata.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_payment_completed(array $metadata)
    {
        $amount = $this->format_amount($metadata);

        if (empty($amount)) {
            return __('Payment completed.', 'kirki-ecommerce');
        }

        $provider = !empty($metadata['provider_name']) ? $metadata['provider_name'] : ($metadata['provider'] ?? null);

        if (!empty($provider)) {
            /* translators: %1$s: payment amount, %2$s: payment provider name */
            return sprintf(__('Payment of %1$s completed via %2$s.', 'kirki-ecommerce'), $amount, $provider);
        }

        /* translators: %s: payment amount */
        return sprintf(__('Payment of %s completed.', 'kirki-ecommerce'), $amount);
    }

    /**
     * Describe a cancelled activity from its stored metadata.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_cancelled(array $metadata)
    {
        if (!empty($metadata['reason'])) {
            /* translators: %s: cancellation reason */
            return sprintf(__('Order cancelled: %s', 'kirki-ecommerce'), $metadata['reason']);
        }

        return __('Order cancelled.', 'kirki-ecommerce');
    }

    /**
     * Describe a tracking-added activity from its stored metadata.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_tracking_added(array $metadata)
    {
        if (!empty($metadata['carrier']) && !empty($metadata['tracking_number'])) {
            /* translators: %1$s: shipping carrier, %2$s: tracking number */
            return sprintf(__('Tracking added: %1$s #%2$s', 'kirki-ecommerce'), $metadata['carrier'], $metadata['tracking_number']);
        }

        if (!empty($metadata['tracking_number'])) {
            /* translators: %s: tracking number */
            return sprintf(__('Tracking number added: %s', 'kirki-ecommerce'), $metadata['tracking_number']);
        }

        return __('Tracking information added.', 'kirki-ecommerce');
    }

    /**
     * Describe a partial-refund activity from its stored metadata.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_partially_refunded(array $metadata)
    {
        $amount = $this->format_amount($metadata);

        if (empty($amount)) {
            return __('Order partially refunded.', 'kirki-ecommerce');
        }

        /* translators: %s: refund amount */
        return sprintf(__('Partial refund of %s issued.', 'kirki-ecommerce'), $amount) . $this->describe_restock($metadata);
    }

    /**
     * Describe a refunded activity from its stored metadata.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_refunded(array $metadata)
    {
        $amount = $this->format_amount($metadata);

        if (empty($amount)) {
            return __('Order refunded.', 'kirki-ecommerce');
        }

        /* translators: %s: refund amount */
        return sprintf(__('Refund of %s issued.', 'kirki-ecommerce'), $amount) . $this->describe_restock($metadata);
    }

    /**
     * Describe a refund-requested activity from its stored metadata.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_refund_requested(array $metadata)
    {
        $amount = $this->format_amount($metadata);

        if (empty($amount)) {
            return __('Refund requested.', 'kirki-ecommerce');
        }

        /* translators: %s: refund amount */
        return sprintf(__('Refund of %s requested.', 'kirki-ecommerce'), $amount);
    }

    /**
     * Describe the units that a completed refund put back to stock.
     *
     * @since 1.1.1
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string A sentence with a space before it, or an empty string when nothing was restocked.
     */
    protected function describe_restock(array $metadata)
    {
        $quantity = (int) ($metadata['restocked_quantity'] ?? 0);

        if ($quantity <= 0) {
            return '';
        }

        /* translators: %d: number of units */
        return ' ' . sprintf(_n('%d item restocked.', '%d items restocked.', $quantity, 'kirki-ecommerce'), $quantity);
    }

    /**
     * Describe a refund-updated activity from its stored metadata.
     *
     * @since 1.1.1
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_refund_updated(array $metadata)
    {
        $amount = $this->format_amount($metadata);

        if (empty($amount)) {
            return __('Refund updated.', 'kirki-ecommerce');
        }

        /* translators: %s: refund amount */
        return sprintf(__('Refund of %s updated.', 'kirki-ecommerce'), $amount);
    }

    /**
     * Describe a refund-cancelled activity from its stored metadata.
     *
     * @since 1.1.1
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_refund_cancelled(array $metadata)
    {
        /* translators: %s: refund amount */
        return rtrim(sprintf(__('Refund of %s cancelled.', 'kirki-ecommerce'), $this->format_amount($metadata)) . ' ' . ($metadata['message'] ?? ''));
    }

    /**
     * Describe a refund-failed activity from its stored metadata.
     *
     * @since 1.1.1
     *
     * @param array<string, mixed> $metadata Stored activity metadata.
     * @return string
     */
    protected function describe_refund_failed(array $metadata)
    {
        /* translators: %s: refund amount */
        return rtrim(sprintf(__('Refund of %s failed.', 'kirki-ecommerce'), $this->format_amount($metadata)) . ' ' . ($metadata['message'] ?? ''));
    }

    /**
     * Prepare the amounts of an activity, in the base and the invoiced currency of the order.
     *
     * @since 1.1.1
     *
     * @param Order    $order           Order.
     * @param int|null $base_amount     Amount in minor units of the base currency.
     * @param int|null $invoiced_amount Amount in minor units of the invoiced currency.
     * @return array<string, mixed>
     */
    protected function prepare_amounts(Order $order, $base_amount, $invoiced_amount)
    {
        return [
            'base_amount' => $base_amount,
            'base_currency_code' => $order->base_currency_code,
            'invoiced_amount' => $invoiced_amount,
            'currency_code' => $order->currency_code,
        ];
    }

    /**
     * Format the amount held in activity metadata, in the base currency.
     *
     * An activity from before 1.1.1 has only an `amount` in the invoiced currency, and shows that.
     * Returns null when the metadata has no amount.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $metadata Stored metadata with amounts in minor units and their currency codes.
     * @return string|null
     */
    protected function format_amount(array $metadata)
    {
        if (isset($metadata['base_amount'])) {
            return Money::format_from_minor($metadata['base_amount'], $metadata['base_currency_code'] ?? null);
        }

        $invoiced_amount = $metadata['invoiced_amount'] ?? $metadata['amount'] ?? null;

        if (!isset($invoiced_amount)) {
            return null;
        }

        return Money::format_from_minor($invoiced_amount, $metadata['currency_code'] ?? null);
    }

    protected function prepare_shipping_info(Order $order)
    {
        $shipping_method_type = $order->shipping_metadata['shipping_method']['type'] ?? null;

        if ($shipping_method_type !== ShippingMethodTypes::LOCAL_PICKUP) {
            return [
                'shipping_method_type' => $shipping_method_type,
            ];
        }

        return [
            'shipping_method_type' => $shipping_method_type,
            'pickup_address' => $order->shipping_metadata['shipping_method']['address'] ?? null,
            'has_pick_time' => $order->shipping_metadata['shipping_method']['has_pick_time'] ?? false,
            'pickup_time_start' => $order->shipping_metadata['shipping_method']['pickup_time_start'] ?? null,
            'pickup_time_end' => $order->shipping_metadata['shipping_method']['pickup_time_end'] ?? null,
        ];
    }
}
