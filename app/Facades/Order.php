<?php

namespace Kirki\Ecommerce\App\Facades;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\Framework\Facade;
use Kirki\Ecommerce\App\Managers\OrderManager;

/**
 * Facade for the order manager.
 *
 * @since 1.0.0
 *
 * @method static \Kirki\Ecommerce\App\Models\Order create(\Kirki\Ecommerce\App\DTO\Order\CreateOrderPayloadDTO $dto)
 * @method static \Kirki\Ecommerce\App\Models\Order update(\Kirki\Ecommerce\App\DTO\Order\UpdateOrderPayloadDTO $dto)
 * @method static bool mark_as_cancel(int $id, string|null $reason = null)
 * @method static bool cancel_fulfillment(int $id)
 * @method static bool mark_as_unfulfilled(int $id)
 * @method static bool mark_as_processing(int $id)
 * @method static bool mark_as_on_hold(int $id)
 * @method static bool mark_as_shipped(int $id, bool $notify_customer = false)
 * @method static bool mark_as_delivered(int $id)
 * @method static bool add_tracking(int $id, array $tracking, bool $notify_customer = false)
 * @method static bool mark_as_archive(int $id)
 * @method static bool mark_payment_as_paid(int $id, string|null $payment_provider = null)
 * @method static bool mark_payment_as_unpaid(int $id)
 * @method static bool mark_payment_as_failed(int $id)
 * @method static bool mark_refund_as_completed(int $id)
 * @method static \Kirki\Ecommerce\App\Models\Order|null find(int $id)
 * @method static \Kirki\Ecommerce\App\Models\Order find_or_fail(int $id)
 * @method static \Kirki\Ecommerce\App\Models\Order|null find_by_uuid(string $uuid)
 * @method static \Kirki\Ecommerce\App\Models\Order|null find_by_transaction_id(string $transaction_id)
 * @method static bool delete(int $id)
 * @method static bool delete_or_fail(int $id)
 * @method static bool set_transaction_id(int $id, string $transaction_id)
 * @method static bool set_payment_provider_fee(int $id, int $fee)
 * @method static \Kirki\Ecommerce\App\Models\Order create_refund(\Kirki\Ecommerce\App\DTO\Refund\CreateRefundPayloadDTO $dto)
 * @method static \Kirki\Ecommerce\App\Models\Order update_refund(\Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO $dto)
 * @method static \Kirki\Ecommerce\App\Models\Refund|null get_refund(\Kirki\Ecommerce\App\Models\Order $order, int $id)
 * @method static \Kirki\Ecommerce\App\Models\Order record_gateway_refund(\Kirki\Ecommerce\App\Models\Order $order, string $gateway_refund_id, int $invoiced_amount)
 * @method static bool set_payment_metadata(int $id, string $metadata)
 * @method static bool send_invoice_email(int $id)
 * @method static bool send_payment_link(int $id)
 * @method static bool resend_order_email(int $id)
 *
 * @see \Kirki\Ecommerce\App\Managers\OrderManager
 */
class Order extends Facade
{
    /**
     * @inheritDoc
     *
     * @since 1.0.0
     */
    public static function get_accessor()
    {
        return OrderManager::class;
    }
}
