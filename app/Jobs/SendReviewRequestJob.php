<?php

namespace Kirki\Ecommerce\App\Jobs;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Jobs\Concerns\SendsMail;
use Kirki\Ecommerce\App\Mails\Customers\CustomerReviewRequestMail;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Wordpress\User;
use Kirki\Ecommerce\Framework\Contracts\ShouldQueue;
use Kirki\Ecommerce\Framework\Queue\Concerns\Queueable;
use Kirki\Ecommerce\Framework\Queue\Concerns\SerializesModels;
use RuntimeException;

use function Kirki\Ecommerce\Framework\app;

/**
 * Asks a customer to review the products of a delivered order, and queues the one reminder.
 *
 * The job waits for hours or days, so it checks everything again when it runs: the settings, the order,
 * the customer's choice and the products that still have no review.
 *
 * @since 1.1.0
 */
class SendReviewRequestJob implements ShouldQueue
{
    use Queueable;
    use SerializesModels;
    use SendsMail;

    /**
     * Delete the job if the order no longer exists.
     *
     * @var bool
     */
    protected $delete_when_missing_models = true;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    protected $tries = 3;

    /**
     * The seconds to wait before retrying a failed attempt.
     *
     * @var int
     */
    protected $backoff = 60;

    /**
     * The delivered order.
     *
     * @var Order
     */
    public $order;

    /**
     * Whether this is the reminder and not the first email.
     *
     * @var bool
     */
    public $is_reminder;

    /**
     * Create a new job instance.
     *
     * @since 1.1.0
     *
     * @param Order $order       The delivered order.
     * @param bool  $is_reminder Whether this is the reminder and not the first email.
     */
    public function __construct(Order $order, bool $is_reminder = false)
    {
        $this->order = $order;
        $this->is_reminder = $is_reminder;

        $this->on_queue(SendOrderMailJob::QUEUE);
    }

    /**
     * Send the email when there is still something to review, then queue the reminder.
     *
     * @since 1.1.0
     *
     * @return void
     * @throws RuntimeException When wp_mail() fails, so the queue retries the job.
     */
    public function handle()
    {
        $template = Settings::get('email')->get(CustomerReviewRequestMail::OPTION_KEY);
        $has_reminder = !empty($template['is_reminder_enabled']);
        $user_id = $this->order->get_customer_user_id();
        $email = (string) $this->order->customer_email;

        if (empty($template['is_enabled']) || ($this->is_reminder && !$has_reminder)) {
            return;
        }

        if (!$user_id || !$this->can_send(CustomerReviewRequestMail::class, $email) || (new User($user_id))->is_unsubscribed_from_review_emails()) {
            return;
        }

        $states = app(ReviewEligibilityService::class)->order_review_states([$this->order], $user_id);
        $products = $states[(int) $this->order->id]['products'] ?? [];

        if (empty($products)) {
            return;
        }

        $this->deliver(new CustomerReviewRequestMail($this->order, $products), $email);

        if ($has_reminder && !$this->is_reminder) {
            static::dispatch($this->order, true)->delay((int) $template['reminder_days'] * DAY_IN_SECONDS);
        }
    }
}
