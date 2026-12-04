<?php

namespace Kirki\Ecommerce\Payments;

use Exception;

defined('ABSPATH') || exit;

/**
 * Thrown when Afterpay gives a final answer that refuses a request.
 */
class AfterpayRejectedException extends Exception
{
    /** @var string */
    protected string $error_code = '';

    /** @var int */
    protected int $http_status = 0;

    /**
     * Create the exception with the Afterpay error code and HTTP status.
     *
     * @param string $message     The Afterpay message.
     * @param string $error_code  The Afterpay errorCode.
     * @param int    $http_status The HTTP status of the response.
     * @return static
     */
    public static function with_error(string $message, string $error_code, int $http_status): self
    {
        $exception = new static($message);
        $exception->error_code = $error_code;
        $exception->http_status = $http_status;

        return $exception;
    }

    /**
     * Get the Afterpay error code.
     *
     * @return string
     */
    public function error_code(): string
    {
        return $this->error_code;
    }

    /**
     * Get the HTTP status of the response.
     *
     * @return int
     */
    public function http_status(): int
    {
        return $this->http_status;
    }
}
