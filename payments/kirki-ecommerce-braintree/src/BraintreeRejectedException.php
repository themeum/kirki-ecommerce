<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Braintree gives a final answer that refuses a request. Braintree made no change.
 */
class BraintreeRejectedException extends Exception
{
    /** @var string */
    protected string $error_class = '';

    /** @var string */
    protected string $legacy_code = '';

    /**
     * Create the exception with the Braintree error details.
     *
     * @param string $message     The Braintree message.
     * @param string $error_class The GraphQL error class, for example VALIDATION.
     * @param string $legacy_code The legacy error code, for example 91506, or empty.
     * @return static
     */
    public static function with_error(string $message, string $error_class, string $legacy_code = ''): self
    {
        $exception = new static($message);
        $exception->error_class = $error_class;
        $exception->legacy_code = $legacy_code;

        return $exception;
    }

    /**
     * Get the GraphQL error class.
     *
     * @return string
     */
    public function error_class(): string
    {
        return $this->error_class;
    }

    /**
     * Get the legacy error code.
     *
     * @return string
     */
    public function legacy_code(): string
    {
        return $this->legacy_code;
    }
}
