# Global Payments

The `kirki-ecommerce-global-payments` plugin takes payments through the Global Payments API (GP API).
The customer pays on the Global Payments hosted page, or in card fields in your checkout. The store
marks an order paid only when Global Payments confirms the payment, and the reference, amount,
and currency match the order.

The plugin is built from the Global Payments documentation. Some sandbox checks are open.
See [section 8](#8-not-yet-verified-in-the-sandbox).

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Regions, currencies, and methods](#3-regions-currencies-and-methods)
- [4. Payment flow](#4-payment-flow)
- [5. Card fields and 3-D Secure](#5-card-fields-and-3-d-secure)
- [6. Refunds](#6-refunds)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Not yet verified in the sandbox](#8-not-yet-verified-in-the-sandbox)
- [9. Where this differs from the official Global Payments plugin](#9-where-this-differs-from-the-official-global-payments-plugin)

---

## 1. Quick start

1. Get a sandbox app from the [Global Payments developer portal](https://developer.globalpayments.com/).
2. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
3. Open Global Payments in **Settings → Payments**. Enter the App ID and App Key, select the Account
   Country, and keep **Sandbox Mode** on.
4. Make a test order with a test card from the developer portal.
5. Turn **Sandbox Mode** off when the test passes, and use your production app.

The plugin sends its return and status URLs with each payment, so the portal needs no webhook setting.
The store must use HTTPS and be reachable from the internet.

---

## 2. Settings

| Setting | Description |
|---|---|
| App ID, App Key | The credentials of your app. Sandbox and production apps differ. The store keeps all characters of the key. |
| Account Country | The country where your merchant account is registered. It also chooses the checkout: see [section 3](#3-regions-currencies-and-methods). |
| Sandbox Mode | On: `apis.sandbox.globalpay.com`. Off: `apis.globalpay.com`. With no saved value, the store uses the sandbox. |

**Account name.** You do not set it. The plugin reads the accounts of your app from Global
Payments. It uses `transaction_processing_hpp` when your app has it, else
`transaction_processing`. An account with another name is not supported.

---

## 3. Regions, currencies, and methods

- **Countries.** Account Country lists only these 50 countries: AE, AT, AU, BE, BG, BR, CA, CH, CY,
  CZ, DE, DK, EE, ES, FI, FR, GB, GR, HK, HR, HU, IE, IN, IT, KR, LK, LT, LU, LV, MO, MT, MX, MY,
  NL, NO, NZ, PH, PK, PL, PT, RO, SE, SG, SI, SK, TR, TW, US, WS, and ZA. Global Payments publishes no
  country list. These are the countries that a sandbox accepted on 2026-12-22, so ask Global Payments
  before you go live. A saved country that is not in the list is treated as empty.
- **Checkout type.** There is no setting. An Asia Pacific Account Country (AU, HK, IN, KR, LK,
  MO, MY, NZ, PH, PK, SG, TW, or WS) uses card fields in checkout, because the hosted payment page is
  not available there. Every other country, and an empty value, use the hosted page.
- **Currencies.** Checkout shows Global Payments only for BGN, CAD, CHF, CZK, DKK, EUR, GBP, HUF, NOK,
  PLN, RON, SEK, TRY, and USD. These passed a sandbox test on 2026-12-22, out
  of all ISO currencies. Your own account can still
  refuse one. More currencies are added after a test. JPY waits until Global Payments confirms its
  amount scale.

---

## 4. Payment flow

1. Checkout creates an attempt reference (`{order_id}-{random}`) and stores it on the order with the
   amount and currency.
2. The store learns the result from:
   - the **return** of the hosted page, which is a signed POST,
   - a **status message**, which is a server-to-server POST,
   - the **charge step** of the card dialog,
   - a **scheduled check**, which searches by the attempt reference.
3. A hosted page result with a valid signature that reports a paid transaction settles the order.
   In all other cases the store reads the transaction from Global Payments. Both ways require the
   attempt reference of the order. A wrong signature writes a log entry, and the query decides.
4. The store applies the result once, under an order lock.

| Result | Order | Customer page |
|---|---|---|
| Captured or funded, and matching | Paid | Success |
| Amount or currency differs | On hold, not paid, critical log entry | Failed |
| Pending | No change. A status message completes it. | Success |
| Declined (signed result or query), and no other try is paid or open | Payment failed | Failed |
| No clear result | No change, log entry | Success, because the money may have moved |
| Order is cancelled | No change, critical log entry. Refund it in the dashboard. | Failed |
| Second payment on a settled order | No change, critical log entry | Success |

A cancel from the hosted page changes nothing. A status message never fails an order, because the
customer can try again on the hosted page.

The scheduled check runs after 1 minute, 5 minutes, 10 minutes, 45 minutes, 5 hours, and 18 hours.
It pays an order that Global Payments reports as paid, and it never fails an order. It needs the
store queue. The hosted page does 3-D Secure itself.

---

## 5. Card fields and 3-D Secure

1. Checkout opens a dialog with the Global Payments card fields. The card data goes to Global Payments
   and never to your server. The store receives a single-use card token.
2. The store checks 3-D Secure enrollment. For an enrolled card, it authenticates the card, and the
   bank can show a challenge.
3. The store charges the card once, with the amount of the order. A failed authentication stops the
   charge and fails the payment.
4. A card that is **not enrolled** in 3-D Secure is charged without authentication. You then carry the
   fraud liability for that payment.

The card dialog needs a public HTTPS store address. The charge uses the `transaction_processing`
account of your app. A card error before the charge lets the customer try again.

---

## 6. Refunds

A refund from the order screen goes to Global Payments. Full and partial refunds are sent with the
amount that you enter.

1. The store sends the refund. When Global Payments accepts it, the refund stays **pending**.
2. A scheduled check reads the refund after 1 minute, 1 hour, 6 hours, 24 hours, 3 days, and 7 days.
   It marks it **completed** or **cancelled**. After the last check, a log entry tells you to check the
   dashboard.

**No clear result.** The store creates no local refund, and it tells you to check the dashboard. A
repeat of the same amount sends the same idempotency key, so Global Payments
can refuse it as a duplicate.

---

## 7. Troubleshooting

| Symptom | Check |
|---|---|
| "Global Payments credentials are missing" | The App ID and App Key are saved. |
| Authorization error | The credentials match **Sandbox Mode**. |
| The customer sees the failed page and no payment page opens | See the store log for the reason from Global Payments, for example "Currency SGD not allowed". Ask Global Payments to enable the currency or a processing account that accepts the hosted page. |
| "Merchant configuration does not exist" | The Account Country is not the country of your merchant account. |
| "currency card combination not allowed" | Your merchant account cannot charge this currency with this card. The payment is marked as failed. Ask Global Payments which currencies your account has. |
| Currency or method error | Your merchant account does not have this currency or method. |
| Paid at Global Payments, unpaid in the store | Wait for the payment check. It runs after 1 minute, 5 minutes, 10 minutes, 45 minutes, 5 hours, and 18 hours. Check that the store queue runs, and see the store log. |
| Order is on hold and unpaid | The amount or currency differs. See the critical log entry. |
| "no valid signature" in the log | No action is necessary. The query decides the order state. |
| Refund stays pending | Check that the store queue runs, then check the refund in the dashboard. |
| Log says "challenge_notification_url" is invalid | The card dialog needs a public HTTPS store address. Global Payments refuses `localhost`. |

---

## 8. Not yet verified in the sandbox

Tested in the sandbox: access tokens, hosted page link creation, a paid card on the hosted page,
card fields with 3-D Secure (with a European account, before they were removed and restored),
transaction query and search, the payment check job, and partial refund with its check.

Not tested:

- A declined card on the hosted page, after the fix that reads the signed decline. Unit tests cover it.
- Cancel and expiry on the hosted page.
- A refund from the order screen.
- Card fields in a browser after the restore, and with an Asia Pacific account.
- The amount scale of currencies without two decimals, for example KRW.

---

## 9. Where this differs from the official Global Payments plugin

This list compares with the Global Payments plugin for WooCommerce.

- **No wallets.** No Apple Pay, Google Pay, PayPal, or other wallets.
- **Cards only.** No BLIK and no bank payment (Open Banking).
- **No saved cards** and no recurring payments.
- **No authorize and capture later.** Each payment is a sale.
- **No reversal action.** The store offers refunds only.
- **No manual check action** in the order screen.
