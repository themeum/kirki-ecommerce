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
The system SHALL read the `review_moderation` product setting when a review is created. With `auto` the new review SHALL be `approved`. With `manual` the new review SHALL be `pending`. A store that has not set the value SHALL use `manual`.

#### Scenario: Automatic moderation
- **WHEN** `review_moderation` is `auto` and a shopper submits a review
- **THEN** the review is stored as `approved`

#### Scenario: Manual moderation
- **WHEN** `review_moderation` is `manual` and a shopper submits a review
- **THEN** the review is stored as `pending` and the response says it waits for approval

### Requirement: Reviews can only be written for published products when reviews are on
The system SHALL accept a new review only when the `is_enabled_reviews` setting is on and the product is published.

#### Scenario: Reviews are off
- **WHEN** `is_enabled_reviews` is off and a shopper submits a review
- **THEN** the system answers 403 and stores nothing

#### Scenario: Product is not published
- **WHEN** a shopper submits a review for a draft or missing product
- **THEN** the system answers 404 and stores nothing

### Requirement: One review per shopper and product
The system SHALL keep at most one review for each product and logged-in user, and at most one review for each product and author email. The email comparison SHALL ignore letter case. A second submission SHALL be refused with 409, whatever the status of the first review.

#### Scenario: Logged-in user reviews twice
- **WHEN** a logged-in user who already has a review on a product submits another
- **THEN** the system answers 409 and keeps the first review

#### Scenario: Guest reuses an email
- **WHEN** a guest submits a review with an email that already has a review on that product, in any letter case
- **THEN** the system answers 409

#### Scenario: Two submissions at the same moment
- **WHEN** two requests from the same user for one product run at the same time
- **THEN** the database allows only one review and the other request answers 409

### Requirement: Guests give a name and email
When the visitor is not logged in and the permission setting allows guests, the system SHALL require an author name and a valid author email. When the visitor is logged in, the system SHALL take the name and email from the user account and ignore name and email in the request.

#### Scenario: Guest without email
- **WHEN** a guest submits a review without an email
- **THEN** the system answers 422

#### Scenario: Logged-in user sends another name
- **WHEN** a logged-in user submits a review with a different name in the body
- **THEN** the review shows the name from the user account

### Requirement: Bots are stopped on public submit
The system SHALL limit review submissions per visitor, and SHALL reject a submission that fills the hidden honeypot field. A rejected honeypot submission SHALL NOT store a review.

#### Scenario: Honeypot is filled
- **WHEN** a submission has a value in the honeypot field
- **THEN** the system stores nothing and does not tell the sender why

#### Scenario: Too many submissions
- **WHEN** a visitor sends more submissions than the limit in the time window
- **THEN** the system answers 429

### Requirement: A shopper can review several delivered items of one order
The system SHALL accept one request that holds a review for each of several products of one order of the logged-in customer. The system SHALL apply the same rules as for a single review to each entry. The request SHALL succeed for all entries or for none.

#### Scenario: Two items reviewed from one order
- **WHEN** a customer sends reviews for two delivered products of their order
- **THEN** the system stores two reviews, each linked to its order item and marked verified

#### Scenario: One entry is not valid
- **WHEN** one entry has a rating of 0
- **THEN** the system answers 422 and stores none of the entries

#### Scenario: Product is not in the order
- **WHEN** an entry names a product that is not in that order, or the order belongs to another customer
- **THEN** the system answers 404 and stores nothing

### Requirement: A logged-in author can edit and delete their own review
The system SHALL let a logged-in user change the rating, title and text of their own review, and delete it. The verified flag SHALL NOT change on edit. When `review_moderation` is `manual`, an edited review SHALL return to `pending`, unless its status is `spam` or `hidden`, which SHALL stay. Deleting a review SHALL delete its replies and SHALL let the user write a new review for that product.

#### Scenario: Edit under manual moderation
- **WHEN** a user edits their approved review and `review_moderation` is `manual`
- **THEN** the review is saved with the new text and its status is `pending`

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
