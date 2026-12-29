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
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Throwable;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Updates, completes or removes a pending refund, and settles the stock and status of its order.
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
     * Update a pending refund, complete it, or remove it when it was cancelled.
     *
     * A completed refund is final: any later update leaves it and the order as they are, so a gateway can
     * repeat its message. This method trusts the caller and does not ask the gateway anything. To cancel a
     * refund for a merchant, use DeleteRefundAction.
     *
     * @since 1.0.0
     *
     * @param UpdateRefundPayloadDTO $dto Order ID, refund ID and the fields to update. A null field is not changed.
     * @return Order The order reloaded with its refunds, items and coupons.
     * @throws NotFoundException When the order or the refund does not exist.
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

            if ($refund->status !== RefundStatus::COMPLETED) {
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
     * Apply the payload to a pending refund.
     *
     * @since 1.1.1
     *
     * @param Order                  $order  Order.
     * @param Refund                 $refund Pending refund.
     * @param UpdateRefundPayloadDTO $dto    Fields to update.
     * @return void
     */
    protected function apply(Order $order, Refund $refund, UpdateRefundPayloadDTO $dto)
    {
        if ($dto->status === RefundStatus::CANCELLED) {
            $this->remove($order, $refund);
            return;
        }

        $changes = array_filter([
            'reason' => $dto->reason,
            'refund_id' => $dto->refund_id,
        ], fn($value, $field) => $value !== null && (string) $value !== (string) $refund->{$field}, ARRAY_FILTER_USE_BOTH);

        if ($dto->status === RefundStatus::COMPLETED) {
            $refund->update(array_merge($changes, ['status' => RefundStatus::COMPLETED, 'updated_by' => $dto->updated_by]));
            $this->settle($order, $refund);
            return;
        }

        if (!empty($changes)) {
            $refund->update(array_merge($changes, ['updated_by' => $dto->updated_by]));
            OrderActivity::refund_updated($order, $refund);
        }
    }

    /**
     * Remove a cancelled refund, and keep its timeline entry.
     *
     * @since 1.1.1
     *
     * @param Order  $order  Order.
     * @param Refund $refund Pending refund.
     * @return void
     */
    protected function remove(Order $order, Refund $refund)
    {
        $snapshot = [
            'id' => $refund->id,
            'base_amount' => $refund->base_amount,
            'invoiced_amount' => $refund->invoiced_amount,
            'currency_code' => $order->currency_code,
        ];

        $refund->delete();

        if (!$order->refunds()->exists()) {
            $this->order_service->partial_update_order($order->id, ['is_refund_initiated' => false]);
        }

        OrderActivity::refund_deleted($order, $snapshot);
    }

    /**
     * Restock the units of a refund that was just completed, and mark the order when it is fully refunded.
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
            OrderActivity::partially_refunded($order, $refund, $restocked_quantity);
            return;
        }

        if ($order->payment_status !== PaymentStatus::REFUNDED && $this->order_service->mark_refund_as_completed($order->id)) {
            $this->inventory_service->end_refunded_reservation($order);
        }

        OrderActivity::refunded($order, $refund, $restocked_quantity);
    }
}
