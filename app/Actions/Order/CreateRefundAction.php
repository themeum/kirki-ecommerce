<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundType;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundPayloadDTO;
use Kirki\Ecommerce\App\Facades\OrderActivity;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Services\OrderService;
use Kirki\Ecommerce\App\Services\RefundService;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Exceptions\ValidationException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Supports\Facades\Date;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Throwable;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Records a pending refund for a paid order and sends it to the payment gateway when the gateway supports refunds.
 *
 * @since 1.0.0
 */
class CreateRefundAction
{
    /** @var OrderService */
    protected $order_service;

    /** @var RefundService */
    protected $refund_service;

    /**
     * Set up the action.
     *
     * @since 1.0.0
     *
     * @param OrderService  $order_service  Order lookup and update service.
     * @param RefundService $refund_service Calculates the refund amounts.
     */
    public function __construct(OrderService $order_service, RefundService $refund_service)
    {
        $this->order_service = $order_service;
        $this->refund_service = $refund_service;
    }

    /**
     * Create a pending refund for an order.
     *
     * The payload holds a custom amount, or order items and/or the shipping. An item refund is capped to what
     * is left to refund; a custom amount above it fails. The status, payment and stock of the order do not
     * change until the refund is completed.
     *
     * @since 1.0.0
     *
     * @param CreateRefundPayloadDTO $dto Order ID, what to refund, reason and creator.
     * @return Order The order reloaded with its refunds, items and coupons.
     * @throws NotFoundException When the order does not exist.
     * @throws ValidationException When the order cannot be refunded or the request asks for more than what is refundable.
     * @throws Throwable When the refund record or the gateway call fails; the transaction is rolled back.
     */
    public function execute(CreateRefundPayloadDTO $dto)
    {
        DB::begin_transaction();

        try {
            // Lock first and read after, so a refund another request just committed is counted.
            $this->order_service->lock_order($dto->order_id);
            $order = $this->order_service->find_order_or_fail($dto->order_id);

            throw_if(!$this->refund_service->has_refundable_status($order), __('Invalid order status for refund.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $entries = empty($dto->items) && !$dto->include_shipping
                ? $this->refund_service->build_custom_entries($order, (int) $dto->invoiced_amount)
                : $this->refund_service->build_selected_entries($order, $dto->items ?? [], (bool) $dto->include_shipping, (bool) $dto->should_restock);
            $amount = array_sum(array_column($entries, 'invoiced_amount'));

            throw_if($amount <= 0, __('There is no money to refund for this request.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $refund = $this->record_refund($order, $dto, $entries, $amount);

            // The gateway call comes last and inside the transaction. Its webhook waits for the order lock, so it
            // always finds the refund with the gateway reference, and a refused refund leaves no record.
            $this->send_to_gateway($order, $refund);

            DB::commit();

            return $order->fresh('refunds.items', 'items', 'order_coupons.order_item_coupons');
        } catch (Throwable $e) {
            DB::rollback();
            throw $e;
        }
    }

    /**
     * Store the refund with its entries and add it to the order timeline.
     *
     * @since 1.1.1
     *
     * @param Order                            $order   Order as it was before the refund.
     * @param CreateRefundPayloadDTO           $dto     Reason and creator.
     * @param array<int, array<string, mixed>> $entries Attributes of the refund entries.
     * @param int                              $amount  Sum of the entries.
     * @return Refund
     */
    protected function record_refund(Order $order, CreateRefundPayloadDTO $dto, array $entries, int $amount)
    {
        $refund = $order->refunds()->create([
            'status' => RefundStatus::PENDING,
            'invoiced_amount' => $amount,
            'reason' => $dto->reason,
            'refund_type' => RefundType::PARTIAL,
            'created_at' => Date::now(),
            'created_by' => $dto->created_by,
        ]);

        foreach ($entries as $entry) {
            $refund->items()->create($entry);
        }

        $this->order_service->partial_update_order($order->id, ['is_refund_initiated' => true]);

        $updated_order = $order->fresh('refunds.items');
        $refund->update(['refund_type' => $this->refund_service->get_refund_type($order, $updated_order)]);

        OrderActivity::refund_requested($updated_order, $refund);

        return $refund;
    }

    /**
     * Send the refund to the payment gateway, when the gateway took the payment and supports refunds.
     *
     * @since 1.1.1
     *
     * @param Order  $order  Order.
     * @param Refund $refund Recorded refund.
     * @return void
     * @throws ValidationException When the gateway reports a failure without an exception.
     */
    protected function send_to_gateway(Order $order, Refund $refund)
    {
        $provider = $this->refund_service->get_refund_provider($order);

        if (empty($provider)) {
            return;
        }

        $result = $provider->refund($order, $refund);

        throw_if(is_wp_error($result), is_wp_error($result) ? $result->get_error_message() : '', ValidationException::class, Response::UNPROCESSABLE_ENTITY);
        throw_if($result === false, __('The payment gateway refused the refund.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);
    }
}
