<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\Order\FulfillmentStatus;
use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Events\Order\OrderDeliveredEvent;
use Kirki\Ecommerce\App\Http\Controllers\Site\SiteController;
use Kirki\Ecommerce\App\Jobs\SendOrderMailJob;
use Kirki\Ecommerce\App\Jobs\SendReviewRequestJob;
use Kirki\Ecommerce\App\Listeners\Order\SendOrderDeliveredNotificationsListener;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Supports\Facades\Settings;
use Kirki\Ecommerce\App\Supports\ReviewEmailPreference;
use Kirki\Ecommerce\App\Wordpress\User;
use Kirki\Ecommerce\Framework\Http\Request;
use Kirki\Ecommerce\Framework\Queue\QueueFake;
use Kirki\Ecommerce\Framework\Queue\QueueManager;
use Kirki\Ecommerce\Framework\Supports\Facades\Option;
use Kirki\Ecommerce\Framework\Supports\Facades\Queue;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

use function Kirki\Ecommerce\Framework\app;

/**
 * The review request email: its settings, when it is sent, the reminder and the unsubscribe link.
 */
class ReviewRequestEmailTest extends RestTestCase
{
    use CreatesReviewFixtures {
        tearDown as protected tear_down_review_fixtures;
    }
    use CreatesTestProducts;

    const TEMPLATE = 'customer_emails.order_notifications.review_request';

    /** @var QueueFake */
    protected $queue;

    /** @var int[] */
    protected $product_ids;

    /** @var int */
    protected $user_id;

    /** @var Order */
    protected $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configure_reviews();
        $this->product_ids = [];

        foreach (['Wooden Lamp', 'Green Chair'] as $title) {
            $this->product_ids[] = (int) $this->create_product(['title' => $title, 'status' => ProductStatus::PUBLISHED])['id'];
        }

        $this->queue = Queue::fake();
        $this->user_id = $this->create_shopper();
        $this->order = $this->create_order_for_user($this->user_id, $this->product_ids, [
            'uuid' => wp_generate_uuid4(),
            'customer_email' => 'buyer@example.com',
        ]);
        reset_phpmailer_instance();
    }

    protected function tearDown(): void
    {
        static::forget_singleton(QueueManager::class);
        Option::delete(OptionKeys::EMAIL_SETTINGS);

        $this->tear_down_review_fixtures();
    }

    protected function configure_template(array $values = []): void
    {
        $settings = Settings::get('email');
        $all = $settings->to_array();
        $template = &$all['customer_emails']['order_notifications']['review_request'];
        $template = array_merge($template, ['is_enabled' => true], $values);
        $settings->set($all, false);
    }

    protected function deliver(): void
    {
        (new SendOrderDeliveredNotificationsListener())->handle(new OrderDeliveredEvent($this->order));
    }

    protected function run_job(bool $is_reminder = false): void
    {
        (new SendReviewRequestJob($this->order->fresh(), $is_reminder))->handle();
    }

    protected function sent_body(): string
    {
        $sent = tests_retrieve_phpmailer_instance()->get_sent();

        return $sent ? html_entity_decode(quoted_printable_decode($sent->body)) : '';
    }

    protected function delay_of(SendReviewRequestJob $job): int
    {
        return (int) (fn() => $this->delay)->call($job);
    }

    protected function save_template(array $values): \WP_REST_Response
    {
        return $this->request('PUT', 'settings', [
            'key' => 'email',
            'data' => array_replace_recursive(Settings::get('email')->to_array(), [
                'customer_emails' => ['order_notifications' => ['review_request' => $values]],
            ]),
        ]);
    }

    public function test_update_of_a_store_reads_the_template_as_off_and_keeps_the_stored_option(): void
    {
        $stored = ['customer_emails' => ['order_notifications' => ['new_order' => ['is_enabled' => false, 'subject' => 'Mine']]]];
        Option::set(OptionKeys::EMAIL_SETTINGS, $stored);
        $this->reset_settings_factory_cache();

        $orders = Settings::get('email')->to_array()['customer_emails']['order_notifications'];

        $this->assertFalse($orders['review_request']['is_enabled']);
        $this->assertSame([3, 'days', false, 5], [
            $orders['review_request']['delay_value'],
            $orders['review_request']['delay_unit'],
            $orders['review_request']['is_reminder_enabled'],
            $orders['review_request']['reminder_days'],
        ]);
        $this->assertSame(['is_enabled', 'subject', 'heading', 'message', 'shortcodes'], array_keys($orders['new_order']));
        $this->assertSame('Mine', $orders['new_order']['subject']);
        $this->assertSame($stored, Option::get(OptionKeys::EMAIL_SETTINGS));
    }

    public function test_settings_api_saves_and_checks_the_extra_values(): void
    {
        $this->login_as_admin();
        $valid = [
            'is_enabled' => true,
            'subject' => 'Hello',
            'heading' => 'Heading',
            'message' => '<p>Text</p>',
            'delay_value' => 12,
            'delay_unit' => 'hours',
            'is_reminder_enabled' => true,
            'reminder_days' => 7,
        ];

        $response = $this->save_template($valid);
        $this->assertSame(200, $response->get_status(), wp_json_encode($response->get_data()));
        $saved = $this->assert_api_success($this->request('GET', 'settings/email'))['data']['customer_emails']['order_notifications']['review_request'];
        unset($saved['shortcodes']);
        $this->assertSame($valid, $saved);

        foreach ([['delay_value' => -1], ['delay_value' => 366], ['delay_value' => '1.5'], ['delay_unit' => 'weeks'], ['reminder_days' => 0], ['reminder_days' => 366]] as $wrong) {
            $response = $this->save_template(array_merge($valid, $wrong));
            $this->assertSame(422, $response->get_status(), wp_json_encode($wrong));
            $this->assertStringContainsString('review_request.' . key($wrong), wp_json_encode($response->get_data()));
        }
    }

    public function test_preview_test_email_and_restore_work(): void
    {
        $this->login_as_admin();
        $html = $this->assert_api_success($this->request('GET', 'settings/email/customer/order/review_request/preview'))['data']['html'];

        $this->assertStringContainsString('Sample Product', $html);
        $this->assertStringContainsString('Write a Review', $html);
        $this->assertStringContainsString('Unsubscribe from review requests', $html);
        $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', wp_strip_all_tags($html));

        $response = $this->request('POST', 'settings/email/customer/order/review_request/preview/test-mail', ['subject' => 'Try', 'message' => 'Only text']);
        $this->assertSame(200, $response->get_status());
        $this->assertStringContainsString('Unsubscribe from review requests', $this->sent_body());

        $this->configure_template(['delay_value' => 9]);
        $restored = $this->assert_api_success($this->request('POST', 'settings/email/customer/order/review_request/restore'))['data'];
        $this->assertSame(3, $restored['delay_value']);
        $this->assertSame(3, Settings::get('email')->get(static::TEMPLATE . '.delay_value'));
    }

    public function test_delivery_queues_the_request_with_the_wait(): void
    {
        $this->configure_template();
        $this->deliver();
        $jobs = $this->queue->pushed(SendReviewRequestJob::class);
        $this->assertCount(1, $jobs);
        $this->assertSame(3 * DAY_IN_SECONDS, $this->delay_of($jobs[0]));
        $this->assertCount(1, $this->queue->pushed(SendOrderMailJob::class));

        $this->queue->clear();
        $this->configure_template(['delay_value' => 12, 'delay_unit' => 'hours']);
        $this->deliver();
        $this->assertSame(12 * HOUR_IN_SECONDS, $this->delay_of($this->queue->pushed(SendReviewRequestJob::class)[0]));
    }

    public function test_delivery_queues_no_request_when_it_must_not(): void
    {
        $this->deliver();
        $this->queue->assert_not_pushed(SendReviewRequestJob::class);

        $this->configure_template();
        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->deliver();
        $this->queue->assert_not_pushed(SendReviewRequestJob::class);

        $this->configure_reviews();
        $this->order->customer->update(['user_id' => null]);
        $this->order = $this->order->fresh();
        $this->deliver();
        $this->queue->assert_not_pushed(SendReviewRequestJob::class);
        $this->assertCount(3, $this->queue->pushed(SendOrderMailJob::class));
    }

    public function test_email_lists_the_waiting_products_and_links_to_the_order(): void
    {
        $this->configure_template();
        $this->make_review($this->product_ids[0], ['user_id' => $this->user_id]);

        $this->run_job();
        $body = $this->sent_body();

        $this->assertStringContainsString('Green Chair', $body);
        $this->assertStringNotContainsString('Wooden Lamp', $body);
        $this->assertStringContainsString($this->order->uuid, $body);
        $this->assertStringContainsString('write_review=1', $body);
        $this->assertStringContainsString(ReviewEmailPreference::get_url($this->user_id), $body);
        $this->assertSame('buyer@example.com', tests_retrieve_phpmailer_instance()->get_recipient('to')->address);
        $this->queue->assert_not_pushed(SendReviewRequestJob::class);
    }

    /**
     * @dataProvider provide_changes_during_the_wait
     */
    public function test_email_is_skipped_after_a_change_during_the_wait(string $change): void
    {
        $this->configure_template(['is_reminder_enabled' => true]);

        switch ($change) {
            case 'template off':
                $this->configure_template(['is_enabled' => false]);
                break;
            case 'reviews off':
                $this->configure_reviews(['is_enabled_reviews' => false]);
                break;
            case 'not delivered':
                $this->order->update(['fulfillment_status' => FulfillmentStatus::SHIPPED]);
                break;
            case 'unsubscribed':
                (new User($this->user_id))->set_review_emails_subscription(false);
                break;
            case 'all reviewed':
                foreach ($this->product_ids as $product_id) {
                    $this->make_review($product_id, ['user_id' => $this->user_id]);
                }
                break;
        }

        $this->run_job();

        $this->assertSame('', $this->sent_body());
        $this->queue->assert_not_pushed(SendReviewRequestJob::class);
    }

    public function provide_changes_during_the_wait(): array
    {
        return [['template off'], ['reviews off'], ['not delivered'], ['unsubscribed'], ['all reviewed']];
    }

    public function test_one_reminder_lists_only_the_products_that_still_wait(): void
    {
        $this->configure_template(['is_reminder_enabled' => true, 'reminder_days' => 4]);
        $this->run_job();

        $jobs = $this->queue->pushed(SendReviewRequestJob::class);
        $this->assertCount(1, $jobs);
        $this->assertTrue($jobs[0]->is_reminder);
        $this->assertSame(4 * DAY_IN_SECONDS, $this->delay_of($jobs[0]));

        $this->queue->clear();
        reset_phpmailer_instance();
        $this->make_review($this->product_ids[1], ['user_id' => $this->user_id]);
        $this->run_job(true);
        $this->assertStringContainsString('Wooden Lamp', $this->sent_body());
        $this->assertStringNotContainsString('Green Chair', $this->sent_body());
        $this->queue->assert_not_pushed(SendReviewRequestJob::class);

        reset_phpmailer_instance();
        $this->configure_template(['is_reminder_enabled' => false]);
        $this->run_job(true);
        $this->assertSame('', $this->sent_body());
    }

    public function test_unsubscribe_link_changes_the_choice_only_with_the_button(): void
    {
        $this->logout();
        $url = ReviewEmailPreference::get_url($this->user_id);
        $this->assertSame(1, preg_match('~/(\d+)/([a-f0-9]+)/?$~', $url, $matches), $url);
        $token = $matches[2];
        $page = fn($token) => (string) app(SiteController::class)->review_emails_page((new Request())->merge(['id' => $this->user_id, 'token' => $token]))->render();
        $save = fn($token, $is_subscribed) => $this->request('POST', 'review-emails/preference', [
            'user_id' => $this->user_id,
            'token' => $token,
            'is_subscribed' => $is_subscribed,
        ]);
        $is_unsubscribed = fn() => (new User($this->user_id))->is_unsubscribed_from_review_emails();

        $this->assertStringContainsString('reviewEmails(', $page($token));
        $this->assertFalse($is_unsubscribed());

        $this->assertSame(403, $save('wrong', false)->get_status());
        $this->assertStringContainsString('This link is not valid', $page('wrong'));
        $this->assertStringNotContainsString('reviewEmails(', $page('wrong'));
        $this->assertFalse($is_unsubscribed());

        $this->assert_api_success($save($token, false));
        $this->assertTrue($is_unsubscribed());

        $this->assert_api_success($save($token, true));
        $this->assertFalse($is_unsubscribed());
    }
}
