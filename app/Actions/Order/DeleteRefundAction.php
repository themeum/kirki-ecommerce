<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Cancels a pending refund for a merchant, and removes its record.
 *
 * @since 1.0.0
 */
class DeleteRefundAction
{
    /** @var OrderService */
    protected $order_service;

    /** @var RefundService */
    protected $refund_service;

    /** @var UpdateRefundAction */
    protected $update_refund_action;

    /**
     * Set up the action.
     *
     * @since 1.0.0
     *
     * @param OrderService       $order_service        Order lookup service.
     * @param RefundService      $refund_service       Finds the gateway that has the refund.
     * @param UpdateRefundAction $update_refund_action Removes the refund.
     */
    public function __construct(OrderService $order_service, RefundService $refund_service, UpdateRefundAction $update_refund_action)
    {
        $this->order_service = $order_service;
        $this->refund_service = $refund_service;
        $this->update_refund_action = $update_refund_action;
    }

    /**
     * Cancel a pending refund and log it in the order activity.
     *
     * When a gateway has the refund, the gateway cancels it first. If the gateway refuses, the refund stays.
     *
     * @since 1.0.0
     *
     * @param int $order_id ID of the order the refund belongs to.
     * @param int $id       Refund ID.
     * @return Order The order reloaded with its refunds, items and coupons.
     * @throws NotFoundException When the order has no refund with the given ID.
     * @throws ValidationException When the refund is completed, or its gateway did not cancel it.
     */
    public function execute(int $order_id, int $id)
    {
        $order = $this->order_service->find_order_or_fail($order_id);
        $refund = $this->find_refund($order, $id);

        throw_if(!$refund, __('Refund not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);
        throw_if($refund->status === RefundStatus::COMPLETED, __('A completed refund cannot be cancelled.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        // The gateway call stays outside a transaction, because its webhook can settle the refund at once.
        $this->cancel_on_gateway($order, $refund);

        try {
            $order = $this->update_refund_action->execute(UpdateRefundPayloadDTO::from_array([
                'id' => $id,
                'order_id' => $order_id,
                'status' => RefundStatus::CANCELLED,
            ]));
        } catch (NotFoundException $e) {
            // The webhook of the gateway removed the refund first.
            return $order->fresh('refunds.items', 'items', 'order_coupons.order_item_coupons');
        }

        throw_if($this->find_refund($order, $id) !== null, __('The refund was completed before it could be cancelled.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        return $order;
    }

    /**
     * Ask the gateway to cancel the refund, when the gateway has it.
     *
     * @since 1.1.1
     *
     * @param Order  $order  Order.
     * @param Refund $refund Pending refund.
     * @return void
     * @throws ValidationException When the gateway did not cancel the refund, or its add-on is not active.
     */
    protected function cancel_on_gateway(Order $order, Refund $refund)
    {
        $provider = $this->refund_service->get_refund_provider($order);

        if ($provider) {
            $provider->cancel_refund($order, $refund);
            return;
        }

        $is_sent_by_a_missing_gateway = !empty($refund->refund_id) && !Payment::get_provider($order->payment_provider);

        throw_if($is_sent_by_a_missing_gateway, __('The payment gateway of this order has this refund. Activate the gateway to cancel the refund.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);
    }

    /**
     * Find a refund of an order.
     *
     * @since 1.1.1
     *
     * @param Order $order Order with its refunds.
     * @param int   $id    Refund ID.
     * @return Refund|null
     */
    protected function find_refund(Order $order, int $id)
    {
        return $order->refunds->filter(fn($refund) => (int) $refund->id === $id)->first();
    }
}
