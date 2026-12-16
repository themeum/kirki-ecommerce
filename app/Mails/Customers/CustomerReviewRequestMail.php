<?php

namespace Kirki\Ecommerce\App\Mails\Customers;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Mails\Mailer;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Resources\Order\OrderResource;
use Kirki\Ecommerce\App\Supports\ReviewEmailPreference;
use Kirki\Ecommerce\App\Supports\Url;

use function Kirki\Ecommerce\Framework\collection;

/**
 * Email that asks a customer to review the products of a delivered order.
 *
 * @since 1.1.0
 */
class CustomerReviewRequestMail extends Mailer
{
    const OPTION_KEY = 'customer_emails.order_notifications.review_request';

    /** @var Order */
    protected $order;

    /** @var array<int, array<string, mixed>>|null */
    protected $products;

    /**
     * Create the mail for the given order.
     *
     * @since 1.1.0
     *
     * @param Order                                 $order    Order the email is about.
     * @param array<int, array<string, mixed>>|null $products Products that wait for a review, with `title` and `image`. Null lists the order items, for the preview.
     */
    public function __construct(Order $order, ?array $products = null)
    {
        $this->order = $order;
        $this->products = $products;
    }

    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    public function option_key()
    {
        return static::OPTION_KEY;
    }

    /**
     * Add the unsubscribe link to the footer, so it stays in the email whatever text the merchant writes.
     *
     * @since 1.1.0
     *
     * @return array<string, mixed>
     */
    protected function get_default_template_settings()
    {
        $default_template = parent::get_default_template_settings();
        $user_id = $this->order->get_customer_user_id();

        $default_template['footer'] = sprintf(
            '%s<p><a href="%s">%s</a></p>',
            $default_template['footer'] ?? '',
            esc_url($user_id ? ReviewEmailPreference::get_url($user_id) : '#'),
            esc_html__('Unsubscribe from review requests', 'kirki-ecommerce')
        );

        return $default_template;
    }

    /**
     * @inheritDoc
     *
     * @since 1.1.0
     */
    public function with()
    {
        $order = OrderResource::make($this->order);
        $products = $this->products ?? array_map(fn($item) => [
            'title' => $item['product_name'] ?? '',
            'image' => Url::get_product_fallback_image(),
        ], collection($order['items'] ?? [])->all());

        return [
            'review_items' => $this->get_content('emails.parts.order.review-items', ['products' => $products]),
            'review_button' => $this->get_content('emails.parts.link-button', [
                'label' => __('Write a Review', 'kirki-ecommerce'),
                'link' => add_query_arg('write_review', 1, Url::get_account_url('orders/' . $order['uuid'])),
            ]),
            'order_number' => $order['order_number'],
            'order_date' => $order['created_at'],
            'customer_name' => collection([$order['customer']['first_name'] ?? '', $order['customer']['last_name'] ?? ''])->filter(fn($name) => !empty($name))->join(' '),
        ];
    }
}
