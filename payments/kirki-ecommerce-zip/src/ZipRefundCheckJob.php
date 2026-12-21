<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Payment\Facades\Payment;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;

defined('ABSPATH') || exit;

/**
 * Completes a refund that Zip accepted. Zip has no refund query, so one run is enough.
 */
class ZipRefundCheckJob implements ShouldQueue
{
    use Queueable;

    const QUEUE = 'zip-refund-checks';

    /** @var int */
    public $order_id;

    /** @var int */
    public $refund_id;

    /**
     * @param int $order_id
     * @param int $refund_id The ID of the refund row.
     */
    public function __construct(int $order_id, int $refund_id)
    {
        $this->order_id = $order_id;
        $this->refund_id = $refund_id;
        $this->on_queue(static::QUEUE);
    }

    /**
     * Run the completion through the registered provider.
     *
     * @return void
     */
    public function handle()
    {
        $provider = Payment::get_provider(ZipConstant::PROVIDER_ID);

        if ($provider instanceof Zip) {
            $provider->run_refund_check($this->order_id, $this->refund_id);
        }
    }
}
