<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundItemType;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundDTO;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundItemDTO;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Throwable;

/**
 * Records a refund that a payment gateway reports as succeeded, also when it was made in the gateway dashboard.
 *
 * @since 1.1.1
 */
class RecordGatewayRefundAction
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
     * @param RefundService      $refund_service       Stores the refund and calculates what is left.
     * @param UpdateRefundAction $update_refund_action Completes the refund.
     */
    public function __construct(OrderService $order_service, RefundService $refund_service, UpdateRefundAction $update_refund_action)
    {
        $this->order_service = $order_service;
        $this->refund_service = $refund_service;
        $this->update_refund_action = $update_refund_action;
    }

    /**
     * Complete the refund that the gateway reports, or record it when the store does not have it.
     *
     * @since 1.1.1
     *
     * @param int    $order_id          Order ID.
     * @param string $gateway_refund_id Refund ID of the gateway.
     * @param int    $invoiced_amount   Refunded amount in the invoiced currency, minor units.
     * @param int    $base_amount       The same amount in the base currency, minor units.
     * @return Order The order reloaded with its refunds, items and coupons.
     * @throws NotFoundException When the order does not exist.
     * @throws Throwable When the refund cannot be saved; the transaction is rolled back.
     */
    public function execute(int $order_id, string $gateway_refund_id, int $invoiced_amount, int $base_amount)
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            $refund = $this->find_refund($order, $gateway_refund_id, $invoiced_amount) ?: $this->create_refund($order, $invoiced_amount, $base_amount);

            if ($refund) {
                $this->update_refund_action->apply($order, $refund, UpdateRefundPayloadDTO::from_array([
                    'status' => RefundStatus::COMPLETED,
                    'refund_id' => $gateway_refund_id,
                ]));
            } else {
                Log::warning(sprintf('The gateway reports refund %s of order %d, but the order has no money left to refund.', $gateway_refund_id, $order_id));
            }

            DB::commit();

            return $order->fresh('refunds.items', 'items', 'order_coupons.order_item_coupons');
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    /**
     * Find the refund of the store that the gateway reports.
     *
     * A gateway call with a lost result leaves a pending or failed refund without a reference. The newest one
     * with the same amount is that refund.
     *
     * @since 1.1.1
     *
     * @param Order  $order             Order with its refunds.
     * @param string $gateway_refund_id Refund ID of the gateway.
     * @param int    $invoiced_amount   Refunded amount in the invoiced currency, minor units.
     * @return Refund|null
     */
    protected function find_refund(Order $order, string $gateway_refund_id, int $invoiced_amount)
    {
        $known = $order->refunds->filter(fn($refund) => (string) $refund->refund_id === $gateway_refund_id)->first();

        return $known ?: $order->refunds
            ->filter(fn($refund) => empty($refund->refund_id)
                && in_array($refund->status, [RefundStatus::PENDING, RefundStatus::FAILED], true)
                && (int) $refund->invoiced_amount === $invoiced_amount)
            ->sort(fn($first, $second) => $first->id <=> $second->id)
            ->last();
    }

    /**
     * Create a pending custom amount refund, limited to the money that completed refunds left.
     *
     * @since 1.1.1
     *
     * @param Order $order           Order with its refunds.
     * @param int   $invoiced_amount Refunded amount in the invoiced currency, minor units.
     * @param int   $base_amount     The same amount in the base currency, minor units.
     * @return Refund|null Null when no money is left.
     */
    protected function create_refund(Order $order, int $invoiced_amount, int $base_amount)
    {
        $invoiced_left = (int) $order->invoiced_total - $this->refund_service->get_completed_total($order, RefundService::INVOICED);
        $base_left = (int) $order->base_total - $this->refund_service->get_completed_total($order, RefundService::BASE);

        if ($invoiced_amount <= 0 || $invoiced_left <= 0) {
            return null;
        }

        $amounts = [
            'invoiced_amount' => min($invoiced_amount, $invoiced_left),
            'base_amount' => max(0, $invoiced_amount >= $invoiced_left ? $base_left : min($base_amount, $base_left)),
        ];
        $items = [CreateRefundItemDTO::from_array(array_merge($amounts, ['type' => RefundItemType::CUSTOM]))];

        return $this->refund_service->create_refund(CreateRefundDTO::from_array(array_merge($amounts, [
            'order_id' => $order->id,
            'status' => RefundStatus::PENDING,
            'reason' => __('Refunded in the payment gateway.', 'kirki-ecommerce'),
            'refund_type' => $this->refund_service->get_refund_type($order, $items),
            'items' => $items,
        ])));
    }
}
