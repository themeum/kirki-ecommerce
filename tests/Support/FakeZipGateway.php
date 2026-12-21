<?php

namespace Kirki\Ecommerce\Tests\Support;

use Exception;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Payments\ZipGateway;
use Kirki\Ecommerce\Payments\ZipPayment;
use Kirki\Ecommerce\Payments\ZipRefundResult;
use Kirki\Ecommerce\Payments\ZipSignal;
use Kirki\Ecommerce\Payments\ZipStart;
use Kirki\Ecommerce\Payments\ZipUrls;

/**
 * A ZipGateway that answers what the test sets, and records each call.
 */
class FakeZipGateway implements ZipGateway
{
    /** @var array<int, array{0: string, 1: array}> */
    public $calls = [];

    /** @var bool Whether the fake polls (no notification), as the Merchant API does. */
    public $polls = true;

    /** @var ZipSignal|null What read_notification() returns. */
    public $notification = null;

    /** @var Exception|null */
    public $notification_error = null;

    /** @var ZipStart */
    public $start;

    /** @var Exception|null */
    public $start_error = null;

    /** @var ZipSignal */
    public $signal;

    /** @var Exception|null */
    public $read_error = null;

    /** @var ZipPayment|null */
    public $payment = null;

    /** @var Exception|null */
    public $lookup_error = null;

    /** @var ZipPayment|null */
    public $charged = null;

    /** @var Exception|null */
    public $complete_error = null;

    /** @var Exception|null */
    public $refund_error = null;

    /**
     * @param ZipStart  $start  What start() returns.
     * @param ZipSignal $signal What read_return() returns.
     */
    public function __construct(ZipStart $start, ZipSignal $signal)
    {
        $this->start = $start;
        $this->signal = $signal;
    }

    public function polls(): bool
    {
        return $this->polls;
    }

    public function start(Order $order, string $attempt, ZipUrls $urls): ZipStart
    {
        $this->calls[] = ['start', [$order, $attempt, $urls]];

        if ($this->start_error) {
            throw $this->start_error;
        }

        return $this->start;
    }

    public function read_notification(string $raw_body, string $signature): ?ZipSignal
    {
        $this->calls[] = ['read_notification', [$raw_body, $signature]];

        if ($this->notification_error) {
            throw $this->notification_error;
        }

        return $this->notification;
    }

    public function read_return(array $query, string $raw_query): ZipSignal
    {
        $this->calls[] = ['read_return', [$query, $raw_query]];

        if ($this->read_error) {
            throw $this->read_error;
        }

        return $this->signal;
    }

    public function lookup(string $attempt, string $handle, ?ZipSignal $signal): ZipPayment
    {
        $this->calls[] = ['lookup', [$attempt, $handle, $signal]];

        if ($this->lookup_error) {
            throw $this->lookup_error;
        }

        return $this->payment;
    }

    public function complete(ZipPayment $payment, string $attempt): ZipPayment
    {
        $this->calls[] = ['complete', [$payment, $attempt]];

        if ($this->complete_error) {
            throw $this->complete_error;
        }

        return $this->charged;
    }

    public function refund(Order $order, Refund $refund, string $reference, string $idempotency_key): ZipRefundResult
    {
        $this->calls[] = ['refund', [$order, $refund, $reference, $idempotency_key]];

        if ($this->refund_error) {
            throw $this->refund_error;
        }

        return new ZipRefundResult('au-rf_1');
    }
}
