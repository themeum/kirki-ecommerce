Groups 1 and 2 were backend work. That work is reverted and is not part of this change.

## 3. Data layer and pure logic

- [x] 3.1 Add endpoints, query keys, response schemas and the refund service hooks.
- [x] 3.2 Write tests, then `features/orders/lib/refund.ts`: request body, shipping default, amount parsing (all accepted and rejected inputs of the spec), reason text, payment badge (online "Refund processing", offline "Refund pending").
- [x] 3.3 Add the optional currency to `useFormatCurrency`, with a test that current output does not change.
- [x] 3.4 Verify: `npm run typecheck && npm test`.

## 4. Refund window

- [x] 4.1 Items form: info line, items box, quantity control, select all, shipping row, reason and note, restock, footer with the total.
- [x] 4.2 Amount form with "Back to items", validation and Enter.
- [x] 4.3 Submit: one request at a time, error in the window, toasts.
- [x] 4.4 Refund button in the Payment card; phone layout.
- [x] 4.5 Verify: `npm run typecheck && npm test`.

## 5. Order page states

- [x] 5.1 Refund list in the Payment card with net payment; a pending refund shows "Processing" (online) or "Pending" (offline).
- [x] 5.2 Mark as refunded and Cancel refund with confirm dialogs (offline and online texts).
- [x] 5.3 Payment badge, status box "Refunded in full" with "Waiting for {provider}" or "Mark as refunded after you pay", window info line "pending" for offline, hide Add tracking.
- [x] 5.4 Cancel order dialog with refund, cancel first.
- [x] 5.5 Verify: `npm run typecheck && npm test`.

## 6. Final check

- [x] 6.1 Run lint, `npm run typecheck && npm test`.
- [x] 6.2 Give the user a manual checklist from the acceptance tests of `Kirki-eCommerce-Refund-Spec.md` that are in scope, for an online and an offline order. For offline orders, a new refund is expected to be pending (design decision 3). Do not use the browser tool.

## 7. Match the prototype design (design decision 7)

- [x] 7.1 Items box: header with select-all and total, item rows with line amounts, `×1` and the stepper, "Refunded" tag, shipping row with truck icon and the reason when it cannot be refunded, summary text with no selection, open and close animation.
- [x] 7.2 Window: size and spacing, header, info line, reason dropdown and note, restock, footer, narrow screen, and the backdrop through an optional overlay style on `DialogContent`.
- [x] 7.3 Amount form: header, label, placeholder, single error message, footer, no info line.
- [x] 7.4 Update the component tests, then run lint, `npm run typecheck && npm test`.
- [x] 7.5 Ask the user to compare the window with the prototype: items form closed and open, partial selection, shipping already refunded, amount form, narrow screen. Do not use the browser tool.

## 9. Payment card rows match the prototype (design decision 8)

- [x] 9.1 Write failing tests for the rows: what was refunded (items, items with shipping, shipping only, amount), pending badge and "still processing", offline texts, no rows without a refund.
- [x] 9.2 Show the rows inside the summary box after "Order total", with "Mark as refunded" and "Cancel refund" below a pending row. Remove the separate refund cards, the reason text in the card and code that becomes unused.
- [x] 9.3 Verify: lint, `npm run typecheck && npm test`. Ask the user to compare the card with the prototype.

- [x] 9.4 Add a refresh button after the payment status badge while an online refund is pending, with tests.

- [x] 9.5 Make shipping a manual choice, and allow restock only when an item is selected, with tests.

- [x] 9.6 Expand the "All items" list by default, with tests.

## 8. Sync with the backend (frontend only, no file outside `resources/app/` and `docs/`)

- [x] 8.1 Write failing tests, then the amount function of design decision 1: partial quantity (58.36, then 58.35), shipping, cap at the refundable amount, a currency with 0 decimals.
- [x] 8.2 Use that function in the refund window. Remove the preview service, endpoint, query key, schema and payload use.
- [x] 8.3 Change all refund screens to the `base_*` money objects (design decision 2), and add the missing base fields to the schemas. Send `base_amount` from the amount form and from the cancel dialog.
- [x] 8.4 Reason: use the `reason_type` values, send the note only for "Other" and make it necessary there, show the type label and note in the refund list.
- [x] 8.5 Update the unit and component tests for the new request bodies, with an order in a foreign currency.
- [x] 8.6 Docs: remove the preview route and "Rounding gap" texts from `docs/refunds.md`, keep the change about the admin screen, and delete `docs/ecommerce/orders/preview-refund.yml`.
- [x] 8.7 Verify: lint, `npm run typecheck && npm test`. Ask the user to check an item refund, an amount refund and cancel with refund on a store with a second currency.
