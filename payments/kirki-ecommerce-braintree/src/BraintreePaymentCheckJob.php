<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Checks a Braintree payment attempt whose result is not known or not final yet.
 */
class BraintreePaymentCheckJob implements ShouldQueue
{
    use Queueable;

    /** @var int */
    public $order_id;

    /** @var string */
    public $attempt;

    /** @var int */
    public $check;

    /** @var bool */
    public $delayed;

    /**
     * @param int    $order_id
     * @param string $attempt The payment attempt, which is the transaction order ID.
     * @param int    $check   The number of this check, from zero.
     * @param bool   $delayed Whether the method settles later (ACH, local payment), which uses longer delays.
     */
    public function __construct(int $order_id, string $attempt, int $check, bool $delayed)
    {
        $this->order_id = $order_id;
        $this->attempt = $attempt;
        $this->check = $check;
        $this->delayed = $delayed;
        $this->on_queue(BraintreeConstant::PAYMENT_CHECK_QUEUE);
    }

    /**
     * Run the check through the registered provider.
     *
     * @return void
     */
    public function handle()
    {
        $provider = Payment::get_provider(BraintreeConstant::PROVIDER_ID);

        if ($provider instanceof Braintree) {
            $provider->run_payment_check($this->order_id, $this->attempt, $this->check, $this->delayed);
        }
    }
}
