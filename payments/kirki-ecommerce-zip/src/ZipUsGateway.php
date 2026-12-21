<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Throwable;

defined('ABSPATH') || exit;

/**
 * The Zip US gateway: a signed authorize call that answers with the Zip page, a signed return and
 * callback, and a status call.
 *
 * Zip sends a notification, so this API needs no scheduled check. Its status answer holds no amount,
 * so the amount and the currency come from the signed return or callback, and a payment is never
 * paid from a signal whose signature did not match.
 *
 * This driver follows the Zip docs and has not been run against a Zip US account yet (see the
 * design, Correction 13).
 */
class ZipUsGateway implements ZipGateway
{
    /** @var ZipUsClient */
    protected ZipUsClient $client;

    /** @var string */
    protected string $merchant_id;

    /** @var string */
    protected string $secret;

    /** @var string */
    protected string $callback_url;

    /**
     * @param ZipUsClient $client       The API client.
     * @param string      $merchant_id  The merchant id.
     * @param string      $secret       The shared secret, for the signature of a return and a callback.
     * @param string      $callback_url The store address for Zip callbacks. A refund names it too, although it ignores the callback.
     */
    public function __construct(ZipUsClient $client, string $merchant_id, string $secret, string $callback_url)
    {
        $this->client = $client;
        $this->merchant_id = $merchant_id;
        $this->secret = $secret;
        $this->callback_url = $callback_url;
    }

    /**
     * Zip posts a callback for this API.
     *
     * @return bool
     */
    public function polls(): bool
    {
        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function start(Order $order, string $attempt, ZipUrls $urls): ZipStart
    {
        $payload = (new ZipUsPayload($order))->build_authorize($this->merchant_id, $attempt, $urls);

        try {
            $url = $this->client->authorize($payload);
        } catch (ZipUnknownResultException $e) {
            // An authorize call moves no money, so a missing answer is a refusal.
            throw new ZipRejectedException(__('Zip could not create the order. Check the Zip settings and try again.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        if (stripos($url, 'https://') !== 0) {
            throw new ZipRejectedException(__('Zip did not return a checkout page.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        // Zip tells its order id only in the return and the callback.
        return new ZipStart($url, '');
    }

    /**
     * {@inheritdoc}
     */
    public function read_return(array $query, string $raw_query): ZipSignal
    {
        if (!ZipUsSigner::verify_query($raw_query, $this->secret)) {
            throw new ZipRejectedException(__('The Zip return has no valid signature.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message; it never reaches output from here.
        }

        return $this->signal(ZipUsSigner::decode_query($raw_query));
    }

    /**
     * {@inheritdoc}
     */
    public function read_notification(string $raw_body, string $signature): ?ZipSignal
    {
        if (!ZipUsSigner::verify($raw_body, $this->secret, $signature)) {
            throw new ZipRejectedException(__('The Zip callback has no valid signature.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message; it never reaches output from here.
        }

        $body = json_decode($raw_body, true);

        if (!is_array($body)) {
            return null;
        }

        $body = array_change_key_case($body, CASE_LOWER);

        // The callback is sent for a refund, a void and a capture too. Only an authorization settles.
        if (preg_match(ZipConstant::US_IGNORED_OPERATION_PATTERN, (string) ($body['operation'] ?? ''))) {
            return null;
        }

        return $this->signal($body);
    }

    /**
     * {@inheritdoc}
     */
    public function lookup(string $attempt, string $handle, ?ZipSignal $signal): ZipPayment
    {
        if ($handle === '') {
            throw new ZipRejectedException(__('Zip gave no order id.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message; it never reaches output from here.
        }

        $answer = $this->client->status($handle, $this->merchant_id);
        $status = strtolower((string) ($answer['orderstatus'] ?? ''));
        $reported = (string) ($answer['orderid'] ?? $handle);

        if ($reported !== $handle) {
            throw new ZipRejectedException(__('Zip answered for another order.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message; it never reaches output from here.
        }

        $states = [
            ZipConstant::US_STATUS_CONFIRMED => ZipPayment::STATE_PAID,
            ZipConstant::US_STATUS_DECLINED => ZipPayment::STATE_DECLINED,
            ZipConstant::US_STATUS_ABANDONED => ZipPayment::STATE_DECLINED,
            ZipConstant::US_STATUS_CREATED => ZipPayment::STATE_PENDING,
        ];

        // The status answer has no amount, so the signed value of the signal is the amount.
        return new ZipPayment(
            $states[$status] ?? ZipPayment::STATE_PENDING,
            $signal ? $signal->attempt : '',
            $handle,
            $status === ZipConstant::US_STATUS_CONFIRMED ? $handle : '',
            $signal ? $signal->amount_minor : -1,
            $signal ? $signal->currency : '',
            ['order_id' => $handle, 'state' => $status]
        );
    }

    /**
     * This API has no separate charge: the order is captured when the customer is approved.
     *
     * @param ZipPayment $payment
     * @param string     $attempt
     * @return ZipPayment
     */
    public function complete(ZipPayment $payment, string $attempt): ZipPayment
    {
        return $payment;
    }

    /**
     * {@inheritdoc}
     */
    public function refund(Order $order, Refund $refund, string $reference, string $idempotency_key): ZipRefundResult
    {
        $answer = $this->client->refund(
            (string) $order->payment_transaction_id,
            ZipUsPayload::build_refund($this->merchant_id, $reference, (int) $refund->invoiced_amount, (string) $order->currency_code, $this->callback_url)
        );

        if (($answer['success'] ?? null) !== true) {
            throw new ZipRejectedException(is_string($answer['message'] ?? null) && $answer['message'] !== '' ? $answer['message'] : __('Zip refused the refund.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        // Zip has no refund id in its answer. The refund reference is the id.
        return new ZipRefundResult($reference);
    }

    /**
     * Build a signal from the values of a signed return or callback.
     *
     * @param array<string, mixed> $values The values, with their keys in the name that Zip used.
     * @return ZipSignal
     * @throws ZipRejectedException If the values name another merchant.
     */
    protected function signal(array $values): ZipSignal
    {
        $values = array_change_key_case($values, CASE_LOWER);
        $merchant_id = (string) ($values['merchantid'] ?? '');

        if ($merchant_id !== '' && !hash_equals($this->merchant_id, $merchant_id)) {
            throw new ZipRejectedException(__('The Zip message is for another merchant.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message; it never reaches output from here.
        }

        $currency = strtoupper((string) ($values['currency'] ?? ''));
        $success = $values['success'] ?? null;
        $approved = $success === true || (is_string($success) && strtolower($success) === 'true');

        return new ZipSignal(
            (string) ($values['orderid'] ?? ''),
            $approved ? 'approved' : ZipConstant::RETURN_RESULT_DECLINED,
            (string) ($values['merchantreference'] ?? ''),
            $this->minor($values['amount'] ?? null, $currency),
            $currency
        );
    }

    /**
     * Convert a signed amount to minor units. A missing or odd amount gives -1, which equals no order
     * total, so the provider holds the order.
     *
     * @param mixed  $amount   The amount.
     * @param string $currency The currency code.
     * @return int
     */
    protected function minor($amount, string $currency): int
    {
        if (!is_numeric($amount) || $currency === '') {
            return -1;
        }

        try {
            return (int) Money::to_minor((string) $amount, $currency);
        } catch (Throwable $e) {
            return -1;
        }
    }
}
