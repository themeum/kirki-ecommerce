# Clearpay Payments

The `kirki-ecommerce-clearpay` plugin takes Clearpay payments in the United Kingdom, in GBP. Clearpay
is the United Kingdom name of Afterpay, and it uses the same Online API v2. The shopper approves a
plan of four payments on the Clearpay page, and then returns to the store. The store marks an order
paid only when Clearpay reports an approved payment for the checkout token that the order stores,
with the order amount and currency.

Stores in Australia, New Zealand, Canada and the United States use the separate Afterpay plugin. See
[Afterpay and Cash App Afterpay Payments](afterpay.md). A store can activate both plugins. Each
plugin keeps its own settings and orders.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Troubleshooting](#6-troubleshooting)
- [7. Where this differs from the official Clearpay plugin](#7-where-this-differs-from-the-official-clearpay-plugin)

---

## 1. Quick start

1. Apply for a Clearpay merchant account. Clearpay checks if your business and your goods are
   eligible. See [section 3](#3-requirements-and-limits).
2. Ask your Clearpay account manager for **sandbox** credentials: a Merchant ID and a Secret Key.
   The developer portal does not give them.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open Clearpay in **Settings → Payments**. Enter the Merchant ID and the Secret Key. Keep
   **Sandbox Mode** on. The store checks the credentials with Clearpay when you save.
5. Make a test order in GBP. Use the [sandbox test data](#sandbox-test-data).
6. When your tests pass, ask your Clearpay delivery manager for certification. Clearpay gives live
   credentials only after certification. Then:
   1. Enter the live Merchant ID and Secret Key.
   2. Turn **Sandbox Mode** off.

---

## 2. Settings

| Setting | Description |
|---|---|
| Merchant ID | The ID of your merchant account. Your account manager gives it to you. |
| Secret Key | The secret of your merchant account. The field hides the saved value. The store keeps every character of the key. |
| Sandbox Mode | On: the sandbox host. Off: the live host. If it has no saved value, the store uses the sandbox. Sandbox and live credentials are different. |

There is no Region setting. The plugin accepts only GBP, and shoppers see the name "Clearpay".

**Credential check.** When you save new credentials or a new Sandbox Mode value, the store asks
Clearpay for your merchant configuration:

| Clearpay answer | Result |
|---|---|
| The credentials work, and the account currency is GBP | The settings are saved. The store keeps your amount limits for a day. |
| HTTP 401 | The settings are not saved. The Secret Key field shows "Clearpay did not accept the Merchant ID and Secret Key for Sandbox (or Live)." |
| The account uses another currency | The settings are not saved. The Merchant ID field names the account currency and tells you to use the Afterpay plugin. |
| No clear answer, or another error | The settings are saved, and a warning log entry tells you that the store could not check them. |

### Sandbox test data

Use this data only with **Sandbox Mode** on. No real money moves.

- Make a new test shopper in the sandbox checkout. Each test shopper needs a new email address and
  a new phone number.
- The SMS code is always `111111`.
- Use a test card, for example Visa `4111 1111 1111 1111` or Mastercard `5215 0977 9282 6659`, with
  an expiry date in the future.
- The CVV sets the result: `000` approves the payment, and `051` declines it.

---

## 3. Requirements and limits

- **Currency.** GBP only. Checkout shows the gateway only when the order currency is GBP.
- **Hosts.** The store calls `global-api-sandbox.afterpay.com` in sandbox mode and
  `global-api.afterpay.com` in live mode. Most Clearpay pages name these global hosts. Your server
  must reach the host on port 443.
- **Amount limits.** Clearpay sets a minimum and a maximum order total for each merchant. The store
  reads them from Clearpay, and keeps them for a day (five minutes after an error). An order outside
  the limits does not start a checkout, and the store writes the reason to the log. When the store
  cannot read the limits, Clearpay decides when it creates the checkout.
- **Amounts.** Clearpay takes amounts with two decimals.
- **Order data.** The store sends the shopper email (required), name, and phone, the billing and
  shipping address when it is complete, up to 100 items with their unit price, and the shipping
  amount. An address with no name, line 1, city, county, postcode, or country is not sent.
- **Merchant rules.** Clearpay applies the
  [Afterpay Group Global Merchant Scheme Rules](https://www.clearpay.co.uk/en-GB/for-retailers/merchant-scheme-rules).
  Read them before you apply. Some examples:
  - Some goods need written approval, for example donations, gift cards, pre-orders,
    subscriptions, and high-risk digital goods.
  - Online goods must arrive within the delivery time that you show at checkout, and in at most
    14 days.
  - Sales are business-to-consumer only, unless Clearpay agrees otherwise.
- **Queue.** The scheduled checks use the store queue. If the queue does not run, the checks do not
  run.

---

## 4. Payment flow

1. The shopper places the order. The store checks the gateway, the currency, the credentials, and
   the amount limits.
2. The store asks Clearpay to create a checkout. Clearpay returns a checkout token and a checkout
   page URL. The store keeps the token, the amount, the currency, and the start time on the order.
3. The store sends the shopper to the Clearpay page. The shopper signs in or signs up, and approves
   the plan.
4. Clearpay sends the shopper back to the store with the token. The store finds the order and
   checks that the token is the token that the order keeps. A return with another token makes no
   Clearpay call and changes nothing.
5. The store asks Clearpay to capture the payment (Immediate Payment Flow). Clearpay takes the first
   payment from the shopper.
6. When Clearpay answers `APPROVED`, the store locks the order and checks the token, the amount,
   and the currency again. Then it keeps the Clearpay order ID as the transaction ID, and marks the
   order paid. The shopper sees the Success page.

The `status` value in the return link is never proof of payment. Only the answer from Clearpay
changes the order.

### Failed and cancelled payments

| Event | Result |
|---|---|
| The shopper cancels on the Clearpay page | The order does not change. The shopper sees the Failed page. |
| Clearpay answers `DECLINED` | The payment is marked failed. The shopper sees the Failed page. |
| The token is invalid or expired, and Clearpay has no payment for it | The payment is marked failed. |
| The token is invalid, but Clearpay has a payment for it (a repeat capture) | The store uses that payment. |
| The shopper did not confirm the plan (`invalid_order_transaction_status`) | The order does not change. The shopper sees the Failed page. |
| The order was cancelled in the store before the capture | The order stays cancelled. A critical log entry tells you to refund the payment in the Clearpay Business Hub. |

### Payments on hold

When Clearpay approves a payment whose amount or currency is not the order total, or whose token is
not the token that the order keeps, the store does not mark the order paid. It puts the order on
hold and writes a critical log entry with the expected and received values. The shopper sees the
Success page, because the money moved. Check the payment in the Clearpay Business Hub.

### Unclear results

If Clearpay gives no clear answer to the capture, the store reads the payment with the token. When
that read also gives no clear answer, the order does not change, the shopper sees the Success page,
and the store schedules checks.

An unclear answer is a timeout, a connection error, an HTTP status 408, 409, 429, or 5xx, a reply
that is not JSON, or an approved payment with no order ID.

The checks run 5 minutes, 15 minutes, 1 hour, 6 hours, and 24 hours after the first unclear
result. Each check reads the payment with the token. When Clearpay has no payment for the token, the
check sends the capture again, but only in the 180 minutes after the checkout started. Clearpay
makes the capture idempotent on the token, so a repeat never takes money twice. After the capture
window, or after the last check, the order stays as it is, and a warning log entry tells you to look
in the Clearpay Business Hub.

### Lost return

If the shopper never returns to the store, the store does not capture the payment. Clearpay takes no
money without the capture. The order stays unpaid. Clearpay sends no webhooks, so the store cannot
learn about the checkout later.

---

## 5. Refunds

A refund from the order screen goes to Clearpay. Clearpay supports full and partial refunds, up to
the captured amount.

1. The store sends the refund with the Clearpay order ID. The amount is in GBP.
2. When Clearpay accepts it, the refund row stores the Clearpay refund ID and stays **pending**.
3. A scheduled check reads the payment 1 minute, 1 hour, 6 hours, and 24 hours after the refund.
   When the payment lists the refund, the check marks the row **completed**. After the last check,
   the row stays pending, and a warning log entry tells you to look in the Clearpay Business Hub.

| Clearpay answer | Result |
|---|---|
| HTTP 201 with a refund ID | Pending row, scheduled checks |
| A refusal, for example `invalid_amount` (more than the amount available) or `precondition_failed` | The refund becomes **failed**, with the Clearpay message in the timeline. |
| No clear answer, and the payment lists a refund with the same request ID | Pending row, scheduled checks |
| No clear answer, and the payment does not list the refund | The refund becomes **failed**. The timeline says to try again in the same hour. |

**Repeat refunds.** Each refund has a request ID. The store builds it from the order, the number of
earlier refunds on the order that are not failed, the refund amount, and the current hour in UTC. These rules follow:

- A repeat of the same refund (same amount, same refund count) in the same UTC hour gets the first
  answer from Clearpay. It never refunds twice.
- A refund that Clearpay refused can be tried again in the next UTC hour. It can be tried again at
  once with another amount.
- After a refund with no clear result, try again in the same hour. After that hour, look in the
  Clearpay Business Hub first. The refund can exist there, and a new request ID can refund a second
  time.

A refund that you cancel in the store can still be paid by Clearpay. The checks then mark it completed. A
refund that you make in the Clearpay Business Hub does not show in the store: Clearpay has no webhook.

**Time limit.** The scheme rules give Clearpay no liability for returns that you process more than
120 days after the approval. Refund early.

---

## 6. Troubleshooting

| Symptom | Check |
|---|---|
| "Clearpay credentials are missing." | The Merchant ID and the Secret Key are both saved. |
| "Clearpay did not accept the Merchant ID and Secret Key for …" | Use sandbox credentials with **Sandbox Mode** on, and live credentials with it off. Check both values with your account manager. |
| "This account uses XXX. Clearpay accepts only GBP accounts." | The account is not a United Kingdom account. Use the [Afterpay plugin](afterpay.md) for it. |
| "Clearpay is not available in XXX. Accepts: GBP" | The store currency is not GBP. |
| "Clearpay accepts orders from … to …" in the log | The order total is outside your merchant limits. Clearpay sets them. |
| `unsupported_payment_type` in the log | The order total is outside the limits. The store could not read the limits before the checkout. |
| `invalid_object` in the log | Clearpay refused a field. Check that the order has an email address and a complete address. |
| Paid at Clearpay, unpaid in the store | Wait for the scheduled checks. Check that the queue runs. A lost return leaves the order unpaid. See [Lost return](#lost-return). |
| Order is on hold and unpaid | The amount, currency, or token differs from the order. See the critical log entry. |
| Refund error | Read the Clearpay message. A refund cannot be more than the amount available. |
| Refund stays pending | Wait for the checks. Then check the refund in the Clearpay Business Hub. |

**Logs.** The plugin writes its log entries through the framework `Log`. The log is the
`framework.log` file in a protected folder under the WordPress uploads folder. The log never holds
the Secret Key or an authorization header.

---

## 7. Where this differs from the official Clearpay plugin

This list compares with the official Clearpay Gateway for WooCommerce.

- **Clearpay only.** The official plugin also covers Afterpay regions. Here, Afterpay is a separate
  plugin. See [Afterpay and Cash App Afterpay Payments](afterpay.md).
- **No on-site messaging.** The store does not show the Clearpay instalment message on the product,
  cart, or checkout pages. Clearpay can ask for it during certification.
- **No Express Checkout.** The shopper starts Clearpay at checkout only, and gives the shipping
  address in the store.
- **No deferred capture.** The store captures at once (Immediate Payment Flow). There is no
  authorize-now, capture-on-shipment option, because the store has no capture step.
- **The gateway is not hidden by cart total.** Checkout shows Clearpay for an order outside your
  amount limits. The order then does not start a checkout, and the shopper sees the store message for
  an unpaid order.
- **No Cross Border Trade.** The store sends orders only in GBP.
- **No disputes.** Handle disputes in the Clearpay Business Hub.
- **No reversal call.** The store does not call the Clearpay reversal endpoint. An unclear capture is
  resolved by reading the payment.
- **A lost return leaves an unpaid order.** See [Lost return](#lost-return).
- **Points that the Clearpay docs do not confirm.** The plugin follows the docs, and it assumes these
  items until a sandbox test confirms them:
  - The Clearpay sandbox uses the global host. One Clearpay page names
    `api.sandbox.clearpay.co.uk` instead.
  - The sandbox test data above is the Afterpay test data. A UK sandbox test confirms it for
    Clearpay.
  - Clearpay accepts items and a shipping amount that do not add up to the order total (for example
    with a discount).
  - The payment lists its refunds with their `refundId` and `requestId`.
