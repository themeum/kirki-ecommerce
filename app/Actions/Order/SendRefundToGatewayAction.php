<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Throwable;

/**
 * Sends a pending refund to the payment gateway, and saves the answer.
 *
 * @since 1.1.1
 */
class SendRefundToGatewayAction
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
     * @since 1.1.1
     *
     * @param OrderService       $order_service        Order lookup and lock service.
     * @param RefundService      $refund_service       Finds the gateway of the refund.
     * @param UpdateRefundAction $update_refund_action Completes or fails the refund.
     */
    public function __construct(OrderService $order_service, RefundService $refund_service, UpdateRefundAction $update_refund_action)
    {
        $this->order_service = $order_service;
        $this->refund_service = $refund_service;
        $this->update_refund_action = $update_refund_action;
    }

    /**
     * Send a refund to the gateway. Nothing happens when the refund is no longer pending.
     *
     * The gateway call runs while the order is locked. A webhook waits for that lock, so it always finds the
     * refund with its gateway reference.
     *
     * @since 1.1.1
     *
     * @param int $order_id  Order ID.
     * @param int $refund_id ID of the refund record.
     * @return void
     * @throws Throwable When the answer cannot be saved. The refund then stays pending.
     */
    public function execute(int $order_id, int $refund_id)
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order($order_id);
            $refund = $order ? $order->refunds->filter(fn($refund) => (int) $refund->id === $refund_id)->first() : null;
            $provider = $order ? $this->refund_service->get_refund_provider($order) : null;

            if ($refund && $provider && $refund->status === RefundStatus::PENDING && empty($refund->refund_id)) {
                $this->send($provider, $order, $refund);
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    /**
     * Call the gateway, and complete or fail the refund when the answer is final.
     *
     * @since 1.1.1
     *
     * @param PaymentProvider $provider Gateway of the order.
     * @param Order           $order    Order.
     * @param Refund          $refund   Pending refund.
     * @return void
     */
    protected function send(PaymentProvider $provider, Order $order, Refund $refund)
    {
        $message = '';

        try {
            $result = $provider->refund($order, $refund);
        } catch (Throwable $e) {
            $result = false;
            $message = $e->getMessage();
        }

        if (is_wp_error($result)) {
            $message = $result->get_error_message();
            $result = false;
        }

        if ($result === RefundStatus::COMPLETED) {
            $this->update_refund_action->apply($order, $refund, UpdateRefundPayloadDTO::from_array(['status' => RefundStatus::COMPLETED]));
        }

        if ($result === false) {
            $this->update_refund_action->apply($order, $refund, UpdateRefundPayloadDTO::from_array([
                'status' => RefundStatus::FAILED,
                'message' => $message ?: __('The payment gateway refused the refund.', 'kirki-ecommerce'),
            ]));
        }
    }
}
