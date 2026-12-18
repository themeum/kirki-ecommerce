# PayHere Payments

The `kirki-ecommerce-payhere` plugin takes payments through a PayHere (Sri Lanka) account, with the
PayHere **Checkout API** and the **hosted PayHere payment page**. The store sends the shopper to the
PayHere page with a signed form. The shopper pays there (cards, HelaPay, mobile wallets, as set in
your PayHere account) and then returns to the store. Card and wallet data never touch the store. The
store marks an order paid only from a PayHere payment notification that carries a valid signature
and has the exact order amount and currency.

> **Status:** this page follows the PayHere documentation of 4 Sep 2026. The sandbox checks of the
> change `add-payhere-payment-gateway` are not done yet. Points that the PayHere docs do not answer
> are marked "not confirmed" below.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Troubleshooting](#6-troubleshooting)
- [7. Where this differs from the official PayHere plugin](#7-where-this-differs-from-the-official-payhere-plugin)

---

## 1. Quick start

1. Open a PayHere **sandbox** account at `sandbox.payhere.lk`. The sandbox has its own Merchant ID,
   secrets and API keys. You cannot convert it to a live account.
2. In the sandbox portal, go to **Integrations**. Copy the **Merchant ID**. Click **Add Domain/App**,
   enter the domain of your store (for example `shop.example.com`), and wait for the approval. Then
   copy the **Merchant Secret** that is shown next to the domain.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open PayHere in **Settings → Payments**. Enter the Merchant ID and the Merchant Secret, keep
   **Sandbox Mode** on, and save.
5. Make the **phone number required at checkout**. PayHere needs a valid phone number for each
   payment.
6. Make a test order in LKR (or in USD, EUR, GBP or AUD if your sandbox account takes them). Pay on
   the PayHere page with a test card (see [section 2](#sandbox-test-data)).
7. When the test passes, go live: enter the live Merchant ID and the secret of your live domain, turn
   **Sandbox Mode** off, and save.

The store needs a **public HTTPS address**, because PayHere sends the payment notification to it. For
a local site in development, use a tunnel and set `KECOM_WEBHOOK_BASE_URL`.

---

## 2. Settings

| Setting | Description |
|---|---|
| Merchant ID | From **PayHere → Integrations**. It belongs to your account. |
| Merchant Secret | The secret of the **domain** of this store, from **PayHere → Integrations**. It does not belong to the account: a new domain needs its own record and its own secret. Keep one Integration record per domain, because PayHere does not support duplicates. The field hides the saved value. |
| App ID | **Optional. Only for refunds.** From **PayHere → Settings → API Keys**. Create a key and tick the **Automated Charging API** permission. |
| App Secret | **Optional. Only for refunds.** The secret of the API key above. |
| Sandbox Mode | On: the store uses `sandbox.payhere.lk` and needs sandbox credentials. Off: the store uses `www.payhere.lk` and needs live credentials. A store that never saved this setting uses the sandbox. |

The settings have no webhook field. The store sends the notification address with each payment, so
the edit dialog shows no webhook URL.

### Sandbox test data

PayHere simulates the payments of the sandbox. Use these cards on the PayHere page (any name, any
CVV, any valid expiry date):

| Result | Visa | MasterCard | Amex |
|---|---|---|---|
| Success | `4916217501611292` | `5307732125531191` | `346781005510225` |
| Insufficient funds | `4024007194349121` | `5459051433777487` | `370787711978928` |
| Limit exceeded | `4929119799365646` | `5491182243178283` | `340701811823469` |
| Do not honor | `4929768900837248` | `5388172137367973` | `374664175202812` |
| Network error | `4024007120869333` | `5237980565185003` | `373433500205887` |

Any other card gives a failed payment.

---

## 3. Requirements and limits

- **Currencies:** LKR, USD, EUR, GBP and AUD. These are the five that PayHere publishes. Checkout
  offers PayHere only for orders in one of them (see [Payments](payments.md), section 6). Your plan
  limits them further: PayHere LITE takes only LKR and USD, and PayHere GOV takes only LKR. For a
  currency that your plan does not take, PayHere refuses the payment on its own page.
- **Amount limits** depend on your plan (per payment: LITE Rs. 50,000, PLUS Rs. 250,000, PREMIUM and
  EDU Rs. 1,000,000). A payment over the limit shows an "Over Limit" error on the PayHere page.
- **Domain.** The payment must start from the domain that you registered in PayHere, with the secret of
  that domain. The store must be served over HTTPS.
- **Phone number and email.** PayHere needs a valid email address and a valid phone number. HelaPay
  fails without them. The store sends what the order holds and cannot make the phone number
  required: make it required in the checkout settings. Not confirmed: what PayHere shows for a card
  payment with an empty phone number.
- **Text values.** The store removes emojis, symbols and script tags from the name, the address, the
  city and the item text before it sends them, because PayHere refuses them.
- **Referer header.** PayHere refuses a payment whose browser request has no `Referer` header, and
  Kirki eCommerce serves the checkout page with a no-referrer policy for privacy. The payment form
  therefore sets the referrer policy to `origin` before it is posted. The browser then sends only the
  address of your store (for example `https://shop.example.com/`), never the checkout page or the
  order link. Not confirmed with PayHere yet.
- **Live API access for refunds.** PayHere accepts requests to its live Merchant API only from server
  IP addresses that it allow-listed. Email the public IP address of your server to
  `support@payhere.lk` before you refund in live mode. A host whose IP address changes can break
  refunds.

---

## 4. Payment flow

1. The shopper places the order. The store makes a new attempt ID (`<order ID>-<12 characters>`), saves
   it with the order, and sends the shopper to the PayHere page with a signed form. The form carries
   the Merchant ID, the attempt ID, the amount with two decimals, the currency, the customer details,
   the return addresses and a `hash`. The Merchant Secret never leaves your server.
2. The shopper pays on the PayHere page.
3. PayHere sends a **payment notification** to the store, and sends the shopper back to the store.
4. The store checks the notification: the `md5sig` signature must match (it is computed from the
   merchant ID, the order ID, the amount, the currency, the status code and your Merchant Secret), the
   merchant ID must be yours, and the attempt ID must be the one that the order holds. Then it
   compares the amount and the currency with the order. If all match, it marks the order paid and
   saves the PayHere payment ID as the transaction ID.

PayHere sends **no payment state** on the browser return, so the return never changes an order. It only
sends the shopper to the success page (after a success return) or to the failed page (after the
shopper cancels). The shopper can reach the success page a moment before the notification marks the
order paid.

### What each status does

| PayHere status | What the store does |
|---|---|
| `2` success | Marks the order paid, once. |
| `0` pending | Nothing. The order stays unpaid. |
| `-1` canceled | Nothing. The order stays unpaid. |
| `-2` failed | Marks an unpaid order **failed**, once. A later success for the same attempt still marks it paid. A paid, refunded or cancelled order never changes. |
| `-3` chargedback | Nothing changes. The store writes a critical log entry. Check the PayHere dashboard. |

A notification with a wrong or missing signature changes nothing, and the store answers with an error.

### Payments on hold

If the amount or the currency of a success notification differs from the order, the store puts the
order on hold and writes a critical log entry with both values. Check the payment in the PayHere
dashboard. If the payment is real and the order is cancelled, the store changes nothing and logs
that you must refund the payment in PayHere.

### Second attempt on one order

If the shopper starts a second payment for the same order, the store makes a new attempt ID and keeps
only the newest one. A payment of the **older** attempt changes nothing. The store writes a critical
log entry, and you see the payment in the PayHere dashboard. Resolve that order by hand, or refund the
payment in PayHere.

### Lost notifications

PayHere does not document how many times it sends a notification again, or when. The plugin has no
scheduled check for payments. If a notification is lost (for example, the store was down), a paid
payment stays unpaid in the store. Check the **Payments** page of the PayHere portal, and mark the
order paid by hand.

---

## 5. Refunds

An admin can refund a PayHere card payment from the order page. The store asks PayHere to refund the
payment. This needs the **App ID** and the **App Secret** in the settings.

- **Cards only.** PayHere refunds Visa, MasterCard, Amex, Discover and Diners payments. It cannot refund
  Frimi, Genie, eZcash, mCash or Vishwa payments. The store refuses a refund of those payments with a
  message. Refund them by bank transfer.
- **Full or partial.** A refund of the whole order total is sent with no amount. Any other refund is
  sent with its amount. Not confirmed: whether PayHere takes several partial refunds for one payment.
- **The refund stays pending.** PayHere sends no refund notification. After PayHere accepts the
  request, the refund shows as pending in the store, and the store checks the payment in PayHere
  after 1 minute, 1 hour, 6 hours, 1 day, 3 days and 7 days. When PayHere shows the payment as
  **refunded**, the store completes the refund. A same-day refund is a void and is quick. A later
  refund waits until PayHere recovers the money from your account, so it can take days.
- **After the last check** the store writes a warning and the refund stays pending. Check the payment
  in PayHere, and complete the refund by hand if PayHere finished it. Not confirmed: which status
  PayHere shows for a partial refund, so a partial refund may need this manual step.
- **No clear answer.** If PayHere gives no clear answer to a **full** refund, the store reads the
  payment. If PayHere shows it as refund requested, refund processing or refunded, the store counts
  the refund as accepted. Otherwise the refund fails with "PayHere did not confirm the refund. Check
  the PayHere dashboard before you try again." For a **partial** refund the store cannot tell, so it
  always fails with that message. Check the PayHere dashboard before you try again, because PayHere
  has no repeat protection for refunds.
- **Access denied.** HTTP 401 from PayHere means the API key does not allow the domain of the store,
  or (in live mode) PayHere has not allow-listed the IP address of the server. In sandbox mode, set
  the allowed domain of the API key to `*`.

---

## 6. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| PayHere shows "Unauthorized Payment Request" | The hash or the domain was refused. Check that the Merchant Secret is the one of **this** domain, that the domain has exactly one Integration record, that the payment starts from that domain, and that the browser sent a `Referer` header. |
| PayHere shows "Unexpected Error Occurred (PH-0022)" | The live form address must be `https://www.payhere.lk/pay/checkout`. The plugin uses it, so check that no customization changed it. |
| PayHere shows "Something went wrong" | The payment form held an invalid or incomplete value. Check the customer details of the order (the store removes emojis and script tags already). |
| A HelaPay payment fails | PayHere needs a valid email address and a valid phone number. Make the phone number required at checkout. |
| "PayHere Payment Error: The PayHere Merchant ID or Merchant Secret is missing." | Enter both in the settings. |
| PayHere is not offered for an order | The order is not in LKR, USD, EUR, GBP or AUD. |
| PayHere shows "Over Limit" | The amount is above the limit of your plan, or the monthly limit is used. Upgrade the plan. |
| The shopper paid, but the order stays unpaid | The notification did not arrive, or it failed the signature check. Read the store log. A warning "has no valid signature" means the Merchant Secret does not match the domain, or the mode is wrong. A critical entry "older attempt" is described in section 4. A public HTTPS store is required. |
| The notification never arrives in the sandbox | PayHere must reach the store from the internet (it cannot reach `localhost`). Use a tunnel and `KECOM_WEBHOOK_BASE_URL` for a local site. |
| Refund error "The PayHere App ID and App Secret are missing" | Add the API key to the settings, or refund in the PayHere dashboard. |
| Refund error "PayHere denied access" | See "Access denied" in section 5. |
| Refund error "PayHere refunds only card payments" | The shopper paid with a wallet. Refund it by bank transfer. |
| A refund stays pending | See "After the last check" in section 5. |

---

## 7. Where this differs from the official PayHere plugin

The official PayHere WooCommerce plugin is a different product with more features. These are the gaps
of this plugin:

- **No on-site checkout.** The shopper always goes to the PayHere page. The plugin does not use
  `payhere.js` (the pop-up).
- **No Hold on Card.** The plugin takes the payment at once. It has no Authorize and Capture.
- **No recurring payments, no subscriptions and no saved cards.** It does not use the Recurring,
  Preapproval or Charging APIs.
- **No line items.** The PayHere page shows one item ("Order #1234") and the total, not the products.
- **No payment method shortcut.** The plugin does not send `payment_method`, so the shopper always
  chooses the method on the PayHere page.
- **The notification signature is the only proof.** The plugin does not ask PayHere for the payment
  (the Retrieval API needs the optional App credentials, and it shows successful payments only).
  The notification is signed with your Merchant Secret, and the store checks the amount and the
  currency against the order.
- **No scheduled check for payments.** A lost notification is not found later (section 4).
- **A failed notification fails the order.** The official plugin does the same, but the store marks the
  order paid again if the same attempt later succeeds.
- **No fee.** The notification does not carry PayHere's fee, so the store does not record one.
- **No chargeback state.** A chargeback writes a critical log entry only (section 4).
- **Wallet refunds are not possible.** PayHere refunds cards only (section 5).
- **Older attempt of an order.** The store follows only the newest attempt of an order (section 4).
- **Unsigned notification fields.** The plugin does not use `captured_amount`, which the official
  plugin reads and PayHere does not document.
