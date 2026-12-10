<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Checks an Omise charge once, as a fallback for a webhook that did not arrive.
 */
class OmisePaymentCheckJob implements ShouldQueue
{
    use Queueable;

    const QUEUE = 'omise-payment-checks';

    /** @var int */
    public $order_id;

    /** @var string */
    public $charge_id;

    /** @var string The payment provider of the order. */
    public $provider_id = OmiseConstant::PROVIDER_ID;

    /**
     * @param int    $order_id
     * @param string $charge_id   The Omise charge ID.
     * @param string $provider_id The payment provider of the order.
     */
    public function __construct(int $order_id, string $charge_id, string $provider_id = OmiseConstant::PROVIDER_ID)
    {
        $this->order_id = $order_id;
        $this->charge_id = $charge_id;
        $this->provider_id = $provider_id;
        $this->on_queue(static::QUEUE);
    }

    /**
     * Run the check through the registered provider.
     *
     * @return void
     */
    public function handle()
    {
        $provider = Payment::get_provider($this->provider_id);

        if ($provider instanceof Omise) {
            $provider->run_payment_check($this->order_id, $this->charge_id);
        }
    }
}
