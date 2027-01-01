# Braintree Payments

The `kirki-ecommerce-braintree` plugin takes payments through the Braintree GraphQL API and the Braintree
JavaScript SDK. After the shopper places the order, a payment dialog shows each Braintree payment
method that your Braintree account has turned on and that works for the shopper: cards, PayPal,
Pay Later, Venmo, Apple Pay, Google Pay, local bank methods, and ACH bank debit. The store marks an
order paid only when Braintree reports a captured (or, for ACH, settled) transaction whose order
reference, amount and currency match the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Webhooks](#5-webhooks)
- [6. Refunds](#6-refunds)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Braintree plugin](#8-where-this-differs-from-the-official-braintree-plugin)

---

## 1. Quick start

1. Make a Braintree sandbox account at `https://www.braintreepayments.com/sandbox`.
2. In the Braintree Control Panel, open **Settings → API → API Keys**. Note the public key and the
   private key.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open Braintree in **Settings → Payments**. Enter the Public Key and the Private Key. Keep
   **Sandbox Mode** on.
5. Make a test order. Pay with a [test card](#sandbox-test-data).
6. Turn on the other payment methods that you want in the Braintree Control Panel. See
   [Payment methods](#payment-methods). The dialog shows a method as soon as Braintree has it on.
7. If you use local bank methods or ACH, add the webhook URL in the Control Panel. See
   [section 5](#5-webhooks).
8. When the tests pass, go live:
   1. Enter your live public key and private key.
   2. Turn **Sandbox Mode** off.
   3. Set up the webhook URL again in the live Control Panel.
   4. For Google Pay, enter your Google merchant ID. For Apple Pay, register your domain.

---

## 2. Settings

| Setting | Description |
|---|---|
| Public Key | Your Braintree API public key. Control Panel: **Settings → API → API Keys**. |
| Private Key | The private key of the same API key. It signs the API requests and verifies the webhooks. The field hides the saved value. |
| Google Merchant ID | Optional. Google Pay needs it only when **Sandbox Mode** is off. Get it from the Google Pay & Wallet Console. Without it, the dialog does not show Google Pay on a live store. |
| Sandbox Mode | On: the Braintree sandbox. Off: the live environment. If it has no saved value, the store uses the sandbox. |

The store does not need the Braintree Merchant ID or a merchant account ID. It reads your merchant
accounts from Braintree and uses the account of the order currency. See
[section 3](#3-requirements-and-limits).

There is no setting per payment method. To hide a method, turn it off in the Braintree Control Panel.

### Payment methods

| Method | What you do in Braintree | Who sees it |
|---|---|---|
| Cards | Nothing. 3D Secure runs when your merchant account has it on. | Everyone |
| PayPal and Pay Later | Link a PayPal business account: **Settings → Processing → PayPal**. Pay Later offers depend on your country. | Shoppers whose browser and country PayPal supports |
| Venmo | Turn on Venmo in **Settings → Processing**, and make a Venmo profile. Braintree reviews it. US merchants only. | US dollar orders, in browsers that Venmo supports |
| Apple Pay | Turn on Apple Pay, register your store domain in the Control Panel, and put Braintree's domain association file on your web server at `/.well-known/apple-developer-merchantid-domain-association` (live only). | Safari users with a card in Apple Wallet |
| Google Pay | Turn on Google Pay. For live payments, get a Google merchant ID and enter it in the settings. | Browsers where Google Pay is ready |
| Local bank methods | Link a PayPal business account. Braintree can ask you to request each method. | Orders in the currency of the method, from its country (see [section 3](#3-requirements-and-limits)) |
| ACH Direct Debit | Ask Braintree to turn on ACH. US merchants only. | US dollar orders |

### Sandbox test data

Use this data only with **Sandbox Mode** on.

| Card number | Result |
|---|---|
| `4111 1111 1111 1111` | Success |
| `4000 1111 1111 1115` | Processor declined |

The order amount also decides the sandbox result: 0.01 to 1999.99 succeeds, 2000.00 to 2999.99 is
declined by the processor, and 3000.00 to 3000.99 fails.

3D Secure test cards (expiry month 01, year three years from now):

| Card number | Result |
|---|---|
| `4000 0000 0000 2701` | Success without a challenge |
| `4000 0000 0000 2503` | Success after a challenge |
| `4000 0000 0000 2370` | The challenge fails |
| `4000 0000 0000 2990` | 3D Secure is not available for the card |

---

## 3. Requirements and limits

- **One currency per merchant account.** Braintree charges in the currency of the merchant account.
  The store reads your active merchant accounts and offers Braintree only for their currencies. Add
  a merchant account in the Control Panel for each currency that you sell in. When an account has
  the currency and is your default account, the store uses it; otherwise it uses the first active
  account in that currency.
- **Currency list cache.** The store keeps the list for 12 hours, so a new merchant account can take
  that long to show. If the lookup fails, the store allows Braintree and tries again after
  5 minutes.
- **Amount.** The store sends the amount at the scale of the order currency. JPY and other
  zero-decimal currencies have no decimals. Braintree does not support KWD or BHD.
- **Local bank methods.**

  | Method | Country | Currency | Lowest amount |
  |---|---|---|---|
  | iDEAL | Netherlands | EUR | none |
  | Bancontact | Belgium | EUR | 1.00 |
  | BLIK | Poland | PLN | 1.00 |
  | EPS | Austria | EUR | 1.00 |
  | Przelewy24 | Poland | EUR, PLN | none |
  | MyBank | Italy | EUR | none |
  | GrabPay | Singapore | SGD | 1.00 |

  The dialog offers a method when the order currency is in its row and the billing country (or the
  shipping country, when the order has no billing address) is its country. Your Braintree account
  must also have the method.
- **ACH.** US dollars only, a US merchant account, and a bank account that Braintree can verify at
  once with a network check.
- **Venmo.** US dollars only.
- **Scripts on the checkout page.** The dialog loads the Braintree scripts from
  `js.braintreegateway.com` (a fixed version). PayPal loads its
  own script from `www.paypal.com`, and Google Pay from `pay.google.com`. A content security policy
  on your site must allow these hosts.
- **HTTPS.** Use HTTPS on a live store. Apple Pay and Google Pay need it.
- **Queue.** The scheduled checks use the WordPress queue. If the queue does not run, the checks do
  not run. See [section 7](#7-troubleshooting).

---

## 4. Payment flow

1. The shopper places the order. The store makes a private payment attempt and stores it, the
   amount, the currency and the merchant account on the order. The store gets a client token for
   that merchant account from Braintree.
2. The checkout page shows the payment dialog with the order total and each method that can work.
3. The shopper pays in the dialog:
   - **Card.** The shopper types the card in Braintree fields. With 3D Secure on, the bank can ask
     the shopper to confirm the payment.
   - **PayPal, Pay Later, Venmo, Apple Pay, Google Pay.** The shopper approves the payment in the
     PayPal, Venmo, Apple or Google window.
   - **Local bank method.** The shopper chooses the method, and the bank page opens in a new window.
   - **ACH.** The shopper enters the bank account and agrees to the mandate text above the button.
4. Braintree gives the dialog a one-time payment token. The dialog sends the token to the store. The
   store never sees a card number, a security code, or a bank account number.
5. The store charges the token for the stored amount, with capture, and sends the payment attempt
   as the Braintree order ID. Each payment attempt can be charged once only: a second request is
   refused by Braintree.
6. The store reads the transaction in the answer and applies the result once, under an order lock.

A mistake in the dialog (a wrong card number, a failed 3D Secure check, a closed PayPal or bank
window) shows a message in the dialog. The shopper can try again or choose another method, and the
order does not change. **Cancel payment** goes to the Failed page and leaves the order unpaid.

| Result | Order | Customer page |
|---|---|---|
| Captured and matches | Paid | Success |
| Captured, risk decision `REVIEW` (Braintree fraud tools) | Paid and on hold, warning log entry | Success |
| Captured, but the amount or currency differs | On hold, not paid, critical log entry. Refund it in the Control Panel. | Success |
| Declined (`PROCESSOR_DECLINED`, `GATEWAY_REJECTED`, `FAILED`) | Payment failed. The decline message is stored on the order. | Failed |
| Braintree refuses the request (for example an expired token) | No change, warning log entry | Failed |
| The order total changed after the dialog opened | Not charged. On hold, critical log entry. | Failed |
| Order was already paid | Not charged. | Success |
| No clear result | No change, critical log entry, scheduled checks | Success |

The Failed page offers "Try Again", which makes a new order.

### ACH payments

An ACH debit takes about five business days to settle. The store charges the bank account only
after Braintree verifies it with an instant network check. A bank that does not support the
network check gives a Failed page, and the order stays unpaid; the shopper can order again with
another method.

After the charge, the order stays **unpaid** and the shopper sees the Success page. The order
becomes paid when Braintree reports the transaction settled, through the `transaction_settled`
webhook or a scheduled check. If the bank returns the debit after the order is paid, the order goes
on hold and a critical log entry tells you to check it.

The mandate text is the text of the Braintree ACH guide, with your store name. It is in English,
because Braintree requires the exact text. Check it with your own advisers.

### Local bank methods

Before the bank window opens, the store records the Braintree payment ID on the order. While the
order is unpaid, the order shows this ID as its transaction ID with an `lpm:` prefix. The real
transaction ID replaces it when the order is paid.

- When the shopper completes the payment in the bank window, the dialog sends the token, and the
  store charges it at once.
- When the shopper closes the browser at the bank, the `local_payment_completed` webhook brings the
  token, and the store charges it. The payment attempt allows one charge, so the dialog and the
  webhook never charge twice.
- If the store does not charge within 3 hours, Braintree refunds the shopper and sends
  `local_payment_reversed`. The store then marks the unpaid order as failed.

Without the webhook, a shopper who leaves at the bank gets no order payment, and Braintree refunds
them after 3 hours.

### Unclear results

An unclear result is a timeout, an HTTP status other than 200, a reply that is not JSON, an
`INTERNAL` or `SERVICE_AVAILABILITY` error, or a transaction that is still `AUTHORIZED`. The order
does not change, and the shopper sees the Success page, because the money may have moved.

The store searches Braintree for the payment attempt at once and then on a schedule:

| Method | Checks after the charge |
|---|---|
| Cards, PayPal, Venmo, Apple Pay, Google Pay | 5 minutes, 15 minutes, 1 hour, 6 hours, 24 hours |
| ACH and local bank methods | 1 hour, 6 hours, 1 day, 2 days, 4 days, 7 days |

A check stops when the order is paid or failed. A check that finds no transaction does not fail
the order. After the last check, a warning log entry tells you to look in the Control Panel.

---

## 5. Webhooks

Webhooks are required for local bank methods and ACH. Cards, PayPal, Venmo, Apple Pay and Google
Pay do not need them: Braintree sends no webhooks for these payments, and the charge answer is
final.

1. In the Braintree Control Panel, open **Settings → Webhooks** and select **Create new Webhook**.
2. Set the URL to the webhook URL of the gateway. Open Braintree in **Settings → Payments** to see
   it. It has this form:

   ```
   https://your-store.example/wp-json/kirki/ecommerce/v1/payment/webhook/braintree
   ```

   On a site with Plain permalinks, the URL has this form instead:

   ```
   https://your-store.example/?rest_route=/kirki/ecommerce/v1/payment/webhook/braintree
   ```
3. Select these notifications: **Local Payment Completed**, **Local Payment Funded**, **Local
   Payment Reversed**, **Local Payment Expired**, **Transaction Settled**, and **Transaction
   Settlement Declined**.
4. Use **Check URL** to test it. Set up the sandbox and the live Control Panel separately.

The store verifies the signature of each webhook with your private key. A webhook with a bad
signature gets an HTTP 400 answer and a warning log entry, and changes nothing.

A webhook is only a hint. The store reads the transaction from Braintree before it changes an order:

| Webhook | Store action |
|---|---|
| Local Payment Completed | Charges the token for the order of the payment ID, or reads the transaction if Braintree already made it. |
| Local Payment Funded, Transaction Settled, Transaction Settlement Declined | Reads the transaction of the payment attempt and applies its state. |
| Local Payment Reversed, Local Payment Expired | Reads the payment attempt. With no transaction, the unpaid order is marked failed. |
| Check, and any other kind | No action. |

If Braintree gives no clear answer while the store handles a webhook, the store answers with an
error, and Braintree sends the webhook again (hourly, for up to 24 hours).

---

## 6. Refunds

A refund from the order screen goes to Braintree.

- **Full refund** (the first refund, for the whole order total): the store reverses the
  transaction. Before settlement, Braintree voids it, and no money moves. After settlement,
  Braintree refunds it.
- **Partial refund:** Braintree refunds part of a payment only after it settles, usually within one
  day. Before that, the store shows an error that says to refund the full amount or try again later.
- **ACH:** the order is paid only after the debit settles, so a refund is always possible.

The refund row stores the Braintree refund ID (or the payment ID for a void) and stays **pending**.
A scheduled check reads it 1 hour, 6 hours, 24 hours, 3 days and 7 days after the refund. A refund
that is settling or settled, or a voided payment, marks the row **completed**. A failed refund marks
it **failed** and writes a warning log entry.

| Braintree answer | Result |
|---|---|
| Refund created, or payment voided | Pending row, scheduled checks |
| A refusal | The refund becomes **failed**, with the Braintree message in the timeline. |
| No clear result | The store looks for the refund on the transaction. Found: pending row. Not found: the refund becomes **failed**, and the timeline says to check the Control Panel first. |

**Repeat refunds.** Each refund request has an idempotency key. The store builds it from the order,
the number of earlier refunds that are not failed, the refund amount, and the current hour in UTC. A repeat of the same
refund in the same hour gets the first answer and never refunds twice. A refused refund can be tried
again in the next hour, or at once with another amount.

**Limits.** PayPal and Venmo payments can be refunded for 180 days. The total of the refunds cannot
be more than the payment. The store shows the reason from Braintree.

A refund or a void that you make in the Braintree Control Panel does not change the store order.
Braintree sends no webhook for it.

---

## 7. Troubleshooting

| Symptom | Check |
|---|---|
| "Braintree credentials are missing." | Both keys are saved. |
| "Braintree is not available in XXX. Accepts: …" | Your Braintree account has no active merchant account in that currency. Add one in the Control Panel. The list updates within 12 hours. |
| A `SERVICE_AVAILABILITY` "Request timed out" error on every request | Braintree refuses the default WordPress User-Agent. The add-on sends its own `Kirki eCommerce Braintree/<version>` User-Agent. Check that no filter or plugin replaces it. |
| An `AUTHENTICATION` error in the log | The keys are wrong, or they are for the other environment. Check **Sandbox Mode**. |
| A method is not in the dialog | Turn it on in the Control Panel. Check the currency and country rules in [section 3](#3-requirements-and-limits). Apple Pay shows only in Safari with a card in Wallet. Google Pay on a live store needs the Google merchant ID. The browser console shows why a method did not load. |
| "The payment form could not load." | The browser could not load the Braintree scripts. Check that no ad blocker or content security policy blocks `js.braintreegateway.com`. |
| Apple Pay fails on a live store | Register the domain in the Control Panel, and check that the domain association file loads at `/.well-known/apple-developer-merchantid-domain-association` with no redirect. |
| Paid at the bank, unpaid in the store (local method) | Set up the webhook. Wait for the scheduled checks, and check that the queue runs. |
| ACH order stays unpaid | ACH takes about five business days. Check the `transaction_settled` webhook and the queue. |
| ACH "could not verify the bank account" warning | The bank does not support the instant network check. The shopper must use another method. |
| Order is on hold and unpaid | The amount or currency differs from the order. See the critical log entry. |
| Order is paid and on hold | Braintree fraud tools put the payment under review, or the bank returned an ACH debit. See the log entry. |
| "no valid signature" in the log | The webhook did not come from Braintree, or the private key does not belong to the public key. This has no effect on orders. |
| Partial refund error that says the payment must settle | Wait one day, or refund the full amount. |

**Logs.** The plugin writes its log entries through the framework `Log`. The log never holds a key,
an authorization header, a payment token, or card or bank details.

**Queue.** Scheduled payment checks and refund checks run on the store queue. If the queue does not
run, no check runs.

---

## 8. Where this differs from the official Braintree plugin

This list compares with the official Braintree plugin for WooCommerce.

- **The dialog opens after "Place order".** The official plugin shows the payment fields on the
  checkout page. The core payment flow of Kirki eCommerce starts a payment only after the order
  exists, so a processor decline sends the shopper to the Failed page, and "Try Again" makes a new
  order.
- **No saved cards or vault for shoppers, and no subscriptions or recurring payments.**
- **No authorize-only and no capture on shipment.** Every payment is captured at once.
- **No express buttons** on the cart page or the product page.
- **No setting per method.** Each method follows your Braintree account.
- **Local bank methods:** iDEAL, Bancontact, BLIK, EPS, Przelewy24, MyBank and GrabPay only.
  MB WAY, BANCOMAT Pay, Multibanco, OXXO, Swish, Trustly and Pay Upon Invoice are not offered.
- **No SEPA Direct Debit** (Braintree offers it to pilot merchants only), **no Fastlane**, and none
  of the discontinued methods (Click to Pay, Samsung Pay, Visa Checkout, Masterpass).
- **ACH:** instant network check only. No micro-transfer verification, and an ACH order stays unpaid
  for days until it settles.
- **No Level 2 or Level 3 data, no dynamic descriptors, no Kount custom fields.**
- **No dispute handling** and no `transaction_reviewed` handling. A fraud review result in the
  Control Panel does not change the order.
- **Changes in the Control Panel are not synced.** A refund or a void made there does not change the
  order.
- **Currencies come from your merchant accounts only.**
- **Points that the Braintree docs do not confirm.** The plugin follows the docs, and it assumes
  these items until the sandbox checks confirm them:
  - `chargePaymentMethod` charges every token type except cards and ACH.
  - The idempotency key may have the form of a UUID.
  - A local payment reversed or expired webhook names the payment in a `payment-id` element.
  - 3D Secure applies to Google Pay cards that are not network tokens.
