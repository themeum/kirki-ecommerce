## Purpose

Asks customers to review the products of a delivered order by email, at a time the merchant chooses, with one optional reminder and a way to stop these emails.

## ADDED Requirements

### Requirement: Review request template in the email settings
The email settings SHALL list "Review Request" under Customer Emails, in the Order group, with the same switch, editor, preview, test email and restore action as the other emails. It SHALL be off by default, for new stores and for stores that update.

#### Scenario: Store that updates
- **WHEN** a released store updates
- **THEN** Review Request is in the list, it is off, and no stored email setting is changed

#### Scenario: Preview
- **WHEN** the merchant opens the template
- **THEN** the preview shows the sample order's products and the review button

### Requirement: Wait after delivery
The editor of this email SHALL have a "Send after delivery" setting: a whole number from 0 to 365 and a unit, hours or days. The default SHALL be 3 days. With 0 the email is sent at once. A changed wait SHALL apply to orders that are delivered after the change. The other emails SHALL NOT have this setting.

#### Scenario: Default wait
- **WHEN** the email is on and an order is delivered
- **THEN** the email goes out 3 days later

#### Scenario: Wait in hours
- **WHEN** the merchant sets 12 hours and an order is delivered
- **THEN** the email goes out 12 hours later

#### Scenario: Value not allowed
- **WHEN** the value is negative, above 365 or not a whole number, or the unit is not known
- **THEN** the save is refused with a message at the field

### Requirement: One reminder
The editor SHALL have a "Send one reminder" switch, off by default, and the number of days after the first email, from 1 to 365, default 5. The reminder SHALL be sent one time at most. It SHALL list only the products that still have no review.

#### Scenario: Some products reviewed
- **WHEN** the reminder is on, the order has three products, and the customer reviewed one
- **THEN** the reminder lists the other two

#### Scenario: Everything reviewed
- **WHEN** the customer reviewed every product before the reminder is due
- **THEN** no reminder is sent

#### Scenario: Reminder turned off while it waits
- **WHEN** the merchant turns the reminder off before it is due
- **THEN** it is not sent

### Requirement: When and to whom the email is sent
The email SHALL be queued once, when an order becomes delivered, if reviews and the template are on. It SHALL go only to a customer with a login. When the wait is over, it SHALL be sent only if reviews and the template are still on, the order is still delivered, the customer did not unsubscribe, and at least one product of the order can still get a review from this customer. An order that was delivered before the merchant turned the email on SHALL NOT get one.

#### Scenario: Guest order
- **WHEN** an order of a customer without a login is delivered
- **THEN** no review request is sent

#### Scenario: Reviews turned off during the wait
- **WHEN** the merchant turns reviews off before the email is due
- **THEN** it is not sent

#### Scenario: Already reviewed
- **WHEN** the customer reviewed every product of the order during the wait
- **THEN** it is not sent

#### Scenario: Turned on later
- **WHEN** the merchant turns the email on and has 500 orders that were delivered before
- **THEN** no email is sent for those orders

#### Scenario: Other emails
- **WHEN** an order is delivered
- **THEN** the Order Delivered email is sent as before, whatever the review request settings are

### Requirement: The email opens the review window
The email SHALL list the products that wait for a review and have one review button. The button SHALL open the order details page with the review window open. A customer who is not logged in SHALL log in first and then arrive at that page. The default text SHALL ask for an honest opinion and SHALL NOT ask for a positive review or offer a reward.

#### Scenario: Logged-in customer
- **WHEN** the customer clicks the button
- **THEN** the order details page opens with the review window for the products that wait

#### Scenario: Logged-out customer
- **WHEN** the customer clicks the button and logs in
- **THEN** the same page opens with the review window

### Requirement: Unsubscribe from review requests
Each review request and reminder SHALL have an "Unsubscribe from review requests" link that works without a login. It SHALL stay in the email also when the merchant changes the content. The link SHALL open a page with a button that stops the emails. Opening the link alone SHALL NOT change anything, because mail programs open links by themselves. The page SHALL offer a button to start the emails again. Order emails SHALL NOT change.

#### Scenario: Unsubscribe
- **WHEN** the customer opens the link and confirms
- **THEN** waiting and future review requests are not sent to this customer
- **AND** the customer still gets order emails

#### Scenario: Subscribe again
- **WHEN** the customer clicks "Subscribe again" on that page
- **THEN** review requests for later deliveries are sent again

#### Scenario: Changed link
- **WHEN** the signature in the link is wrong
- **THEN** nothing changes and the page shows an error, with no information about any customer
