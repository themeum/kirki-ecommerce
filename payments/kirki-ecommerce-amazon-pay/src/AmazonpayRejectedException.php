<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Amazon Pay gives a final answer that refuses a request.
 */
class AmazonpayRejectedException extends Exception
{
    /** @var string */
    protected string $reason_code = '';

    /**
     * Create the exception with the Amazon Pay reason code.
     *
     * @param string $message     The Amazon Pay message.
     * @param string $reason_code The Amazon Pay reason code.
     * @return static
     */
    public static function with_reason(string $message, string $reason_code): self
    {
        $exception = new static($message);
        $exception->reason_code = $reason_code;

        return $exception;
    }

    /**
     * Get the Amazon Pay reason code.
     *
     * @return string
     */
    public function reason_code(): string
    {
        return $this->reason_code;
    }
}
