<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Throwable;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Cancels a pending refund for a merchant.
 *
 * @since 1.1.1
 */
class CancelRefundAction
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
     * @param OrderService       $order_service        Order lookup service.
     * @param RefundService      $refund_service       Finds the gateway that has the refund.
     * @param UpdateRefundAction $update_refund_action Saves the new status.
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
     * A gateway that can cancel refunds is asked first. The refund is cancelled in the store in all cases. When
     * the gateway did not cancel it, the timeline says so, and a later gateway result still updates the refund.
     *
     * @since 1.1.1
     *
     * @param UpdateRefundPayloadDTO $dto Order ID, refund ID and the merchant in updated_by. The status and the message are set here.
     * @return Order The order reloaded with its refunds, items and coupons.
     * @throws NotFoundException When the order has no refund with the given ID.
     * @throws ValidationException When the refund is not pending, or was settled during the cancel.
     */
    public function execute(UpdateRefundPayloadDTO $dto)
    {
        $order = $this->read_order((int) $dto->order_id);
        $refund = $this->find_refund($order, (int) $dto->id);

        throw_if(!$refund, __('Refund not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);
        throw_if($refund->status !== RefundStatus::PENDING, __('Only a pending refund can be cancelled.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        // The gateway call stays outside a transaction, because its webhook can settle the refund at once.
        $dto->message = $this->cancel_on_gateway($order, $refund);
        $dto->status = RefundStatus::CANCELLED;
        $dto->is_merchant = true;

        $order = $this->update_refund_action->execute($dto);

        throw_if($this->find_refund($order, (int) $dto->id)->status !== RefundStatus::CANCELLED, __('The refund was completed or failed before it could be cancelled.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        return $order;
    }

    /**
     * Read an order after a gateway call that runs for it is done, so that its refunds have their references.
     *
     * @since 1.1.1
     *
     * @param int $order_id Order ID.
     * @return Order
     * @throws NotFoundException When the order does not exist.
     * @throws Throwable When the order cannot be locked.
     */
    protected function read_order(int $order_id)
    {
        DB::begin_transaction();

        try {
            $this->order_service->lock_order($order_id);
            $order = $this->order_service->find_order_or_fail($order_id);
            DB::commit();

            return $order;
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    /**
     * Ask the gateway to cancel the refund, when the gateway has it.
     *
     * @since 1.1.1
     *
     * @param Order  $order  Order.
     * @param Refund $refund Pending refund.
     * @return string Why the gateway can still pay the refund, or an empty string when it cannot.
     */
    protected function cancel_on_gateway(Order $order, Refund $refund): string
    {
        // Without a reference the gateway call did not run yet, or its result was lost.
        if (empty($refund->refund_id)) {
            return '';
        }

        $reason = '';
        $provider = $this->refund_service->get_refund_provider($order);

        if ($provider) {
            try {
                $provider->cancel_refund($order, $refund);

                return '';
            } catch (Throwable $e) {
                $reason = $e->getMessage() . ' ';
            }
        }

        return $reason . __('The payment gateway can still pay this refund. Check it in the gateway dashboard.', 'kirki-ecommerce');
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
