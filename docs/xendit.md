# Xendit Payments

The `kirki-ecommerce-xendit` plugin takes payments through a Xendit account, with the Xendit
**Payment Sessions API** and the hosted payment page. The store creates a payment session and sends
the shopper to the Xendit page. The shopper pays there with a method that your account offers (card,
e-wallet, bank transfer, QR, and others), and then returns to the store. Card data never touches the
store. The store marks an order paid only when the Xendit API reports the session as `COMPLETED`, and
the session ID, the attempt reference, the amount and the currency match the order.

The plugin does not use the older Xendit Invoice API. Xendit calls it a legacy product.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Webhooks](#6-webhooks)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Xendit plugin](#8-where-this-differs-from-the-official-xendit-plugin)

---

## 1. Quick start

1. Open the Xendit Dashboard and turn on **Test mode**.
2. Go to **Settings → API keys** and create a secret key in test mode.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open Xendit in **Settings → Payments**. Enter the secret key, select the **Account Country**, and
   save.
5. Copy the webhook URL that the Xendit dialog shows. In the Xendit Dashboard, go to **Settings →
   Webhooks** and add the URL for the Payment Session events and for the Refund events
   ([section 6](#6-webhooks)). Xendit has no API for this step.
6. Make a test order in the currency of your account country, and pay on the Xendit page with a test
   payment method from the Xendit test-mode docs.
7. When the test passes, go live: turn off **Test mode** in Xendit, create a live secret key, enter it
   in the store settings, and add the webhook URL again in live mode.

---

## 2. Settings

| Setting | Description |
|---|---|
| Secret Key | The Xendit secret API key, from **Settings → API keys**. The store keeps every character, and the field hides the saved value. The mode of the key (test or live) selects the data. |
| Account Country | The country of your Xendit account: Indonesia, Philippines, Vietnam, Thailand, Singapore or Malaysia. Xendit needs the country, and the store accepts only the currency of that country. |

There is **no Sandbox Mode switch**. Test mode and live mode use the same host
(`https://api.xendit.co`), and the key selects the mode. Use a test-mode key to test, and a live key
to take real payments.

---

## 3. Requirements and limits

- **Host.** The store calls `https://api.xendit.co` on port 443.
- **Public HTTPS site.** The return URLs must be HTTPS. A local site cannot take a payment. In dev
  mode, set `KECOM_WEBHOOK_BASE_URL` to a tunnel URL.
- **Currencies.** One currency, from the Account Country: IDR (Indonesia), PHP (Philippines), VND
  (Vietnam), THB (Thailand), SGD (Singapore), MYR (Malaysia). With no country selected, the store
  declares no currency, and a payment does not start. USD is not supported.
- **Amounts.** The store sends the order total as a decimal number in the scale of the currency (for
  example `10.5` for 10.50 PHP, and `1500` for 1500 VND).
- **Customer.** The store sends the name, the email (cut to 50 characters), and the phone only when it
  is in international form (for example `+639171234567`). Each value comes from the billing address,
  then the shipping address, then the customer. With no name, the store sends no customer.
- **Products.** The store sends no product lines. The Xendit page shows the order number and the total.
- **Time limit.** An unpaid session expires 24 hours after the shopper places the order.
- **Channels.** Which payment methods the shopper sees depends on your Xendit account and country.
- **Webhook delivery.** The store has no scheduled checks. It depends on the return and the webhook.
  Xendit sends a webhook again up to 6 times, from 15 minutes to 12 hours apart, about 24 hours in all.
  If the store is down for longer, the webhook is lost. See [section 6](#6-webhooks).

---

## 4. Payment flow

1. The shopper places the order. The store makes an attempt reference (the order ID and a random
   part), creates a Xendit session with it, and stores the reference, the session ID, the amount and
   the currency on the order.
2. The store sends the shopper to the Xendit payment page.
3. The shopper pays. Xendit sends the shopper back to the store, to the success link when the session
   ends and to the cancel link when the shopper stops. **A return is not proof of payment.** The store
   reads the session from the API.
4. The store checks the session ID, the reference, the amount and the currency. Then, under an order
   lock, it stores the Xendit payment ID as the transaction ID and marks the order paid.

The return and the webhook use the same confirmation. If two arrive at the same time, the order lock
makes sure that the order is paid once.

| Session status | Order | Shopper page |
|---|---|---|
| `COMPLETED` and matches | Paid | Success |
| `COMPLETED`, amount or currency differs, or no payment ID | On hold | Success |
| `ACTIVE`, after the success link | No change | Success |
| `ACTIVE`, after the cancel link | No change | Failed |
| `EXPIRED` | Payment failed | Failed |

### Abandoned checkouts

If the shopper leaves without paying, the session expires after 24 hours and the
`payment_session.expired` webhook marks the payment failed. **The customer gets the normal
"payment failed" email** and can pay again from the order page, which starts a new attempt.

A payment of an older attempt (an earlier Xendit page that the shopper kept open) does not change the
order. Refund it in the Xendit Dashboard if it was paid.

### Payments on hold

The store puts the order on hold and logs a critical entry when a completed session does not match the
order. Check the payment in the Xendit Dashboard. Then take the payment in the order, or refund it in
Xendit.

### Unclear results

When the Xendit API times out or answers with a server error, the order does not change. The shopper
goes to the success page, because the money may have moved. The webhook confirms the payment later,
when Xendit sends it again.

### Lost return

If the shopper closes the browser after the payment, the webhook finds the payment. If the webhook is
lost too, the order stays unpaid although Xendit has the money. Check the Xendit Dashboard, and mark
the order paid by hand. You can also resend the event from the Webhook tab of the dashboard.

---

## 5. Refunds

Refund an order from the order page. The store sends the refund to the Xendit Refund API for the
payment ID of the order:

- Full and partial refunds work when the payment channel allows them. A channel that does not allow a
  partial refund, or a second partial refund, returns an error from Xendit, and the refund becomes
  **failed** with that error in the order timeline.
- A refund goes back to the original payment method only.
- The refund stays **pending** when Xendit accepts it. The `refund.succeeded` webhook completes it, and
  `refund.failed` marks it **failed**, with a warning log. `refund.succeeded` means Xendit sent the refund to
  the channel. If the refund webhook is lost, the refund stays pending. Check it in the Xendit
  Dashboard.

**Repeat after an unclear result.** If Xendit does not answer clearly, you see "Xendit did not confirm
the refund". Each refund has a reference from the order, the number of earlier refunds that are not failed, the amount and
the current hour in UTC. Xendit refuses a reference that it has seen, so a repeat in the same hour
cannot refund twice. After that hour, check the Xendit Dashboard before you try again.

---

## 6. Webhooks

Xendit sets the webhook URL in the dashboard only. The plugin cannot register it.

1. Open **Settings → Payments → Xendit** and copy the webhook URL that the dialog shows.
2. In the Xendit Dashboard (test mode for a test key, live mode for a live key), open **Settings →
   Webhooks** and add the URL for the **Payment Session** events and the **Refund** events.

The store listens to four events:

| Event | Action |
|---|---|
| `payment_session.completed` | Read the session and confirm it. |
| `payment_session.expired` | Read the session. If it is expired, mark the payment failed, unless the order is paid. |
| `refund.succeeded` | Read the refund. If it succeeded, complete the refund. A refund that the store does not have, for example one from the Xendit Dashboard, is recorded. The Xendit docs do not confirm this event for a dashboard refund, so test it. |
| `refund.failed` | Read the refund. If it failed, mark the refund failed. |
| Other events | No action |

A webhook is only a hint: the store always reads the session or the refund from the API. The store does
not check the `x-callback-token` header, because the API answer decides and a forged webhook can only
make the store read an object of your own account.

The store answers every webhook that it handles or ignores with HTTP 200. It answers HTTP 400 only when
the Xendit API gives no clear result. Xendit then sends the webhook again, up to 6 times. After that,
Xendit sends nothing, and you can resend it from the Webhook tab of the dashboard.

---

## 7. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "Check the secret key." | The key is wrong, it is a public key, or it has no write permission for Payment Sessions. Use a secret key with that permission. |
| "No available channels found" | The Xendit account has no payment channel active for the country and currency. In the Xendit Dashboard, activate at least one payment channel for that country, in the same mode (test or live) as the key. |
| The payment does not start: currency not supported | The order currency is not the currency of the Account Country. Sell in that currency, or select the right country. |
| "Select the country of your Xendit account" | The Account Country is empty. Select it and save. |
| Test payments stay unpaid | The webhook URL is missing in the dashboard, or test mode sends no webhook. The return settles a payment when the shopper comes back. Add the URL in test mode. |
| A paid order stays unpaid | The return and the webhook were lost. Check the payment in the Xendit Dashboard, and mark the order paid by hand. |
| An order is on hold after payment | The payment does not match the order. See [Payments on hold](#payments-on-hold). |
| "Xendit did not confirm the refund" | See [section 5](#5-refunds). |

Log entries start with "Xendit". They never hold the secret key or card data.

---

## 8. Where this differs from the official Xendit plugin

Xendit's own plugins do more. This plugin has none of the following:

- **No embedded checkout.** The shopper always pays on the Xendit page. The store does not use the
  Components mode of Payment Sessions.
- **No payment method filter.** The Xendit page offers all the channels of your account.
- **No product lines.** Xendit shows the order total only.
- **No Invoice API.** The plugin uses Payment Sessions only.
- **No saved payment methods, subscriptions or manual capture.** Every payment is captured at once.
- **No USD.** USD is in the Xendit list of currencies, but it has no country in this plugin.
- **No sandbox switch.** The key decides the mode.
- **No check of the `x-callback-token` header.** The API answer decides.
- **No scheduled checks.** The store does not poll Xendit. A webhook that Xendit does not deliver
  within its 6 retries (about 24 hours) is lost. A payment or a refund then stays open until you
  resend the event from the dashboard or fix it by hand.
- **Abandoned orders fail after 24 hours**, and the customer gets the "payment failed" email.
- **No dispute handling.** Handle disputes in the Xendit Dashboard.
