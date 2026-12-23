<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Checks an open Zip payment. Zip sends no notification, so this job recovers a lost return.
 */
class ZipPaymentCheckJob implements ShouldQueue
{
    use Queueable;

    const QUEUE = 'zip-payment-checks';

    /** @var int */
    public $order_id;

    /** @var string */
    public $attempt;

    /** @var int */
    public $check;

    /**
     * @param int    $order_id
     * @param string $attempt The attempt reference.
     * @param int    $check   The number of this check, from zero.
     */
    public function __construct(int $order_id, string $attempt, int $check)
    {
        $this->order_id = $order_id;
        $this->attempt = $attempt;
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
        $provider = Payment::get_provider(ZipConstant::PROVIDER_ID);

        if ($provider instanceof Zip) {
            $provider->run_payment_check($this->order_id, $this->attempt, $this->check);
        }
    }
}
