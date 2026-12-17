## MODIFIED Requirements

### Requirement: A logged-in author can edit and delete their own review
The system SHALL let a logged-in user change the rating, title and text of their own review, and delete it. The verified flag SHALL NOT change on edit. When `review_moderation` is `manual`, a review whose title or text changes SHALL return to `pending`, unless its status is `spam` or `hidden`, which SHALL stay. A change of only the rating SHALL keep the status. The update time of a review SHALL be the time of the author's last change of the rating, title or text; a status change by the merchant SHALL NOT change it. An author SHALL NOT be able to delete a review with the status `spam` or `hidden`. Deleting a review SHALL delete its replies and SHALL let the user write a new review for that product.

#### Scenario: Edit under manual moderation
- **WHEN** a user changes the title or text of their approved review and `review_moderation` is `manual`
- **THEN** the review is saved with the new text and its status is `pending`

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
