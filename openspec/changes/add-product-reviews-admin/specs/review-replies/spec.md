## MODIFIED Requirements

### Requirement: Admins reply to reviews
The system SHALL let an administrator write the reply of a review and delete it. A review SHALL have at most one reply. Writing a reply for a review that has no reply SHALL create it; writing a reply for a review that has one SHALL replace its text. A reply SHALL hold text of 1 to 1500 characters, sanitized, and the administrator who last wrote it. A user who is not an administrator SHALL be refused.

#### Scenario: Add a reply
- **WHEN** an administrator writes a reply with valid text for a review that has no reply
- **THEN** the system stores the reply for that review and answers 201 with the reply

#### Scenario: Reply is empty
- **WHEN** an administrator sends an empty reply
- **THEN** the system answers 422 and stores nothing

#### Scenario: Shopper tries to reply
- **WHEN** a logged-in customer or a guest calls a reply endpoint
- **THEN** the system answers 403 for the customer and 401 for the guest, and stores nothing

#### Scenario: Edit and delete
- **WHEN** an administrator writes the reply of a review that has one, or deletes it
- **THEN** the system answers 200 and the review keeps one reply with the new text, or has no reply

#### Scenario: Review is missing
- **WHEN** an administrator replies to a review that does not exist
- **THEN** the system answers 404

#### Scenario: Delete when there is no reply
- **WHEN** an administrator deletes the reply of a review that has none
- **THEN** the system answers 404
