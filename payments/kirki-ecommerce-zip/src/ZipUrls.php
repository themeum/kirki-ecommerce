<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * The store addresses that a Zip API needs for one payment.
 */
class ZipUrls
{
    /** @var string Where Zip sends the customer after the Zip page. */
    public string $return;

    /** @var string Where Zip sends a customer who leaves the Zip page. */
    public string $cancel;

    /** @var string Where Zip posts the result, for an API that has a notification. */
    public string $callback;

    /**
     * @param string $return   The return address.
     * @param string $cancel   The cancel address.
     * @param string $callback The callback address.
     */
    public function __construct(string $return, string $cancel, string $callback)
    {
        $this->return = $return;
        $this->cancel = $cancel;
        $this->callback = $callback;
    }
}
