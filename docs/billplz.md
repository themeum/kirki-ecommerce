# Billplz Payments

The `kirki-ecommerce-billplz` plugin takes payments in Malaysian ringgit (MYR) through a Billplz
account, with the Billplz **Bill API (v3)** and the **hosted bill page**. The store creates a bill and
sends the shopper to the Billplz page. The shopper pays there (FPX online banking, cards or
e-wallets, as set in your Billplz collection) and then returns to the store. Card and bank data never
touch the store. The store marks an order paid only when the Billplz API reports the bill as paid,
in your collection, for the exact order total.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. Requirements and limits](#3-requirements-and-limits)
- [4. Payment flow](#4-payment-flow)
- [5. Callback](#5-callback)
- [6. Refunds](#6-refunds)
- [7. Troubleshooting](#7-troubleshooting)
- [8. Where this differs from the official Billplz plugin](#8-where-this-differs-from-the-official-billplz-plugin)

---

## 1. Quick start

1. Open a Billplz sandbox account at `billplz-sandbox.com`. The sandbox has its own keys and its own
   collections.
2. In the sandbox dashboard, go to **Settings → Keys & Integration** and copy the **API Secret Key**.
3. Go to **Collections**, create a collection (or use the default one), and copy its ID.
4. Install and activate the plugin. Add it from **Settings → Payments → Payment Gateways**.
5. Open Billplz in **Settings → Payments**. Enter the secret key and the collection ID, keep
   **Sandbox Mode** on, and save.
6. Make a test order in MYR. On the Billplz page, choose **Billplz** (the payment simulator) and
   press **Successful payment** or **Failed payment**.
7. When the test passes, go live: enter the live secret key and the live collection ID, turn
   **Sandbox Mode** off, and save.

The store needs a public HTTPS address, because Billplz sends the payment callback to it. For a local
site in development, use a tunnel and set `KECOM_WEBHOOK_BASE_URL`.

---

## 2. Settings

| Setting | Description |
|---|---|
| Secret Key | The API secret key, from **Billplz → Settings → Keys & Integration**. The store keeps every character, and the field hides the saved value. |
| Collection ID | The collection that holds the bills of the store, from **Billplz → Collections**. A collection of the sandbox account does not exist in the live account, so enter a new ID when you go live. |
| Sandbox Mode | On: the store calls `billplz-sandbox.com` and needs a sandbox key. Off: the store calls `billplz.com` and needs a live key. A store that never saved this setting uses the sandbox. |

The settings have no webhook field. Billplz takes the callback address on each bill, so the store
sets it for you and the edit dialog shows no webhook URL.

---

## 3. Requirements and limits

- **Currency:** MYR only. Checkout offers Billplz only for orders in MYR, and an order in another
  currency cannot use it (see [Payments](payments.md), section 6). The payment fails with an error
  before any call to Billplz.
- **Public HTTPS store.** Billplz sends the callback from its servers, so a store that Billplz cannot
  reach gets no callback. The browser return still works.
- **API version:** the plugin uses the Billplz Bill API **v3**. Billplz calls v3 "no longer in active
  development", but it works and it is the only version that has Create Bill.
- **Amount:** the store sends the order total in sen (RM 10.50 is `1050`). Billplz accepts any
  positive integer. The payment methods on the bill page can have their own minimum.
- **Customer:** Billplz needs a name and an email. The store takes them from the billing details,
  then the shipping details, then the customer, and cuts the name to 255 characters. The store sends
  no phone number, because Billplz refuses a bill whose number it cannot read.
- **Rate limit:** Billplz limits reads of its API (its docs give 100 or 10 reads each 5 minutes).
  The store reads a bill only when an order holds that bill, and at most once for each callback or
  return, so a normal store stays below the limit.

---

## 4. Payment flow

1. The shopper places the order. The store creates a Billplz bill in your collection and saves the
   bill ID with the order. The order shows `billplz:<bill ID>` as its transaction ID until it is
   paid.
2. The shopper pays on the Billplz page.
3. Billplz sends the callback to the store, and sends the shopper back to the store.
4. For each of them, the store asks Billplz for the bill. When the bill is paid, in your collection,
   for the exact order total, the store marks the order paid and saves the bill ID as the
   transaction ID. The callback, the return and the values on their URLs are only hints; the answer
   of Billplz decides.
5. The shopper sees the success page when the bill is paid, and the failed page when it is not.

The callback and the return can arrive in any order and at the same time. The store settles the order
once.

### Failed payments

Billplz keeps the bill open after a failed payment, and the shopper can pay again on the same page.
Because of this, the store **never marks an order failed** from the return or the callback. A failed
or abandoned payment leaves the order unpaid. If the shopper pays the same bill later, the callback
settles the order.

### Payments on hold

If the paid amount differs from the order total, the store puts the order on hold and writes a
critical log entry with both amounts. Check the payment in the Billplz dashboard. If the bill is paid
and the order is cancelled, the store changes nothing and logs that you must refund the payment in
Billplz.

### Unclear results

When Billplz gives no clear answer to the bill query, the order does not change. The shopper goes to
the success page (the money may have moved) and the store writes a critical log entry. Billplz sends
the callback again (see [section 5](#5-callback)).

### Second attempt on one order

If the shopper starts a second payment for the same order, the store creates a new bill and keeps
only the newest one. A payment of the **older** bill finds no order. The store logs a warning, and
you see the payment in the Billplz dashboard. Resolve that order by hand, or refund the payment in
Billplz.

---

## 5. Callback

Billplz sends a POST to the store when a bill is paid. It needs a `200` answer within 20 seconds, and
it sends again after 15 seconds, 15 minutes, 15 minutes and 24 hours (5 attempts in total), each with
up to 5 minutes of delay. Then Billplz drops it. Each failed attempt lowers the webhook rank of your
account.

The store answers `200` when it settled the order, ignored the callback on purpose (a bill that it does
not know, a bill that is not paid), or logged a problem that a new callback cannot change. It answers
`400` only when Billplz gave no clear answer to the bill query, so Billplz sends it again.

The store does not check the `x_signature` value of a callback. It does not need to, because it
reads the bill from Billplz with your secret key before it changes an order. A forged callback cannot
mark an order paid.

**Limit:** the plugin has no scheduled check. If the return **and** all 5 callbacks fail (for example,
the store is down for more than a day), a paid bill stays unpaid in the store. Check the Billplz
dashboard, and resolve the order by hand. Billplz sends no callback for a failed or abandoned bill.

---

## 6. Refunds

Billplz has no refund API for bills, so the store cannot send the money back. You can still record the
refund:

1. Refund the order in the store. The refund is **pending**, and no call goes to Billplz.
2. Refund the payment in the Billplz dashboard.
3. **Complete** the refund in the store. If you do not send the money, **cancel** it.

This needs Kirki eCommerce 1.1.1 and version 1.0.1 of the Billplz plugin. With an older version, a refund
of a Billplz order fails with "Billplz cannot refund through the store. Refund the payment in the Billplz
dashboard." and the store creates no refund. See [Order Refunds](refunds.md).

---

## 7. Troubleshooting

| Symptom | Cause and fix |
|---|---|
| Checkout shows "Billplz Payment Error: Access denied Check the secret key and Sandbox Mode." | The key does not match the mode. A sandbox key works only with Sandbox Mode on, and a live key only with it off. |
| "ActiveRecord::RecordNotFound" when the order is placed | The collection ID does not exist in this account or mode. Copy the ID from **Collections** of the same account. |
| "The Billplz collection ID is missing." | Enter the Collection ID in the settings. |
| Billplz is not offered for an order | The order is not in MYR. |
| The shopper paid, but the order stays unpaid | Read the store log. A warning "callback has no matching order" means a payment of an older bill (see section 4). A warning "cannot be read" means the key or the mode changed after the order. Check the bill in the Billplz dashboard. |
| The callback never arrives in the sandbox | Billplz must reach the store from the internet. Use a tunnel and `KECOM_WEBHOOK_BASE_URL` for a local site. |
| Critical log "paid in another collection" | The bill belongs to a collection other than the one in the settings. The store does not accept it. |

---

## 8. Where this differs from the official Billplz plugin

- **Hosted page only.** The store sends no bank code, so the shopper always picks the payment method
  on the Billplz page. The store does not use `auto_submit`.
- **No refund through the store.** Billplz has no refund API for bills. The store only records the refund
  (section 6).
- **No X Signature check.** The official modules verify the signature. The store asks Billplz for the
  bill instead (section 5). You do not need to enable **X Signature Payment Completion**, and the
  store ignores the key.
- **No failed order state.** The store never fails an order because of a Billplz payment, so an
  abandoned order stays unpaid (section 4).
- **No scheduled check.** A paid bill whose return and callbacks were all lost is not found later
  (section 5).
- **Older bill of an order.** The store follows only the newest bill of an order (section 4).
- **No phone, no bill delivery.** The store sends no mobile number, and it leaves the Billplz
  `deliver` option at its default (off). Billplz does not email or text the shopper a bill.
- **MYR only, no conversion.** Billplz bills are in ringgit, and the store does not convert.
- **No Payment Orders, split rules, recurring payments or saved cards.**
- **Collections are not created by the store.** You create the collection in Billplz and enter its ID.
