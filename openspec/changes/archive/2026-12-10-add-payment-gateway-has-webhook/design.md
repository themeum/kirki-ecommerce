## Context

`PaymentProvider::webhook_url()` returns a URL for every provider, and
`OnlinePaymentResource` always sends it. The edit dialog always shows it.

The same URL is not only a webhook endpoint. bKash, eWAY, SSLCommerz, Afterpay and Clearpay also
use it to receive the customer after payment.

| Gateway | How it learns the payment result |
|---|---|
| Afterpay, Clearpay | `webhook()` returns `false`. Customer return and scheduled checks. |
| bKash | No `webhook()` override. Customer return and scheduled checks. |
| eWAY | `webhook()` does nothing. Customer return. |
| SSLCommerz | Return, IPN and scheduled checks. The plugin sends the IPN URL with each payment. |

`WebhookController` calls `$provider->webhook()`. PayPal and 20 gateway plugins override it, all
released. Gateway plugins update separately from the core, so both mixed setups occur: a new core
with an old gateway, and an old core with a new gateway.

## Goals / Non-Goals

**Goals:**

- One provider-level flag that controls whether the settings screen shows the URL.
- Rename `webhook()` to `handle_webhook()` without a break in either mixed setup.

**Non-Goals:**

- No change to the webhook endpoint, `webhook_url()`, or any payment behaviour.
- No change to gateway plugin version numbers. A release does that.

## Decisions

**A method on the base class, not a property.** `has_webhook()` in `PaymentProvider` returns
`true`, and a gateway overrides it. This matches `supported_currencies()`. A protected property
would need an accessor as well.

**Send a flag, and keep `webhook_url`.** The alternative is an empty or missing `webhook_url`.
That changes a released response field, so third parties could break.

**The UI hides only on an explicit `false`.** The check is `has_webhook !== false`. The schema
field is optional, so a response without the field still shows the URL.

**`false` means "the merchant has nothing to set up".** These stay `true`, although they use IPN
or scheduled checks:

- 2Checkout: the plugin never sends the URL. The merchant must paste it into 2Checkout.
- Amazon Pay: the IPN is optional, but `docs/amazon-pay.md` tells the merchant to copy the URL
  from this screen.

Gateways that send the URL with each payment but have a normal webhook (Mollie, PayU, PayFast,
Redsys, QuickPay, Klarna) also stay `true`.

**The core calls `handle_webhook()`, and the base method falls back to a legacy override.** The
base class checks by reflection whether a subclass declares `webhook()`.

```
PaymentProvider::handle_webhook()
    webhook() overridden?  yes -> _deprecated_function(), return $this->webhook()
                           no  -> return true

PaymentProvider::webhook()                      deprecated 1.0.5
    _deprecated_function()
    webhook() overridden?  yes -> return true   (a parent::webhook() call, so no loop)
                           no  -> return $this->handle_webhook()
```

The alternative is `handle_webhook() { return $this->webhook(); }` with the old body left in
`webhook()`. It gives a deprecation notice for gateways that override neither method (bKash), and
a legacy `parent::webhook()` call would loop once `webhook()` forwards to `handle_webhook()`.

**Each bundled gateway plugin keeps a forwarding `webhook()`.**

```php
public function webhook()
{
    return $this->handle_webhook();
}
```

Kirki eCommerce 1.0.4 calls only `webhook()`. Without this method it gets the base one, which
returns `true`, so the gateway sees success and the order stays unpaid. The method has a
`@deprecated` tag but no `_deprecated_function()` call, because 1.0.4 calls it for every webhook.
The alternative, a higher minimum core version for each gateway, forces merchants to update.

**PayPal keeps a forwarding `webhook()` too, with `_deprecated_function()`.** The new core never
calls it, so only third-party code reaches it.

## Risks / Trade-offs

- [An SSLCommerz merchant wants to set the IPN URL in the SSLCommerz panel by hand] → The plugin
  already sends `ipn_url` with each payment, so the panel setting is not necessary.
- [A new gateway plugin runs on an older Kirki eCommerce] → The older core never calls
  `has_webhook()`. The URL shows, as it does today.
- [A third-party class extends a bundled gateway or PayPal and overrides only `webhook()`] → The
  core calls the parent's `handle_webhook()`, so the override does not run. No such class is in
  this repository. State it in the changelog: override `handle_webhook()`.
- [A gateway has a forwarding `webhook()` and its `handle_webhook()` calls
  `parent::handle_webhook()` on the base class] → This loops. No bundled gateway calls the parent.
  The docs tell gateway authors not to.
