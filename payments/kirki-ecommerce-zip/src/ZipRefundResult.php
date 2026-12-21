<?php

namespace Kirki\Ecommerce\Payments;

defined('ABSPATH') || exit;

/**
 * The answer of Zip to an accepted refund.
 */
class ZipRefundResult
{
    /** @var string The Zip refund id. */
    public string $id;

    /**
     * @param string $id The Zip refund id.
     */
    public function __construct(string $id)
    {
        $this->id = $id;
    }
}
