# storefront-review-writing Specification

## Purpose

Defines where a customer can write, change or delete a product review on the storefront, and what a visitor who may not review sees.

## Requirements

### Requirement: Review action on the product page follows the settings
While reviews are on, the summary column of the Customer Reviews section SHALL show the action that fits the visitor:

| Visitor | Shown |
| --- | --- |
| Can review | "Write a review" button |
| Guest | "Write a review" button that goes to the login page |
| Already reviewed the product | No button; the own review at the top of the list has the actions |
| Verified buyers only, has an order with the product that is not delivered | A note that a review is possible after delivery, with a link to the order |
| Verified buyers only, never bought it | No button and no note |

#### Scenario: Verified buyer
- **WHEN** a logged-in customer has a delivered order with the product and no review of it
- **THEN** "Write a review" shows

#### Scenario: Logged-in customer who did not buy the product
- **WHEN** the setting is verified buyers only
- **THEN** no button shows, and the note tells why

#### Scenario: Setting allows every logged-in customer
- **WHEN** the setting is logged-in customers and the customer did not buy the product
- **THEN** "Write a review" shows

#### Scenario: Already reviewed
- **WHEN** the customer has a review of the product
- **THEN** the summary column shows no review button

#### Scenario: Guest
- **WHEN** a guest clicks "Write a review" and logs in
- **THEN** the same product page opens with the review window open, or with the note when the customer may not review

### Requirement: Review action on orders
The dashboard order list, the orders page and the order details page SHALL show a review action for delivered orders while reviews are on. The action counts each product of the order one time, and leaves out products that are deleted or not published.

| State of the order's products | Shown |
| --- | --- |
| None reviewed | "Write a Review" button |
| Some reviewed | "Write a Review" button that opens the window for the rest |
| All reviewed, and a review is older than the delivery of this order | "Update Your Review" button that opens the window with those reviews |
| All reviewed, in every other case | "Reviewed · 5★" badge with the average of the customer's ratings for the order, and no button |

#### Scenario: Order not delivered
- **WHEN** an order is processing or shipped
- **THEN** it has no review action

#### Scenario: Product reviewed from another place
- **WHEN** the customer already reviewed the only product of a delivered order on the product page
- **THEN** the order shows the "Reviewed" badge with the rating of that review

#### Scenario: Repeat order
- **WHEN** the customer buys a reviewed product again and the new order is delivered
- **THEN** the new order shows "Update Your Review", the window holds the old review, and the mark "Reviewed" shows after a change is saved

#### Scenario: More orders are loaded
- **WHEN** the customer loads more orders on the orders page
- **THEN** the new rows have the same review action

#### Scenario: Many orders
- **WHEN** a page lists ten orders
- **THEN** the number of database queries for the review state does not grow with the number of orders

### Requirement: Review window
The review window SHALL show the product or the products of the order, with the image and name. The rating from 1 to 5 stars is required. The title is optional, up to 150 characters. The text is optional, and has 20 to 1500 characters when it is given. Products with no rating SHALL be skipped, and at least one rating is needed to submit. The window SHALL NOT offer photos. It SHALL work with the keyboard, keep the focus inside, and close with Escape.

#### Scenario: One product
- **WHEN** a customer chooses 5 stars, writes a title and a text, and submits
- **THEN** the review is stored, and the window says if it is published or waits for approval

#### Scenario: Several products of one order
- **WHEN** an order has three products and the customer rates two of them
- **THEN** the button says "Submit 2 reviews", and two reviews are stored

#### Scenario: Rating missing
- **WHEN** no product has a rating
- **THEN** the customer cannot submit

#### Scenario: Text too short
- **WHEN** the text has 5 characters
- **THEN** the window marks the field and nothing is sent

#### Scenario: Server refuses
- **WHEN** the server answers with an error, for example "You have already reviewed this product"
- **THEN** the window stays open with the typed text and shows the message

#### Scenario: Page after a saved review
- **WHEN** the server saves the reviews
- **THEN** the window closes, the page loads again with the new state of the stars, the list and the buttons, and a success toast shows the message of the server, for example that the review waits for approval

### Requirement: Customers manage their own review
The product page SHALL show the logged-in customer's own review first, with a "Your review" chip, its replies, and the actions "Edit" and "Delete". A hidden or spam review SHALL have no delete action. While it is pending it SHALL show "Waiting for approval", and while it is hidden or spam it SHALL show "Not published"; only that customer sees it then.

"Edit" SHALL open an inline form in the card in place of the review content, with the rating stars, the title (optional, up to 150 characters), the text (optional, 20 to 1500 characters when given), a "Save changes" primary button and a "Cancel" button. "Delete" SHALL open an inline confirm bar in the card with the text "Delete this review? You cannot undo this.", a "Delete review" destructive button and a "Keep" button. The page SHALL use no modal dialog to edit or to delete the own review. Text in the inline forms SHALL use the storefront body font size.

#### Scenario: Pending review
- **WHEN** review before publishing is on and the customer submits a review
- **THEN** the customer sees it with "Waiting for approval", and other visitors do not see it

#### Scenario: Published review is not shown twice
- **WHEN** the customer's own review is published
- **THEN** it shows first and not again in the list

#### Scenario: Own review shows the store reply
- **WHEN** the customer's own review has a store reply
- **THEN** the customer sees the reply under their review

#### Scenario: Change a review
- **WHEN** the customer clicks "Edit", changes the rating or the text and clicks "Save changes"
- **THEN** the change is stored, the page shows the new state, and a changed title or text waits for approval again when review before publishing is on

#### Scenario: Cancel an edit
- **WHEN** the customer changes the text in the inline form and clicks "Cancel"
- **THEN** the form closes and the review is not changed

#### Scenario: Delete a review
- **WHEN** the customer clicks "Delete" and then "Delete review"
- **THEN** the review is gone and "Write a review" shows again

#### Scenario: Keep a review
- **WHEN** the customer clicks "Delete" and then "Keep"
- **THEN** the confirm bar closes and the review stays
