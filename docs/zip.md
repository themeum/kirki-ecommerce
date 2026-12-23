# Zip Payments

The `kirki-ecommerce-zip` plugin takes payments through Zip, for every Zip region that the plugin
supports. The store sends the shopper to the Zip page. The shopper gets approved there, and returns to
the store. Card data never touches the store. The store marks an order paid only when Zip confirms the
payment, and the amount and the currency match the order.

Zip has two APIs, and a Zip account is on one of them. You select yours in the settings:

| Account type | You have | Currencies |
|---|---|---|
| **Zip Merchant API** | An API key (Zip calls it the private key) | AED, AUD, CAD, CZK, GBP, MXN, NZD, PHP, PLN, SAR, USD, ZAR. The currency of the order picks the Zip region |
| **Zip US** | A merchant id and a secret key | USD |

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Troubleshooting](#6-troubleshooting)
- [7. Where this differs from the official Zip plugins](#7-where-this-differs-from-the-official-zip-plugins)

---

## 1. Quick start

1. Ask Zip for a sandbox merchant account. Zip gives you the credentials of your account type, one set
   for the sandbox and another for live.
2. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
3. Open Zip in **Settings → Payments**. Select the **Zip Account Type**, and enter the credentials of
   that type. Leave **Sandbox Mode** on.
4. Make a test order in a currency that your account accepts. Pay with a Zip test customer (see
   [Test data](#test-data)).
5. When the test passes, go live: enter the live credentials and turn **Sandbox Mode** off.

You do not set a webhook or a return URL in Zip. The store sends them with each payment.

---

## 2. Settings

| Setting | Description |
|---|---|
| Zip Account Type | **Zip Merchant API** or **Zip US**. When the setting was never saved, the store uses the Merchant API. |
| API Key | Merchant API only. The **private key** of your Zip merchant account. The store keeps every character, and the field hides the saved value. |
| Merchant ID | Zip US only. The merchant id that Zip gave you. |
| Secret Key | Zip US only. The secret that signs the requests and checks the messages of Zip. |
| Sandbox Mode | On sends every request to the Zip sandbox host. When the setting was never saved, the store treats it as on, so no live request goes out before you turn it off. A sandbox key on the live host (or a live key on the sandbox host) gives "Forbidden". |

For the Merchant API, Zip also gives you a **public key** and a **merchant id**. The plugin does not use
them. The public key only appears in the address of the Zip page.

### Test data

- **Merchant API.** Zip makes sandbox shoppers with its toolkit (`toolkit.sandbox.zip.co`, see the Zip
  docs, "Test customers"). Make an approved customer, a declined customer and a referred customer to
  test each path.
- **Zip US.** The Zip docs give a sandbox shopper: a valid US mobile number, any email, the code from
  the SMS, SSN `123-45-6789`, card `4242 4242 4242 4242` (CVC `222`, any future date).

---

## 3. Requirements and limits

- **Currencies.** The checkout page lists Zip only for the currencies of your account type (see the
  table at the top). For the Merchant API, your Zip account must be set up for the currency of your
  store.
- **No BHD, KWD or OMR.** These currencies have three decimals. Zip rounds every amount to two
  decimals (the sandbox changed `50.005` to `50.01`), so the shopper would pay another total than the
  order. The plugin does not offer Zip for them.
- **One currency per account setup (Merchant API).** Zip refuses a checkout in a currency that your
  account is not set up for. The shopper sees: "Zip could not create the checkout. Check that your Zip
  account is set up for NZD, then try again."
- **Addresses.** Zip accepts a country only as a two-letter code. The plugin leaves out an address that
  has no two-letter country code. The Merchant API serves only some billing countries, and refuses the
  checkout for the others with Zip's own message.
- **Limits (Merchant API).** Names and city and state: 50 characters. Address lines: 200. Postal code:
  15. The plugin cuts to these. The Zip US docs give no limits, so the plugin cuts nothing for Zip US.
- **Email.** Zip checks the email. It refused a very long address (76 characters in total) in the
  sandbox, so the shopper must give a normal address.
- **Order total.** The Merchant API refuses a total of zero.
- **HTTPS.** The Zip page must open over HTTPS. The plugin refuses any other address.
- **Payment checks (Merchant API).** The Merchant API sends no notification, so the store runs checks
  (see [4](#4-payment-flow)). They need the WordPress queue to run.
- **The store address must be reachable by Zip (Zip US).** Zip posts a callback to the webhook address
  of the store. A store behind a firewall or a local address cannot receive it.

---

## 4. Payment flow

### Merchant API

1. The shopper places the order and selects Zip.
2. The store creates a Zip checkout. It has one line, "Order #<number>", for the order total. The
   store sends a new attempt reference (`<order id>-<12 random hex characters>`) with it, so a second
   attempt never matches the first.
3. The store saves the attempt reference, the Zip checkout id, the amount and the currency on the
   order, and keeps `zip:<checkout id>` as the transaction id until the payment is final. Then it sends
   the shopper to the Zip page.
4. The shopper gets approved on the Zip page, and Zip sends the shopper back to the store with the
   checkout id and a result (`approved`, `declined`, `referred`).
5. The store **ignores the result as proof**. It reads the checkout from Zip. When the checkout is
   `approved`, the store compares the approved amount and currency with the order. Only when they
   are equal does the store charge the checkout. Zip reports the charge as `captured`, and the store
   marks the order paid, and keeps the Zip charge id as the transaction id.

### Zip US

1. The shopper places the order and selects Zip.
2. The store sends a signed authorize request (server to server) with the attempt reference. Zip
   answers with a redirect, and the store sends the shopper to that Zip page.
3. The shopper gets approved. Zip sends the shopper back with signed values (the Zip order id, our
   attempt reference, the amount, the currency, and `success`), and posts a signed callback with the
   same values.
4. The store checks the signature with the secret key, finds the order by the attempt reference, and
   asks Zip for the status of the order. Only a **Confirmed** order is paid, and only when the **signed**
   amount and currency equal the order (the status answer has no amount). The store keeps the Zip order
   id as the transaction id.

The return and the callback can both arrive. They settle the order once.

### The result for the shopper

| What happens | The shopper sees | The order |
|---|---|---|
| Payment confirmed | Success page | Paid |
| Checkout still open, or Zip is still deciding (referred) | Success page | Unpaid. The checks continue (Merchant API) |
| The return says declined or cancelled, or Zip reports a declined or abandoned order | Failed page | Unchanged |
| The shopper leaves the Zip page (cancel) | Failed page | Unchanged |
| Zip ended the checkout without a payment (Merchant API, after 24 hours) | Failed page | Payment failed |
| The approved amount or currency differs from the order | Failed page | On hold, **nothing charged** (Merchant API). The merchant checks it |
| The captured amount differs from the order | Success page | On hold. The money moved, so the merchant checks it in Zip |
| Zip gives no clear answer | Success page | Unchanged. A critical log entry is written |
| A return for an order that is already paid | Success page | Unchanged |
| A return or callback with a wrong signature (Zip US) | Home page | Unchanged. A warning is logged |

A shopper can try again on the Zip page after a decline, so a decline does not fail the order. A new
attempt from the checkout page replaces the old one. The store never charges an older checkout (Merchant
API), so that checkout expires on its own.

**Lost returns (Merchant API).** After each payment starts, the store checks the checkout after 5
minutes, 15 minutes, 1 hour, 6 hours and 24 hours. A check settles an approved checkout in the same way
as a return does. Zip lets the store charge a checkout only for a short time after the shopper approves
(15 minutes, in the Zip docs). A shopper who approves and never returns, and whose check runs after that
time, gets no charge: no money moves, and the order fails when the checkout expires.

**Lost callbacks (Zip US).** Zip US posts a callback, so the store schedules no check. The Zip docs do not
say how often Zip repeats a callback that gets no answer. If both the return and the callback are lost,
the order stays unpaid and you must fix it by hand after you look at it in the Zip dashboard.

If a customer reloads an old return address after the payment is final, the store sends the customer to
the home page (Merchant API: the order no longer holds the checkout id).

---

## 5. Refunds

Refund an order in the admin as usual. Full and partial refunds go to Zip.

- **Merchant API.** The store sends the charge id, the amount and a reason (the refund reason, or
  "Refund by merchant"). **Zip US.** The store sends the Zip order id and the amount, and asks Zip to
  answer at once.
- The refund reference is `<order id>-<earlier refunds>-<amount>-<UTC date and hour>`. A repeat of the
  same refund in the same hour has the same reference, so Zip does not refund twice. A refused refund can
  be tried again in the next hour, or at once with another amount.
- The refund row stays **pending** when Zip accepts the refund. One minute later a job completes it.
  Zip has no refund status call, so Zip's answer to the refund request is the result.
- Zip refuses: the admin sees Zip's message, and no refund row stays.
- Zip gives no clear answer: the admin sees "Zip did not confirm the refund. Try again in the same
  hour: a repeat does not refund twice. After that, check the Zip dashboard first."
- An order with no Zip transaction id (the payment is not final) has nothing to refund.

---

## 6. Troubleshooting

| Problem | Check |
|---|---|
| "Forbidden. Check the API key and the sandbox switch." | The key and the switch must match: a sandbox key with Sandbox Mode on, a live key with it off. |
| "Zip refused the credentials. Check the merchant id, the secret key and the sandbox switch." | Zip US: the merchant id, the secret and the switch must match. |
| "Zip credentials are missing." | The selected account type needs its own credentials: an API key, or a merchant id and a secret key. |
| "Zip could not create the checkout. Check that your Zip account is set up for <currency>" | Ask Zip to enable the currency on your merchant account. Zip answers a plain server error for a currency that the account does not have. |
| "Billing country not supported" (or another Zip message about a field) | Zip refused a value of the order. The shopper must change it, for example the billing country or the email. |
| Zip is not on the checkout page | The order currency is not in the list of your account type, or Zip is not enabled. |
| The shopper paid but the order is unpaid | Check the logs for "Zip did not confirm", "refused the charge" or "no valid signature". Look at the order in the Zip dashboard. Merchant API: the scheduled checks need the WordPress queue. Zip US: the store must be reachable by Zip. |
| An order is on hold | The log entry names the expected and the received amounts. If the log says "No money moved", Zip charged nothing. Otherwise check the charge in the Zip dashboard. |
| A critical log: "is also captured for the settled order" | Zip took a second payment for one order. Refund the extra payment in the Zip dashboard. |

---

## 7. Where this differs from the official Zip plugins

- **What was proven.** The **Merchant API** was tested against the Zip sandbox with a merchant account
  that is set up for AUD. Creating a checkout, reading it, the error answers, the limits and the
  rounding were checked there, and so was the real provider from payment start to the return, the
  scheduled check, a wrong key and a sandbox key on the live host. The **approval, the charge answer
  and the refund answer** need a person to approve a sandbox checkout, and are checked from the Zip docs
  only until that test is done. The other currencies of the list are accepted by the Zip API, but this
  account could not test them.
- **Zip US is built from the Zip docs and not tested against a Zip US account.** Its signatures are
  checked against values made with the `openssl` command, but no call has reached the Zip US sandbox. The
  parts that the docs leave open are: the authorize answer (the plugin expects a 302 redirect and reads
  its `Location`), whether Zip signs the values of a return decoded or as sent (the plugin accepts
  either), the callback format and retry rule, whether `capture` is on by default, and whether the
  `confirm` call is needed. Test these before you take live Zip US payments.
- **No delayed capture.** The store always charges at once. Zip's authorise now, capture later is not
  supported.
- **No Zip widget.** The plugin does not show Zip messages ("pay in 4") on product or cart pages.
- **No saved accounts.** The plugin does not use Zip tokens or Login with Zip.
- **Merchant API: no notification.** Zip sends none, so recovery of a lost return depends on the
  scheduled checks, and a payment approved after the 15 minute charge time is lost to Zip (no money
  moves).
- **One line item (Merchant API).** The Zip page shows one line for the order total, not each product.
  Zip US gets no line items.
- **Countries not in the lists** (for example the United Kingdom through Zip US, or Singapore) are not
  supported until Zip documents them and a sandbox test confirms them.
- **No webhook setup.** The merchant sets nothing in the Zip dashboard.
