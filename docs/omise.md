# Omise Payments

The `kirki-ecommerce-omise` plugin takes card, wallet, and app payments through Omise (Opn Payments).
The customer enters card details in the Omise.js payment form. Omise.js sends the card data to Omise and gives the
store a single-use token, so card data never reaches your server. The store creates the charge with
the Omise Charges API, and it marks an order paid only when Omise reports a successful, captured
charge that matches the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Other payment methods](#3-other-payment-methods)
- [4. Requirements and limits](#4-requirements-and-limits)
- [5. Payment flow](#5-payment-flow)
- [6. Refunds](#6-refunds)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Omise plugin](#8-where-this-differs-from-the-official-omise-plugin)

---

## 1. Quick start

1. Make an account at [Omise](https://dashboard.omise.co/signup). A test account starts in test mode.
2. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
3. In the Omise dashboard, open **Keys**. Copy the test Public Key (`pkey_test_…`) and the test
   Secret Key (`skey_test_…`).
4. Open Omise in **Settings → Payments**, turn on **Sandbox Mode**, enter both keys, and enable the
   gateway.
5. Make a test order with a [test card](#test-data).
6. When the test passes, turn Sandbox Mode off and replace both keys with the live pair
   (`pkey_…` and `skey_…`).

The plugin sends a webhook URL with each charge, so the Omise dashboard needs no webhook setting.
The webhook URL must be HTTPS and public. A local site without a tunnel gets no webhooks, so a
refund stays pending, and a payment settles only when the customer returns to the store.

---

## 2. Settings

| Setting | Description |
|---|---|
| Public Key | Starts with `pkey_`. |
| Secret Key | Starts with `skey_`. The store keeps all of its characters. |
| Webhook Secret | Optional. Omise dashboard: Webhooks. A Base64 string. Test mode and live mode have different secrets. If it is set, a webhook without a valid signature is rejected. |
| Payment options | The other methods that you offer. PromptPay and TrueMoney by default. See [section 3](#3-other-payment-methods). |
| Sandbox Mode | The last setting. Off by default. Turn it on for test keys. See [Sandbox Mode](#sandbox-mode). |

### Sandbox Mode

The store asks Omise whether the account of your Secret Key is live. It does not guess this from the
key text. It asks when you save, and again before a payment (it keeps the answer for 12 hours).

| Sandbox Mode | Omise says | Result |
|---|---|---|
| On | Test account | Allowed |
| On | Live account, or no answer | Refused |
| Off | Live account, or no answer | Allowed |
| Off | Test account | Refused |

Omise cannot say whether the Public Key is a test key. If it does not match the Secret Key, Omise
rejects the charge, and no money moves. A payment that already started is still confirmed and can be
refunded after you change the setting.

### Test data

Use these values only with test keys. Any future expiry date and any CVC work.

| Card | Number | Result |
|---|---|---|
| Visa | `4242 4242 4242 4242` | Success |
| Mastercard | `5555 5555 5555 4444` | Success |
| Visa | `4111 1111 1114 0011` | Declined: `insufficient_fund` |
| Visa | `4111 1111 1112 0013` | Declined: `failed_processing` |
| Visa | `4111 1111 1111 0014` | Declined: `payment_rejected` |

3-D Secure needs Omise support to enable it for your test account (support@omise.co). Without it, a
test charge does not ask for 3-D Secure. See the
[Omise test page](https://docs.omise.co/api-testing) for more cards.

---

## 3. Other payment methods

The payment form always offers cards. In **Payment options**, use **+** to add each other method that you
want, and **x** to remove it. A new store starts with PromptPay and TrueMoney, the common methods in
Thailand. Remove them if your account is in another country or does not have them. A label shows the currency when a method has one.
Your Omise account must have the method enabled. Which methods you can get depends on the country of
your account (ask support@omise.co).

Google Pay and Apple Pay have their own fields. Click the method in the list to open them. Apple Pay
shows "Needs setup" until all its fields have a value. Removing a method keeps the saved values.

| Method | Kind | Extra setup |
|---|---|---|
| Google Pay | Wallet | Google Pay Merchant ID for live payments |
| Apple Pay | Wallet | See [Apple Pay](#apple-pay) |
| GrabPay, TrueMoney, ShopeePay | App or redirect | None |
| Alipay CN, Alipay HK, GCash, DANA, KakaoPay | App or redirect | None |
| Touch 'n Go, Rabbit LINE Pay | App or redirect | None |
| Boost, DuitNow Online Banking/Wallets, DuitNow QR, Malaysia FPX, Maybank QR (MYR) | App or redirect | None |
| Krungsri, Bangkok Bank, KBank, Krungthai, SCB mobile banking (THB) | App or redirect | None |
| Installments (THB, MYR) | Redirect to the bank | None |
| Konbini, Pay-easy, Online Banking in Japan (JPY) | Pay later | None |
| PromptPay (THB), PayNow (SGD) | [QR popup](#qr-popup) | None |

For an app or redirect method, the customer goes to the payment page of that method and then returns
to the store. The store reads the method, amount, and currency from Omise before it charges, and it
refuses a method that is off. The result arrives like a 3-D Secure payment (section 5).

For a pay-later method, Omise shows the payment instructions. The customer can pay for up to 29 days.
The order stays unpaid until the Omise webhook reports the payment, so these methods need a public
HTTPS URL.

### Separate checkout options

The Omise payment form cannot show these methods. Each one that you add is its own option at
checkout, next to Omise, as in the official Omise plugin.

| Method | Currency | How the customer pays |
|---|---|---|
| Atome | THB, SGD, MYR | Redirect. The order needs a phone number. |
| Atome QR | THB | [QR popup](#qr-popup) |
| PayPay | JPY | Redirect |
| ShopeePay App | THB, SGD, MYR | Redirect to the app |
| WeChat Pay | THB | Redirect |
| OCBC Digital | SGD | Redirect to the app |
| TrueMoney QR | THB | [QR popup](#qr-popup) |

- They use the keys, the Webhook Secret, and Sandbox Mode of the Omise settings. Omise must be
  enabled.
- They show on the checkout page only, not in the **Settings → Payments** list. **Payment options** in
  the Omise settings is the only control. A Kirki eCommerce version before 1.0.4 also lists them.
- You cannot change their order. They show after the methods that you put in order.
- After you remove a method, you can still refund its old orders.

### QR popup

PromptPay, PayNow, Atome QR, and TrueMoney QR show a QR code in a popup on the checkout page. The
popup checks the payment every 5 seconds. It goes to the success page when the payment arrives, and
to the failed page when the code expires or the customer clicks **Cancel**. Cancel does not change
the order. A payment that arrives later is still recorded by the webhook. Omise does not support
refunds for PromptPay.

### Apple Pay

Apple Pay works only for Omise accounts in **Singapore**, on a server with PHP cURL, over HTTPS.

1. Ask support@omise.co to enable Apple Pay.
2. In the Omise dashboard, get the Apple Pay merchant ID and the merchant identity certificate.
3. Send your domain to support@omise.co. Put the file that they send at
   `https://your-domain/.well-known/apple-developer-merchantid-domain-association`. The plugin does
   not serve this file.
4. In the Omise settings, add Apple Pay to **Payment options** and paste the merchant ID, the certificate (PEM), and the
   private key (PEM, without a password).

Apple Pay is shown only when all of these values are set. The store uses the certificate to ask Apple
for a merchant session. For this, it writes the certificate and key to temporary files that only the
server user can read, and deletes them when the request ends.

---

## 4. Requirements and limits

- **Currency.** The plugin reads the currencies of your account from Omise and keeps the answer for 12
  hours. If the read fails, the plugin allows every currency for 5 minutes, and Omise rejects a
  currency that your account does not accept. The list depends on the country of your Omise account.
- **Amount.** Omise limits a charge by the country of your account (smallest unit): Thailand
  2000 to 15000000, Japan 100 to 6000000, Singapore 100 to 2000000, Malaysia 100 to 10000000. The plugin
  does not check the range. It shows the reason from Omise.
- **Methods.** See [section 3](#3-other-payment-methods).
- **Public HTTPS URL.** The Omise webhook needs HTTPS with a valid certificate.

---

## 5. Payment flow

1. Checkout stores a random attempt token on the order and opens the Omise.js card form. If the
   customer closes the form, the browser goes to the failed-payment page and the order does not change.
2. After the customer submits the card, the browser posts the token and the attempt token to the store.
   The store checks the attempt token, and then creates the charge on the server with `capture` on.
3. The result decides the next step:
   - **Successful charge:** the store confirms it (step 5).
   - **Pending with a 3-D Secure page:** the customer goes to Omise, authenticates, and returns to the
     store. The store reads the charge (step 5).
   - **Declined:** the order payment is marked failed. The customer sees the failed page.
   - **No clear result** (a timeout or a server error): the order does not change. The customer sees the
     success page, because the card may be charged. A critical log entry holds the Omise reference
     `kirki-omise-<order UUID>-<12 characters>`. Search for it in the Omise dashboard.
4. The Omise webhook reports the result. The store runs no scheduled check. Omise does not guarantee
   that it sends a failed webhook again, and it sends no `charge.complete` event for a card charge
   without 3-D Secure. If an order stays unpaid, check the charge in the Omise dashboard.
5. The return and the webhook use one path. The store reads the charge from Omise, and it requires
   these results:
   - The status is `successful` and `paid` is true.
   - The attempt token in the charge metadata is the one that the order stores.
   - The charge amount and currency equal the order total and currency.
6. The store applies the result once, under an order lock.

No value from the browser or from a webhook body decides the order state. The webhook gives only a
charge ID, and the store reads the charge itself.

| Result | Order | Customer page |
|---|---|---|
| Confirmed | Paid | Success |
| Amount or currency differs | On hold, not paid, critical log entry | Success, because the money moved |
| Charge `failed`, `expired` or `reversed` | Payment failed, unless the order is settled | Failed |
| Charge still pending after the return | No change, critical log entry. The webhook settles it later. | Success |
| Order is cancelled | No change, critical log entry. Refund it in the Omise dashboard. | Failed |
| Second charge on a settled order | No change, critical log entry. Check for a double payment. | Success |

---

## 6. Refunds

A refund from the order screen goes to Omise (`POST /charges/{id}/refunds`) with the amount that you
enter, in the order currency. The refund row stays **pending** with the Omise refund ID. When the
`refund.create` webhook arrives, the store reads the refund and marks the row **completed** if Omise
reports it `closed`. The store runs no scheduled check. If the webhook is lost, or the refund is not
`closed` at that time, the row stays pending. Check it in the Omise dashboard.

| Omise answer | Result |
|---|---|
| Refund created | Pending row until the webhook completes it |
| Error (for example amount too large) | Error with the Omise message. No local refund. |
| No clear result | The store looks for a refund that has this refund row ID in its metadata. If it finds one, the refund continues as accepted. If not, the store shows an error and asks you to check the dashboard. |

Omise limits a charge to fewer than 15 partial refunds, and to 365 days after the charge was captured.
Some payment methods have a shorter period.

---

## 7. Troubleshooting

| Symptom | Check |
|---|---|
| "Omise keys are missing" | Both keys are saved. |
| "Sandbox Mode is off, but Omise reports a test account" | Turn Sandbox Mode on, or use the live keys. |
| "Omise cannot confirm that this is a test account" | The Secret Key is correct, and the server can reach `api.omise.co`. |
| A wallet or app method is missing in the form | It is in **Payment options**, and your Omise account has it. Apple Pay also needs all its settings, and Safari. |
| A separate option (for example PayPay) is missing at checkout | Omise is enabled, the method is in **Payment options**, and the order currency fits. |
| "Atome needs a phone number" | The customer must enter a phone number in the address. |
| "The Omise keys are not valid" | The Secret Key is correct and not rolled in the dashboard. |
| The card form does not open | The Public Key is correct. Check the browser console for an Omise error. |
| Paid at Omise, unpaid in the store | The webhook did not arrive. Check that the store URL is public HTTPS, then update the order by hand. |
| Order is on hold and unpaid | The amount or the currency differs from the order. See the critical log entry. |
| "Omise is not available in <currency>" | Your Omise account does not accept this currency. |
| No webhooks arrive in a local site | Omise needs a public HTTPS URL. Use a tunnel. |
| Refund stays pending | Check the refund in the Omise dashboard. |

---

## 8. Where this differs from the official Omise plugin

This list states what this plugin does not have. It does not compare code with the official Omise
WooCommerce plugin.

- **Fewer payment methods.** There is no TrueMoney wallet with a one-time password, OCBC Pay Anyone,
  Thai internet banking, or PayNext. Payment Links+ is not used.
- **QR codes show in a popup.** The official plugin shows them on the order confirmation page and in
  the order email. This plugin does not put the QR code in an email, so a customer who closes the
  popup cannot open the code again.
- **The form methods do not follow the order currency.** A turned-on method shows in the Omise form
  only when Omise offers it for the order currency.
- **The method list is fixed.** The plugin does not read which methods your account has. A method that
  your account does not have shows an error from Omise.
- **You host the Apple Pay domain file.** The plugin does not serve it.
- **No saved cards or recurring charges.** Kirki eCommerce has no saved card or subscription support.
- **No authorize-then-capture.** Every charge is captured at once.
- **Webhook per charge.** The store sends its webhook URL with each charge. Omise then sends the events of
  that charge only to this URL, and not to the static endpoint of your dashboard.
- **The webhook signature check is optional.** The store never trusts the webhook body. It reads the charge
  from Omise with your Secret Key. If you also set the Webhook Secret, the store checks the
  `Omise-Signature` header (HMAC-SHA256 of `<timestamp>.<body>`) and rejects a webhook with no valid
  signature. The store does not check the timestamp age, so a retried webhook is still accepted.
- **No fee tracking.** The Omise docs do not say which currency the charge fee uses, so the plugin does not
  record it.
- **No scheduled checks.** Only the webhook and the customer's return update a payment, and only the
  webhook completes a refund.
- **No automatic recovery of a charge with no result.** The store cannot find the charge by its
  reference. The log entry gives the reference, and you check the Omise dashboard.
