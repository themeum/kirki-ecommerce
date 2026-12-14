<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Checks an Afterpay capture that had no clear result.
 */
class AfterpayPaymentCheckJob implements ShouldQueue
{
    use Queueable;

    const QUEUE = AfterpayConstant::PAYMENT_CHECK_QUEUE;

    /** @var int */
    public $order_id;

    /** @var string */
    public $token;

    /** @var int */
    public $check;

    /**
     * @param int    $order_id
     * @param string $token    The checkout token.
     * @param int    $check    The number of this check, from zero.
     */
    public function __construct(int $order_id, string $token, int $check)
    {
        $this->order_id = $order_id;
        $this->token = $token;
        $this->check = $check;
        $this->on_queue(static::QUEUE);
    }

    /**
     * Run the check through the registered provider.
     *
     * @return void
     */
    public function handle()
    {
        $provider = Payment::get_provider('afterpay');

        if ($provider instanceof Afterpay) {
            $provider->run_payment_check($this->order_id, $this->token, $this->check);
        }
    }
}
