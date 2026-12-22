# Splitit Payments

The `kirki-ecommerce-splitit` plugin lets shoppers pay in installments with Splitit. The shopper uses
a credit card that they already own, and Splitit splits the total into monthly payments on that card.
The store creates a Splitit plan with the **Splitit v4 payment-link API**, and sends the shopper to the
Splitit page. The shopper enters the card there, and then returns to the store. Card data never touches
the store. The store marks an order paid only when the Splitit API reports the plan as authorized, and
the plan number, the attempt reference, the amount and the currency match the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Webhooks](#6-webhooks)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Splitit plugin](#8-where-this-differs-from-the-official-splitit-plugin)

---

## 1. Quick start

1. Get a Splitit sandbox account. In the Splitit Merchant Hub of the sandbox, find the **API client
   ID** and **client secret** (the API username and password) and the **terminal API key**.
2. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
3. Open Splitit in **Settings → Payments**. Enter the three values, keep **Sandbox Mode** on, and save.
4. Copy the webhook URL that the Splitit dialog shows. In the Merchant Hub, set it for the events in the
   [section 6](#6-webhooks) table. If the Merchant Hub does not show them, ask Splitit support to set them.
5. Make a test order and pay on the Splitit page with a Splitit test card.
6. When the test passes, go live: enter the live API client ID, secret and terminal API key, turn off
   **Sandbox Mode**, and set the webhook URLs again in the live Merchant Hub.

---

## 2. Settings

| Setting | Description |
|---|---|
| API Client ID | The API username of your Splitit Merchant Hub account. The sandbox and the live account have different values. |
| API Client Secret | The API password. The store keeps every character, and the field hides the saved value. |
| Terminal API Key | The API key of your Splitit terminal. |
| Sandbox Mode | On: the store calls the Splitit sandbox. Off: the store calls the live Splitit. A store that never saved the switch uses the sandbox. |

The sandbox and the live Splitit use different hosts, so **Sandbox Mode** changes the hosts of the
Splitit API and of the Splitit login:

| | API | Login |
|---|---|---|
| Sandbox | `https://orch-api.sandbox.splitit.com` | `https://id.sandbox.splitit.com` |
| Live | `https://orch-api.splitit.com` | `https://id.splitit.com` |

The store gets an access token with the client ID and the client secret, and keeps it until about a
minute before it expires.

---

## 3. Requirements and limits

- **Hosts.** The store calls the hosts above on port 443.
- **Public HTTPS site.** The return URLs must be public. A local site cannot get a webhook. In dev mode,
  set `KECOM_WEBHOOK_BASE_URL` to a tunnel URL.
- **Currencies.** The store declares no currency list, because Splitit publishes none that holds for
  every account. Splitit refuses a currency that your terminal does not have, and the store shows the
  Splitit message. The store sends the total at the scale of the currency (for example `10.50` for USD,
  `1500` for JPY).
- **Minimum and maximum amount, and the number of installments.** Your Splitit account sets them. The
  store does not check them.
- **Customer.** The store sends the last name and the email, and the first name, the phone number and the
  billing address when they exist. The phone number must have 7 to 15 digits. The billing address needs
  a postal code and a country. Splitit requires a billing address. Each value comes from the billing address, then the shipping
  address, then the customer.
- **Capture.** Every payment is captured at once (`AutoCapture`). There is no capture on shipment.
- **Payment page time.** Splitit sets how long the page works. For the Splitit hosted form, the
  documentation says one hour. After that the shopper must place the order again.
- **Webhook delivery.** The store has no scheduled checks. It depends on the return and the webhook.
  Splitit sends a webhook again, up to 9 times over 43 hours, until the store answers HTTP 200, 201 or 202. See
  [section 6](#6-webhooks).

---

## 4. Payment flow

1. The shopper places the order. The store makes an attempt reference (the order ID and a random
   part) and creates a Splitit plan with it as the merchant order reference. The store stores the
   reference, the plan number, the amount and the currency on the order. Until the order is paid, the
   transaction ID of the order is `splitit-plan:` and the plan number.
2. The store sends the shopper to the Splitit page.
3. The shopper chooses the installments and pays. Splitit sends the shopper back to the store: to the
   success link, the failure link or the cancel link. Splitit adds nothing to these links, so each
   link carries the attempt reference. **A return is not proof of payment.** The store reads the plan
   from the API.
4. The store checks that the plan is authorized and in progress, and that the plan number, the
   reference, the amount and the currency match. Then, under an order lock, it stores the plan number
   as the transaction ID and marks the order paid.

The return and the webhook use the same confirmation. If two arrive at the same time, the order lock
makes sure that the order is paid once.

| Plan | Order | Shopper page |
|---|---|---|
| Authorized, `InProgress` or `Cleared`, and matches | Paid | Success |
| Authorized, amount or currency differs | On hold | Success |
| Not final yet (for example `Initializing`), after the success link | No change | Success |
| Not final yet, after the failure or cancel link | No change | Failed |
| `Canceled` or `Deleted` | Payment failed | Failed |
| The API gives no clear answer | No change | Success |

### Declined cards

A declined card does not fail the order. The order stays unpaid, because Splitit may let the shopper
try again on its page, and a plan that was just authorized can read as failed for a few seconds. The
store fails an order only when Splitit reports the plan as canceled or deleted.

### Payments on hold

The store puts the order on hold and logs a critical entry when an authorized plan does not match the
order. Check the plan in the Splitit Merchant Hub. Then take the payment in the order, or refund it in
Splitit.

### Unclear results

When the Splitit API times out or answers with a server error, the order does not change. The shopper
goes to the success page, because the money may have moved. The webhook confirms the payment later,
when Splitit sends it again.

### Older attempts

If the shopper places the order again, the order carries the newest plan only. A payment of an older
plan does not change the order. Refund it in the Splitit Merchant Hub.

### Lost return

If the shopper closes the browser after the payment, the webhook finds the payment. If the webhook is
lost too (the store was down for more than 43 hours), the order stays unpaid although Splitit has the
plan. Check the Splitit Merchant Hub, and mark the order paid by hand.

---

## 5. Refunds

Refund an order from the order page. The store sends the refund to the Splitit refund API for the plan
number of the order:

- Full and partial refunds work. Splitit decides how a partial refund changes the installments that the
  shopper still owes. A refund that is too large returns an error from Splitit, and the store shows it
  and keeps no refund.
- The refund stays **pending** when Splitit accepts it. The **Refund Completed** webhook completes it
  after the store reads the refund from the API. **You must set this webhook in the Merchant Hub.**
  Without it, every refund stays pending. Check it in the Splitit Merchant Hub.
- An order that is not paid yet, or that has no plan number, cannot be refunded.

**Repeat after an unclear result.** If Splitit does not answer clearly, the store reads the plan and
looks for the refund by its reference. If it finds it, the refund continues. If not, you see "Splitit
did not confirm the refund". Each refund has a reference from the order, the number of earlier refunds
and the amount, so a repeat of the same refund has the same reference. Check the Splitit Merchant Hub
before you try again.

---

## 6. Webhooks

Splitit sets webhook URLs per event in the Merchant Hub, or through Splitit support. The plugin cannot
register them.

1. Open **Settings → Payments → Splitit** and copy the webhook URL that the dialog shows.
2. In the Splitit Merchant Hub (sandbox for sandbox values, live for live values), set this URL for the
   events in the table below. **Plan Created Succeeded** and **Refund Completed** are required. The others
   keep the order status correct when you change something in the Merchant Hub. If you cannot find them,
   ask Splitit support.

**Do not ask Splitit support to add the terminal API key to the webhook URL.** Splitit offers
"parameterized webhooks" that do this. The URL would then hold a secret.

The store listens to these events:

| Event | Action |
|---|---|
| `PlanCreatedSucceeded` | Read the plan and confirm it. **Required.** |
| `RefundCompleted` | Read the plan, find the refund, and complete or cancel the pending refund. **Required.** |
| `RefundSucceeded`, `RefundFailed` | These carry no refund ID. Read the plan and check every pending refund of the order. |
| `PlanCancelledSucceeded`, `PlanDeleted` | Read the plan. If it is canceled or deleted, an unpaid order fails and a paid order goes **on hold**. |
| Dispute events (`DisputeStatus` Open, Pending, UnderReview, Lost) | A paid order goes **on hold** and a critical log entry is written. The store never refunds or cancels it. Handle the dispute in the Merchant Hub. |
| Dispute won | Log entry only. |
| Other events | No action, HTTP 200 |

The dispute handling follows the example bodies in the Splitit documentation. It has not been tested with
a real dispute.

A webhook is only a hint: the store always reads the plan from the API. Splitit signs its webhooks with
the headers `X-Splitit-Signature`, `X-Splitit-Signature-Key-Id` and `X-Splitit-IdempotencyKey`. The store does not check them,
because the API answer decides and a forged webhook can only make the store read a plan of your own
account. A key change on the Splitit side can never stop a real payment.

The store answers every webhook that it handles or ignores with HTTP 200. It answers HTTP 400 only when
the Splitit API gives no clear result, or when a refund row is not saved yet. Splitit then sends the
webhook again after 3 seconds, 10 seconds, 30 seconds, 10 minutes, 1 hour, 6 hours, 12 hours and 24 hours. After the last try, Splitit sends nothing.

---

## 7. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "Check the client ID, the client secret and the API key." | A value is wrong, or it is from the other environment. Sandbox values need **Sandbox Mode** on, and live values need it off. |
| The payment does not start: currency not enabled | Your Splitit terminal does not have the order currency. Ask Splitit support to enable it, or sell in a currency that the terminal has. |
| "Splitit does not accept a localhost address" | Splitit's firewall blocks return links with `localhost`. Set `KECOM_WEBHOOK_BASE_URL` to a public tunnel URL. |
| "Splitit did not return a payment page" | Splitit answered without a plan number or an HTTPS page. Check the log entry. |
| Test payments stay unpaid | The webhook URL is missing in the Merchant Hub. The return settles a payment when the shopper comes back. Set the URL. |
| A paid order stays unpaid | The return and the webhook were lost. Check the plan in the Splitit Merchant Hub, and mark the order paid by hand. |
| An order is on hold after payment | The plan does not match the order. See [Payments on hold](#payments-on-hold). |
| A refund stays pending | The **Refund Completed** webhook is not set, or it was lost. Check the refund in the Splitit Merchant Hub. |
| "Splitit did not confirm the refund" | See [section 5](#5-refunds). |

Log entries start with "Splitit". They never hold the client secret, the API key, the access token or
card data.

---

## 8. Where this differs from the official Splitit plugin

Splitit's own WooCommerce plugin does more. This plugin has none of the following:

- **No embedded checkout.** The shopper always pays on the Splitit page. The plugin does not use Flex
  Fields or the inline payment form.
- **No on-site messaging.** The plugin shows no "pay in installments" text on product or cart pages.
- **No capture on shipment.** Every payment is captured at once.
- **No webhook setup.** The official plugin reads the webhook settings from your Splitit account and
  warns you. This plugin shows the URL only.
- **No check of the webhook signature.** The API answer decides.
- **No recovery job, no daily refund job.** The store does not poll Splitit. A webhook that Splitit does
  not deliver within 43 hours is lost. A payment or a refund then stays open until you fix it by hand.
- **No order creation from a webhook.** The order exists before the shopper pays.
- **No limits from the account.** The official plugin reads the amount range and the number of
  installments from your account. This plugin leaves these checks to Splitit.
- **No currency list.** Splitit refuses a currency that your terminal does not have.
- **Disputes only hold the order.** The store puts a paid order on hold. It does not follow the dispute
  to the end, and it does not release the hold when you win.
- **No plan updates after the sale, no saved cards, and no link to refunds that you start in the Merchant
  Hub.** Handle these in the Splitit Merchant Hub. A refund that you start there does not create a refund
  in the store.
