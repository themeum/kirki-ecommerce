<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Supports\Url;

defined('ABSPATH') || exit;

/**
 * Builds the card dialog that pay() returns. The markup holds only an empty root element, and no
 * form: the storefront submits every form that is in the gateway markup.
 */
class GlobalpaymentsCheckout
{
    const ROOT_ID = 'kecom-globalpayments';
    const SCRIPT_FUNCTION = 'kirkiGlobalPaymentsCheckout';

    /** @var Order */
    protected Order $order;

    /**
     * @param Order $order
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * @param string                $access_token The restricted token that can only tokenize a card.
     * @param string                $token        The private token of the attempt.
     * @param bool                  $sandbox
     * @param array<string, string> $urls         The enroll, authenticate and charge URLs.
     * @return array<string, mixed>
     */
    public function config(string $access_token, string $token, bool $sandbox, array $urls): array
    {
        return [
            'rootId' => static::ROOT_ID,
            'accessToken' => $access_token,
            'env' => $sandbox ? 'sandbox' : 'production',
            'apiVersion' => GlobalpaymentsConstant::API_VERSION,
            'token' => $token,
            'urls' => $urls,
            'cancelUrl' => Url::get_checkout_failed_url((string) $this->order->uuid),
            'fields' => [
                'token' => GlobalpaymentsConstant::FIELD_TOKEN,
                'paymentId' => GlobalpaymentsConstant::FIELD_PAYMENT_ID,
            ],
            'messageSource' => GlobalpaymentsConstant::MESSAGE_SOURCE,
            'i18n' => [
                'title' => __('Pay by card', 'kirki-ecommerce-global-payments'),
                /* translators: %s: order total. */
                'amount' => sprintf(__('Total: %s', 'kirki-ecommerce-global-payments'), (string) Money::format_from_minor((int) $this->order->invoiced_total, strtoupper((string) $this->order->currency_code))),
                'cancel' => __('Cancel', 'kirki-ecommerce-global-payments'),
                'processing' => __('Processing your payment...', 'kirki-ecommerce-global-payments'),
                'challenge' => __('Complete the check from your bank.', 'kirki-ecommerce-global-payments'),
                'error' => __('The card could not be processed. Check the details and try again.', 'kirki-ecommerce-global-payments'),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $config
     * @param string               $script_url
     * @param string               $style_url
     * @return string
     */
    public function markup(array $config, string $script_url, string $style_url): string
    {
        return sprintf(
            '<link rel="stylesheet" href="%1$s">'
            . '<div id="%2$s" class="kecom-globalpayments" hidden></div>'
            . '<script src="%3$s"></script>'
            . '<script src="%4$s"></script>'
            . '<script>%5$s(%6$s);</script>',
            esc_url($style_url),
            esc_attr(static::ROOT_ID),
            esc_url(GlobalpaymentsConstant::SCRIPT_URL),
            esc_url($script_url),
            static::SCRIPT_FUNCTION,
            wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }
}
