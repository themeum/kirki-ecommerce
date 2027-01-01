# PayTabs Payments

The `kirki-ecommerce-paytabs` plugin takes payments through a PayTabs merchant account, with the
PayTabs **Hosted Payment Page**. The store creates a payment page and sends the shopper to it. The
shopper pays there and returns to the store. Card data never touches the store. The store marks an
order paid only when the PayTabs Query API reports an authorised sale, and the cart ID, the amount
and the currency match the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Webhooks](#6-webhooks)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official PayTabs plugin](#8-where-this-differs-from-the-official-paytabs-plugin)

---

## 1. Quick start

1. Open a PayTabs merchant account and use a **test profile**.
2. In the PayTabs dashboard, copy the **Profile ID**, and the **Server Key** from
   **Developers → Key management**.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open PayTabs in **Settings → Payments**. Select your region, enter the profile ID and the server
   key, and save.
5. Set up the IPN ([section 6](#6-webhooks)).
6. Make a test order and pay with a card from the PayTabs
   [test cards](https://support.paytabs.com/en/support/solutions/articles/60000712315-what-are-the-test-cards-available-to-perform-payments-)
   page.
7. When the test passes, enter the profile ID and server key of your **live profile**, and set up
   the IPN on that profile.

---

## 2. Settings

| Setting | Description |
|---|---|
| Region | The region where your PayTabs account is registered. It selects the PayTabs host. A server key works only in its own region. |
| Profile ID | The number of your PayTabs profile. |
| Server Key | The server key of that profile. The store keeps every character, and the field hides the saved value. It also signs every message that PayTabs sends to the store. |

There is no Sandbox Mode switch. A test profile and a live profile use the same host, so the
profile that you enter selects the mode.

| Region | Host |
|---|---|
| United Arab Emirates | `secure.paytabs.com` |
| Saudi Arabia | `secure.paytabs.sa` |
| Egypt | `secure-egypt.paytabs.com` |
| Oman | `secure-oman.paytabs.com` |
| Jordan | `secure-jordan.paytabs.com` |
| Kuwait | `secure-kuwait.paytabs.com` |
| Qatar | `secure-doha.paytabs.com` |
| Iraq | `secure-iraq.paytabs.com` |
| Morocco | `secure-morocco.paytabs.com` |
| Global | `secure-global.paytabs.com` |

---

## 3. Requirements and limits

- **Public HTTPS site.** PayTabs returns the shopper and sends webhooks only to an HTTPS URL. In
  dev mode, set `KECOM_WEBHOOK_BASE_URL` to a tunnel URL.
- **URL length.** PayTabs takes a return URL of at most 255 characters.
- **Currencies.** The store declares no currency list, because the currencies depend on your PayTabs
  account. When PayTabs refuses a currency, the payment does not start, and the reason is logged.
- **Amounts.** The store sends the order total with the decimal places of the currency.
- **Customer.** The store sends the name, email, phone and address, from the billing address, then
  the shipping address. A value that PayTabs does not accept is left out (for example a state that
  is not a 2-letter code), and PayTabs asks the shopper for it.

---

## 4. Payment flow

1. The shopper places the order. The store creates a PayTabs sale with a new cart ID
   (`<order id>-<random>`) and redirects the shopper to PayTabs.
2. PayTabs posts the shopper back to the store, and also sends a webhook.
3. Each of these makes the store ask the Query API. The message itself is never trusted.

| PayTabs status | What the store does |
|---|---|
| `A` Authorised | Marks the order paid. If the amount or currency differs, puts the order on hold instead. |
| `H` Hold (fraud review) | Puts the order on hold. When PayTabs authorises it, the order becomes paid and stays on hold, so resume it yourself. When PayTabs declines it, check the order and cancel it yourself. |
| `P` Pending | No change. |
| `D`, `E`, `V`, `X`, `C` | Checks every transaction of the cart ID. If none is authorised or open, marks the payment failed. |

The shopper sees the success page when the payment is confirmed, held, or has no clear result, so
that they do not pay twice. Otherwise they see the failed page.

**There is no scheduled check.** The store learns the result only from the shopper's return and from
PayTabs webhooks.

---

## 5. Refunds

Refund an order in the store admin. Full and partial refunds are sent to PayTabs.

- A refund that PayTabs accepts is **pending** in the store. The PayTabs webhook of the refund
  completes it, or marks it **failed** when PayTabs declines it.
- A refund that PayTabs refuses becomes **failed**, and the order timeline shows the reason.
- If PayTabs gives no clear answer, the store looks the refund up. If it cannot find it, **check the
  PayTabs dashboard before you try again**. PayTabs blocks an identical request for only 2 minutes.

---

## 6. Webhooks

The store uses the PayTabs **IPN** (Instant Payment Notification), with the per-request
**callback** as a fallback. Both go to the same store URL.

- **IPN (primary).** You set it up in the dashboard. PayTabs sends it again, up to 5 times, until
  the store accepts it.
- **Callback (fallback).** The store asks for it with each payment and refund, so it needs no
  setup. PayTabs sends it only once.

To set up the IPN:

1. Copy the webhook URL from the PayTabs settings in the store.
2. In the PayTabs dashboard, go to **Developers → Payment Notification → Configuration**.
3. Add the URL as the IPN URL, select the **Default Web** format, and select **Enable Callback**.

**Select "Enable Callback".** With "Disable Callback", PayTabs ignores your IPN for every request
that asks for a callback, which is every request from this store. Payments still work through the
callback, but a lost message is not sent again.

The store accepts a message only when its `Signature` header matches the server key of the settings.

---

## 7. Troubleshooting

| Problem | Cause and fix |
|---|---|
| The payment does not start, and the log says that authentication failed | The region, profile ID and server key do not belong together. |
| "Invalid card number" for a test card | The settings use a live profile. Test cards work only on a test profile, and live cards only on a live profile. |
| An order stays unpaid, but PayTabs shows it as authorised | No webhook reached the store, and the shopper did not return. Check that the site is public and the IPN is set up. Mark the order paid by hand. |
| The log says "PayTabs webhook has no valid signature" | The server key in the store is not the key of the profile that sends the webhook. |
| A refund stays pending | The webhook of the refund did not reach the store. Check the refund in the PayTabs dashboard. |

---

## 8. Where this differs from the official PayTabs plugin

This plugin does less than the PayTabs WooCommerce plugin:

- Only the hosted payment page. No payment form inside the store page.
- No saved cards, no recurring charges, and no separate checkout option per payment method.
- No authorize-then-capture. Every payment is a sale.
- No invoices or PayLinks.
- No scheduled status check, and no button to check one payment.
- A refund made in the PayTabs dashboard shows in the store only if PayTabs sends an IPN for it. The
  PayTabs docs do not confirm that. Check it with a test refund.
