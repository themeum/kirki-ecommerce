<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * What a browser return or a notification claims. Only ZipGateway::lookup() gives the state.
 *
 * A gateway whose return carries a signature fills the attempt and the amount, because its status
 * answer has none. A gateway whose return names only its session leaves them empty.
 */
class ZipSignal
{
    /** @var string The Zip session or order id, or an empty string. */
    public string $handle;

    /** @var string The result in lower case, or an empty string. */
    public string $result;

    /** @var string The attempt reference that the signal carries, or an empty string. */
    public string $attempt;

    /** @var int The signed amount in minor units, or -1 when the signal carries none. */
    public int $amount_minor;

    /** @var string The signed currency in upper case, or an empty string. */
    public string $currency;

    /**
     * @param string $handle       The Zip session or order id, or an empty string.
     * @param string $result       The result in the signal, or an empty string.
     * @param string $attempt      The attempt reference that the signal carries, or an empty string.
     * @param int    $amount_minor The signed amount in minor units, or -1.
     * @param string $currency     The signed currency, or an empty string.
     */
    public function __construct(string $handle, string $result, string $attempt = '', int $amount_minor = -1, string $currency = '')
    {
        $this->handle = $handle;
        $this->result = strtolower($result);
        $this->attempt = $attempt;
        $this->amount_minor = $amount_minor;
        $this->currency = strtoupper($currency);
    }

    /**
     * Determine whether the signal says that the customer was not approved.
     *
     * @return bool
     */
    public function is_negative(): bool
    {
        return in_array($this->result, ZipConstant::RETURN_NEGATIVE_RESULTS, true);
    }
}
