# Amazon Pay Payments

The `kirki-ecommerce-amazon-pay` plugin takes payments through the Amazon Pay API v2 hosted checkout. The
shopper pays on the Amazon Pay page with the payment method in their Amazon account, and then
returns to the store. The store marks an order paid only when Amazon Pay reports a captured charge,
and the amount, the currency, the order reference, and a private attempt token match the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Notifications (IPN)](#6-notifications-ipn)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Amazon Pay plugin](#8-where-this-differs-from-the-official-amazon-pay-plugin)

---

## 1. Quick start

1. Make a sandbox account in Seller Central for your region.
2. In **Integration Central**, make sandbox API keys. Save the private key `.pem` file that you
   download. Note the Merchant ID, the Store ID, and the Public Key ID.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open Amazon Pay in **Settings → Payments**. Select the Region, and enter the Merchant ID, the
   Store ID, the Public Key ID, and the Private Key. Keep **Sandbox Mode** on.
5. Make a test order. Pay with a sandbox buyer account. Use a [test card](#sandbox-test-data).
6. When the test passes, go live:
   1. Enter your live Public Key ID and live private key.
   2. Turn **Sandbox Mode** off.
   3. In Integration Central, add your store domain to the allowed JavaScript origins.

An IPN setting is optional. See [section 6](#6-notifications-ipn).

---

## 2. Settings

| Setting | Description |
|---|---|
| Region | The region of your Amazon Pay merchant account: United States, United Kingdom, Europe, or Japan. It sets the API host and the accepted currencies. If it has no saved value, the store uses the United States. |
| Merchant ID | The ID of your merchant account. Find it in Seller Central, in Integration Central. |
| Store ID | The ID of your Amazon Pay store. The value starts with `amzn1.application-oa2-client.`. |
| Public Key ID | The ID of your API key. A key that starts with `SANDBOX-` works only with **Sandbox Mode** on. A key that starts with `LIVE-` works only with **Sandbox Mode** off. The store refuses to save a key that does not match. |
| Private Key | The content of the `.pem` file from the API key. See the notes below. |
| Sandbox Mode | On: the sandbox environment. Off: the live environment. If it has no saved value, the store uses the sandbox. |

**Sandbox and live.** A Public Key ID with a `SANDBOX-` or `LIVE-` prefix sets the environment itself.
A Public Key ID with no prefix follows **Sandbox Mode**.

**Private key.** Paste all of the `.pem` file, with the `BEGIN` and `END` lines. The settings field
has one line, and it can remove the line breaks. The store finds the `BEGIN` and `END` lines, and it
rebuilds the key with 64-character lines. The store refuses to save a key that is not an RSA private
key. The field hides the saved value.

**Region.** The region sets the API host and the accepted currencies. See
[section 3](#3-requirements-and-limits).

### Sandbox test data

Use this data only with **Sandbox Mode** on.

Each sandbox buyer account comes with test payment methods. The last four digits of the card give
the result of the payment:

| Card ending | Result |
|---|---|
| 1111, 0005, 4444, 9424, 0000 | Success |
| 3064 | The buyer cancels (`BuyerCanceled`) |
| 3434 | Declined |

The store uses `AuthorizeWithCapture`, so the cards for a pending authorization (ending 0701 and
4354) do not apply.

---

## 3. Requirements and limits

- **Regions and hosts.**

  | Region | API host | Script host | Ledger currency |
  |---|---|---|---|
  | United States | `pay-api.amazon.com` | `static-na.payments-amazon.com` | USD |
  | United Kingdom | `pay-api.amazon.eu` | `static-eu.payments-amazon.com` | GBP |
  | Europe | `pay-api.amazon.eu` | `static-eu.payments-amazon.com` | EUR |
  | Japan | `pay-api.amazon.jp` | `static-fe.payments-amazon.com` | JPY |

  The checkout page loads `checkout.js` from the script host. Your server must reach the API host on
  port 443.
- **Currency.**
  - United States: USD only.
  - Japan: JPY only.
  - United Kingdom and Europe: AUD, GBP, DKK, EUR, HKD, JPY, NZD, NOK, ZAR, SEK, CHF, and USD.

  Checkout shows Amazon Pay only for these currencies. A currency that is not the ledger currency
  works only with Visa and Mastercard. Amazon Pay can also require that you enable it on your
  account. If Amazon Pay rejects a currency, the shopper sees its reason, and the order exists but
  is not paid.
- **Amount.** The store sends the amount at the scale of the order currency. JPY has no decimals.
  Amazon Pay documents a maximum of 150,000 for USD, GBP, and EUR, and 10,000,000 for JPY. The store
  does not check the maximum. It shows the reason from Amazon Pay.
- **No shipping address.** The store uses `PayOnly`. Amazon Pay does not collect or show a shipping
  address. The store collects the address in its own checkout. The request asks Amazon Pay for the
  shopper name and email.
- **Checkout language.** The checkout uses the WordPress site language when the region supports it.
  Other sites get the default language of the region: `en_US` (United States), `en_GB` (United
  Kingdom and Europe), or `ja_JP` (Japan). The United Kingdom and Europe also accept `de_DE`,
  `fr_FR`, `it_IT`, and `es_ES`.
- **Store name.** The store sends the site title to Amazon Pay. The store removes quotes,
  backslashes, and control characters, and it cuts the name to 50 characters.
- **HTTPS and JavaScript origins.** Live checkout needs your store domain in the allowed JavaScript
  origins in Integration Central. Use HTTPS on a live store.
- **Queue.** The scheduled checks use the WordPress queue. If the queue does not run, the checks do
  not run. See [section 7](#7-troubleshooting).

---

## 4. Payment flow

1. The shopper places the order. The store makes a private attempt token, and it stores the token,
   the amount, and the currency on the order. The store signs a checkout request with your private
   key.
2. The checkout page loads the Amazon Pay script. The script opens the Amazon Pay checkout. The
   store starts it with `amazon.Pay.initCheckout` and does not show a button.
3. The shopper pays on the Amazon Pay page.
4. Amazon Pay returns the shopper to the store. The return carries a checkout session ID.
5. The store reads the checkout session from Amazon Pay, and it requires these results:
   - The order reference in the session is the order in the return.
   - The attempt token in the session is the token on the order.
   - The session amount and currency equal the order total and currency.
6. The store completes the checkout session. Amazon Pay answers with a charge ID.
7. The store reads the charge. The charge must have the state `Captured`, and its amount and
   currency must equal the order.
8. The store applies the result once, under an order lock.

No value from the return decides the order state. If the session is already complete, the store
skips step 6 and reads the charge from the session.

| Result | Order | Customer page |
|---|---|---|
| Captured and matches | Paid | Success |
| Captured, and Amazon Pay flags it `StopShipmentAtypicalAuth` | Paid and on hold, warning log entry | Success |
| Captured, but the amount or currency differs | On hold, not paid, critical log entry. Refund it in Seller Central. | Success |
| Session amount or currency differs | Not completed. On hold, not paid, critical log entry. | Failed |
| Order was already paid | No change. A critical log entry tells you about a second charge. | Success |
| Order is cancelled and the charge is captured | No change, critical log entry. Refund it in Seller Central. | Failed |
| Amazon Pay refuses to complete the session for another reason | No change, warning log entry | Failed |
| No clear result | No change, critical log entry, scheduled checks | Success |

A return with no valid session ID, or with a session that is not for the order, goes to the home page
and writes a warning log entry. The order does not change.

### Failed and cancelled payments

A payment fails only when Amazon Pay says so. The store never fails a payment from the return link
alone.

| What Amazon Pay reports | Order | Customer page |
|---|---|---|
| Session cancelled with `Declined` or `AmazonCanceled` | Payment failed | Failed |
| Charge `Declined` or `Canceled` | Payment failed | Failed |
| Session cancelled with `BuyerCanceled` or `Expired` | No change | Failed |
| The shopper uses the cancel link | No change | Failed |

An order that is already paid does not change. The cancel link then shows the success page.

The Failed page offers "Try Again", which makes a new order.

### Payments on hold

The store puts an order on hold when the amounts differ. It does not mark the order paid.

- **Session amount differs.** The store does not complete the session, so Amazon Pay takes no
  money. The order stays unpaid and on hold.
- **Captured amount differs.** Amazon Pay already took the money. The order goes on hold and stays
  unpaid. Refund the charge in Seller Central. The order has no charge ID, so the order screen
  cannot refund it.
- **`StopShipmentAtypicalAuth`.** Amazon Pay captured the money, but it flags the charge as atypical.
  The order is paid and on hold. Do not ship before you check the charge in Seller Central. Then
  use the normal order actions to resume fulfillment or to cancel and refund.

### Unclear results

If Amazon Pay gives no clear result, the order does not change, and the shopper sees the Success
page. The store schedules checks. The money may have moved, and the Failed page offers a new
payment.

An unclear result is a timeout, an HTTP status 408, 429, or 5xx, a reply that is not JSON, a charge
that is not captured yet, or a session that is still open after a refusal.

The checks run 5 minutes, 15 minutes, 1 hour, 6 hours, and 24 hours after the first unclear
result. A check stops when the order is paid or failed, when the session is not for the order, or
when Amazon Pay gives a final result. After the last check, the order stays as it is, and a warning
log entry tells you to look in Seller Central.

The checks use the store queue. If the queue does not run, the checks do not run.

### Lost return

If the shopper never returns to the store, the store does not complete the session. Amazon Pay takes
no money and cancels the session after 24 hours. The order stays unpaid. The store has no way to
learn about the session, because it needs the session ID from the return.

---

## 5. Refunds

A refund from the order screen goes to Amazon Pay. Amazon Pay always processes refunds later, so the
flow has two steps.

1. The store sends the refund with the charge ID of the order. The amount is in the order currency.
   The refund row stores the Amazon Pay refund ID and stays **pending**.
2. A scheduled check reads the refund 1 hour, 6 hours, 24 hours, 72 hours, and 168 hours after the
   refund. `Refunded` marks the row **completed**. `Declined` marks it **failed** and writes a
   warning log entry. After the last check, the row stays pending, and a warning log entry tells
   you to look in Seller Central.

A refund notification also runs the check at once. See [section 6](#6-notifications-ipn).

| Amazon Pay answer | Result |
|---|---|
| `RefundInitiated` or `Refunded` | Pending row, scheduled checks |
| `Declined` | The refund becomes **failed**, with the reason code in the timeline. |
| A refusal, for example `TransactionAmountExceeded`, `TransactionCountExceeded`, or `InvalidChargeStatus` | The refund becomes **failed**, with the Amazon Pay reason in the timeline. |
| No clear result | The refund becomes **failed**. The timeline says to try again in the same hour. |

**Limits.** Amazon Pay allows up to 10 refunds for each charge. The total of the refunds cannot be
more than the captured amount. The store does not check these limits. It shows the reason from
Amazon Pay.

**Repeat refunds.** Each refund request has an idempotency key. The store builds it from the order,
the number of earlier refunds on the order that are not failed, the refund amount, and the current hour in UTC. These
rules follow:

- A repeat of the same refund (same amount, same refund count) in the same UTC hour gets the first
  answer from Amazon Pay. It never refunds twice.
- A refund that Amazon Pay refused can be tried again in the next UTC hour. It can be tried again
  at once with another amount.
- After a refund with no clear result, try again in the same hour. After that hour, look in Seller
  Central first. The refund can exist there, and a new key can refund a second time.

**Currency.** The store refunds in the order currency.

---

## 6. Notifications (IPN)

An IPN is optional, but it is recommended. Without it, the scheduled checks still complete refunds.
An IPN makes the refund check faster, and it is the only way to record a refund that you make in
Seller Central.

1. In Seller Central, open **Settings → Integration Settings → Instant Notifications**.
2. Set the **Merchant URL** to the webhook URL of the gateway. Open Amazon Pay in
   **Settings → Payments** to see it. It has this form:

   ```
   https://your-store.example/wp-json/kirki/ecommerce/v1/payment/webhook/amazon-pay
   ```

   On a site with Plain permalinks, the URL has this form instead:

   ```
   https://your-store.example/?rest_route=/kirki/ecommerce/v1/payment/webhook/amazon-pay
   ```
3. Set the URL for sandbox and for live separately. Seller Central keeps two settings.

Amazon Pay sends notifications through AWS SNS. The store verifies each message:

- The `SignatureVersion` is `1` or `2`, and the signature is valid.
- The certificate URL uses HTTPS, has no port, ends in `.pem`, and has a host of the form
  `sns.<region>.amazonaws.com`.
- The store loads the certificate and keeps it for 24 hours.

A message that fails these checks gets an HTTP 400 answer and a warning log entry. The order and
the refunds do not change.

The store handles a verified message by its type:

| Notification | Store action |
|---|---|
| Refund | The store reads the refund from Amazon Pay, finds the order by its charge ID, and applies the refund state to the refund row. A completed refund that the store does not have, for example one made in Seller Central, is recorded as a new refund. If Amazon Pay gives no clear result, the store answers with an error, and Amazon Pay sends the notification again. |
| Chargeback | A warning log entry. Check it in Seller Central. The order does not change. |
| Charge, charge permission | No action. |
| Subscription and unsubscribe confirmation | Logged. No action. The store does not visit the confirmation URL. |

The store never marks an order paid from a notification.

---

## 7. Troubleshooting

| Symptom | Check |
|---|---|
| "Amazon Pay credentials are missing." | The Merchant ID, Store ID, Public Key ID, and Private Key are all saved. |
| "The private key is not a valid RSA private key." | Paste all of the `.pem` file, with the `BEGIN` and `END` lines. The key must be an RSA key. |
| "This Public Key ID is for another environment." | Turn **Sandbox Mode** on for a `SANDBOX-` key. Turn it off for a `LIVE-` key. |
| `InvalidRequestSignature` | The private key does not belong to the Public Key ID, the Public Key ID is wrong, or the Region is wrong. Check all three, and check **Sandbox Mode**. |
| "Amazon Pay is not available in XXX. Accepts: …" | The currency is not in the list for your Region. See [section 3](#3-requirements-and-limits). Change the Region or the store currency. |
| An error about a currency that is not the ledger currency | Enable multi-currency payments on your Amazon Pay account. The shopper must pay with Visa or Mastercard. |
| The Amazon Pay checkout does not open | On live, add your store domain to the allowed JavaScript origins. Check that the browser does not block the script from the `static-na`, `static-eu`, or `static-fe` host. See also [section 8](#8-where-this-differs-from-the-official-amazon-pay-plugin). |
| Paid at Amazon Pay, unpaid in the store | Wait for the scheduled checks. Check that the queue runs. A lost return leaves the order unpaid. See [section 4](#lost-return). |
| Order is on hold and unpaid | The amount or currency differs from the order. See the critical log entry. |
| Order is paid and on hold | Amazon Pay flagged the charge as atypical. See [Payments on hold](#payments-on-hold). |
| "no valid signature" in the log | The message did not come from Amazon Pay, or the certificate cannot load. This has no effect on the order. |
| Refund error | Read the reason from Amazon Pay in the message. Check the refund limits in [section 5](#5-refunds). |
| Refund stays pending | Wait for the checks, or set up an IPN. Then check the refund in Seller Central. |

**Logs.** The plugin writes its log entries through the framework `Log`. The log is the
`framework.log` file in a protected folder under the WordPress uploads folder. The log never holds
a key, a signature, or an authorization header.

**Queue.** Scheduled payment checks and refund checks run on the store queue. If the queue does not
run, no check runs, and a later check does not make up for it.

---

## 8. Where this differs from the official Amazon Pay plugin

This list compares with the official Amazon Pay plugin for WooCommerce.

- **No express button.** There is no Amazon Pay button on the cart page, the product page, or the
  mini cart. The shopper starts Amazon Pay at checkout only.
- **No Sign in with Amazon.** The shopper does not sign in to your store with an Amazon account.
- **`PayOnly` only.** Amazon Pay does not give the shipping address of the shopper. There are no
  payment protection claims for physical goods.
- **No authorize-only and no manual capture.** The store always uses `AuthorizeWithCapture`.
- **No subscriptions and no recurring payments.**
- **No chargeback handling.** A chargeback writes a warning log entry only.
- **No admin action** to capture, cancel, or close a charge. Use Seller Central.
- **No Alexa delivery notifications.**
- **A lost return leaves an unpaid order.** See [Lost return](#lost-return).
- **No button click.** The store starts the Amazon checkout with `amazon.Pay.initCheckout` right
  after the shopper selects "Place order". If Amazon requires a button click, the plan is to show
  the official Amazon Pay button instead. Amazon can ask for the official button on the cart and
  checkout pages when it reviews your account for go-live.
- **Points that the Amazon Pay docs do not confirm.** The plugin follows the docs, and it assumes
  these items:
  - The return link carries the session ID in the `amazonCheckoutSessionId` argument.
  - A JPY amount has no decimals, for example `1000`.
  - Complete Checkout Session needs no idempotency key. The store can safely repeat it, because the
    session state decides the result.
