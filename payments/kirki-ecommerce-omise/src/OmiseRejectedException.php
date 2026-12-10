<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Omise gives a final answer that refuses a request.
 */
class OmiseRejectedException extends Exception
{
    /** @var string */
    protected string $error_code = '';

    /**
     * Create the exception with the Omise error code.
     *
     * @param string $message    The Omise message.
     * @param string $error_code The Omise error code or failure code.
     * @return static
     */
    public static function with_code(string $message, string $error_code): self
    {
        $exception = new static($message);
        $exception->error_code = $error_code;

        return $exception;
    }

    /**
     * Get the Omise error code.
     *
     * @return string
     */
    public function error_code(): string
    {
        return $this->error_code;
    }
}
