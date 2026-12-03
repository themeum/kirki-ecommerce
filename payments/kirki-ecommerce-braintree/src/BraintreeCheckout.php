<?php

namespace Kirki\Ecommerce\Payments;

use Kirki\Ecommerce\App\Facades\Money;
use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Supports\Url;

defined('ABSPATH') || exit;

/**
 * Builds the payment dialog that pay() returns: the script tags and the configuration for
 * assets/checkout.js.
 *
 * The markup holds only an empty root element. The script builds the dialog from the
 * configuration with textContent, so no order or store value is ever parsed as HTML.
 */
class BraintreeCheckout
{
    const ROOT_ID = 'kecom-braintree-checkout';
    const SCRIPT_FUNCTION = 'kirkiBraintreeCheckout';
    const ACH_BUTTON_LABEL = 'Authorize and pay';

    /**
     * The mandate of a one-time ACH debit, from the Braintree ACH guide. Braintree requires the
     * exact text, so it is not translated. %1$s is the button label, %2$s the store name.
     */
    const ACH_MANDATE_TEMPLATE = 'By clicking ["%1$s"], I authorize Braintree, a service of PayPal, on behalf of %2$s (i) to verify my bank account information using bank information and consumer reports and (ii) to debit my bank account.';

    /** @var Order */
    protected Order $order;

    /** @var BraintreeTransactionBuilder */
    protected BraintreeTransactionBuilder $builder;

    /**
     * @param Order $order
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
        $this->builder = new BraintreeTransactionBuilder($order);
    }

    /**
     * Build the markup of the HTML payment action.
     *
     * renderPaymentGatewayHTML() loads the external scripts in order, runs the inline script, and
     * then submits any form in the markup, so the markup has no form: the script builds the form
     * when it has a payment method nonce.
     *
     * @param array<string, mixed> $config     The configuration from config().
     * @param string               $script_url The URL of assets/checkout.js.
     * @param string               $style_url  The URL of assets/checkout.css.
     * @return string
     */
    public function markup(array $config, string $script_url, string $style_url): string
    {
        return sprintf(
            '<link rel="stylesheet" href="%1$s">'
            . '<div id="%2$s" class="kecom-braintree" hidden></div>'
            . '<script src="%3$s" integrity="%4$s" crossorigin="anonymous"></script>'
            . '<script src="%5$s"></script>'
            . '<script>%6$s(%7$s);</script>',
            esc_url($style_url),
            esc_attr(static::ROOT_ID),
            esc_url(BraintreeConstant::SCRIPT_BASE_URL . 'client.min.js'),
            esc_attr(BraintreeConstant::SCRIPT_INTEGRITY['client']),
            esc_url($script_url),
            static::SCRIPT_FUNCTION,
            wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Build the configuration of the payment dialog.
     *
     * @param string $client_token       The client token of the merchant account.
     * @param string $attempt            The payment attempt.
     * @param string $webhook_url        The webhook URL of the provider.
     * @param bool   $sandbox            Whether Sandbox Mode is on.
     * @param string $google_merchant_id The Google merchant ID, or empty.
     * @return array<string, mixed>
     */
    public function config(string $client_token, string $attempt, string $webhook_url, bool $sandbox, string $google_merchant_id): array
    {
        $currency = $this->builder->currency();
        $store_name = static::store_name();

        return [
            'rootId' => static::ROOT_ID,
            'clientToken' => $client_token,
            'environment' => $sandbox ? 'sandbox' : 'production',
            'scripts' => $this->component_scripts(),
            'chargeUrl' => add_query_arg(BraintreeConstant::RETURN_ARGUMENT, BraintreeConstant::RETURN_CHARGE, $webhook_url),
            'localStartUrl' => add_query_arg(BraintreeConstant::RETURN_ARGUMENT, BraintreeConstant::RETURN_LOCAL_START, $webhook_url),
            'localFallbackUrl' => add_query_arg([
                BraintreeConstant::RETURN_ARGUMENT => BraintreeConstant::RETURN_LOCAL_FALLBACK,
                BraintreeConstant::FIELD_ATTEMPT => $attempt,
            ], $webhook_url),
            'cancelUrl' => Url::get_checkout_failed_url((string) $this->order->uuid),
            'attempt' => $attempt,
            'amount' => $this->builder->amount(),
            'currency' => $currency,
            'amountDisplay' => (string) Money::format_from_minor((int) $this->order->invoiced_total, $currency),
            'storeName' => $store_name,
            'googleMerchantId' => $google_merchant_id,
            'venmoAllowed' => $currency === BraintreeConstant::USD,
            'threeDSecure' => $this->builder->three_d_secure_data(),
            'paypalShippingAddress' => $this->builder->paypal_shipping_address(),
            'localPayment' => $this->builder->local_payment_data(),
            'localMethods' => $this->local_methods(),
            'ach' => $this->ach_config($store_name),
            'fields' => [
                'attempt' => BraintreeConstant::FIELD_ATTEMPT,
                'method' => BraintreeConstant::FIELD_METHOD,
                'nonce' => BraintreeConstant::FIELD_NONCE,
                'deviceData' => BraintreeConstant::FIELD_DEVICE_DATA,
                'paymentId' => BraintreeConstant::FIELD_PAYMENT_ID,
            ],
            'methods' => [
                'card' => BraintreeConstant::METHOD_CARD,
                'paypal' => BraintreeConstant::METHOD_PAYPAL,
                'venmo' => BraintreeConstant::METHOD_VENMO,
                'applePay' => BraintreeConstant::METHOD_APPLE_PAY,
                'googlePay' => BraintreeConstant::METHOD_GOOGLE_PAY,
                'local' => BraintreeConstant::METHOD_LOCAL,
                'ach' => BraintreeConstant::METHOD_ACH,
            ],
            'i18n' => $this->strings(),
        ];
    }

    /**
     * Get the store name for wallet sheets and the ACH mandate: plain text, at most 50 characters.
     *
     * @return string
     */
    public static function store_name(): string
    {
        $name = trim(wp_strip_all_tags(html_entity_decode((string) get_bloginfo('name'), ENT_QUOTES, 'UTF-8')));

        return mb_substr($name, 0, BraintreeConstant::STORE_NAME_MAX_LENGTH);
    }

    /**
     * Get the URL and the integrity hash of each Braintree component script.
     *
     * @return array<string, array<string, string>>
     */
    protected function component_scripts(): array
    {
        $scripts = [];

        foreach (BraintreeConstant::SCRIPT_INTEGRITY as $component => $integrity) {
            $scripts[$component] = [
                'url' => BraintreeConstant::SCRIPT_BASE_URL . $component . '.min.js',
                'integrity' => $integrity,
            ];
        }

        $scripts['google-pay'] = ['url' => BraintreeConstant::GOOGLE_PAY_SCRIPT_URL, 'integrity' => ''];

        return $scripts;
    }

    /**
     * Get the local payment methods that can take this order: its currency, at least the
     * method's lowest amount, and the countries the script compares with the customer country.
     * Braintree requires the customer's first and last name, so an order without them gets none.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function local_methods(): array
    {
        $customer = $this->builder->local_payment_data();

        if (empty($customer['givenName']) || empty($customer['surname'])) {
            return [];
        }

        $currency = $this->builder->currency();
        $labels = $this->local_method_labels();
        $methods = [];

        foreach (BraintreeConstant::LOCAL_METHODS as $type => $method) {
            if (!in_array($currency, $method['currencies'], true) || (int) $this->order->invoiced_total < $method['minimum']) {
                continue;
            }

            $methods[] = [
                'type' => $type,
                'label' => $labels[$type],
                'countries' => $method['countries'],
            ];
        }

        return $methods;
    }

    /**
     * Get the brand names of the local payment methods. Brand names are not translated.
     *
     * @return array<string, string>
     */
    protected function local_method_labels(): array
    {
        return [
            'ideal' => 'iDEAL',
            'bancontact' => 'Bancontact',
            'blik' => 'BLIK',
            'eps' => 'EPS',
            'p24' => 'Przelewy24',
            'mybank' => 'MyBank',
            'grabpay' => 'GrabPay',
        ];
    }

    /**
     * Get the ACH configuration, or null when the order is not in US dollars.
     *
     * @param string $store_name
     * @return array<string, mixed>|null
     */
    protected function ach_config(string $store_name): ?array
    {
        if ($this->builder->currency() !== BraintreeConstant::USD) {
            return null;
        }

        return [
            'buttonLabel' => static::ACH_BUTTON_LABEL,
            'mandateText' => static::ach_mandate_text($store_name),
            'accountHolder' => $this->builder->bank_account_data(),
        ];
    }

    /**
     * Get the ACH mandate text for a store.
     *
     * @param string $store_name
     * @return string
     */
    public static function ach_mandate_text(string $store_name): string
    {
        return sprintf(static::ACH_MANDATE_TEMPLATE, static::ACH_BUTTON_LABEL, $store_name);
    }

    /**
     * Get the translated strings of the payment dialog.
     *
     * @return array<string, string>
     */
    protected function strings(): array
    {
        return [
            'title' => __('Complete your payment', 'kirki-ecommerce-braintree'),
            'total' => __('Total', 'kirki-ecommerce-braintree'),
            'loading' => __('Loading payment methods…', 'kirki-ecommerce-braintree'),
            'processing' => __('Processing your payment…', 'kirki-ecommerce-braintree'),
            'or' => __('or', 'kirki-ecommerce-braintree'),
            'card' => __('Card', 'kirki-ecommerce-braintree'),
            'bank' => __('Bank', 'kirki-ecommerce-braintree'),
            'usBankAccount' => __('US bank account', 'kirki-ecommerce-braintree'),
            'cardNumber' => __('Card number', 'kirki-ecommerce-braintree'),
            'expirationDate' => __('Expiry date', 'kirki-ecommerce-braintree'),
            'cvv' => __('Security code', 'kirki-ecommerce-braintree'),
            'cardholderName' => __('Name on card', 'kirki-ecommerce-braintree'),
            /* translators: %s: the order total, for example $10.50. */
            'pay' => __('Pay %s', 'kirki-ecommerce-braintree'),
            'cancel' => __('Cancel payment', 'kirki-ecommerce-braintree'),
            'chooseBank' => __('Choose your payment method', 'kirki-ecommerce-braintree'),
            'routingNumber' => __('Routing number', 'kirki-ecommerce-braintree'),
            'accountNumber' => __('Account number', 'kirki-ecommerce-braintree'),
            'accountType' => __('Account type', 'kirki-ecommerce-braintree'),
            'checking' => __('Checking', 'kirki-ecommerce-braintree'),
            'savings' => __('Savings', 'kirki-ecommerce-braintree'),
            'ownershipType' => __('Account owner', 'kirki-ecommerce-braintree'),
            'personal' => __('Personal', 'kirki-ecommerce-braintree'),
            'business' => __('Business', 'kirki-ecommerce-braintree'),
            'firstName' => __('First name', 'kirki-ecommerce-braintree'),
            'lastName' => __('Last name', 'kirki-ecommerce-braintree'),
            'businessName' => __('Business name', 'kirki-ecommerce-braintree'),
            'noMethods' => __('No payment method is available for this order. Cancel the payment and choose another payment method.', 'kirki-ecommerce-braintree'),
            'setupError' => __('The payment form could not load. Reload the page, or cancel the payment and choose another payment method.', 'kirki-ecommerce-braintree'),
            'fieldsInvalid' => __('Check the card details and try again.', 'kirki-ecommerce-braintree'),
            'bankFieldsInvalid' => __('Check the bank account details and try again.', 'kirki-ecommerce-braintree'),
            'threeDSecureFailed' => __('Your bank could not verify the card. Try again, or use another payment method.', 'kirki-ecommerce-braintree'),
            'paymentCancelled' => __('The payment was cancelled. You can try again, or use another payment method.', 'kirki-ecommerce-braintree'),
            'paymentFailed' => __('The payment could not be completed. Try again, or use another payment method.', 'kirki-ecommerce-braintree'),
            'localStartFailed' => __('The bank payment could not start. Try again, or use another payment method.', 'kirki-ecommerce-braintree'),
            'popupBlocked' => __('Your browser blocked the payment window. Allow pop-ups for this site and try again.', 'kirki-ecommerce-braintree'),
            'close' => __('Close', 'kirki-ecommerce-braintree'),
            'returnToStore' => __('Return to the store', 'kirki-ecommerce-braintree'),
        ];
    }
}
