<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\PaymentStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Facades\OrderActivity;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Services\InventoryService;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Throwable;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Changes the status of a refund, and settles the stock and status of its order.
 *
 * Merchants and gateways both complete a refund here, so a refund is settled only once.
 *
 * @since 1.0.0
 */
class UpdateRefundAction
{
    /** @var OrderService */
    protected $order_service;

    /** @var RefundService */
    protected $refund_service;

    /** @var InventoryService */
    protected $inventory_service;

    /**
     * Set up the action.
     *
     * @since 1.0.0
     *
     * @param OrderService     $order_service     Order lookup and update service.
     * @param RefundService    $refund_service    Tells when an order is fully refunded.
     * @param InventoryService $inventory_service Restocks the refunded units.
     */
    public function __construct(OrderService $order_service, RefundService $refund_service, InventoryService $inventory_service)
    {
        $this->order_service = $order_service;
        $this->refund_service = $refund_service;
        $this->inventory_service = $inventory_service;
    }

    /**
     * Update a refund, or change its status.
     *
     * The result of the gateway always counts. It can complete a cancelled or failed refund, and it can fail or
     * cancel a completed refund, which then gives back its stock and order status changes. A repeated message
     * changes nothing. A merchant cannot change a refund that is no longer pending.
     * This method does not ask the gateway anything. To cancel a refund for a merchant, use CancelRefundAction.
     *
     * @since 1.0.0
     *
     * @param UpdateRefundPayloadDTO $dto Order ID, refund ID, who asks, and the fields to update. A null field is not changed.
     * @return Order The order reloaded with its refunds, items and coupons.
     * @throws NotFoundException When the order or the refund does not exist.
     * @throws ValidationException When a merchant changes a cancelled or failed refund.
     * @throws Throwable When the update or the order sync fails; the transaction is rolled back.
     */
    public function execute(UpdateRefundPayloadDTO $dto)
    {
        DB::begin_transaction();

        try {
            // Lock first and read after, so a refund another request just completed is not settled again.
            $this->order_service->lock_order((int) $dto->order_id);
            $order = $this->order_service->find_order_or_fail($dto->order_id);
            $refund = $order->refunds->filter(fn($refund) => (int) $refund->id === (int) $dto->id)->first();

            throw_if(!$refund, __('Refund not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

            throw_if($dto->is_merchant && $refund->status !== $dto->status && in_array($refund->status, [RefundStatus::CANCELLED, RefundStatus::FAILED], true), __('A cancelled or failed refund cannot be changed.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            // Only the gateway can take back a completed refund.
            if (!$dto->is_merchant || $refund->status !== RefundStatus::COMPLETED) {
                $this->apply($order, $refund, $dto);
            }

            DB::commit();

            return $order->fresh('refunds.items', 'items', 'order_coupons.order_item_coupons');
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    /**
     * Apply the payload to a refund.
     *
     * Call this inside a transaction that locked the order before it read the order and the refund.
     *
     * @since 1.1.1
     *
     * @param Order                  $order  Order.
     * @param Refund                 $refund Refund of the order.
     * @param UpdateRefundPayloadDTO $dto    Fields to update.
     * @return void
     */
    public function apply(Order $order, Refund $refund, UpdateRefundPayloadDTO $dto)
    {
        if ($refund->status === RefundStatus::COMPLETED && !$this->can_change_status($refund->status, $dto->status)) {
            return;
        }

        $changes = array_filter([
            'reason' => $dto->reason,
            'refund_id' => $dto->refund_id,
        ], fn($value, $field) => $value !== null && (string) $value !== (string) $refund->{$field}, ARRAY_FILTER_USE_BOTH);

        if ($this->can_change_status($refund->status, $dto->status)) {
            $this->change_status($order, $refund, $dto, $changes);
            return;
        }

        if (!empty($changes)) {
            $refund->update(array_merge($changes, ['updated_by' => $dto->updated_by]));
            OrderActivity::refund_updated($order, $refund);
        }
    }

    /**
     * Check whether a refund can get another status.
     *
     * @since 1.1.1
     *
     * @param string      $from Current RefundStatus value.
     * @param string|null $to   New RefundStatus value.
     * @return bool
     */
    protected function can_change_status(string $from, ?string $to): bool
    {
        $sources = [
            RefundStatus::COMPLETED => [RefundStatus::PENDING, RefundStatus::CANCELLED, RefundStatus::FAILED],
            RefundStatus::FAILED => [RefundStatus::PENDING, RefundStatus::CANCELLED, RefundStatus::COMPLETED],
            RefundStatus::CANCELLED => [RefundStatus::PENDING, RefundStatus::COMPLETED],
        ];

        return in_array($from, $sources[$to] ?? [], true);
    }

    /**
     * Save the new status of a refund, with its effect on the order and its timeline entry.
     *
     * @since 1.1.1
     *
     * @param Order                  $order   Order.
     * @param Refund                 $refund  Refund.
     * @param UpdateRefundPayloadDTO $dto     New status and message.
     * @param array<string, mixed>   $changes Other changed fields.
     * @return void
     */
    protected function change_status(Order $order, Refund $refund, UpdateRefundPayloadDTO $dto, array $changes)
    {
        $was_completed = $refund->status === RefundStatus::COMPLETED;

        $refund->update(array_merge($changes, ['status' => $dto->status, 'updated_by' => $dto->updated_by]));

        if ($dto->status === RefundStatus::COMPLETED) {
            $this->settle($order, $refund);
            return;
        }

        $message = (string) $dto->message;

        if ($was_completed) {
            $message = trim($message . ' ' . $this->unsettle($order, $refund));
        }

        if ($dto->status === RefundStatus::FAILED) {
            OrderActivity::refund_failed($order, $refund, $message);
            return;
        }

        OrderActivity::refund_cancelled($order, $refund, $message);
    }

    /**
     * Restock the units of a refund that was just completed, and mark the order as partially or fully refunded.
     *
     * @since 1.1.1
     *
     * @param Order  $order  Order as it was before the refund was completed.
     * @param Refund $refund Completed refund.
     * @return void
     */
    protected function settle(Order $order, Refund $refund)
    {
        $restocked_quantity = $this->inventory_service->restock_refund($order, $refund);

        // Read the order again, so that it has the completed refund and the restocked units.
        $order = $this->order_service->find_order_or_fail($order->id);

        if (!$this->refund_service->is_fully_refunded($order)) {
            if ($order->payment_status === PaymentStatus::PAID) {
                $this->order_service->update_payment_status($order, PaymentStatus::PARTIALLY_REFUNDED);
            }

            OrderActivity::partially_refunded($order, $refund, $restocked_quantity);
            return;
        }

        if ($order->payment_status !== PaymentStatus::REFUNDED && $this->order_service->mark_refund_as_completed($order->id)) {
            $this->inventory_service->end_refunded_reservation($order);
        }

        OrderActivity::refunded($order, $refund, $restocked_quantity);
    }

    /**
     * Take back the effects of settle(), for a completed refund that the gateway reports as failed or cancelled.
     *
     * @since 1.1.1
     *
     * @param Order  $order  Order as it was while the refund was completed.
     * @param Refund $refund Refund that is no longer completed.
     * @return string What changed in the stock, or an empty string.
     */
    protected function unsettle(Order $order, Refund $refund): string
    {
        $current_order = $this->order_service->find_order_or_fail($order->id);
        $payment_status = $this->refund_service->get_payment_status($current_order);
        $is_reopened = $order->payment_status === PaymentStatus::REFUNDED && $payment_status !== PaymentStatus::REFUNDED;

        if ($is_reopened || $order->payment_status === PaymentStatus::PARTIALLY_REFUNDED) {
            $this->order_service->update_payment_status($current_order, $payment_status);
        }

        $quantity = $this->inventory_service->reverse_refund($this->order_service->find_order_or_fail($order->id), $refund, $is_reopened);

        if ($quantity === 0) {
            return '';
        }

        /* translators: %d: number of units */
        return sprintf(_n('%d item taken out of stock again.', '%d items taken out of stock again.', $quantity, 'kirki-ecommerce'), $quantity);
    }
}
