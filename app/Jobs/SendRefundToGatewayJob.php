<?php

namespace Kirki\Ecommerce\App\Jobs;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Actions\Order\SendRefundToGatewayAction;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

/**
 * Sends a pending refund to the payment gateway of its order.
 *
 * It runs only once: a second gateway call after a lost result can refund twice.
 *
 * @since 1.1.1
 */
class SendRefundToGatewayJob implements ShouldQueue
{
    use Queueable;

    const QUEUE = 'refunds';

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    protected $tries = 1;

    /** @var int */
    public $order_id;

    /** @var int */
    public $refund_id;

    /**
     * Create a new job instance.
     *
     * @since 1.1.1
     *
     * @param int $order_id  Order ID.
     * @param int $refund_id ID of the refund record.
     */
    public function __construct(int $order_id, int $refund_id)
    {
        $this->order_id = $order_id;
        $this->refund_id = $refund_id;

        $this->on_queue(static::QUEUE);
    }

    /**
     * Send the refund.
     *
     * @since 1.1.1
     *
     * @param SendRefundToGatewayAction $action Calls the gateway and saves its answer.
     * @return void
     */
    public function handle(SendRefundToGatewayAction $action)
    {
        $action->execute($this->order_id, $this->refund_id);
    }
}
