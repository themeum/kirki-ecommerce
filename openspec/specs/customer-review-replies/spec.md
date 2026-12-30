# customer-review-replies Specification

## Purpose

Lets a customer answer the store, or add a follow-up, under their own published review on the product page, and manage those replies.

## Requirements

### Requirement: Customers reply to their own approved review
The system SHALL let a logged-in customer add a reply to their own review when the review is `approved` and reviews are on. A reply SHALL hold text of 1 to 1500 characters, sanitized, and SHALL be stored as a customer reply. A customer SHALL be able to add more than one reply. A customer reply SHALL be public at once, with no moderation. The system SHALL refuse a reply on a review of another customer, on a review that is not `approved`, and from a guest.

#### Scenario: Reply on own published review
- **WHEN** a customer posts "Thanks, the new shade fits" on their own approved review
- **THEN** the system stores a customer reply and answers 201 with the reply

#### Scenario: Reply before the store replied
- **WHEN** a customer's approved review has no reply and the customer posts a reply
- **THEN** the reply is stored and shows under the review

#### Scenario: Review of another customer
- **WHEN** a customer posts a reply on a review they did not write
- **THEN** the system answers 404 and stores nothing

#### Scenario: Pending review
- **WHEN** a customer posts a reply on their own review that is `pending`, `hidden` or `spam`
- **THEN** the system answers 422 and stores nothing

#### Scenario: Empty reply
- **WHEN** a customer posts a reply with only spaces
- **THEN** the system answers 422 and stores nothing

#### Scenario: Guest
- **WHEN** a guest calls the customer reply endpoint
- **THEN** the system answers 401 and stores nothing

### Requirement: Customers edit and delete only their own replies
The system SHALL let a customer edit and delete a customer reply on their own review. The system SHALL refuse an edit or a delete of a store reply, and of a reply on a review of another customer. A delete SHALL remove only that reply.

#### Scenario: Edit own reply
- **WHEN** a customer changes the text of their reply
- **THEN** the reply text changes and the other replies stay

#### Scenario: Delete own reply
- **WHEN** a customer deletes their reply
- **THEN** the reply is gone and the other replies stay

#### Scenario: Store reply
- **WHEN** a customer tries to edit or delete a store reply on their own review
- **THEN** the system answers 404 and the store reply stays

### Requirement: Inline reply form on the product page
The customer's own approved review SHALL show a "Reply" action. The action SHALL open a reply form in the card, below the replies, with a text box labelled "Reply to {store name}", a "Post reply" primary button and a "Cancel" button. Escape SHALL close the form. Each customer reply in the thread SHALL show "Edit" and "Delete" actions for that customer. "Edit" SHALL open the same form in place of the reply text with the current text and a "Save reply" button. "Delete" SHALL ask first with an inline confirm bar. After a save or a delete the thread SHALL show the new state without a page reload. A failed request SHALL keep the typed text and show the error message.

#### Scenario: Post a reply
- **WHEN** the customer clicks "Reply", types a text and clicks "Post reply"
- **THEN** the reply shows at the end of the thread with "Your reply" and today's date, and the form closes

#### Scenario: Cancel
- **WHEN** the customer opens the form, types a text and presses Escape
- **THEN** the form closes and nothing is sent

#### Scenario: Not published
- **WHEN** the customer's own review waits for approval or is not published
- **THEN** the card has no "Reply" action

#### Scenario: Server refuses
- **WHEN** the server answers with an error
- **THEN** the form stays open with the typed text and shows the message
