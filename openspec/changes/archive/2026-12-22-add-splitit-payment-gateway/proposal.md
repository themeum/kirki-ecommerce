## Why

Splitit lets a shopper split a purchase into monthly instalments on a card they already own, with no
new credit line. Kirki eCommerce has no instalment-on-card gateway, so a store cannot offer this to
shoppers. The merchant has a Splitit sandbox ready, and Splitit has a current API (v4, "payment
link") that fits the hosted-page pattern that the other gateway add-ons use.

## What Changes

- Add a new gateway plugin, `payments/kirki-ecommerce-splitit`, on the Splitit **v4 payment-link API**
  (`POST /api/v1/installmentplans/payment-link/generate`): the store creates an instalment plan, and
  the shopper pays on the Splitit hosted page. Card data never touches the store (pattern A of the
  `payment-gateway` skill).
- Start a payment with no core change: `pay()` returns a `REDIRECT` action to the plan's checkout URL.
- Add a thin API client on the framework `Http` with an OAuth 2 client-credentials token (cached) and
  the terminal API key header. Splitit's PHP SDK is not used, because it has its own transport and
  is not prefixed in a gateway zip.
- Mark an order paid only after the Splitit API reports an authorized plan whose merchant order
  reference, amount and currency match the order. The browser return and the webhook both use this
  one path, under the order lock.
- Accept Splitit webhooks (`PlanCreatedSucceeded`, `RefundCompleted`) as hints only. Splitit does not
  document a webhook signature, so the API read decides.
- Send admin refunds (full and partial) to the Splitit refund API with a deterministic reference. Keep
  each refund pending, and complete it from the `RefundCompleted` webhook after an API read.
- Add unit tests with fake HTTP, a concurrency case, `docs/splitit.md`, API collection entries, and
  updates to the `payment-gateway` skill.

Out of scope: Splitit Flex Fields and Embedded Checkout (card fields in the store page), the v3
"initiate" and "create" APIs, on-site instalment messaging on product pages, authorize-then-capture
on shipment, `updateorder` calls after the sale, the Splitit Merchant Hub management API, and saved
cards or recurring charges (known gap 9).

## Capabilities

### New Capabilities

- `splitit-payment-gateway`: Splitit settings, starting a payment with a payment link, the customer
  return, plan confirmation and settlement, failure and cancel handling, webhook handling, and
  admin refunds.

### Modified Capabilities

None. The gateway add-on uses the released core payment contract and changes no core behaviour.

## Impact

- New folder `payments/kirki-ecommerce-splitit/` (plugin file, `composer.json`, `CHANGELOG.md`,
  `assets/logo.svg`, `src/*`).
- New tests in `tests/Unit/Payment/` and one case in `tests/Integration/ConcurrencySafetyTest.php`.
- New `docs/splitit.md`, Bruno files under `docs/ecommerce/online-payments/`, and edits to the
  `payment-gateway` skill files.
- No change to core PHP, the database, REST routes, or the React app. No new Composer dependency.
- Backward compatibility: no released surface changes. The add-on only registers through the existing
  `kirki_ecommerce_payment_providers` filter.
