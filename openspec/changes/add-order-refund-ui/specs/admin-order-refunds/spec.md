## Purpose

Lets a merchant refund a paid order from the order details page, and follow, complete or cancel each refund.

## ADDED Requirements

### Requirement: The merchant starts a refund from the Payment card
The order details page SHALL show a Refund button in the Payment card when the payment status is paid or refunded and the refundable amount is greater than zero. The button SHALL open a window over the order with the title "Refund #{order number}".

#### Scenario: Nothing left
- **WHEN** the refundable amount of an order is zero
- **THEN** the Refund button is not shown

#### Scenario: Close without change
- **WHEN** the merchant closes the window with Cancel, the X button, Esc or a click outside
- **THEN** nothing is saved

#### Scenario: Earlier refunds
- **WHEN** the order already has refunds
- **THEN** the items form shows "{amount} is already refunded ({amount} still processing). You can refund up to {amount} more.", with "pending" for offline, and without the part in brackets when nothing is pending

### Requirement: The items form selects what to refund
All refundable units SHALL be selected when the window opens, in a closed row with the count, item names and total. The open list SHALL give a checkbox per item, the refund amount of each selected line, a select-all checkbox with a mixed state, and a shipping row. An item with one refundable unit SHALL show "×1". An item with more units SHALL have a quantity control with "of {units}". An item with no refundable unit SHALL show a "Refunded" tag and no checkbox.

#### Scenario: Shipping cannot be refunded
- **WHEN** the order has no shipping to refund
- **THEN** a grey shipping row without a checkbox shows a zero amount and the reason: "Free with {codes}", "Local pickup, no charge", "Already refunded" or "No shipping charge"

#### Scenario: The item list is open
- **WHEN** the window opens
- **THEN** the "All items" list is expanded, and the merchant can collapse it

#### Scenario: Shipping is a manual choice
- **WHEN** the window opens, or the merchant selects or clears items
- **THEN** shipping is not selected until the merchant selects it

#### Scenario: Nothing selected
- **WHEN** no item and no shipping is selected
- **THEN** the row says "No items selected" with "Select the items to refund" under it, and the button says "Refund" and is disabled

#### Scenario: Restock
- **WHEN** restock can have an effect on the order
- **THEN** a "Restock items" checkbox is shown, selected by default

#### Scenario: Restock with no item selected
- **WHEN** no item is selected, also when the shipping is selected
- **THEN** "Restock items" is not checked and is disabled

#### Scenario: An item is selected again
- **WHEN** the merchant selects an item after no item was selected
- **THEN** "Restock items" is checked again, and the merchant can clear it

### Requirement: The button shows the total of the selection
The primary button SHALL show "Refund {total}". The total and each line amount MUST follow the amount rule of the server: the paid price of the selected units and the shipping, not above the refundable amount.

#### Scenario: Partial quantity
- **WHEN** 2 units of an item cost 116.71, none is refunded, and the merchant selects 1 unit
- **THEN** the line and the button show 58.36

#### Scenario: The next unit of the same item
- **WHEN** 1 of those 2 units is already refunded and the merchant selects the other one
- **THEN** the line shows 58.35

#### Scenario: Above what is left
- **WHEN** the selection costs more than the refundable amount
- **THEN** the button shows the refundable amount

#### Scenario: Selection changes
- **WHEN** the merchant changes a quantity
- **THEN** the new total shows at once

### Requirement: The admin sees base currency amounts
All refund screens of the admin SHALL show base currency amounts, also when the customer paid in another currency.

#### Scenario: Order in a foreign currency
- **WHEN** the store currency is USD and the customer paid in EUR
- **THEN** the window, the refund list, the net payment and the cancel dialog show USD

### Requirement: The merchant can refund an amount
"Refund an amount instead" SHALL change the same window to an amount form with "Back to items", "Up to {refundable}", an Amount field and the reason. The form SHALL accept "12.50", "12,50", "1,234.50" and "1.234,50", and MUST reject a minus sign, letters, more decimals than the base currency has, zero, and an amount above the refundable amount. The typed text MUST NOT be reformatted. The amount SHALL be sent in the base currency.

#### Scenario: Invalid amount
- **WHEN** the merchant types "10.005" in a currency with 2 decimals
- **THEN** "Enter an amount up to {refundable}." shows under the field and the button is disabled

#### Scenario: Submit with Enter
- **WHEN** the amount is valid and the merchant presses Enter
- **THEN** the amount refund is requested

#### Scenario: Back and forth
- **WHEN** the merchant goes back to the items and returns
- **THEN** the item selection, reason and note are kept

### Requirement: The merchant can give a reason
Both forms SHALL offer an optional reason: Doesn't fit, Damaged or faulty, Not as described, Wrong item sent, Changed mind, Arrived late, Lost in transit, Other. The dropdown SHALL show "Reason (optional)" when no reason is chosen, and that option SHALL remove the reason. "Other" SHALL open a one-line note field "What happened? (for your records)", and another choice SHALL clear the note.

The app SHALL save the choice as the reason type of the server. The note is necessary for "Other".

#### Scenario: A preset reason
- **WHEN** the merchant picks "Damaged or faulty"
- **THEN** the refund is saved with the type `damaged_or_faulty` and no note

#### Scenario: Other with a note
- **WHEN** the merchant picks Other and types a note
- **THEN** the refund is saved with the type `other` and the note

#### Scenario: Other without a note
- **WHEN** the merchant picks Other and the note is empty
- **THEN** the refund button is disabled

### Requirement: One submit makes one refund
While a refund request runs, the window MUST NOT send another one. When the request fails, the window SHALL stay open and show the server message.

#### Scenario: Double click
- **WHEN** the merchant clicks the refund button two times
- **THEN** one refund is requested

### Requirement: Every new refund starts pending
The app SHALL only create the refund when the merchant submits the window. It MUST NOT complete a refund without a separate action of the merchant.

#### Scenario: Cash on delivery
- **WHEN** a merchant refunds a cash order
- **THEN** the refund is pending, and the order and its stock do not change

#### Scenario: Offline refund is paid
- **WHEN** the merchant confirms "Mark as refunded" on a pending cash refund
- **THEN** the refund shows as refunded, and selected units go back to stock if restock was chosen

#### Scenario: Offline refund is cancelled
- **WHEN** the merchant confirms "Cancel refund" on a pending cash refund
- **THEN** the refund is removed, its amount can be refunded again, and the stock does not change

#### Scenario: Gateway without refund support
- **WHEN** a merchant refunds an online order whose gateway cannot process refunds
- **THEN** the refund stays pending

### Requirement: The Payment card lists the refunds
When an order has a refund that is not cancelled, the summary of the Payment card SHALL continue after "Order total" with the rows "Paid by customer", one "Refunded" row for each refund and "Net payment", as in the reference design. A "Refunded" row SHALL say what was refunded, the date and the payment method, and show the amount with a minus sign.

#### Scenario: Refresh a pending online refund
- **WHEN** a refund of an online payment is pending and the merchant clicks the refresh button after the payment status badge
- **THEN** the order, its timeline and the refundable data load again

#### Scenario: No refresh button
- **WHEN** the order has an offline payment, or no refund is pending
- **THEN** there is no refresh button

#### Scenario: Shipping only
- **WHEN** a completed refund holds only the shipping
- **THEN** the row says "Shipping · {date} · {provider}" and has no status badge

#### Scenario: Pending amount
- **WHEN** a refund is pending
- **THEN** the net payment row also says "{amount} still processing", or "still pending" for offline

#### Scenario: No refund
- **WHEN** an order has no refund
- **THEN** the Payment card has no such rows

#### Scenario: Pending online refund
- **WHEN** a refund of an online payment is pending
- **THEN** it shows as "Processing"

#### Scenario: Pending offline refund
- **WHEN** a refund of an offline payment is pending
- **THEN** it shows as "Pending"

### Requirement: Pending refunds can be completed or cancelled
Each pending refund SHALL have "Mark as refunded" and "Cancel refund". Each action SHALL ask for confirmation first. For an online payment, the Mark as refunded confirmation MUST tell the merchant to check in the provider that the money was sent, and that this cannot be undone.

#### Scenario: Gateway refuses the cancel
- **WHEN** the gateway cannot cancel the refund
- **THEN** the server message is shown and the refund stays pending

### Requirement: Cancel order can also refund
When a merchant cancels an order that has money left to refund, the app SHALL show a dialog with a checkbox "Refund {amount} to {provider}" (offline: "Refund {amount} (pay back by {method})"), selected by default. The order SHALL be cancelled first and then refunded. The dialog SHALL say that the items go back in stock and that the cancellation email follows its setting.

#### Scenario: Cancel with refund
- **WHEN** the merchant confirms with the checkbox selected
- **THEN** the order is cancelled and one refund of all remaining items and shipping is requested without restock

#### Scenario: Refund fails after cancel
- **WHEN** the order is cancelled and the refund request fails
- **THEN** the order stays cancelled, the error is shown, and the Refund button is still available

#### Scenario: Nothing to refund
- **WHEN** the order has no money left to refund
- **THEN** cancel works as before

### Requirement: The order page shows the refund state
While a refund is pending, the payment badge SHALL be "Refund processing" for an online payment and "Refund pending" for an offline payment. It SHALL be "Partially refunded" after a completed partial refund, and "Refunded" for a refunded order. An order that was refunded in full before shipping SHALL show "Refunded in full" in the status box. While a refund is pending, the box SHALL also show "Waiting for {provider}" (online) or "Mark as refunded after you pay" (offline). "Add tracking" MUST NOT show when nothing is left to refund.

#### Scenario: Pending online refund badge
- **WHEN** a paid online order has a pending refund
- **THEN** the badge is "Refund processing"

#### Scenario: Pending offline refund badge
- **WHEN** a paid offline order has a pending refund
- **THEN** the badge is "Refund pending"

### Requirement: The refund window matches the reference design
The layout of both forms SHALL match the refund window of `Kirki-Prototype-1.0.4.html`, as given in design decision 7, with the app's font and colors.

#### Scenario: Open the items list
- **WHEN** the merchant opens the closed items row
- **THEN** the list shows with a short animation, and with none when the system asks for reduced motion

### Requirement: The window works with keyboard and phone
Focus SHALL stay inside the open window, Esc SHALL close it, and every control SHALL work without a mouse. On a narrow screen, items with one unit SHALL NOT show a quantity, and items with more units SHALL keep the quantity control under the name.

#### Scenario: Keyboard only
- **WHEN** the merchant uses only the keyboard
- **THEN** they can open the window, change the selection, submit and close it
