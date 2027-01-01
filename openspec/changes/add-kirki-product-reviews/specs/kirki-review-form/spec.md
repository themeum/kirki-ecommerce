# Spec Delta

## Purpose

Defines how a shopper writes, edits and deletes a review from a Builder storefront page, and what the write button shows for each eligibility answer.

## ADDED Requirements

### Requirement: Write button follows eligibility
The `submit-review` action SHALL show one state from the backend eligibility answer for the current visitor: `write` when the visitor can review, `edit` when the visitor has a review of the product, `login` when a login is needed, and `blocked` with a translated reason for other refusals. When reviews are off, the action SHALL render nothing.

#### Scenario: Guest with verified-buyers permission
- **WHEN** a guest opens a product and `review_permission` is `verified_buyers`
- **THEN** the action shows the `login` state

#### Scenario: Customer without a delivered order
- **WHEN** a logged-in customer with no delivered order for the product opens it
- **THEN** the action shows the `blocked` state with "Only verified buyers can review this product"

#### Scenario: Customer with a review
- **WHEN** a customer who reviewed the product opens it
- **THEN** the action shows the `edit` state

### Requirement: Submit a review
The review form SHALL send a new review to `POST /account/reviews`, with the product id and the empty honeypot field. Only logged-in visitors review, so the form SHALL NOT have a name or email field. After a success the review list, the summary and the write button SHALL reload. With manual moderation the form SHALL show the backend message and the list SHALL NOT show the pending review.

#### Scenario: Auto moderation
- **WHEN** a customer sends a valid review and `review_moderation` is `auto`
- **THEN** the success state shows, the list reloads with the new review, and the button shows `edit`

#### Scenario: Manual moderation
- **WHEN** a customer sends a valid review and `review_moderation` is `manual`
- **THEN** the success state shows the "waits for approval" message and the list does not change

#### Scenario: Refused submit
- **WHEN** the server answers 409 `already_reviewed`
- **THEN** the fail state shows the server message and nothing changes in the list

### Requirement: Edit and delete own review
The "Change your review" button (`edit-review`) SHALL show the inline edit form in place of the visitor's review, with the visitor's review values, and send it to `PUT /account/reviews/{id}`. The delete action SHALL ask for a confirmation in the page and then call `DELETE /account/reviews/{id}`. After either, the list, the summary and the write button SHALL reload.

#### Scenario: Delete
- **WHEN** a customer confirms "Delete" on their review
- **THEN** the review leaves the list, the count drops by one, and the button shows `write`

### Requirement: Review form popup
The review form SHALL live only in the `review-form-popup` global asset, not on the page and not in the Insert panel. "Write a review" (`submit-review`, state `write`) SHALL open its `base` variant (the popup) empty. The popup SHALL be centered and SHALL have the settings overlay background, close button and close on outside click. After a save the success state SHALL show for a short time, then the popup SHALL close and the list, the summary and the buttons SHALL reload.

#### Scenario: Write a review
- **WHEN** a customer who can review clicks "Write a review"
- **THEN** the popup opens with an empty form

#### Scenario: Close without saving
- **WHEN** the visitor clicks the close button or Cancel, presses Escape, or clicks outside with "close on outside click" on
- **THEN** the popup closes and the focus goes back to the button

#### Scenario: Save
- **WHEN** the review is saved
- **THEN** the success state shows for a short time, the popup closes and the reviews reload

#### Scenario: Save fails
- **WHEN** the server refuses the review
- **THEN** the popup stays open with the fail state and "Try again"

### Requirement: Inline edit form
"Change your review" (`edit-review`) SHALL show the `inline` variant of the `review-form-popup` asset in place of the visitor's own review, not the popup. The variant SHALL show the same states as the popup (the shared `review-form` asset) and SHALL have no wrapper, overlay or close button. The page SHALL render it hidden with the visitor's review values, through the same library render as any asset variant, and SHALL NOT put the popup in the footer for this button. The button SHALL need no new setting.

#### Scenario: Change your review
- **WHEN** a customer clicks "Change your review" on their review
- **THEN** their review hides and the edit form shows in its place, with their rating, title and text filled in and the button "Update review"

#### Scenario: Cancel the edit
- **WHEN** the customer clicks Cancel in the inline edit form
- **THEN** the form hides and their review shows again, unchanged

#### Scenario: Save the edit
- **WHEN** the edit is saved
- **THEN** the success state shows for a short time, then the reviews reload and the updated review shows in its place with a new hidden edit form

#### Scenario: Edit fails
- **WHEN** the server refuses the edit
- **THEN** the inline form shows the fail state and "Try again", and "Try again" brings back the form with the typed values

#### Scenario: Write still opens the popup
- **WHEN** a customer who can review clicks "Write a review"
- **THEN** the `base` variant opens as the popup, as before
