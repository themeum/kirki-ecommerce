## Why

The Omise gateway shows only the card form. Omise.js can also show wallets and app payments, and
shoppers in the countries that Omise serves expect them. The merchant needs to choose which of these
methods the form shows. The merchant also has no clear switch for test mode: today the plugin guesses
it from the text of the keys.

## What Changes

- Add a **Sandbox Mode** setting, off by default. The plugin asks Omise whether the account is in
  live mode, and refuses a save or a payment that does not match the setting. It no longer reads the
  mode from the key text. A test setup must turn the setting on.
- Add one on/off setting for each supported method in the Omise payment settings. All are off by
  default, so an existing setup does not change.
- Add **Google Pay**, with a Google Pay merchant ID setting (needed only for live payments).
- Add **Apple Pay**, with a merchant ID, a merchant identity certificate, and its private key, and a
  merchant validation endpoint that Apple Pay needs.
- Add app and redirect methods: GrabPay, TrueMoney (app), ShopeePay, Alipay CN, Alipay HK, GCash,
  DANA, KakaoPay, Touch 'n Go, and Rabbit LINE Pay.
- Create a charge from a source (not a card token) for a redirect method, and settle it through the
  existing confirmation path.
- Reject a source of a method that the merchant did not turn on.
- In the payment settings, show the Google Pay merchant ID under the Google Pay switch, and the
  Apple Pay merchant ID, certificate, and private key under the Apple Pay switch. Each shows only
  while its switch is on.
- Update `docs/omise.md` with the setup of each method.

- Add more methods to the Omise form: Boost, DuitNow Online Banking/Wallets, DuitNow QR, Malaysia
  FPX, Maybank QR, the mobile banking apps of Krungsri, Bangkok Bank, KBank, Krungthai, and SCB,
  Installments, and the Japanese Konbini, Pay-easy, and Online Banking.
- Add **PromptPay** and **PayNow**, with a popup that shows the QR code and waits for the payment.
- Add methods that the Omise form cannot show, each as its own option at checkout, as the Omise
  WooCommerce plugin does: Atome, PayPay, ShopeePay (app), WeChat Pay, and OCBC Digital, which
  redirect to Omise, and Atome QR and TrueMoney QR, which use the QR popup.

ShopeePay QR (`shopeepay`) and TrueMoney app redirection (`truemoney_jumpapp`) are already part of
this change.

Not in this change: methods that are not named above (for example OCBC Pay Anyone, the original
Alipay, and PayNext).

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `omise-payment-gateway`: the settings, the payment form, and the charge creation now cover methods
  other than cards, Apple Pay merchant validation is new, and test mode is set by Sandbox Mode and
  verified with Omise.

## Impact

- Code: `payments/kirki-ecommerce-omise/` and `tests/Unit/Payment/OmiseTest.php`.
- **Core change:** the admin payment settings form (`resources/app/features/settings/payment/`)
  gets an optional field property, `show_if`. The user approved it. A field without it shows as
  today, so other gateways do not change. A Kirki eCommerce version without it shows every field.
- External: `api.omise.co/account` (`livemode`), `api.omise.co/sources/{id}`, and Apple's payment gateway hosts for merchant validation.
- **Rule exception:** Apple Pay needs a client certificate, which the framework `Http` client cannot
  set. The user decided that the gateway sets it with the WordPress `http_api_curl` hook.
- Apple Pay works only for an Omise account in Singapore, on a server with PHP cURL.
- One Omise plugin registers several payment providers (`omise`, `omise_paypay`, ...). The extra
  ones show at checkout only, not in the payment settings.
- **Core change:** `PaymentProvider` gets `is_listed()` (default `true`), and the two payment
  settings lists leave out a provider that returns `false`. The user approved it. Other gateways do
  not change. A Kirki eCommerce version without it lists the extra providers.
- Each method needs an Omise account in its country. The development account is in Thailand, so the
  Singapore, Malaysia, and Japan methods cannot be tested with it.
- Backward compatibility: the gateway is not on `origin/main`, and every new setting is off by
  default. A development store with test keys must turn Sandbox Mode on after the update.
