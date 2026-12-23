<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;
use Kirki\Ecommerce\Framework\Sanitizer;
use Kirki\Ecommerce\Framework\Supports\Facades\Log;
use Throwable;

defined('ABSPATH') || exit;

/**
 * The Zip Merchant API: a checkout that the customer approves on the Zip page, then a charge.
 *
 * The currency of the checkout picks the Zip region, so one API key works for every region that the
 * merchant account is set up for. This API sends no notification.
 */
class ZipMerchantGateway implements ZipGateway
{
    /** @var ZipMerchantClient */
    protected ZipMerchantClient $client;

    /**
     * @param ZipMerchantClient $client The API client.
     */
    public function __construct(ZipMerchantClient $client)
    {
        $this->client = $client;
    }

    /**
     * Zip sends no notification for this API.
     *
     * @return bool
     */
    public function polls(): bool
    {
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function start(Order $order, string $attempt, ZipUrls $urls): ZipStart
    {
        $payload = (new ZipMerchantPayload($order))->build_checkout($attempt, $urls->return);

        try {
            $checkout = $this->client->create_checkout($payload);
        } catch (ZipUnknownResultException $e) {
            // A checkout create moves no money, so a missing answer is a refusal. Zip answers a plain
            // "Internal Server Error" when the merchant account is not set up for the currency.
            /* translators: %s: currency code. */
            throw new ZipRejectedException(sprintf(__('Zip could not create the checkout. Check that your Zip account is set up for %s, then try again.', 'kirki-ecommerce-zip'), strtoupper((string) $order->currency_code))); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        $id = (string) ($checkout['id'] ?? '');
        $url = (string) ($checkout['uri'] ?? '');

        if (!preg_match(ZipConstant::CHECKOUT_ID_PATTERN, $id) || stripos($url, 'https://') !== 0) {
            throw new ZipRejectedException(__('Zip did not return a checkout page.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        return new ZipStart($url, $id);
    }

    /**
     * {@inheritdoc}
     */
    public function read_return(array $query, string $raw_query): ZipSignal
    {
        $handle = $this->field($query, 'checkoutId');

        return new ZipSignal(preg_match(ZipConstant::CHECKOUT_ID_PATTERN, $handle) ? $handle : '', $this->field($query, 'result'));
    }

    /**
     * This API sends no notification.
     *
     * @param string $raw_body
     * @param string $signature
     * @return null
     */
    public function read_notification(string $raw_body, string $signature): ?ZipSignal
    {
        return null;
    }

    /**
     * {@inheritdoc}
     */
    public function lookup(string $attempt, string $handle, ?ZipSignal $signal): ZipPayment
    {
        $checkout = $this->client->get_checkout($handle);
        $order = is_array($checkout['order'] ?? null) ? $checkout['order'] : [];
        $currency = strtoupper((string) ($order['currency'] ?? ''));
        $state = strtolower((string) ($checkout['state'] ?? ''));
        $fields = ['checkout_id' => (string) ($checkout['id'] ?? $handle), 'state' => $state];

        // An approved checkout still needs a charge. A completed one was charged already, and a repeat
        // of the charge with the same idempotency key returns the first answer (see complete()).
        if ($state === ZipConstant::CHECKOUT_APPROVED || $state === ZipConstant::CHECKOUT_COMPLETED) {
            $payment_state = ZipPayment::STATE_APPROVED;
        } elseif ($state === ZipConstant::CHECKOUT_EXPIRED) {
            $payment_state = ZipPayment::STATE_EXPIRED;
        } else {
            if (!in_array($state, [ZipConstant::CHECKOUT_CREATED, ZipConstant::CHECKOUT_AUTHORISED, 'authorized'], true)) {
                Log::warning(sprintf('Zip checkout %s has the unknown state "%s". The order does not change.', $handle, $state));
            }

            $payment_state = ZipPayment::STATE_PENDING;
        }

        return new ZipPayment(
            $payment_state,
            (string) ($order['reference'] ?? ''),
            $handle,
            '',
            $this->minor($order['amount'] ?? null, $currency),
            $currency,
            $fields
        );
    }

    /**
     * {@inheritdoc}
     */
    public function complete(ZipPayment $payment, string $attempt): ZipPayment
    {
        $charge = $this->client->create_charge(
            ZipMerchantPayload::build_charge($payment->handle, $attempt, $payment->amount_minor, $payment->currency),
            ZipConstant::IDEMPOTENCY_PREFIX . $attempt
        );

        $currency = strtoupper((string) ($charge['currency'] ?? $payment->currency));
        $amount = $charge['captured_amount'] ?? $charge['amount'] ?? null;
        $charge_id = (string) ($charge['id'] ?? '');
        $state = strtolower((string) ($charge['state'] ?? ''));
        $fields = array_merge($payment->fields, array_filter([
            'charge_id' => $charge_id,
            'state' => $state,
            'receipt_number' => is_scalar($charge['receipt_number'] ?? null) ? (string) $charge['receipt_number'] : '',
        ], fn($value) => $value !== ''));

        $captured = $state === ZipConstant::CHARGE_CAPTURED && $charge_id !== '';

        return new ZipPayment(
            $captured ? ZipPayment::STATE_PAID : ZipPayment::STATE_PENDING,
            $payment->attempt,
            $payment->handle,
            $captured ? $charge_id : '',
            $this->minor($amount, $currency),
            $currency,
            $fields
        );
    }

    /**
     * {@inheritdoc}
     */
    public function refund(Order $order, Refund $refund, string $reference, string $idempotency_key): ZipRefundResult
    {
        $response = $this->client->create_refund(
            ZipMerchantPayload::build_refund(
                (string) $order->payment_transaction_id,
                $reference,
                (string) $refund->reason,
                (int) $refund->invoiced_amount,
                (string) $order->currency_code
            ),
            $idempotency_key
        );

        $id = (string) ($response['id'] ?? '');

        if ($id === '') {
            throw new ZipUnknownResultException(__('Zip did not give a clear result.', 'kirki-ecommerce-zip')); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught inside Zip, which logs the message or wraps it with throw_anyway(); it never reaches output from here.
        }

        return new ZipRefundResult($id);
    }

    /**
     * Convert an amount that Zip reports to minor units. A missing or odd amount gives -1, which
     * equals no order total, so the provider holds the order.
     *
     * @param mixed  $amount   The amount in the Zip answer.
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

    /**
     * Read one sanitized text value from raw request values.
     *
     * @param array<string, mixed> $data The raw values.
     * @param string               $name The field name.
     * @return string
     */
    protected function field(array $data, string $name): string
    {
        $value = $data[$name] ?? '';

        return is_scalar($value) ? (string) Sanitizer::apply_rule((string) $value, Sanitizer::TEXT) : '';
    }
}
