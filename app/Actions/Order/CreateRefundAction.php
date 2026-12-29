<?php

namespace Kirki\Ecommerce\App\Actions\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Order\RefundItemType;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\Constants\Order\RefundType;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundDTO;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundItemDTO;
use Kirki\Ecommerce\App\DTO\Refund\CreateRefundPayloadDTO;
use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Facades\OrderActivity;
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
     * @param RefundService $refund_service Stores the refund and calculates what is left.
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

            $items = empty($dto->items) && !$dto->include_shipping
                ? $this->build_custom_items($order, $dto->base_amount)
                : $this->build_selected_items($order, $dto);

            $refund = $this->create_refund($order, $dto, $this->limit_items($order, $items));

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
     * Build the entry of a custom amount refund. The amount is converted with the rate stored on the order.
     *
     * @since 1.1.1
     *
     * @param Order     $order  Order.
     * @param int|float $amount Amount in the base currency of the order, major units.
     * @return CreateRefundItemDTO[]
     * @throws ValidationException When the amount is more than what is left.
     */
    protected function build_custom_items(Order $order, $amount): array
    {
        $base_amount = Money::to_minor($amount, $order->base_currency_code);

        throw_if($base_amount > $this->refund_service->get_refundable_total($order, RefundService::BASE), __('Refund amount exceeds refundable amount.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        return [
            CreateRefundItemDTO::from_array([
                'type' => RefundItemType::CUSTOM,
                'base_amount' => $base_amount,
                'invoiced_amount' => $this->convert_to_invoiced($order, $base_amount),
            ]),
        ];
    }

    /**
     * Convert a base amount to the invoiced currency with the rate stored on the order.
     *
     * @since 1.1.1
     *
     * @param Order $order       Order.
     * @param int   $base_amount Amount in the base currency, minor units.
     * @return int Amount in the invoiced currency, minor units.
     */
    protected function convert_to_invoiced(Order $order, int $base_amount): int
    {
        if ($order->currency_code === $order->base_currency_code) {
            return $base_amount;
        }

        return Money::convert_to_currency(Money::from_minor($base_amount, $order->base_currency_code), $order->currency_code, $order->exchange_rate)->getMinorAmount()->toInt();
    }

    /**
     * Build the entries of the selected order items, with the shipping last.
     *
     * @since 1.1.1
     *
     * @param Order                  $order Order.
     * @param CreateRefundPayloadDTO $dto   Selected items and shipping.
     * @return CreateRefundItemDTO[]
     * @throws ValidationException When an item, a quantity or the shipping cannot be refunded.
     */
    protected function build_selected_items(Order $order, CreateRefundPayloadDTO $dto): array
    {
        $items = [];
        $selected_items = $dto->items ?? [];
        $order_items = $order->items->key_by('id');
        $selected_ids = array_column($selected_items, 'order_item_id');

        throw_if(count($selected_ids) !== count(array_unique($selected_ids)), __('Select each item only once.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        foreach ($selected_items as $selected) {
            $order_item = $order_items[$selected['order_item_id'] ?? 0] ?? null;
            $quantity = (int) ($selected['quantity'] ?? 0);

            throw_if(empty($order_item), __('An item does not belong to this order.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            throw_if($quantity < 1, __('Select at least one unit of each item.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $refundable_quantity = max(0, $order_item->quantity - $this->refund_service->get_refunded_quantity($order, $order_item));

            /* translators: 1: product name, 2: number of units */
            throw_if($quantity > $refundable_quantity, sprintf(__('You can refund at most %2$d of %1$s.', 'kirki-ecommerce'), $order_item->product_name, $refundable_quantity), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $items[] = CreateRefundItemDTO::from_array([
                'type' => RefundItemType::ORDER_ITEM,
                'order_item_id' => $order_item->id,
                'quantity' => $quantity,
                'base_amount' => $this->refund_service->get_item_amount($order, $order_item, $quantity, RefundService::BASE),
                'invoiced_amount' => $this->refund_service->get_item_amount($order, $order_item, $quantity, RefundService::INVOICED),
                'should_restock' => (bool) $dto->should_restock,
            ]);
        }

        if ($dto->include_shipping) {
            throw_if(!$this->refund_service->is_shipping_refundable($order), __('The shipping of this order cannot be refunded.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

            $items[] = CreateRefundItemDTO::from_array([
                'type' => RefundItemType::SHIPPING,
                'base_amount' => (int) $order->base_shipping_total,
                'invoiced_amount' => (int) $order->invoiced_shipping_total,
            ]);
        }

        return $items;
    }

    /**
     * Limit the entries, in order, to the money that is left. The quantities stay as selected.
     *
     * The entry that uses up the base amount also takes all of the invoiced amount, so the rounding of
     * earlier refunds leaves no money behind.
     *
     * @since 1.1.1
     *
     * @param Order                 $order Order.
     * @param CreateRefundItemDTO[] $items Entries of the refund.
     * @return CreateRefundItemDTO[]
     */
    protected function limit_items(Order $order, array $items): array
    {
        $base_left = $this->refund_service->get_refundable_total($order, RefundService::BASE);
        $invoiced_left = $this->refund_service->get_refundable_total($order, RefundService::INVOICED);

        foreach ($items as $item) {
            $is_last = $item->base_amount >= $base_left;
            $item->base_amount = $is_last ? $base_left : $item->base_amount;
            $item->invoiced_amount = $is_last ? $invoiced_left : min($item->invoiced_amount, $invoiced_left);

            $base_left -= $item->base_amount;
            $invoiced_left -= $item->invoiced_amount;
        }

        return $items;
    }

    /**
     * Create the refund and add it to the order timeline.
     *
     * @since 1.1.1
     *
     * @param Order                  $order Order as it was before the refund.
     * @param CreateRefundPayloadDTO $dto   Reason and creator.
     * @param CreateRefundItemDTO[]  $items Entries of the refund.
     * @return Refund
     * @throws ValidationException When the entries hold no money.
     */
    protected function create_refund(Order $order, CreateRefundPayloadDTO $dto, array $items)
    {
        $base_amount = array_sum(array_column($items, 'base_amount'));
        $invoiced_amount = array_sum(array_column($items, 'invoiced_amount'));

        throw_if($base_amount <= 0 || $invoiced_amount <= 0, __('There is no money to refund for this request.', 'kirki-ecommerce'), ValidationException::class, Response::UNPROCESSABLE_ENTITY);

        $refund = $this->refund_service->create_refund(CreateRefundDTO::from_array([
            'order_id' => $order->id,
            'status' => RefundStatus::PENDING,
            'base_amount' => $base_amount,
            'invoiced_amount' => $invoiced_amount,
            'reason_type' => $dto->reason_type ?: null,
            'reason' => $dto->reason,
            'refund_type' => RefundType::PARTIAL,
            'created_by' => $dto->created_by,
            'items' => $items,
        ]));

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
