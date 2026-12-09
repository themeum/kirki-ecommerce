<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Checks an open Mercado Pago payment with a search by its attempt reference.
 */
class MercadopagoPaymentCheckJob implements ShouldQueue
{
    use Queueable;

    const QUEUE = 'mercado-pago-payment-checks';

    /** @var int */
    public $order_id;

    /** @var string */
    public $reference;

    /** @var int */
    public $check;

    /**
     * @param int    $order_id
     * @param string $reference The attempt reference.
     * @param int    $check     The number of this check, from zero.
     */
    public function __construct(int $order_id, string $reference, int $check)
    {
        $this->order_id = $order_id;
        $this->reference = $reference;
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
        $provider = Payment::get_provider('mercado-pago');

        if ($provider instanceof Mercadopago) {
            $provider->run_payment_check($this->order_id, $this->reference, $this->check);
        }
    }
}
