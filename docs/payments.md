# Payment Methods

The ways a shopper can pay at checkout. Each one is a **payment method** under
**Settings → Payments**. A method is either **online** (a gateway such as PayPal
takes the payment) or **offline** (a manual method such as Cash on Delivery or
Bank Transfer, where the payment happens outside the store).

The order of the list on the settings page is the order shoppers see at
checkout. Section 3 explains how that order is kept.

- [1. Quick start](#1-quick-start)
- [2. The payment methods list](#2-the-payment-methods-list)
- [3. Changing the order](#3-changing-the-order)
- [4. The order API](#4-the-order-api)
- [5. Methods added by other plugins](#5-methods-added-by-other-plugins)
- [6. Currency support](#6-currency-support)
- [7. The webhook URL](#7-the-webhook-url)
- [8. Where this differs from WooCommerce](#8-where-this-differs-from-woocommerce)

---

## 1. Quick start

1. Go to **Settings → Payments**.
2. Click **Add**. The **Add a payment method** dialog opens (section 2).
3. Move the pointer over a manual method or a gateway and click **Add**.
4. Move the pointer over a row and turn on its switch. Only enabled methods
   show at checkout.
5. To change the order, drag a row by its handle (section 3).

---

## 2. The payment methods list

Each method is one row: its icon and name at the left. When you move the
pointer over a row, or move keyboard focus into it:

- a **drag handle** replaces the icon, and
- three controls show at the right: **Delete**, **Edit** and the **enable/disable
  switch**.

On a touch screen, which cannot hover, the handle and the controls always show.

| Control | Offline method | PayPal |
|---|---|---|
| Delete | Asks for confirmation, then deletes the method. This cannot be undone. | Asks for confirmation, then removes PayPal from the list. See "Removing PayPal" below. |
| Edit | Opens the manual payment dialog. | Opens the gateway settings dialog. |
| Switch | Enables or disables the method at checkout. | Same. |

The switch saves at once. There is no **Save** button on this page.

When the list has no methods (none was added, or you deleted or removed all of
them), the card shows "No payment methods yet. Add one so customers can pay at
checkout." Use **Add** in the card header to add a method.

### Removing PayPal

PayPal is part of Kirki eCommerce, so **Delete** does not delete code. It hides
PayPal (`DELETE /online-payments/paypal`):

- PayPal leaves the list and the checkout.
- Its settings (client ID, secret, mode and the enabled state) stay saved.
- The **Add a payment method** dialog shows PayPal with **Add**. **Add** puts it
  back with the same settings and enabled state, at its old position in the list
  (`POST /online-payments/install` with `id` `paypal`; nothing is downloaded).

While PayPal is removed, it is not registered. Refunds through PayPal, PayPal
webhooks, and customers who return from the PayPal page get no PayPal handling
until you add PayPal again. This is the same as for a gateway plugin that you
remove.

The store keeps the removed IDs in the `removed_providers` list of the `payment`
settings option. A store that never removed PayPal has no such key, and PayPal
shows as before.

A manual method with no uploaded icon shows the icon of its preset (a bank for
`bank_transfer`, a receipt for `cheque`, a banknote for `cod`). A manual
method with another id shows the generic bank icon. An uploaded icon always wins.

### The Add a payment method dialog

**Add** opens one dialog for manual methods and online gateways.

- A **search** field at the top gets focus when the dialog opens. It filters the
  list by name, without regard to case. It does not send a request.
- The three **manual presets** show first, in this order:

  | Name | id | Default instructions |
  |---|---|---|
  | Direct bank transfer | `bank_transfer` | Pay directly into our bank account, using your order number as the reference. |
  | Cheque payments | `cheque` | Send a cheque payable to our store, with your order number on the back. |
  | Cash on delivery | `cod` | Pay with cash when your order is delivered. |

- The **gateways** from the catalog show under them. Installed gateways show
  first. The order is set when the dialog opens and does not change while it
  stays open.

Each row shows one state:

| State | Badge | At the right |
|---|---|---|
| Not added | none | **Add**, shown on hover or keyboard focus |
| Added | **Added** | nothing |
| Gateway update offered | **Update Available** | **Update** |
| Gateway update blocked | **Update Available** | info icon; the tooltip gives the reason |

**Add** on a manual preset creates the method at once, enabled, with the preset
name and instructions and no icon (`POST /offline-payments` with the preset
`id`). Use **Edit** on its row to change the name, the instructions or the icon.
The id does not change, so the dialog still shows the preset as "Added". After
you delete the method, the dialog shows **Add** again.

While an add or an update runs, a spinner replaces its button and all other
**Add** and **Update** buttons are disabled.

`POST /offline-payments` accepts an optional `id`. Without it the store makes a
UUID. An `id` that already exists returns **409** and changes nothing.

---

## 3. Changing the order

Drag a row by its handle and drop it at its new position. Only the handle starts
a drag; a click on the name or on a control does not.

With the keyboard: move focus to the handle with **Tab**, press **Space** to pick
up the row, use the **arrow keys** to move it, then press **Space** to drop it.
**Escape** cancels the move.

Each drop saves the new order at once:

- The list shows the new order immediately. No confirmation message shows.
- If the save fails, the list goes back to the previous order and an error
  message shows.
- A drop at the same position sends nothing.

### How the order is applied

The order is one list of method IDs, stored as `methods_order` in the `payment`
settings option. The store applies it everywhere it lists payment methods:

- the settings page (`GET /payment-methods`),
- the per-kind lists (`GET /online-payments`, `GET /offline-payments`), and
- checkout. Checkout shows only enabled methods, in this order, and selects the
  **first** one by default.

Methods that are not in the stored list go **last**, in the order they were
registered. This applies to a manual method you create after you saved an
order, a gateway you install later, and methods from other plugins (section 5).
An ID in the stored list that no longer matches a method (for example, a
deleted manual method) is ignored.

Saving other payment settings, or creating, editing, enabling or deleting a
method, does not reset the order.

---

## 4. The order API

```http
PUT /payment-methods/order
Content-Type: application/json

{ "ids": ["paypal", "3edc661d-227b-4ad8-ac22-4dc6b86a018d"] }
```

- Administrators only.
- `ids` is required and must be a list of strings.
- Each ID must be a registered payment method, and no ID can appear twice.
  Otherwise the request fails with `422` and the stored order does not change.
- You can send only some IDs. The methods you leave out go after them (section 3).
  The settings page always sends the full list.

The response is the full list of payment methods in the new order, with the same
fields as `GET /payment-methods`:

```json
{
  "data": [
    { "id": "paypal", "name": "PayPal", "is_enabled": true, "is_offline": false, "...": "..." },
    { "id": "3edc661d-…", "name": "Cash on Delivery", "is_enabled": true, "is_offline": true, "...": "..." }
  ],
  "message": "Payment methods reordered.",
  "success": true
}
```

`/payment-methods` itself is still list-only. Create, edit, enable and delete a
method through `/offline-payments` or `/online-payments`. Example requests are in
`docs/ecommerce/payment-methods/`.

---

## 5. Methods added by other plugins

A plugin adds a payment method through the `kirki_ecommerce_payment_providers`
filter. Such a method shows in the list and can be dragged like any other.
Until a merchant saves an order that includes it, it is listed after the
ordered methods.

If the plugin is deactivated, its method disappears from the list and from
checkout. Its ID stays in the stored order and is ignored. If the plugin comes
back before anyone saves a new order, the method returns to its old position.
A save in the meantime drops the ID, and the method then goes last.

---

## 6. Currency support

Some gateways can accept only some currencies. The store uses this in three places.

**Checkout.** A shopper does not see a gateway that cannot accept the paying currency.
If no method is left, the payment section shows a message, and the shopper cannot place
the order:

| Situation | Message |
|---|---|
| Another active currency has a method | No payment method is available for USD. Switch to BDT to complete your order. |
| No other active currency has a method | No payment method is available for USD. |
| The store has no enabled method | No payment methods found! |

The message names at most three currencies, with the base currency first. It has no
switch button. **If you use a restricted gateway, add the currency switcher shortcode to
your header or checkout page.** Without it, the shopper cannot follow the message.

**The order API.** `POST /checkout` returns HTTP 422 and creates no order when the
selected method cannot accept the order currency. This also applies to a manual order
that names the method. A manual order with no method is still accepted.

`POST /checkout` also returns HTTP 422 ("This currency is not available.") when the
shopper's order uses a currency that is not active. A manual order may still use an
inactive currency.

**Settings → Payments.** A row can show a badge. Move the pointer over its info icon
to read the reason. A badge does not stop you from enabling the method.

| Badge | Meaning |
|---|---|
| **Unsupported** | No active store currency can use this method, so no shopper can see it. |
| **Limited** | Only some active store currencies can use this method. |

### What each gateway declares

| Gateway | Accepted currencies |
|---|---|
| bKash | BDT |
| PayFast | ZAR |
| PayMongo | PHP |
| PayPal | The 24 codes in the PayPal currency reference |
| Authorize.net | The currencies on your merchant account |
| Amazon Pay | USD in the US region, JPY in the JP region, and AUD, GBP, DKK, EUR, HKD, JPY, NZD, NOK, ZAR, SEK, CHF, USD in the UK and EU regions |
| Braintree | The currencies of the active merchant accounts on your Braintree account |
| Afterpay | AUD in the Australia region, NZD in the New Zealand region, CAD in the Canada region, and USD in the United States region (Cash App Afterpay) |
| Clearpay | GBP |
| Mercado Pago | One currency, from the Account Country setting: ARS, BRL, CLP, COP, MXN, PEN or UYU. With no country selected, no declaration |
| Other gateways | No declaration |

The PayPal list is an upper limit. Your PayPal account can accept fewer currencies.

The Authorize.net list is kept for 12 hours, so an account change can take that long to
show. If the lookup fails, the store allows the gateway and tries again after 5 minutes.

The Braintree list works the same way: it is kept for 12 hours, and a failed lookup allows the
gateway and tries again after 5 minutes. Braintree has one currency per merchant account, so add a
merchant account in the Braintree Control Panel for each currency that you sell in.

**Limit.** Other gateways have limits that depend on the merchant account, so the store
does not know them. They always show at checkout. If such a gateway rejects the currency,
the order already exists, and it stays unpaid.

### For gateway developers

Override `supported_currencies()` in your `PaymentProvider` and return ISO codes. An empty
list, which is the default, means no restriction.

The site order resource no longer includes `payment_next_step`, and rendering an order
no longer starts a payment. Only the `POST /checkout` response includes the value. So
`pay()` runs once when the order is placed.

---

## 7. The webhook URL

**Edit** on an online gateway shows the **Webhook URL** of that gateway. Some gateways
send no webhook that you must set up, so their dialog does not show the URL: Afterpay,
bKash, Clearpay, eWAY and SSLCommerz.

### For gateway developers

Override `has_webhook()` in your `PaymentProvider` and return `false` when the merchant
has no use for the URL. The default is `true`. The method only hides the URL in the
dialog. The endpoint still receives requests, so you can use it as the return URL of
the customer.

`GET /online-payments/{id}` returns the value as `has_webhook`.

### Handling a webhook

Override `handle_webhook()` to process a webhook. Return `true` when you handled it, and
`false` to answer with an error. Do not call `parent::handle_webhook()`.

`webhook()` is deprecated since 1.0.5 and stays until 2.0.0. A gateway that overrides
only `webhook()` still works, and WordPress logs a deprecation notice.

Kirki eCommerce 1.0.4 and earlier call only `webhook()`. If your gateway must also run
there, keep this method. Without it, those versions report success and do not process
the payment.

```php
public function webhook()
{
    return $this->handle_webhook();
}
```

If you extend a gateway that is part of Kirki eCommerce, or one of its gateway plugins,
override `handle_webhook()`. An override of `webhook()` alone does not run.

---

## 8. Where this differs from WooCommerce

The page looks like WooCommerce's payment settings, but it does not match it
one-to-one:

- **Three manual presets, each one time.** Like WooCommerce, the store offers
  direct bank transfer, cheque and cash on delivery. You can add each preset
  only one time, and you can rename it and change its icon and instructions.
  You cannot create a new blank manual method from the page. Custom manual
  methods made before this version stay, and you can still edit and delete
  them. The bank transfer method has no structured bank account fields (account
  name, IBAN, BIC) as in WooCommerce; type them in the instructions.
- **Removing PayPal only hides it.** PayPal is part of Kirki eCommerce, so
  **Delete** cannot uninstall it the way WooCommerce plugins are uninstalled.
  It leaves the list and the checkout, and stops handling refunds and webhooks,
  until you add it again from **Add**.
- **Re-adding PayPal needs the gateway catalog.** The **Add a payment method**
  dialog loads the remote catalog. When the catalog server cannot be reached,
  the dialog shows an error and PayPal cannot be added from it.
- **One order for the whole store.** The same order applies to every shopper.
  There is no order per country, currency or device.
- **The enabled state shows only on hover.** The switch is hidden until you move
  the pointer over a row (or focus it), so the list does not show at a glance
  which methods are off.
- **No undo for a reorder.** Each drop saves at once. To undo, drag the row back.
