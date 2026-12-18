# review-replies Specification

## Purpose

Defines how a store answers a review: who can write a reply, how a reply is stored and shown to shoppers and admins, and what happens to replies when a review or an admin user is removed.

## Requirements

### Requirement: Admins reply to reviews
The system SHALL let an administrator add a reply to a review, edit a reply, and delete a reply. A reply SHALL hold text of 1 to 1500 characters, sanitized, and the administrator who wrote it. A review SHALL be able to hold more than one reply. A user who is not an administrator SHALL be refused.

#### Scenario: Add a reply
- **WHEN** an administrator replies to a review with valid text
- **THEN** the system stores the reply for that review and answers 201 with the reply

#### Scenario: Reply is empty
- **WHEN** an administrator sends an empty reply
- **THEN** the system answers 422 and stores nothing

#### Scenario: Shopper tries to reply
- **WHEN** a logged-in customer or a guest calls a reply endpoint
- **THEN** the system answers 403 for the customer and 401 for the guest, and stores nothing

#### Scenario: Edit and delete
- **WHEN** an administrator edits or deletes a reply
- **THEN** the reply changes or is removed, and the other replies of the review stay

#### Scenario: Review is missing
- **WHEN** an administrator replies to a review that does not exist
- **THEN** the system answers 404

### Requirement: Shoppers see replies under approved reviews
The system SHALL include the replies of a review, oldest first, in the public review list. A public reply SHALL hold its ID, text, creation time, and the store name as its author. A public reply SHALL NOT show the name, email or ID of the administrator who wrote it. Replies of a review that is not `approved` SHALL NOT be public.

#### Scenario: Reply is shown with the store name
- **WHEN** a review has one reply and the store name is "Acme"
- **THEN** the public list shows the reply with author "Acme"

#### Scenario: Admin identity is hidden
- **WHEN** a public response includes a reply
- **THEN** it has no administrator name, email or user ID

#### Scenario: Reply under a hidden review
- **WHEN** a review is `pending` and has a reply
- **THEN** the review and its reply are not public

#### Scenario: Replies load without extra queries per review
- **WHEN** the public list returns a page of reviews
- **THEN** the replies of all reviews on that page load with one query

### Requirement: Replies follow the life of the review and the admin
The system SHALL delete the replies of a review when the review is deleted. The system SHALL keep a reply when the administrator who wrote it is deleted, and the author link SHALL become empty.

#### Scenario: Review is deleted
- **WHEN** a review with two replies is deleted
- **THEN** both replies are deleted

#### Scenario: Admin account is deleted
- **WHEN** the administrator who wrote a reply is deleted
- **THEN** the reply stays and still shows under the review

### Requirement: Reply events are available to developers
The system SHALL fire a developer action after a reply is created. The action SHALL pass the reply and its review.

#### Scenario: Reply created
- **WHEN** a reply is stored
- **THEN** the reply action fires once with the reply and the review
