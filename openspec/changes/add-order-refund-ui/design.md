## Context

See proposal.md. Facts from the backend code and `docs/refunds.md`:

- `GET /orders/{id}/refundable` gives items (`quantity`, `refunded_quantity`, `refundable_quantity`, item total), shipping, order totals, `can_restock` and `is_gateway_refund`, in both currencies. It gives no amount for a part of a line.
- `POST /orders/{id}/refunds` takes `items`, `include_shipping` and `should_restock`, **or** `base_amount` (base currency, major units). Both accept `reason_type` and `reason`. `reason` is necessary when `reason_type` is `other`.
- `reason_type` values: `does_not_fit`, `damaged_or_faulty`, `not_as_described`, `wrong_item_sent`, `changed_mind`, `arrived_late`, `lost_in_transit`, `other`.
- A new refund is always **pending**. `PATCH .../refunds/{id}/action` completes or cancels it.
- A failed gateway refund is deleted. There is no `failed` status.
- `is_gateway_refund` is false for offline payments and also for online gateways without refund support.
- There is no preview route.
- `PaymentSummaryCard` is shared with the order form.
- Money objects hold `raw` in major units. `useFormatCurrency` shortens large amounts when it gets no currency.
- Cancel order releases all reserved stock and sends the email by its setting. It reads no restock or notify choice.

## Goals / Non-Goals

**Goals:** small additions to the existing order page; the total on the button equals the amount that the server records.

**Non-Goals:** backend changes; live updates when a webhook completes a refund (the page shows it on the next load); multiple-tab duplicate protection beyond the server cap.

## Decisions

### 1. The app calculates the total
The calculation copies `RefundService::get_item_amount` and `CreateRefundAction::limit_items`, in base minor units:

```
share(n)     = floor((2 * item base total * n + quantity) / (2 * quantity))
line amount  = share(refunded_quantity + selected) - share(refunded_quantity)
shipping     = shipping base total, when selected
left         = base refundable
each entry   = min(amount, left), then left = left - entry    (items in request order, shipping last)
total        = sum of the entries
```

`raw` values become minor units with `round(raw * 10^decimals)`. The calculation is a pure function with unit tests. The window needs no request when the selection changes.

*Alternative:* ask the backend team for a preview route. Not chosen: the refundable data is sufficient. *Cost:* two places hold the rule.

### 2. Base amounts only
All refund screens read the `base_*` money objects: window, list, net payment, the Refund button rule, the cancel dialog and the coupon check for the shipping note. The custom amount goes to the server as `base_amount`. The server converts it for the customer. Server `display` strings are used where they exist. For sums and typed amounts, `useFormatCurrency` gets the base currency of the response, so that it does not shorten them.

### 3. Every refund starts pending
The app sends the create request only. The merchant completes or cancels the refund with the refund action. `order.payment_provider_is_offline` changes only the texts: "Pending" and "Refund pending" for offline, "Processing" and "Refund processing" for all other payments.

This differs from sections 4 and 10 of `Kirki-eCommerce-Refund-Spec.md`, where an offline refund is "Refunded" at once. *Alternative:* create and then complete in the app. Rejected: the merchant wants to confirm the payment, or cancel the refund.

### 4. Cancel with refund: cancel first
A gateway can complete a refund quickly. A full refund that completes first makes the order `refunded`, and a refunded order cannot be cancelled. The refund sends all refundable items and shipping with `should_restock: false`, because cancel already returned the stock. If no items or shipping are left but money is, send it as `base_amount`. The dialog shows only when money is left; other cancels stay as today.

### 5. Reason
The dropdown values are the `reason_type` values. The request sends `reason_type`, and sends `reason` only for "Other", where the note is necessary. The refund list shows the label of the type, and the note after it.

### 6. Pieces
- `lib/refund.ts`: pure functions (selection to request body, amounts, shipping default, amount parsing, reason, payment badge). Unit tested.
- Refund service hooks in `features/orders/services/`: refundable, create, action. Success invalidates lists, detail, edit info and activities.
- Refund dialog (items form, amount form), refund list, confirm dialogs with `ConfirmationDialog`, cancel dialog.
- `PaymentSummaryCard` gets one optional slot for the refund list. The order form does not pass it.
- The dialog uses the existing `Dialog` component for focus trap and Esc.

### 7. The refund window matches the prototype
The reference is the `.rfm` rules and `rmHTML()` / `rmAmtHTML()` in `Kirki-Prototype-1.0.4.html`. The window uses the app's components, font and color tokens with the sizes of the prototype.

| Part | Value |
|---|---|
| Window | 500px wide, padding 18px 20px 16px, gap 14px, no line under the header, dark backdrop (black, 45%) without blur |
| Header | Title 15px medium, 32px close button on the same center line |
| Info line | Grey box, 8px corners, 13px, items form only |
| Items box | 12px corners. Open: grey header with a line under it, select-all checkbox, title semibold. Total 17px semibold. The chevron is next to the title and turns when open |
| Item row | Columns 16px / name / quantity / 84px amount, gap 12px, padding 10px 16px. Name medium, variant 12px grey. The list scrolls above 300px |
| Quantity | One unit: grey `×1`. More: `− N +` then "of M". The border of the stepper shows on row hover and focus only |
| Shipping row | Grey, dashed line above, truck icon |
| Reason | Full-width dropdown with "Reason (optional)" as its first option, no label. "Other" adds a one-line input |
| Footer | Line above, 14px space. "Refund an amount instead" as a grey link at the left (brand color on hover), Cancel and the main button at the right |
| Amount form | "‹ Back to items" above the title, "Up to {amount}" under it, 12px "Amount" label, "0.00" placeholder |
| Narrow (520px) | Columns 16px / name / 70px, the stepper under the name, `×1` hidden |

The reason for shipping that cannot be refunded is read from the order: a free-shipping coupon, local pickup, already refunded, or no charge.

The shared `Dialog` blurs its backdrop. `DialogContent` gets an optional overlay style, which only this window passes. Other dialogs do not change.

The list opens in 180ms and closes in 140ms. There is no animation when the system asks for reduced motion.

*Not copied:* the email, deduction and return parts of the prototype (out of scope), and its own colors and font.

### 8. The Payment card rows after "Order total" match the prototype
The reference is the `.pr` rules and `refRows` in `Kirki-Prototype-1.0.4.html`. When the order has a refund that is not cancelled, the summary box continues after "Order total" (and after the included tax lines) with these rows. There are no separate refund cards and no list outside the box.

| Row | Label | Description (grey) | Amount |
|---|---|---|---|
| Payment | "Paid by customer" | "{provider} · {paid date}" | Order total |
| Refund, one per refund | "Refunded" | "{what} · {date} · {provider}", then a "Processing" (offline: "Pending") badge when pending | "−{amount}" |
| Net payment | "Net payment", semibold, line above | "{amount} still processing" (offline: "still pending"), only when a refund is pending | Net payment, semibold |

`{what}` is "1 item", "{n} items", "1 item + shipping", "Shipping" or "An amount". The prototype prints "0 items + shipping" for shipping alone; the app prints "Shipping". Dates are short ("Oct 14"). A long description is cut with an ellipsis. The label and amount columns align with the rows above.

"Mark as refunded" and "Cancel refund" stay, below the row of a pending refund, at the description column. The header of the Payment card has a small refresh button after the payment status badge, while a refund of an online payment is pending. It loads the order, the timeline and the refundable data again, because a gateway can change the status while the page is open. The card does not show the refund reason, as in the prototype.

The rows above "Order total", the header badge and the card of an order without a refund do not change.

## Risks / Trade-offs

- [The app copies the amount rule of the backend] → no rule change is planned. The unit tests use the examples of the backend.
- [The merchant marks a gateway refund as refunded, then the gateway reports a failure] → the server ignores the report. The confirm dialog warns.
- [A gateway without webhooks leaves the refund pending] → Mark as refunded.
- [The order changes while the window is open] → the server cap applies; the saved amount can be lower than the button showed.
- [The merchant forgets to mark an offline refund] → the order stays paid and the stock does not return. The "Refund pending" badge and the status box show that an action is open.
