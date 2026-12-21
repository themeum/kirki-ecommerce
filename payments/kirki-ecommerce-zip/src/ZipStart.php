<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * The Zip session that a gateway created: where to send the customer, and the id to find it again.
 */
class ZipStart
{
    /** @var string */
    public string $url;

    /** @var string */
    public string $handle;

    /**
     * @param string $url    The Zip page for the customer.
     * @param string $handle The Zip session id.
     */
    public function __construct(string $url, string $handle)
    {
        $this->url = $url;
        $this->handle = $handle;
    }
}
