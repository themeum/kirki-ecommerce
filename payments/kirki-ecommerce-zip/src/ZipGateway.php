<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Models\Refund;

defined('ABSPATH') || exit;

/**
 * What the Zip provider needs from one Zip API.
 *
 * The provider owns the payment rules (lookup of the order, settlement under the lock, failure,
 * checks and refund bookkeeping). A gateway owns everything that is particular to one Zip API: the
 * host, the authentication, the request shape, and the names of its states. A gateway only reads an
 * order to build a request. It never changes an order and never takes a lock.
 *
 * A gateway throws ZipRejectedException when Zip gives a final "no", and
 * ZipUnknownResultException when the answer is unclear and money may have moved.
 */
interface ZipGateway
{
    /**
     * Determine whether Zip sends no notification, so the store must check an open payment by schedule.
     *
     * @return bool
     */
    public function polls(): bool;

    /**
     * Create the Zip session for an order.
     *
     * @param Order   $order   The order to pay.
     * @param string  $attempt The attempt reference, which Zip keeps with the session.
     * @param ZipUrls $urls    The return, cancel and callback addresses of the store.
     * @return ZipStart
     * @throws ZipRejectedException      If Zip refuses the session.
     * @throws ZipUnknownResultException If Zip gives no clear result.
     */
    public function start(Order $order, string $attempt, ZipUrls $urls): ZipStart;

    /**
     * Read what a browser return claims. The result is only a hint, but a signed value is proof of
     * itself.
     *
     * @param array<string, mixed> $query     The query values of the return, as PHP parsed them.
     * @param string               $raw_query The raw query string, for a signature over the exact names.
     * @return ZipSignal
     * @throws ZipRejectedException If the return carries a signature that does not match.
     */
    public function read_return(array $query, string $raw_query): ZipSignal;

    /**
     * Read a notification that Zip posted to the store.
     *
     * @param string $raw_body  The raw request body.
     * @param string $signature The signature header, or an empty string.
     * @return ZipSignal|null Null for a notification that needs no action.
     * @throws ZipRejectedException If the signature does not match.
     */
    public function read_notification(string $raw_body, string $signature): ?ZipSignal;

    /**
     * Read the authoritative state of an attempt from Zip. This call changes nothing at Zip.
     *
     * @param string         $attempt The attempt reference.
     * @param string         $handle  The Zip session id. It is empty when Zip tells it only in a signal.
     * @param ZipSignal|null $signal  The verified return or notification, or null for a scheduled check.
     * @return ZipPayment
     * @throws ZipRejectedException      If Zip refuses the request.
     * @throws ZipUnknownResultException If Zip gives no clear result.
     */
    public function lookup(string $attempt, string $handle, ?ZipSignal $signal): ZipPayment;

    /**
     * Charge a payment that the customer approved. This call moves money, so the provider calls it
     * only after it has compared the approved amount with the order.
     *
     * @param ZipPayment $payment The payment that lookup() returned with the state APPROVED.
     * @param string     $attempt The attempt reference.
     * @return ZipPayment The payment with the state PAID, or another state when Zip did not capture it.
     * @throws ZipRejectedException      If Zip refuses the charge.
     * @throws ZipUnknownResultException If Zip gives no clear result.
     */
    public function complete(ZipPayment $payment, string $attempt): ZipPayment;

    /**
     * Send a refund to Zip.
     *
     * @param Order  $order           The order that holds the Zip transaction id.
     * @param Refund $refund          The refund row.
     * @param string $reference       The refund reference, the same for a repeat of this refund.
     * @param string $idempotency_key The key that makes a repeat safe.
     * @return ZipRefundResult
     * @throws ZipRejectedException      If Zip refuses the refund.
     * @throws ZipUnknownResultException If Zip gives no clear result.
     */
    public function refund(Order $order, Refund $refund, string $reference, string $idempotency_key): ZipRefundResult;
}
