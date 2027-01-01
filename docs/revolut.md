# Revolut Payments

The `kirki-ecommerce-revolut` plugin takes payments through a Revolut Business merchant account, with
the Revolut **Merchant API** and the **Hosted Checkout Page**. The store creates a Revolut order and
sends the shopper to the Revolut checkout page. The shopper pays there with a card, Apple Pay,
Google Pay or Revolut Pay, and then returns to the store. Card data never touches the store. The
store marks an order paid only when the Revolut API reports the Revolut order as completed, and the
order ID, the attempt reference, the amount and the currency match the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Webhooks](#6-webhooks)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Revolut plugin](#8-where-this-differs-from-the-official-revolut-plugin)

---

## 1. Quick start

1. Open a Revolut Business sandbox account at `sandbox-business.revolut.com`.
2. In the sandbox account, go to **APIs → Merchant API** and create a secret key. **Do not turn on
   request signing** for the key (see [section 7](#7-troubleshooting)).
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open Revolut in **Settings → Payments**. Enter the secret key, keep **Sandbox Mode** on, and save.
   Saving registers the store webhook with Revolut, so the store must have a public HTTPS URL. To
   create the webhook yourself instead, see [section 6](#6-webhooks).
5. Make a test order and pay with a test card from the "Test cards" page of the Revolut Merchant API
   docs.
6. When the test passes, go live:
   1. In your live Revolut Business account, create a live secret key (again without request
      signing).
   2. Turn **Sandbox Mode** off, enter the live key, clear **Webhook Secret**, and save. The store
      registers the webhook on the live account.

---

## 2. Settings

| Setting | Description |
|---|---|
| Secret Key | The Merchant API secret key, from **Revolut Business → APIs → Merchant API**. The store keeps every character, and the field hides the saved value. |
| Sandbox Mode | On: the store calls `sandbox-merchant.revolut.com` and needs a sandbox key. Off: the store calls `merchant.revolut.com` and needs a live key. A store that never saved this setting uses the sandbox. |
| Webhook Secret | Optional. Leave it empty, and the store registers its webhook automatically and fills this field with the signing secret. Enter the signing secret of a webhook that you created in Revolut Business, and the store registers nothing. See [section 6](#6-webhooks). |

**Automatic webhook registration.** With an empty Webhook Secret, the store registers its webhook URL
with Revolut by API when you save a secret key, and saves the signing secret that Revolut sends back in the **Webhook Secret** field.
It registers only when **Webhook Secret** is empty. When the field has a value, the store makes no
call to Revolut, whether you entered the value or the store filled it. After you change the key,
Sandbox Mode or the site URL, clear **Webhook Secret** and save, so the store registers a new
webhook. Without this, the old secret stays, and the store rejects every webhook. If Revolut
refuses the registration, the settings are not saved and you see Revolut's reason. A wrong key
therefore shows at once.

---

## 3. Requirements and limits

- **Hosts.** The store calls `https://sandbox-merchant.revolut.com` or `https://merchant.revolut.com`
  on port 443, with the API version `2026-10-06`.
- **Public HTTPS site.** Revolut refuses a return URL or a webhook URL whose host is `localhost` or
  an IP address. A local site cannot save the key or take a payment. In dev mode, set
  `KECOM_WEBHOOK_BASE_URL` to a tunnel URL.
- **Currencies.** The store declares no currency list, because the currencies that Revolut accepts
  depend on your account and on the payment method. The store sends the order currency, and when
  Revolut refuses it, the payment does not start and Revolut's reason is shown and logged.
- **Amounts.** The store sends the order total in minor units (for example 1050 for £10.50, 1500 for
  ¥1500), as Revolut requires. The store never rounds the amount.
- **Line items.** The store sends one line per product and one "Shipping" line, when their totals
  add up to the order total exactly. Revolut refuses lines that do not add up, so otherwise (for
  example a rounding difference in a multi-currency order) the store sends one line, "Order
  #number", for the order total.
- **Customer.** The store sends the full name, the email, and the phone only when it is in
  international form (for example `+447700900123`). Each value comes from the billing address, then
  the shipping address, then the customer.
- **Shipping.** The store sends the shipping address when it has a street, a city, a postcode, a
  country and an email or phone. Otherwise it leaves the address out.
- **Time limit.** An unpaid Revolut order expires 12 hours after the shopper places the order.
- **Webhook delivery.** The store has no scheduled checks. It depends on the return and the
  webhook. Revolut sends a webhook again only 3 more times, 10 minutes apart, and only after an
  HTTP 4xx answer or a timeout. If the store is down for longer, the webhook is lost. See
  [section 6](#6-webhooks).

---

## 4. Payment flow

1. The shopper places the order. The store makes an attempt reference (the order ID and a random
   part), creates a Revolut order with it, and stores the reference, the Revolut order ID, the
   amount and the currency on the order.
2. The store sends the shopper to the Revolut checkout page.
3. The shopper pays. **Revolut sends the shopper back to the store only after a successful
   payment.** After a decline, the shopper stays on the Revolut page and can try another card.
4. The store reads the Revolut order from the API. It checks the Revolut order ID, the order type,
   the reference, the amount and the currency. Then, under an order lock, it stores the Revolut
   order ID as the transaction ID, marks the order paid, and records the Revolut fee.

The return and the webhook use the same confirmation. If two arrive at the
same time, the order lock makes sure that the order is paid once.

| Revolut order state | Order | Shopper page |
|---|---|---|
| `completed` and matches | Paid | Success |
| `completed`, amount or currency differs | On hold | Success |
| `pending`, `processing`, `authorised` | No change | Success |
| `failed`, `cancelled` | Payment failed | Failed |

**Fee.** The store records the sum of the fees of the paying payment that are in the order currency.
A fee in another currency is not recorded.

### Declines and abandoned checkouts

A declined card changes nothing, because the shopper can try again on the same page. If the shopper
leaves without paying, the Revolut order expires after 12 hours and becomes `failed`. Then the
webhook (`ORDER_FAILED`) marks the payment failed. **The customer gets the normal
"payment failed" email** and can pay again from the order page, which starts a new attempt.

A payment of an older attempt (an earlier Revolut page that the shopper kept open) does not change
the order. Refund it in Revolut Business if it was paid.

### Payments on hold

The store puts the order on hold and logs a critical entry when a completed Revolut order does not
match the order. Check the payment in Revolut Business. Then take the payment in the order, or
refund it in Revolut.

### Unclear results

When the Revolut API times out or answers with a server error, the order does not change. The
shopper goes to the success page, because the money may have moved. The webhook confirms the payment
later, if Revolut sends it again.

### Lost return

If the shopper closes the browser after the payment, the webhook finds the payment. If the webhook
is lost too, the order stays unpaid although Revolut has the money. Check Revolut Business, and mark
the order paid by hand.

---

## 5. Refunds

Refund an order from the order page. The store sends the refund amount to Revolut:

- Full and partial refunds work, and you can make several partial refunds up to the order total.
- Revolut can take **up to 2 days** to finish a refund. The refund stays **pending** when Revolut
  accepts it. The webhook of the refund order completes it.
- A refund that Revolut declines at once (for example a declined card refund) becomes
  **failed**, with Revolut's reason in the order timeline. A refund that Revolut declines later also
  becomes failed, with a warning log. If the refund webhook is lost, the refund stays pending. Check it in Revolut Business.

**Repeat after an unclear result.** If Revolut does not answer clearly, you see "Revolut did not
confirm the refund. Try again in the same hour". Each refund has an idempotency key from the order,
the number of earlier refunds that are not failed, the amount and the current hour in UTC. A repeat in the same hour
sends the same key, so Revolut does not refund twice. After that hour, check Revolut Business before
you try again.

---

## 6. Webhooks

There are two ways to set up the webhook:

- **Automatic (default).** Leave **Webhook Secret** empty. The store registers its webhook when you
  save the settings ([section 2](#2-settings)).
- **By hand.** Use this when you want to manage the webhook in Revolut yourself, or when the
  automatic registration fails:
  1. Open **Settings → Payments → Revolut** and copy the webhook URL that the dialog shows.
  2. In Revolut Business (the sandbox account for Sandbox Mode), add a webhook with that URL and the
     events `ORDER_COMPLETED`, `ORDER_CANCELLED` and `ORDER_FAILED`.
  3. Revolut shows the webhook's signing secret. Paste it into **Webhook Secret**, and save.

  To go back to automatic registration, clear **Webhook Secret** and save. If you switch from
  automatic to by hand, delete the webhook that the store registered in Revolut Business. It does no
  harm, but the store rejects each of its calls and logs a signature warning.

The store listens to three events:

| Event | Action |
|---|---|
| `ORDER_COMPLETED` | Read the Revolut order and confirm it. |
| `ORDER_FAILED`, `ORDER_CANCELLED` | Read the Revolut order. If it is failed or cancelled, mark the payment failed, unless the order is paid. |
| Events of refund orders | See below |
| Other events | No action |

A webhook is only a hint: the store always reads the Revolut order from the API. The store checks
the `Revolut-Signature` header with the Webhook Secret. A webhook whose signature does not match is
logged as a warning and rejected with a client error, and the store changes no order. With an empty
Webhook Secret, the store does not check the signature, and the API answer still decides. A forged
webhook can only make the store read a Revolut order of your own account.

A refund is an order of type `refund` in Revolut, and it sends the same events. The store finds the
refund from the reference of the refund order, reads the refund order from the API, and completes
the refund or marks it failed. A completed refund order that the store does not have, for example one
from Revolut Business, is recorded through its related order ID. The Revolut docs do not confirm the
webhook of such a refund. Check it with a test refund.

The store answers every webhook that it handles or ignores with HTTP 200. It answers HTTP 400 only
when the Revolut API gives no clear result. Revolut then sends the webhook again 3 more times, 10
minutes apart. After that, Revolut sends nothing.

Revolut sends webhooks from these addresses. Allow them if your firewall filters requests:

| Mode | Addresses |
|---|---|
| Live | `35.246.21.235`, `34.89.70.170` |
| Sandbox | `35.242.130.242`, `35.242.162.241` |

---

## 7. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "Check the secret key and Sandbox Mode" | The key is wrong, or it belongs to the other mode. Use a sandbox key with Sandbox Mode on, and a live key with it off. |
| Live payments fail with an authentication error, sandbox works | The live key has request signing turned on. Revolut needs a signature on each live request with such a key, and this plugin does not sign requests. Create a key without request signing. |
| "Revolut did not register the webhook" on save | The site has no public HTTPS URL, or the account already has 10 webhooks. Use a public URL (a tunnel in dev mode), delete unused webhooks in Revolut, or create the webhook by hand ([section 6](#6-webhooks)). |
| Every webhook logs "has no valid signature", and payments or refunds stay pending | The store rejects the webhooks. The Webhook Secret does not belong to the webhook that calls the store. Copy the signing secret again from Revolut Business, or clear the field to use automatic registration. |
| The payment does not start: currency not supported | Your Revolut account does not accept the order currency. Turn it on in Revolut Business, or sell in another currency. |
| A paid order stays unpaid | The return and the webhook were lost. Check the payment in Revolut Business, and mark the order paid by hand. |
| An order is on hold after payment | The payment does not match the order. See [Payments on hold](#payments-on-hold). |
| "Revolut did not confirm the refund" | See [section 5](#5-refunds). |

Log entries start with "Revolut". They never hold the secret key, the signing secret, or card data.

---

## 8. Where this differs from the official Revolut plugin

Revolut's own plugin does more. This plugin has none of the following:

- **No card field or Revolut Pay button in the store.** The shopper always pays on the Revolut
  checkout page.
- **No API keys with request signing.** Create the key without signing.
- **No manual capture or pre-authorisation.** Every payment is captured at once.
- **No saved cards, subscriptions, Fast checkout or Revolut Pay rewards.**
- **No scheduled checks.** The store does not poll Revolut. A webhook that Revolut does not deliver
  within its 3 retries (30 minutes) is lost. A payment or a refund then stays open until you fix
  it by hand.
- **Abandoned orders fail after 12 hours**, and the customer gets the "payment failed" email.
- **Old webhooks stay on a previous account.** When you change the key or the mode, the store
  registers a new webhook on the new account. It does not delete the webhook on the old account.
  That webhook does no harm, because its events match no order.
- **No dispute handling.** Handle disputes in Revolut Business.
- **No settlement currency setting.** The store does not send `settlement_currency`, so Revolut uses
  the default of your account.
