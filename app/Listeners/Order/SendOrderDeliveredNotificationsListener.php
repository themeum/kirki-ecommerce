<?php

namespace Kirki\Ecommerce\App\Listeners\Order;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Email\DelayUnit;
use Kirki\Ecommerce\App\Events\Order\OrderDeliveredEvent;
use Kirki\Ecommerce\App\Jobs\SendOrderMailJob;
use Kirki\Ecommerce\App\Jobs\SendReviewRequestJob;
use Kirki\Ecommerce\App\Mails\Customers\CustomerOrderCompletedMail;
use Kirki\Ecommerce\App\Mails\Customers\CustomerReviewRequestMail;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\Framework\Listener;

use function Kirki\Ecommerce\Framework\app;

/**
 * Listener for OrderDeliveredEvent that queues the order-delivered email and the review request to the customer.
 *
 * May run inside the order transition's transaction, so it only queues jobs:
 * the queued rows roll back with a failed transition.
 *
 * @since 1.0.0
 */
class SendOrderDeliveredNotificationsListener extends Listener
{
    /**
     * Handle the OrderDeliveredEvent.
     *
     * @since 1.0.0
     *
     * @param OrderDeliveredEvent $event The dispatched event.
     * @return void
     */
    public function handle(OrderDeliveredEvent $event)
    {
        SendOrderMailJob::dispatch($event->order, CustomerOrderCompletedMail::class, (string) $event->order->customer_email);

        $this->queue_review_request($event->order);
    }

    /**
     * Queue the review request with the wait from the email settings.
     *
     * Only customers with a login can write a review, so a guest order gets no request.
     *
     * @since 1.1.0
     *
     * @param Order $order The delivered order.
     * @return void
     */
    protected function queue_review_request(Order $order)
    {
        $template = Settings::get('email')->get(CustomerReviewRequestMail::OPTION_KEY);

        if (empty($template['is_enabled']) || !$order->get_customer_user_id() || !app(ReviewEligibilityService::class)->is_enabled()) {
            return;
        }

        $unit_in_seconds = $template['delay_unit'] === DelayUnit::HOURS ? HOUR_IN_SECONDS : DAY_IN_SECONDS;

        SendReviewRequestJob::dispatch($order)->delay((int) $template['delay_value'] * $unit_in_seconds);
    }
}
