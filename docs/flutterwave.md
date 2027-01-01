# Flutterwave Payments

The `kirki-ecommerce-flutterwave` plugin takes payments through a Flutterwave merchant account, with
the Flutterwave **v3 API** and the **hosted payment page** (Flutterwave Standard). The shopper pays
on the Flutterwave page and then returns to the store. Card data never touches the store. The store
marks an order paid only when the Flutterwave API reports a successful transaction whose reference,
amount and currency match the order.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Refunds](#5-refunds)
- [6. Webhooks](#6-webhooks)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Flutterwave plugin](#8-where-this-differs-from-the-official-flutterwave-plugin)

---

## 1. Quick start

1. Open a Flutterwave account and switch the dashboard to test mode.
2. Copy the test secret key from **Settings → API Keys**.
3. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
4. Open Flutterwave in **Settings → Payments** and copy the webhook URL.
5. In the Flutterwave dashboard, go to **Settings → Webhooks**. Paste the URL, enter a long random
   **secret hash**, turn **webhook retries** on, and save.
6. In the store, enter the secret key and the same secret hash, and save.
7. Make a test order and pay with a test card ([section 2](#2-settings)).
8. To go live, switch the dashboard to live mode, repeat step 5 there, and enter the live secret key.

---

## 2. Settings

| Setting | Description |
|---|---|
| Secret Key | From **Settings → API Keys**. A key that starts with `FLWSECK_TEST` takes test payments; a live key takes real payments. There is no separate Sandbox Mode switch. |
| Secret Hash | The value that you entered in **Settings → Webhooks**. Without it, the store rejects every webhook. |

Test cards, from the Flutterwave testing page:

| Card | Expiry | CVV | PIN | OTP | Result |
|---|---|---|---|---|---|
| 5531 8866 5214 2950 | 09/32 | 564 | 3310 | 12345 | Success |
| 4187 4274 1556 4246 | 09/32 | 828 | 3310 | 12345 | Success (3-D Secure) |
| 5143 0105 2233 9965 | 08/32 | 276 | 3310 | 12345 | Declined |

---

## 3. Requirements and limits

- **Host.** The store calls `https://api.flutterwave.com/v3` on port 443.
- **Public HTTPS site.** Flutterwave must reach the webhook URL. In dev mode, set
  `KECOM_WEBHOOK_BASE_URL` to a tunnel URL.
- **Currencies.** The store declares no currency list, because the accepted currencies depend on
  your account and the payment method. When Flutterwave refuses a currency, the payment does not
  start, and the reason is logged.
- **Payment methods.** The Flutterwave dashboard decides which methods the page offers.
- **Customer.** The store sends the email, the name and the phone, from the billing address, then
  the shipping address, then the customer.
- **No scheduled checks.** The store depends on the return and the webhook.

---

## 4. Payment flow

1. The shopper places the order. The store makes a reference (the order ID and a random part),
   creates a hosted payment, and sends the shopper to the Flutterwave page.
2. The shopper pays. After a declined card, the shopper can try again on the same page.
3. Flutterwave sends the shopper back to the store. **The store reads the transaction from the API
   at once.** It does not trust the status in the return URL.
4. Flutterwave also sends a webhook. The store checks the secret hash and reads the transaction from
   the API again. The order is paid once.

| Flutterwave answer on return | Order | Shopper page |
|---|---|---|
| `successful` and matches | Paid | Success |
| `successful`, amount or currency differs | On hold | Success |
| `pending` | No change | Success |
| `failed` | Payment failed | Failed |
| No transaction (cancelled) | No change | Failed |
| No clear answer | No change, critical log | Success |

The store compares the `amount` of the transaction, not `charged_amount`, so a fee that the
customer pays does not hold the order. The Flutterwave fee (`app_fee`) is recorded on the order.

**Lost payment.** If the shopper never returns and every webhook attempt fails, the order stays
unpaid although Flutterwave has the money. Check the Flutterwave dashboard. Resend the webhook
from the transaction there, or mark the order paid by hand.

---

## 5. Refunds

Refund an order from the order page. Full and partial refunds work.

- An accepted refund stays **pending** in the store. The refund webhook completes it, or marks it
  **failed** when Flutterwave reports that. Flutterwave can take 3 to 15 working days.
- A refund that Flutterwave refuses becomes **failed**, and the order timeline shows the reason.
- A refund webhook for a refund that the store does not have, for example one from the Flutterwave
  dashboard, records a new completed refund.
- If the refund webhook does not arrive, the refund stays pending. Check it in the Flutterwave
  dashboard.
- **If you see "Flutterwave did not confirm the refund", check the dashboard before you try again.**
  Flutterwave has no way to detect a repeated refund request, so a second attempt can refund twice.

---

## 6. Webhooks

You set up the webhook in the Flutterwave dashboard ([section 1](#1-quick-start)). Flutterwave sends
the secret hash in the `verif-hash` header.

| Webhook | Action |
|---|---|
| Secret hash wrong or missing | Rejected (HTTP 400). Nothing changes. |
| `charge.completed`, successful | Read the transaction from the API and confirm it. |
| `charge.completed`, failed | No change, because the shopper can try again. |
| Refund | Complete the refund or mark it failed, or record a refund that the store does not have. |
| Any other event | No action. |

The store answers HTTP 400 when the Flutterwave API gives no clear result, so Flutterwave sends the
webhook again: 3 times, 30 minutes apart, when retries are on.

---

## 7. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| "Check the secret key" | The key is wrong or was revoked. Copy it again from **Settings → API Keys**. |
| Log: "Flutterwave webhook has no valid secret hash" | The Secret Hash in the store differs from the one in the dashboard, or one is empty. Test and live mode have separate webhook settings. |
| A paid order stays unpaid | See "Lost payment" in [section 4](#4-payment-flow). |
| A refund stays pending | The refund webhook did not arrive. See [section 5](#5-refunds). |
| An order is on hold after payment | The paid amount or currency differs from the order. Check the transaction, then accept it or refund it. |

Log entries start with "Flutterwave". They never hold the secret key, the secret hash, or card data.

---

## 8. Where this differs from the official Flutterwave plugin

Flutterwave's own plugin does more. This plugin has none of the following:

- **No popup (inline) checkout.** The shopper always pays on the Flutterwave page.
- **No saved cards, subscriptions, payment plans or split payments.**
- **No payment method selection in the store.** Use the Flutterwave dashboard.
- **No scheduled checks.** A payment or refund whose webhooks are all lost stays open until you fix
  it by hand.
- **No dispute handling.** Handle chargebacks in the Flutterwave dashboard.
- **The refund webhook is little documented by Flutterwave.** It is not yet confirmed against a real
  account. Check your first refund in the Flutterwave dashboard.
