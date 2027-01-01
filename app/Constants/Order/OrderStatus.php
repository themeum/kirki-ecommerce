<?php

namespace Kirki\Ecommerce\App\Constants\Order;

defined('ABSPATH') || exit;

use Exception;
use Kirki\Ecommerce\Framework\Concerns\HasConstants;

use function Kirki\Ecommerce\Framework\json_decoded_data;
use function Kirki\Ecommerce\Framework\resource_path;
use function Kirki\Ecommerce\Framework\throw_anyway;
use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Composite order lifecycle statuses, each combining a fulfillment and a payment state.
 *
 * @since 1.0.0
 */
final class OrderStatus
{
    use HasConstants;

    const PENDING = 'pending';
    const UNPAID_PROCESSING = 'unpaid_processing';
    const PAID_UNFULFILLED = 'paid_unfulfilled';
    const PAID_PROCESSING = 'paid_processing';
    const PAID_SHIPPED = 'paid_shipped';
    const SHIPPED_UNPAID = 'shipped_unpaid';
    const DELIVERED_UNPAID = 'delivered_unpaid';
    const COMPLETED = 'completed';
    const ON_HOLD_PAID = 'on_hold_paid';
    const ON_HOLD_UNPAID = 'on_hold_unpaid';
    const PAID_CANCELLED = 'paid_cancelled';
    const UNPAID_CANCELLED = 'unpaid_cancelled';
    const FAILED_CANCELLED = 'failed_cancelled';
    const FAILED_UNFULFILLED = 'failed_unfulfilled';
    const FAILED_PROCESSING = 'failed_processing';
    const FAILED_SHIPPED = 'failed_shipped';
    const FAILED_DELIVERED = 'failed_delivered';
    const FAILED_ON_HOLD = 'failed_on_hold';
    const PARTIALLY_REFUNDED_UNFULFILLED = 'partially_refunded_unfulfilled';
    const PARTIALLY_REFUNDED_PROCESSING = 'partially_refunded_processing';
    const PARTIALLY_REFUNDED_ON_HOLD = 'partially_refunded_on_hold';
    const PARTIALLY_REFUNDED_SHIPPED = 'partially_refunded_shipped';
    const PARTIALLY_REFUNDED_DELIVERED = 'partially_refunded_delivered';
    const PARTIALLY_REFUNDED_CANCELLED = 'partially_refunded_cancelled';
    const REFUNDED_UNFULFILLED = 'refunded_unfulfilled';
    const REFUNDED_PROCESSING = 'refunded_processing';
    const REFUNDED_ON_HOLD = 'refunded_on_hold';
    const REFUNDED_SHIPPED = 'refunded_shipped';
    const REFUNDED_DELIVERED = 'refunded_delivered';
    const REFUNDED_CANCELLED = 'refunded_cancelled';

    /** @deprecated 1.1.1 Use the REFUNDED_* status of the fulfillment status. Orders from earlier versions still have it. */
    const REFUNDED = 'refunded';

    /**
     * Get the order lifecycle state machine, shared with the frontend.
     *
     * Loaded from the order-state-matrix.json resource, keyed by order status.
     *
     * The deprecated status REFUNDED is not part of this matrix, so an order with it allows no
     * order action (see PerformOrderAction::guard()).
     *
     * @since 1.0.0
     *
     * @return array<string, array{fulfillment_status: string, payment_status: string, fulfillment_actions: string[], payment_actions: string[], order_actions: string[], transitions: array<string, string>}> Empty when the matrix file cannot be read.
     */
    public static function get_transition_matrix()
    {
        return json_decoded_data(resource_path('data/order-state-matrix.json')) ?? [];
    }

    /**
     * Get the state definition for an order status.
     *
     * @since 1.0.0
     *
     * @param string $order_status Order status key.
     * @return array<string, mixed> The matrix entry for the status.
     * @throws Exception When the order status has no matrix entry.
     */
    public static function get_state(string $order_status)
    {
        $matrix = static::get_transition_matrix();

        throw_if(!isset($matrix[$order_status]), __('Unknown order status.', 'kirki-ecommerce'));

        return $matrix[$order_status];
    }

    /**
     * Find the order status matching a fulfillment/payment status pair.
     *
     * @since 1.0.0
     *
     * @param string $fulfillment_status Fulfillment status key.
     * @param string $payment_status     Payment status key.
     * @return string Matching order status key.
     * @throws Exception When no order status matches the given pair.
     */
    public static function find_by_pair(string $fulfillment_status, string $payment_status)
    {
        foreach (static::get_transition_matrix() as $order_status => $state) {
            if ($state['fulfillment_status'] === $fulfillment_status && $state['payment_status'] === $payment_status) {
                return $order_status;
            }
        }

        throw_anyway(__('Cannot resolve order status.', 'kirki-ecommerce'));
    }

    /**
     * Get all order statuses.
     *
     * @since 1.0.0
     *
     * @return array<string, string> Translated labels keyed by status.
     */
    public static function get_list()
    {
        return [
            self::PENDING               => __('Pending', 'kirki-ecommerce'),
            self::ON_HOLD_UNPAID        => __('On Hold', 'kirki-ecommerce'),
            self::UNPAID_PROCESSING     => __('Processing', 'kirki-ecommerce'),
            self::PAID_UNFULFILLED      => __('Paid (Unfulfilled)', 'kirki-ecommerce'),
            self::PAID_PROCESSING       => __('Paid (Processing)', 'kirki-ecommerce'),
            self::PAID_SHIPPED          => __('Paid (Shipped)', 'kirki-ecommerce'),
            self::SHIPPED_UNPAID        => __('Shipped (Unpaid)', 'kirki-ecommerce'),
            self::DELIVERED_UNPAID      => __('Delivered (Unpaid)', 'kirki-ecommerce'),
            self::COMPLETED             => __('Completed', 'kirki-ecommerce'),
            self::ON_HOLD_PAID          => __('On Hold (Paid)', 'kirki-ecommerce'),
            self::PAID_CANCELLED        => __('Cancelled (Paid)', 'kirki-ecommerce'),
            self::UNPAID_CANCELLED      => __('Cancelled (Unpaid)', 'kirki-ecommerce'),
            self::FAILED_CANCELLED      => __('Cancelled (Failed)', 'kirki-ecommerce'),
            self::FAILED_UNFULFILLED    => __('Failed (Unfulfilled)', 'kirki-ecommerce'),
            self::FAILED_PROCESSING     => __('Failed (Processing)', 'kirki-ecommerce'),
            self::FAILED_SHIPPED        => __('Failed (Shipped)', 'kirki-ecommerce'),
            self::FAILED_DELIVERED      => __('Failed (Delivered)', 'kirki-ecommerce'),
            self::FAILED_ON_HOLD        => __('On Hold (Failed)', 'kirki-ecommerce'),
            self::PARTIALLY_REFUNDED_UNFULFILLED => __('Partially Refunded (Unfulfilled)', 'kirki-ecommerce'),
            self::PARTIALLY_REFUNDED_PROCESSING => __('Partially Refunded (Processing)', 'kirki-ecommerce'),
            self::PARTIALLY_REFUNDED_ON_HOLD => __('Partially Refunded (On Hold)', 'kirki-ecommerce'),
            self::PARTIALLY_REFUNDED_SHIPPED => __('Partially Refunded (Shipped)', 'kirki-ecommerce'),
            self::PARTIALLY_REFUNDED_DELIVERED => __('Partially Refunded (Delivered)', 'kirki-ecommerce'),
            self::PARTIALLY_REFUNDED_CANCELLED => __('Partially Refunded (Cancelled)', 'kirki-ecommerce'),
            self::REFUNDED_UNFULFILLED => __('Refunded (Unfulfilled)', 'kirki-ecommerce'),
            self::REFUNDED_PROCESSING => __('Refunded (Processing)', 'kirki-ecommerce'),
            self::REFUNDED_ON_HOLD => __('Refunded (On Hold)', 'kirki-ecommerce'),
            self::REFUNDED_SHIPPED => __('Refunded (Shipped)', 'kirki-ecommerce'),
            self::REFUNDED_DELIVERED => __('Refunded (Delivered)', 'kirki-ecommerce'),
            self::REFUNDED_CANCELLED => __('Refunded (Cancelled)', 'kirki-ecommerce'),
            self::REFUNDED              => __('Refunded', 'kirki-ecommerce'),
        ];
    }

    /**
     * Get the translated label for an order status.
     *
     * @since 1.0.0
     *
     * @param string $status Order status key.
     * @return string Label, or an empty string for an unknown status.
     */
    public static function get_formatted(string $status)
    {
        return static::get_list()[$status] ?? '';
    }
}
