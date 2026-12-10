<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Checks an open Revolut payment by reading its Revolut order.
 */
class RevolutPaymentCheckJob implements ShouldQueue
{
    use Queueable;

    /** @var int */
    public $order_id;

    /** @var string */
    public $reference;

    /** @var string */
    public $revolut_order_id;

    /** @var int */
    public $check;

    /**
     * @param int    $order_id
     * @param string $reference        The attempt reference.
     * @param string $revolut_order_id The Revolut order ID of the attempt.
     * @param int    $check            The number of this check, from zero.
     */
    public function __construct(int $order_id, string $reference, string $revolut_order_id, int $check)
    {
        $this->order_id = $order_id;
        $this->reference = $reference;
        $this->revolut_order_id = $revolut_order_id;
        $this->check = $check;
        $this->on_queue(RevolutConstant::PAYMENT_CHECK_QUEUE);
    }

    /**
     * Run the check through the registered provider.
     *
     * @return void
     */
    public function handle()
    {
        $provider = Payment::get_provider('revolut');

        if ($provider instanceof Revolut) {
            $provider->run_payment_check($this->order_id, $this->reference, $this->revolut_order_id, $this->check);
        }
    }
}
