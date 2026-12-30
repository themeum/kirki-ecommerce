# product-reviews Specification

## Purpose

Defines the product review record: what a review holds, which statuses it moves through, how the moderation setting decides its first status, and how a shopper submits, edits and deletes a review.

## Requirements

### Requirement: A review belongs to a product and holds a rating
The system SHALL store each review with its product, an integer rating from 1 to 5, an optional title, an optional text body, the author name, the author email, the linked user when the author was logged in, the purchase it was verified against, a verified flag, and a status. A review SHALL be deleted when its product is deleted.

#### Scenario: Review is stored with a rating
- **WHEN** a shopper submits a review with rating 4 for a published product
- **THEN** the system stores one review for that product with rating 4

#### Scenario: Rating is out of range
- **WHEN** a shopper submits a rating of 0 or 6, or a rating that is not a whole number
- **THEN** the system answers 422 and stores nothing

#### Scenario: Product is deleted
- **WHEN** a merchant deletes a product that has reviews
- **THEN** the reviews of that product, and their replies, are deleted

### Requirement: Review text is limited and cleaned
The system SHALL accept a title of up to 150 characters and a text body that is empty or between 20 and 1500 characters. The system SHALL sanitize all text input. The author email SHALL NOT appear in any storefront response.

#### Scenario: Text body is too short
- **WHEN** a shopper submits a text body of 5 characters
- **THEN** the system answers 422 and stores nothing

#### Scenario: Rating without text
- **WHEN** a shopper submits a rating with no title and no text body
- **THEN** the system accepts the review

#### Scenario: Email is never public
- **WHEN** any storefront endpoint returns a review
- **THEN** the response has the author name and no author email

### Requirement: Review status is pending, approved, spam or hidden
A review SHALL have exactly one status: `pending`, `approved`, `spam` or `hidden`. Only `approved` reviews SHALL be visible to shoppers and counted in ratings.

#### Scenario: Pending review is hidden
- **WHEN** a review has status `pending`, `spam` or `hidden`
- **THEN** it is not in the public review list and not in any rating count or average

### Requirement: Moderation setting decides the first status
The system SHALL read the `review_moderation` product setting when a review is created. With `auto` the new review SHALL be `approved`. With `manual` a new review that has a title or text SHALL be `pending`, and a new review with only a rating (no title and no text) SHALL be `approved`, because it holds nothing to check. A store that has not set the value SHALL use `manual`. When one request stores several reviews, the response SHALL say they wait for approval when at least one of them is `pending`.

#### Scenario: Automatic moderation
- **WHEN** `review_moderation` is `auto` and a shopper submits a review
- **THEN** the review is stored as `approved`

#### Scenario: Manual moderation
- **WHEN** `review_moderation` is `manual` and a shopper submits a review with a title or text
- **THEN** the review is stored as `pending` and the response says it waits for approval

#### Scenario: Rating-only review under manual moderation
- **WHEN** `review_moderation` is `manual` and a shopper submits a rating with no title and no text
- **THEN** the review is stored as `approved`, shows on the product page, and the response says it is published

#### Scenario: Mixed submit under manual moderation
- **WHEN** `review_moderation` is `manual` and one request holds a rating-only entry and an entry with text
- **THEN** the rating-only review is `approved`, the other is `pending`, and the response says it waits for approval

### Requirement: Reviews can only be written for published products when reviews are on
The system SHALL accept a new review only when the `is_enabled_reviews` setting is on and the product is published.

#### Scenario: Reviews are off
- **WHEN** `is_enabled_reviews` is off and a shopper submits a review
- **THEN** the system answers 403 and stores nothing

#### Scenario: Product is not published
- **WHEN** a shopper submits a review for a draft or missing product
- **THEN** the system answers 404 and stores nothing

### Requirement: Bots are stopped on public submit
The system SHALL limit review submit requests per visitor, and SHALL reject a submit request that fills the hidden honeypot field. A rejected honeypot request SHALL NOT store a review.

#### Scenario: Honeypot is filled
- **WHEN** a submit request has a value in the honeypot field
- **THEN** the system stores nothing and does not tell the sender why

#### Scenario: Too many submissions
- **WHEN** a visitor sends more submit requests than the limit in the time window
- **THEN** the system answers 429

### Requirement: A logged-in author can edit and delete their own review
The system SHALL let a logged-in user change the rating, title and text of their own review, and delete it. The verified flag SHALL NOT change on edit. When `review_moderation` is `manual`, a review whose title or text changes SHALL return to `pending` when it still has a title or text, and SHALL become `approved` when the change leaves no title and no text; a review whose status is `spam` or `hidden` SHALL keep that status. A change of only the rating SHALL keep the status. The update time of a review SHALL be the time of the author's last change of the rating, title or text; a status change by the merchant SHALL NOT change it. An author SHALL NOT be able to delete a review with the status `spam` or `hidden`. Deleting a review SHALL delete its replies and SHALL let the user write a new review for that product.

#### Scenario: Edit under manual moderation
- **WHEN** a user changes the title or text of their approved review and `review_moderation` is `manual`
- **THEN** the review is saved with the new text and its status is `pending`

#### Scenario: Author removes all text under manual moderation
- **WHEN** a user removes the title and the text of their review and `review_moderation` is `manual`
- **THEN** the review is saved as a rating only and its status is `approved`

#### Scenario: Only the rating changes
- **WHEN** a user changes only the rating of their approved review and `review_moderation` is `manual`
- **THEN** the review stays `approved` with the new rating and an edit time

#### Scenario: Save with no change
- **WHEN** a user saves their review with the same rating, title and text
- **THEN** the status and the edit time do not change

#### Scenario: Merchant changes the status
- **WHEN** a merchant approves, hides or marks a review as spam
- **THEN** the update time of the review does not change

#### Scenario: Delete a rejected review
- **WHEN** a user deletes their own review that is `spam` or `hidden`
- **THEN** the system answers 403 and keeps the review

#### Scenario: Edit under automatic moderation
- **WHEN** a user edits their approved review and `review_moderation` is `auto`
- **THEN** the review stays `approved`

#### Scenario: Edit someone else's review
- **WHEN** a user edits or deletes a review that belongs to another user
- **THEN** the system answers 404 and changes nothing

#### Scenario: Delete then review again
- **WHEN** a user deletes their review and submits a new review for the same product
- **THEN** the system accepts the new review

### Requirement: Review events are available to developers
The system SHALL fire a developer action when a review is created, when its status changes, and when it is deleted. Each action SHALL pass the review and, for a status change, the previous status.

#### Scenario: Review created
- **WHEN** a review is stored
- **THEN** the created action fires once with that review

#### Scenario: Status changes
- **WHEN** an admin changes a review from `pending` to `approved`
- **THEN** the status action fires with the review and the previous status `pending`

### Requirement: One review per customer and product
The system SHALL keep at most one review for each product and logged-in user. A second submission SHALL be refused with 409, whatever the status of the first review.

#### Scenario: Customer reviews twice
- **WHEN** a logged-in customer who already has a review on a product submits another
- **THEN** the system answers 409 and keeps the first review

#### Scenario: Two submissions at the same moment
- **WHEN** two requests from the same user for one product run at the same time
- **THEN** the database allows only one review and the other request answers 409

### Requirement: Name and email come from the account
Only a logged-in user SHALL be able to submit a review. The system SHALL take the author name and email from the user account and SHALL ignore a name or email in the request. A guest SHALL get 401.

#### Scenario: Guest submits
- **WHEN** a visitor who is not logged in submits a review
- **THEN** the system answers 401 and stores nothing

#### Scenario: Logged-in user sends another name
- **WHEN** a logged-in user submits a review with a different name in the body
- **THEN** the review shows the name from the user account

### Requirement: One submit request holds one or more reviews
The system SHALL accept one submit request from a logged-in customer with a list of one or more reviews, each for a different product. The system SHALL apply the same rules to each entry as to a single review, and SHALL find the verified purchase of each product on its own. The request SHALL store all entries or none. The response SHALL list the stored reviews, and its message SHALL say whether they are published or wait for approval.

#### Scenario: One review from the product page
- **WHEN** a customer sends a list with one review for a product they may review
- **THEN** the system stores one review and answers 201 with it

#### Scenario: Two items of one order
- **WHEN** a customer sends reviews for two delivered products of their order
- **THEN** the system stores two reviews, each marked verified and linked to its order item

#### Scenario: One entry is not valid
- **WHEN** one entry has a rating of 0
- **THEN** the system answers 422 and stores none of the entries

#### Scenario: One entry is not allowed
- **WHEN** one entry is for a product the customer already reviewed
- **THEN** the system answers 409 and stores none of the entries

#### Scenario: Same product twice
- **WHEN** two entries name the same product
- **THEN** the system answers 422 and stores nothing
