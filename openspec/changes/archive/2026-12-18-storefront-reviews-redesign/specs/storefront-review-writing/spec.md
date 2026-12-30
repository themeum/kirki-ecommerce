## MODIFIED Requirements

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
