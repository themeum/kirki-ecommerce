<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * The state of one payment attempt, in words that do not belong to any one Zip API.
 */
class ZipPayment
{
    /** The customer approved, and the store must still charge. */
    const STATE_APPROVED = 'approved';

    /** The money was captured. */
    const STATE_PAID = 'paid';

    /** Nothing is final yet. */
    const STATE_PENDING = 'pending';

    /** Zip ended the session without a payment. */
    const STATE_EXPIRED = 'expired';

    /** Zip declined the customer, or the customer left. The order does not change. */
    const STATE_DECLINED = 'declined';

    /** @var string One of the STATE_* values. */
    public string $state;

    /** @var string The attempt reference that Zip reports. */
    public string $attempt;

    /** @var string The Zip session id. */
    public string $handle;

    /** @var string The Zip transaction id. It is empty until the money is captured. */
    public string $transaction_id;

    /** @var int The amount in minor units of the currency. */
    public int $amount_minor;

    /** @var string The currency code in upper case. */
    public string $currency;

    /** @var array<string, string> The safe values to keep on the order (no shopper data). */
    public array $fields;

    /**
     * @param string                $state          One of the STATE_* values.
     * @param string                $attempt        The attempt reference that Zip reports.
     * @param string                $handle         The Zip session id.
     * @param string                $transaction_id The Zip transaction id, or an empty string.
     * @param int                   $amount_minor   The amount in minor units.
     * @param string                $currency       The currency code.
     * @param array<string, string> $fields         The safe values to keep on the order.
     */
    public function __construct(string $state, string $attempt, string $handle, string $transaction_id, int $amount_minor, string $currency, array $fields = [])
    {
        $this->state = $state;
        $this->attempt = $attempt;
        $this->handle = $handle;
        $this->transaction_id = $transaction_id;
        $this->amount_minor = $amount_minor;
        $this->currency = strtoupper($currency);
        $this->fields = $fields;
    }
}
