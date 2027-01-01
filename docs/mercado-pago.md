# Mercado Pago Payments

The `kirki-ecommerce-mercado-pago` plugin takes payments through Mercado Pago **Checkout Pro** (the
Preferences API). The store sends the shopper to the Mercado Pago page. The shopper pays there with
a card, the Mercado Pago wallet, Pix, boleto, OXXO, or another method of the account country, and
then returns to the store. Card data never touches the store. The store marks an order paid only
when the Mercado Pago Payments API reports an approved payment, and the attempt reference, the
amount, and the currency match the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Webhooks](#6-webhooks)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Mercado Pago plugin](#8-where-this-differs-from-the-official-mercado-pago-plugin)

---

## 1. Quick start

1. In [Your integrations](https://www.mercadopago.com/developers/panel/app), create an application.
   Select **Checkout Pro**, then **Preferences API**.
2. Mercado Pago makes a test seller account for the application. Open **Credentials** and copy the
   test **Access Token**. Under **Test accounts**, make a test buyer account of the same country.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open Mercado Pago in **Settings → Payments**. Enter the Access Token and select the Account
   Country.
5. Make a test order. Log in to Mercado Pago as the test buyer in a private browser window, and pay
   with a [test card](#test-data).
6. When the test passes, go live:
   1. In **Credentials → Production**, activate the production credentials (Mercado Pago asks for
      your business sector and your website).
   2. Replace the Access Token with the production Access Token.

A webhook is optional, but recommended for a live store. See [section 6](#6-webhooks).

---

## 2. Settings

| Setting | Description |
|---|---|
| Access Token | The Access Token of your application, from **Your integrations → your application → Credentials**. The token alone selects test or live mode: use the token of the test seller account to test, and the production token to take real payments. The store keeps every character, and the field hides the saved value. |
| Account Country | The country of your Mercado Pago account: Argentina, Brazil, Chile, Colombia, Mexico, Peru, or Uruguay. It sets the one currency that the gateway accepts. |
| Webhook Secret | Optional. The secret signature from **Your integrations → Webhooks → Configure notifications**. With a secret, the store checks the signature of each webhook and logs a webhook that does not match. |

**No Sandbox Mode switch.** Mercado Pago has no separate sandbox server, and a test token and a live
token can both start with `APP_USR-`. So the store has no switch. The token that you enter decides.
The store saves the `live_mode` value of each payment on the order, so you can see which mode paid
it.

### Test data

Use this data only with the test seller's Access Token. The test buyer and the test seller must be
from the same country. All test cards use the security code `123` (Amex `1234`) and the expiry date
`11/30`.

| Country | Mastercard | Visa |
|---|---|---|
| Argentina | 5031 7557 3453 0604 | 4509 9535 6623 3704 |
| Brazil | 5480 8328 0103 3311 | 4235 6477 2802 5682 |
| Chile | 5416 7526 0258 2580 | 4998 4704 7065 8262 |
| Colombia | 5254 1336 7440 3564 | 4013 5406 8274 6260 |
| Mexico | 5474 9254 3267 0366 | 4075 5957 1648 3764 |
| Peru | 5031 7557 3453 0604 | 4009 1753 3280 6176 |
| Uruguay | 5031 7557 3453 0604 | 4509 9535 6623 3704 |

The cardholder name sets the result:

| Cardholder name | Result |
|---|---|
| `APRO` | Approved |
| `CONT` | Pending |
| `OTHE` | Rejected (general error) |
| `FUND` | Rejected (insufficient funds) |
| `SECU` | Rejected (bad security code) |
| `CALL` | Rejected (needs authorization) |

For `APRO` and `OTHE`, enter the document `12345678` (DNI, Argentina), `12345678909` (CPF, Brazil),
or `123456789` (other countries).

---

## 3. Requirements and limits

- **Host.** The store calls `https://api.mercadopago.com`. Your server must reach it on port 443.
- **Currency.** Mercado Pago accepts only the currency of the account country:

  | Account Country | Currency |
  |---|---|
  | Argentina | ARS |
  | Brazil | BRL |
  | Chile | CLP |
  | Colombia | COP |
  | Mexico | MXN |
  | Peru | PEN |
  | Uruguay | UYU |

  Checkout shows Mercado Pago only for this currency. With no country selected, the gateway has no
  currency restriction, but a payment does not start.
- **Wrong country.** If the Access Token belongs to an account of another country, the first payment
  stops before the shopper leaves the store. The error names both countries, and no money moves.
- **Whole amounts for CLP and COP.** Mercado Pago accepts CLP and COP without decimals. The store
  never rounds the amount that the shopper pays. So an order in COP with cents (for example
  12,500.50 COP) cannot be paid with Mercado Pago. The shopper sees "Mercado Pago accepts whole
  amounts only for COP". Other currencies go with two decimals.
- **One line.** The store sends the order as one item with the order total, titled "Order #number",
  with the product names as the description. Mercado Pago shows the shopper this line.
- **Payer.** The store sends the name, the email, the phone (digits only), the street, and the postal
  code. Each value comes from the billing address, then the shipping address, then the customer.
- **HTTPS.** Mercado Pago ignores a return URL and a webhook URL that use HTTP. On an HTTP site, the
  shopper does not return to the store automatically, and no webhook arrives. Use HTTPS on a live
  store.
- **Time limits.** The Mercado Pago page for an order works for 24 hours. An offline payment (boleto,
  OXXO, PagoFácil) expires 72 hours after the payment starts.
- **Queue.** The scheduled checks use the WordPress queue. If the queue does not run, the checks do
  not run. See [section 7](#7-troubleshooting).

---

## 4. Payment flow

1. The shopper places the order. The store makes an attempt reference (the order ID and a random
   part), creates a Checkout Pro preference with it, and stores the reference, the preference ID,
   the amount, and the currency on the order.
2. The store sends the shopper to the Mercado Pago page, and schedules the first payment check.
3. The shopper pays. Mercado Pago sends the shopper back to the store with the payment ID. An
   approved card payment returns automatically after a few seconds. Other results return when the
   shopper clicks the link back to the store.
4. The store asks the Payments API for that payment. It ignores the status in the return URL.
5. The store checks that the payment carries the order's attempt reference, and that the amount
   (`transaction_amount`) and the currency equal the order. Then, under an order lock, it stores the
   payment ID as the transaction ID, marks the order paid, and records the Mercado Pago fee.

The return, the webhook, and the scheduled checks use the same confirmation. If two arrive at the
same time, the order lock makes sure that the order is paid once.

| Payments API status | Order | Shopper page |
|---|---|---|
| `approved` and matches | Paid | Success |
| `approved`, amount or currency differs | On hold | Success |
| `pending`, `in_process`, `authorized` | No change | Success |
| `rejected`, `cancelled` | See below | Failed |
| `refunded`, `charged_back`, `in_mediation` | No change, warning log | Failed |

**Fee.** The store records the sum of the fees that the merchant pays (`fee_details` with
`fee_payer` = `collector`). Installment interest that the shopper pays is not a merchant fee.

### Pending payments

A boleto, an OXXO voucher, a bank transfer, or a payment in manual review (`in_process`,
`pending_review_manual`) is not paid yet. The order stays unpaid, and the shopper sees the success
page. A webhook or a scheduled check marks the order paid when Mercado Pago approves the payment.

### Rejected payments

A rejected payment is not final while the Mercado Pago page is open, because the shopper can try
again with another card on the same page. So:

- A **failure return** fails the order only when the store finds no approved and no open payment
  for the attempt. If the shopper paid with a second card, the store marks the order paid.
- A **webhook** or a **scheduled check** never fails an order.
- A failure return with no payment ID (the shopper left without paying) changes nothing.
- An approved payment that arrives later still marks a failed order paid.

### Payments on hold

The store puts the order on hold and logs a critical entry when an approved payment does not match
the order. Mercado Pago can split one purchase over two payment methods, and then each payment is
smaller than the order. Check the payment in the Mercado Pago dashboard. Then take the payment in
the order, or refund it in Mercado Pago.

### Unclear results

When the Payments API times out or answers with a server error, the order does not change. The
shopper goes to the success page, because the money may have moved. The scheduled checks continue.

### Lost return

If the shopper closes the browser after the payment, a webhook or a scheduled check finds the
payment. The checks search the Payments API by the attempt reference 5 minutes, 15 minutes,
1 hour, 6 hours, 24 hours, 48 hours, and 76 hours after the payment starts. The last two cover
offline payments, which expire after 72 hours. Test payments send no webhooks, so in test mode only
the return and the checks mark an order paid.

---

## 5. Refunds

Refund an order from the order page. The store sends the refund to Mercado Pago:

- A refund of the whole order total, with no earlier refund, goes as a full refund. Any other refund
  goes with its amount.
- The refund stays **pending** when Mercado Pago accepts it. A refund check completes it 1 minute
  later, or later checks after 1 hour, 6 hours, 24 hours, 72 hours, and 168 hours. A refund that
  Mercado Pago rejects or cancels becomes **failed**, with a warning log.
- If Mercado Pago refuses the refund, it becomes **failed**, and the order timeline shows the reason.
- When a payment notification says that money was refunded, the store reads all refunds of the
  payment and records the ones that it does not have, for example a refund from the dashboard. The
  Mercado Pago docs do not confirm that a dashboard refund sends this notification. Check it with
  your first refund.

**Limits from Mercado Pago:**

- A payment can be refunded up to 180 days after it is approved.
- Some payment methods do not accept a partial refund ("Partial refund unsupported for this
  transaction").
- Your Mercado Pago account must have enough balance.

**Repeat after an unclear result.** If Mercado Pago does not answer clearly, you see "Mercado Pago
did not confirm the refund. Try again in the same hour". Each refund has an idempotency key from the
order, the number of earlier refunds that are not failed, the amount, and the current hour in UTC. A repeat in the same
hour sends the same key, so Mercado Pago does not refund twice. After that hour, check the Mercado
Pago dashboard before you try again.

---

## 6. Webhooks

Each preference sends the store's webhook URL as its `notification_url`, so webhooks work with no
setup. A webhook is only a hint: the store reads the payment from the Payments API and uses the
confirmation in [section 4](#4-payment-flow).

To check signatures, set the webhook in the dashboard too:

1. Open **Settings → Payments → Mercado Pago** and copy the webhook URL.
2. In **Your integrations → Webhooks → Configure notifications**, enter the URL for production mode,
   and select the **Payments** event. Save.
3. Copy the secret signature into **Webhook Secret**.

| Webhook | Action |
|---|---|
| `payment` | Read the payment and confirm it. A rejected payment changes nothing. |
| `topic_chargebacks_wh`, `stop_delivery_op_wh` | Warning log. Check it in the dashboard. |
| Other types, and the old IPN format (`topic` and `id`) | No action |

The store answers every webhook that it handles or ignores with HTTP 200. It answers HTTP 400 only
when the Payments API gives no clear result, so Mercado Pago sends the webhook again.

A webhook with a signature that does not match is logged as a warning, and the Payments API answer
still decides. A forged webhook can only make the store read a payment of your own account.

**Testing.** Test payments send no webhooks. Use the **Simulate** button in the dashboard. In dev
mode, set `KECOM_WEBHOOK_BASE_URL` to a tunnel URL so that Mercado Pago can reach a local site.

---

## 7. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "Select the country of your Mercado Pago account" | Select the Account Country in the settings. |
| "The Mercado Pago account is for site MLA, but the settings select site MLB" | The Access Token belongs to another country. Select the country of the account. |
| "Mercado Pago accepts whole amounts only for COP" | The COP order total has cents. Use whole prices, taxes, and shipping in COP. |
| "Check the Access Token" | The token is wrong or was renewed. Copy it again from **Credentials**. |
| `collector_does_not_comply_with_current_regulation` | Mercado Pago has not finished the identity check of your account. Finish it in your Mercado Pago account. |
| The shopper does not return to the store | The site uses HTTP, or the payment was not approved (the shopper must click back). Use HTTPS. |
| A paid test order stays unpaid | Test payments send no webhooks. Wait for the next scheduled check, and check that the queue runs. |
| An order is on hold after payment | The payment does not match the order. See [Payments on hold](#payments-on-hold). |
| "Mercado Pago did not confirm the refund" | See [section 5](#5-refunds). |

Log entries start with "Mercado Pago". They never hold the Access Token, the webhook secret, or the
payer's card data.

---

## 8. Where this differs from the official Mercado Pago plugin

The official Mercado Pago plugins for WooCommerce and other platforms do more. This plugin has none
of the following:

- **No card form in the store.** No Checkout API, Checkout Bricks, or saved cards. The shopper always
  pays on the Mercado Pago page.
- **No wallet button** on the product or cart page.
- **No payment method or installment settings.** The Mercado Pago page shows the defaults of your
  account. You cannot exclude a method or limit installments from the store.
- **One currency.** No USD conversion on sites that allow it. The gateway accepts only the currency
  of the account country.
- **Whole COP and CLP only.** An order total in COP with cents cannot be paid.
- **Split payments are held.** A purchase that Mercado Pago splits over two payment methods puts the
  order on hold. The store does not add the payments of one merchant order together.
- **One line item.** Mercado Pago shows the order total as one line, not the products, shipping, and
  discounts.
- **No chargeback or fraud-alert handling.** The store only logs them.
- **No refund of a pending payment.** A pending or in-process payment cannot be cancelled from the
  store. Cancel it in the dashboard.
- **No subscriptions, marketplace split, or Mercado Pago Point.**
- **No Sandbox Mode switch.** The Access Token selects test or live mode.
