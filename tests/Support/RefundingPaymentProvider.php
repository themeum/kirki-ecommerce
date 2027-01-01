<?php

namespace Kirki\Ecommerce\Tests\Support;

use Exception;
use Kirki\Ecommerce\App\Facades\Order as OrderManager;
use Kirki\Ecommerce\App\Constants\Order\RefundStatus;
use Kirki\Ecommerce\App\DTO\Refund\UpdateRefundPayloadDTO;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\App\Payment\PaymentProvider;

/**
 * An online provider that supports refunds. Its answers are set by the test.
 */
class RefundingPaymentProvider extends PaymentProvider
{
    /** @var int[] Amounts sent to the gateway. */
    public $refunded_amounts = [];

    /** @var mixed Answer of refund(). An exception is thrown. */
    public $refund_result = true;

    /** @var string|null Error of cancel_refund(): "unsupported" uses the base method, any other value is the thrown message. */
    public $cancel_error;

    /** @var string|null Status that a webhook reports while cancel_refund() runs. */
    public $webhook_status_during_cancel;

    public function __construct()
    {
        $this->id = 'refunding';
        $this->title = 'Refunding Pay';
        $this->settings_key = 'refunding';
        $this->is_offline = false;

        parent::__construct();
    }

    /** @inheritDoc */
    public function refund(Order $order, Refund $refund)
    {
        if ($this->refund_result instanceof Exception) {
            throw $this->refund_result;
        }

        if ($this->refund_result === false || is_wp_error($this->refund_result)) {
            return $this->refund_result;
        }

        $this->refunded_amounts[] = $refund->invoiced_amount;
        $refund->update(['refund_id' => 'GATEWAY-' . $refund->id]);

        return $this->refund_result;
    }

    /** @inheritDoc */
    public function cancel_refund(Order $order, Refund $refund)
    {
        if ($this->webhook_status_during_cancel) {
            $this->send_webhook($order->id, $refund->id, $this->webhook_status_during_cancel);
        }

        if ($this->cancel_error === 'unsupported') {
            parent::cancel_refund($order, $refund);
        }
    }

    /**
     * Settle a refund with the payload that the gateway add-ons send.
     *
     * @param int    $order_id  Order ID.
     * @param int    $refund_id Refund ID.
     * @param string $status    RefundStatus value.
     * @return void
     */
    public function send_webhook(int $order_id, int $refund_id, string $status = RefundStatus::COMPLETED): void
    {
        $refund = OrderManager::get_refund(OrderManager::find($order_id), $refund_id);

        OrderManager::update_refund(UpdateRefundPayloadDTO::from_array(array_merge($refund->to_array(), ['status' => $status])));
    }
}
