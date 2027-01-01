<?php

namespace Kirki\Ecommerce\App\Managers;

defined('ABSPATH') || exit;

use Brick\Math\RoundingMode;
use Kirki\Ecommerce\App\Actions\Order\CreateOrderAction;
use Kirki\Ecommerce\App\Actions\Order\CreateRefundAction;
use Kirki\Ecommerce\App\Actions\Order\DeleteOrderAction;
use Kirki\Ecommerce\App\Actions\Order\RecordGatewayRefundAction;
use Kirki\Ecommerce\App\Actions\Order\UpdateOrderAction;
use Kirki\Ecommerce\App\Actions\Order\UpdateRefundAction;
use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\Order\OrderAction;
use Kirki\Ecommerce\App\Constants\Order\OrderStatus;
use Kirki\Ecommerce\App\Constants\Order\OrderActivityType;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundPayloadDTO;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Events\Order\OrderCancelledEvent;
use Kirki\Ecommerce\App\Events\Order\OrderDeliveredEvent;
use Kirki\Ecommerce\App\Events\Order\OrderOnHoldEvent;
use Kirki\Ecommerce\App\Events\Order\OrderPaymentFailedEvent;
use Kirki\Ecommerce\App\Events\Order\OrderProcessingEvent;
use Kirki\Ecommerce\App\Events\Order\OrderShippedEvent;
use Kirki\Ecommerce\App\Events\Order\OrderTrackingAddedEvent;
use Kirki\Ecommerce\App\Facades\OrderActivity;
use Kirki\Ecommerce\App\Jobs\SendOrderMailJob;
use Kirki\Ecommerce\App\Mails\Customers\CustomerNewOrderMail;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Services\InventoryService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\DTO\Order\CreateOrderPayloadDTO;
use Kirki\Ecommerce\App\DTO\Order\UpdateOrderPayloadDTO;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\App\Services\CouponService;
use Kirki\Ecommerce\Framework\Supports\Facades\Date;

use function Kirki\Ecommerce\Framework\app;

/**
 * Provides convenient methods for order operations.
 *
 * A collaborator class that delegates to the order action classes and the
 * order service.
 *
 * @since 1.0.0
 */
class OrderManager
{
    /** @var CreateOrderAction */
    protected $create_order_action;
    /** @var UpdateOrderAction */
    protected $update_order_action;
    /** @var OrderService */
    protected $order_service;
    /** @var InventoryService */
    protected $inventory_service;
    /** @var CreateRefundAction */
    protected $create_refund_action;
    /** @var UpdateRefundAction */
    protected $update_refund_action;
    /** @var CouponService */
    protected $coupon_service;

    /**
     * Create the manager with the actions and services it delegates to.
     *
     * @since 1.0.0
     *
     * @param CreateOrderAction  $create_order_action
     * @param UpdateOrderAction  $update_order_action
     * @param OrderService       $order_service
     * @param InventoryService   $inventory_service
     * @param CreateRefundAction $create_refund_action
     * @param UpdateRefundAction $update_refund_action
     * @param CouponService      $coupon_service
     */
    public function __construct(
        CreateOrderAction $create_order_action,
        UpdateOrderAction $update_order_action,
        OrderService $order_service,
        InventoryService $inventory_service,
        CreateRefundAction $create_refund_action,
        UpdateRefundAction $update_refund_action,
        CouponService $coupon_service
    ) {
        $this->create_order_action = $create_order_action;
        $this->update_order_action = $update_order_action;
        $this->order_service = $order_service;
        $this->inventory_service = $inventory_service;
        $this->create_refund_action = $create_refund_action;
        $this->update_refund_action = $update_refund_action;
        $this->coupon_service = $coupon_service;
    }

    /**
     * Create a new order.
     *
     * @since 1.0.0
     *
     * @param CreateOrderPayloadDTO $dto
     * @return Order
     */
    public function create(CreateOrderPayloadDTO $dto)
    {
        return $this->create_order_action->execute($dto);
    }

    /**
     * Update an existing order.
     *
     * @since 1.0.0
     *
     * @param UpdateOrderPayloadDTO $dto
     * @return Order
     */
    public function update(UpdateOrderPayloadDTO $dto)
    {
        return $this->update_order_action->execute($dto);
    }

    /**
     * Mark an order's fulfillment status as unfulfilled.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the order was updated.
     */
    public function mark_as_unfulfilled(int $id)
    {
        return $this->order_service->partial_update_order($id, ['fulfillment_status' => FulfillmentStatus::UNFULFILLED]);
    }

    /**
     * Cancel an order.
     *
     * When the cancel transition is applied, reverses coupon usage, releases
     * reserved stock, records the reason and cancellation time, and logs the
     * activity.
     *
     * @since 1.0.0
     *
     * @param int         $id     Order ID.
     * @param string|null $reason Cancellation reason.
     * @return bool True when the cancel transition was applied.
     */
    public function mark_as_cancel(int $id, $reason = null)
    {
        $order = $this->order_service->find_order_or_fail($id);
        $is_cancelled = $this->order_service->apply_order_action($id, $order->order_status, OrderAction::CANCEL_ORDER);

        if ($is_cancelled) {
            $order->order_coupons->reject(fn($order_coupon) => !empty($order_coupon->usage_reversed_at))->each(function ($order_coupon) {
                $order_coupon->update(['usage_reversed_at' => Date::now()]);

                // A deleted coupon has no usage count left to give back.
                if (!empty($order_coupon->coupon_id)) {
                    $this->coupon_service->release_usage($order_coupon->coupon_id);
                }
            });

            $this->inventory_service->release_all_reserved_stock($order);
            $this->order_service->partial_update_order($id, [
                'cancellation_reason' => $reason,
                'cancelled_at' => Date::now(),
            ]);

            $status_before = $order->order_status;
            $order = $this->order_service->find_order_or_fail($id);
            OrderActivity::log($order, OrderActivityType::CANCELLED);

            if ($order->order_status !== $status_before) {
                OrderCancelledEvent::dispatch($order);
            }
        }

        return $is_cancelled;
    }

    /**
     * Cancel the fulfillment of an order.
     *
     * The order goes back to unfulfilled and keeps its payment status. It stays
     * open, keeps its reserved stock and coupon usage, and sends no email.
     *
     * @since 1.0.4
     *
     * @param int $id Order ID.
     * @return bool True when the transition was applied, false when the order's state does not allow it.
     */
    public function cancel_fulfillment(int $id)
    {
        $order = $this->order_service->find_order_or_fail($id);

        if (empty(OrderStatus::get_state($order->order_status)['transitions'][OrderAction::CANCEL_FULFILLMENT])) {
            return false;
        }

        return $this->order_service->apply_order_action($id, $order->order_status, OrderAction::CANCEL_FULFILLMENT);
    }

    /**
     * Mark an order as processing, or resume fulfillment when it was on hold.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the transition was applied.
     */
    public function mark_as_processing(int $id)
    {
        $order = $this->order_service->find_order_or_fail($id);
        $is_resuming = $order->fulfillment_status === FulfillmentStatus::ON_HOLD;
        $action = $is_resuming
            ? OrderAction::RESUME_FULFILLMENT
            : OrderAction::MARK_AS_PROCESSING;

        $status_before = $order->order_status;
        $is_updated = $this->order_service->apply_order_action($id, $status_before, $action);

        if ($is_updated) {
            $order = $this->order_service->find_order_or_fail($id);
            OrderActivity::log($order, $is_resuming ? OrderActivityType::FULFILLMENT_RESUMED : OrderActivityType::PROCESSING);

            if (!$is_resuming && $order->order_status !== $status_before) {
                OrderProcessingEvent::dispatch($order);
            }
        }

        return $is_updated;
    }

    /**
     * Mark an order's fulfillment as on hold.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the transition was applied.
     */
    public function mark_as_on_hold(int $id)
    {
        $order = $this->order_service->find_order_or_fail($id);
        $is_on_hold = $this->order_service->apply_order_action($id, $order->order_status, OrderAction::MARK_AS_HOLD);

        if ($is_on_hold) {
            $status_before = $order->order_status;
            $order = $this->order_service->find_order_or_fail($id);
            OrderActivity::log($order, OrderActivityType::ON_HOLD);

            if ($order->order_status !== $status_before) {
                OrderOnHoldEvent::dispatch($order);
            }
        }

        return $is_on_hold;
    }

    /**
     * Mark an order as shipped and record the shipping time.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @param bool $notify_customer Whether to notify the customer.
     * @return bool True when the transition was applied.
     */
    public function mark_as_shipped(int $id, bool $notify_customer = false)
    {
        $order = $this->order_service->find_order_or_fail($id);
        $is_shipped = $this->order_service->apply_order_action($id, $order->order_status, OrderAction::MARK_AS_SHIPPED);

        if ($is_shipped) {
            $this->order_service->partial_update_order($id, ['shipped_at' => Date::now()]);
            $status_before = $order->order_status;
            $order = $this->order_service->find_order_or_fail($id);
            OrderActivity::log($order, OrderActivityType::SHIPPED);

            if ($order->order_status !== $status_before) {
                OrderShippedEvent::dispatch($order, $notify_customer);
            }
        }

        return $is_shipped;
    }

    /**
     * Mark an order as delivered and record the delivery time.
     *
     * Confirms the order's reserved stock when the order is already paid.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the transition was applied.
     */
    public function mark_as_delivered(int $id)
    {
        $order = $this->order_service->find_order_or_fail($id);
        $is_delivered = $this->order_service->apply_order_action($id, $order->order_status, OrderAction::MARK_AS_DELIVERED);

        if ($is_delivered) {
            $this->order_service->partial_update_order($id, ['delivered_at' => Date::now()]);

            if (in_array($order->payment_status, [PaymentStatus::PAID, PaymentStatus::PARTIALLY_REFUNDED], true)) {
                $this->inventory_service->confirm_all_reserved_stock($order);
            }

            $status_before = $order->order_status;
            $order = $this->order_service->find_order_or_fail($id);
            OrderActivity::log($order, OrderActivityType::DELIVERED);

            if ($order->order_status !== $status_before) {
                OrderDeliveredEvent::dispatch($order);
            }
        }

        return $is_delivered;
    }

    /**
     * Set the shipping carrier and tracking details of an order.
     *
     * @since 1.0.0
     *
     * @param int                  $id       Order ID.
     * @param array<string, mixed> $tracking Accepts carrier, tracking_number and tracking_url keys.
     * @param bool                 $notify_customer
     * @return bool True when the order was updated.
     */
    public function add_tracking(int $id, array $tracking, bool $notify_customer = false)
    {
        $is_updated = $this->order_service->partial_update_order($id, [
            'shipping_carrier' => $tracking['carrier'] ?? null,
            'shipping_tracking_number' => $tracking['tracking_number'] ?? null,
            'shipping_tracking_url' => $tracking['tracking_url'] ?? null,
        ]);

        if ($is_updated) {
            $order = $this->order_service->find_order_or_fail($id);

            if (
                $order->fulfillment_status === FulfillmentStatus::UNFULFILLED
                || $order->fulfillment_status === FulfillmentStatus::PROCESSING
            ) {
                $this->mark_as_shipped($id);
            }

            OrderActivity::log($order, OrderActivityType::TRACKING_ADDED);
            OrderTrackingAddedEvent::dispatch($order, $notify_customer);
        }

        return $is_updated;
    }

    /**
     * Clear the shipping carrier and tracking details of an order.
     *
     * @since 1.0.2
     *
     * @param int $id Order ID.
     * @return bool True when the order was updated.
     */
    public function remove_tracking(int $id)
    {
        return $this->order_service->partial_update_order($id, [
            'shipping_carrier' => null,
            'shipping_tracking_number' => null,
            'shipping_tracking_url' => null,
        ]);
    }

    /**
     * Mark an order as archived.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the order was updated.
     */
    public function mark_as_archive(int $id)
    {
        $is_updated = $this->order_service->partial_update_order($id, ['archived_at' => Date::now()]);

        if ($is_updated) {
            OrderActivity::log($this->order_service->find_order_or_fail($id), OrderActivityType::ARCHIVED);
        }

        return $is_updated;
    }

    /**
     * Mark an order's payment as paid.
     *
     * Records the payment time and provider, confirms reserved stock when the
     * order is already delivered, and logs the activity. When the provider differs
     * from the one in the order's snapshot, the payment metadata is replaced with
     * the new provider's snapshot, which drops the old provider's gateway data.
     * Does nothing when the order is partially or fully refunded.
     *
     * @since 1.0.0
     *
     * @param int         $id               Order ID.
     * @param string|null $payment_provider Payment provider ID to store on the order.
     * @return bool True when the paid transition was applied.
     */
    public function mark_payment_as_paid(int $id, ?string $payment_provider = null)
    {
        $order = $this->order_service->find_order_or_fail($id);

        if ($this->has_refunded_payment($order)) {
            return false;
        }

        $is_paid = $this->order_service->apply_order_action($id, $order->order_status, OrderAction::MARK_AS_PAID);

        if ($is_paid) {
            $update = ['paid_at' => Date::now()];

            if (!empty($payment_provider)) {
                $update['payment_provider'] = $payment_provider;

                $snapshot_provider_id = is_array($order->payment_metadata) ? ($order->payment_metadata['payment_provider']['id'] ?? null) : null;

                if ($snapshot_provider_id !== $payment_provider) {
                    $update['payment_metadata'] = Payment::build_snapshot($payment_provider);
                }
            }

            $this->order_service->partial_update_order($id, $update);

            if ($order->fulfillment_status === FulfillmentStatus::DELIVERED) {
                $this->inventory_service->confirm_all_reserved_stock($order);
            }

            OrderActivity::log($this->order_service->find_order_or_fail($id), OrderActivityType::PAYMENT_COMPLETED);
        }

        return $is_paid;
    }

    /**
     * Mark an order's payment as unpaid, unless it is partially or fully refunded.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the order was updated.
     */
    public function mark_payment_as_unpaid(int $id)
    {
        $order = $this->order_service->find_order_or_fail($id);

        if ($this->has_refunded_payment($order)) {
            return false;
        }

        $order_status = OrderStatus::find_by_pair($order->fulfillment_status, PaymentStatus::UNPAID);

        return $this->order_service->partial_update_order($id, [
            'payment_status' => PaymentStatus::UNPAID,
            'order_status' => $order_status,
        ]);
    }

    /**
     * Mark an order's payment as failed and log the activity.
     *
     * The payment-failed event is dispatched only when the payment was not
     * already failed, so a gateway repeating its failure notification does
     * not notify anyone twice. Does nothing when the order is partially or
     * fully refunded.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the order was updated.
     */
    public function mark_payment_as_failed(int $id)
    {
        $order = $this->order_service->find_order_or_fail($id);

        if ($this->has_refunded_payment($order)) {
            return false;
        }

        $was_failed = $order->payment_status === PaymentStatus::FAILED;
        $order_status = OrderStatus::find_by_pair($order->fulfillment_status, PaymentStatus::FAILED);

        $is_updated = $this->order_service->partial_update_order($id, [
            'payment_status' => PaymentStatus::FAILED,
            'order_status' => $order_status,
        ]);

        if ($is_updated) {
            $order = $this->order_service->find_order_or_fail($id);
            OrderActivity::log($order, OrderActivityType::PAYMENT_FAILED);

            if (!$was_failed) {
                OrderPaymentFailedEvent::dispatch($order);
            }
        }

        return $is_updated;
    }

    /**
     * Tell whether money of an order was paid back.
     *
     * A late or repeated gateway message must not change the payment status of such an order.
     *
     * @since 1.1.1
     *
     * @param Order $order Order.
     * @return bool
     */
    protected function has_refunded_payment(Order $order)
    {
        return in_array($order->payment_status, [PaymentStatus::PARTIALLY_REFUNDED, PaymentStatus::REFUNDED], true);
    }

    /**
     * Mark an order as fully refunded and end its stock reservation.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool True when the order was marked as refunded.
     */
    public function mark_refund_as_completed(int $id)
    {
        $order = $this->order_service->find_order($id);
        $is_refunded = $this->order_service->mark_refund_as_completed($id);

        if ($is_refunded) {
            $this->inventory_service->end_refunded_reservation($order);
        }

        return $is_refunded;
    }

    /**
     * Find an order by ID.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return Order|null
     */
    public function find(int $id)
    {
        return $this->order_service->find_order($id);
    }

    /**
     * Find an order by ID or throw an exception.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return Order
     * @throws \Kirki\Ecommerce\Framework\Exceptions\NotFoundException When the order does not exist.
     */
    public function find_or_fail(int $id)
    {
        return $this->order_service->find_order_or_fail($id);
    }

    /**
     * Find an order by UUID.
     *
     * @since 1.0.0
     *
     * @param string $uuid
     * @return Order|null
     */
    public function find_by_uuid(string $uuid)
    {
        return $this->order_service->find_order_by_uuid($uuid);
    }

    /**
     * Find an order by payment transaction ID.
     *
     * @since 1.0.0
     *
     * @param string $transaction_id
     * @return Order|null
     */
    public function find_by_transaction_id(string $transaction_id)
    {
        return $this->order_service->find_order_by_transaction_id($transaction_id);
    }

    /**
     * Delete an order by ID.
     *
     * An open order gives back its reserved stock and coupon usage first.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool
     */
    public function delete(int $id)
    {
        return app()->make(DeleteOrderAction::class)->execute([$id], fn() => $this->order_service->delete_order($id));
    }

    /**
     * Delete an order by ID or throw an exception.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool
     * @throws \Kirki\Ecommerce\Framework\Exceptions\NotFoundException When the order does not exist.
     */
    public function delete_or_fail(int $id)
    {
        return $this->order_service->delete_order_or_fail($id);
    }

    /**
     * Set the payment transaction ID of an order.
     *
     * @since 1.0.0
     *
     * @param int    $id             Order ID.
     * @param string $transaction_id
     * @return bool True when the order was updated.
     */
    public function set_transaction_id(int $id, string $transaction_id)
    {
        return $this->order_service->partial_update_order($id, ['payment_transaction_id' => $transaction_id]);
    }

    /**
     * Set the payment provider fee of an order.
     *
     * Stores the fee in both the order's invoiced (transaction) currency and the
     * store's base currency.
     *
     * @since 1.0.0
     *
     * @param int $id  Order ID.
     * @param int $fee Fee in the order's invoiced currency, minor units.
     * @return bool False when the order does not exist or was not updated.
     */
    public function set_payment_provider_fee(int $id, int $fee)
    {
        $order = $this->order_service->find_order($id);

        if (!$order) {
            return false;
        }

        return $this->order_service->partial_update_order($id, [
            'invoiced_payment_provider_fee' => $fee,
            'base_payment_provider_fee' => $this->convert_fee_to_base_currency($fee, $order),
        ]);
    }

    /**
     * Convert an invoiced-currency fee to the store's base currency.
     *
     * Uses the order's own frozen exchange rate rather than a live rate, dividing
     * by it exactly so the result is not skewed by a float reciprocal.
     *
     * @since 1.0.0
     *
     * @param int   $fee   Fee in the order's invoiced currency, minor units.
     * @param Order $order
     * @return int Fee in the base currency, minor units.
     */
    protected function convert_fee_to_base_currency(int $fee, Order $order)
    {
        if ($order->currency_code === $order->base_currency_code) {
            return $fee;
        }

        $invoiced_amount = Money::from_minor($fee, $order->currency_code)->getAmount();

        return Money::of(
            $invoiced_amount->dividedBy((string) $order->exchange_rate, 20, RoundingMode::HALF_UP),
            $order->base_currency_code,
            null,
            RoundingMode::HALF_UP
        )->getMinorAmount()->toInt();
    }

    /**
     * Create a refund for an order.
     *
     * @since 1.0.0
     *
     * @param CreateRefundPayloadDTO $dto
     * @return Order The order with its refunds reloaded.
     */
    public function create_refund(CreateRefundPayloadDTO $dto)
    {
        return $this->create_refund_action->execute($dto);
    }

    /**
     * Update a refund of an order.
     *
     * @since 1.0.0
     *
     * @param UpdateRefundPayloadDTO $dto
     * @return Order The order with its refunds reloaded.
     */
    public function update_refund(UpdateRefundPayloadDTO $dto)
    {
        return $this->update_refund_action->execute($dto);
    }

    /**
     * Record a refund that the payment gateway reports as succeeded.
     *
     * Completes the refund with this gateway reference. When the store has no such refund, because it was made
     * in the gateway dashboard, a completed custom amount refund is created. A repeated call changes nothing.
     *
     * @since 1.1.1
     *
     * @param Order  $order
     * @param string $gateway_refund_id Refund ID of the gateway.
     * @param int    $invoiced_amount   Refunded amount in the invoiced currency of the order, minor units.
     * @return Order The order with its refunds reloaded.
     */
    public function record_gateway_refund(Order $order, string $gateway_refund_id, int $invoiced_amount)
    {
        return app(RecordGatewayRefundAction::class)->execute($order->id, $gateway_refund_id, $invoiced_amount, $this->convert_fee_to_base_currency($invoiced_amount, $order));
    }

    /**
     * Get a single refund of an order.
     *
     * @since 1.0.0
     *
     * @param Order $order
     * @param int   $id    Refund ID.
     * @return \Kirki\Ecommerce\App\Models\Refund|null Null when the order has no such refund.
     */
    public function get_refund(Order $order, int $id)
    {
        return $order->refunds->filter(fn($refund) => (int) $refund->id === (int) $id)->values()->first();
    }

    /**
     * Save a gateway's payment data on an order without replacing the order's provider snapshot.
     *
     * The data is stored under the `gateway` key of the order's payment metadata, next to the
     * `payment_provider` snapshot written when the order was placed. A payload that is not valid
     * JSON is stored as the given string.
     *
     * @since 1.0.0
     *
     * @param int    $id               Order ID.
     * @param string $payment_metadata Provider payload to store, typically JSON.
     * @return bool True when the order was updated.
     */
    public function set_payment_metadata(int $id, string $payment_metadata)
    {
        $order = $this->order_service->find_order($id);

        if (!$order) {
            return false;
        }

        $stored = is_array($order->payment_metadata) ? $order->payment_metadata : [];
        $gateway = json_decode($payment_metadata, true);

        $stored['gateway'] = $gateway === null ? $payment_metadata : $gateway;

        return $this->order_service->partial_update_order($id, ['payment_metadata' => $stored]);
    }

    /**
     * Send the invoice email of an order to the customer.
     *
     * Not implemented yet; always returns false.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool
     */
    public function send_invoice_email(int $id)
    {
        // @todo: implement once the order email layer exists. The plugin has no mailable,
        // template or renderer yet, only the EmailSettings option.
        return false;
    }

    /**
     * Send the customer a link to pay for an order.
     *
     * Not implemented yet; always returns false.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool
     */
    public function send_payment_link(int $id)
    {
        // @todo: implement once the order email layer exists. The link itself comes from the
        // gateway's pay() method, but PaymentGateway::return_url() is still a stub.
        return false;
    }

    /**
     * Queue the order confirmation email to the customer again.
     *
     * @since 1.0.0
     *
     * @param int $id Order ID.
     * @return bool Always true; an unknown order throws instead.
     * @throws \Exception When the order does not exist.
     */
    public function resend_order_email(int $id)
    {
        $order = $this->order_service->find_order_or_fail($id);

        SendOrderMailJob::dispatch($order, CustomerNewOrderMail::class, (string) $order->customer_email);

        return true;
    }
}
