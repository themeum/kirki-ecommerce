<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Checks a Global Payments payment until it completes. The sandbox sends no status message for a
 * card payment, and a new transaction can be not final when the customer returns.
 */
class GlobalpaymentsPaymentCheckJob implements ShouldQueue
{
    use Queueable;

    const QUEUE = 'global-payments-payment-checks';

    /** @var int */
    public $order_id;

    /** @var string */
    public $attempt;

    /** @var int */
    public $check;

    /**
     * @param int    $order_id
     * @param string $attempt  The reference of the payment attempt.
     * @param int    $check    The number of this check, from zero.
     */
    public function __construct(int $order_id, string $attempt, int $check)
    {
        $this->order_id = $order_id;
        $this->attempt = $attempt;
        $this->check = $check;
        $this->on_queue(static::QUEUE);
    }

    /**
     * @return void
     */
    public function handle()
    {
        $provider = Payment::get_provider('global-payments');

        if ($provider instanceof Globalpayments) {
            $provider->run_payment_check($this->order_id, $this->attempt, $this->check);
        }
    }
}
