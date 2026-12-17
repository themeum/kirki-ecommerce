## ADDED Requirements

### Requirement: Only logged-in customers can review
The system SHALL check the `review_permission` setting on the submit endpoint. With `logged_in` every logged-in user may review. With `verified_buyers` only a logged-in user who bought and received the product may review. A guest SHALL NOT be able to review under any setting.

#### Scenario: Guest
- **WHEN** a guest submits a review under any `review_permission`
- **THEN** the system answers 401 and stores nothing

#### Scenario: Logged-in user without a purchase
- **WHEN** `review_permission` is `verified_buyers` and a logged-in user with no delivered order for the product submits a review
- **THEN** the system answers 403 and stores nothing

#### Scenario: Logged-in user under logged_in
- **WHEN** `review_permission` is `logged_in` and a logged-in user with no order submits a valid review
- **THEN** the system stores the review with the verified flag off

### Requirement: The review list tells the viewer if they can review
The public review list of a product SHALL include a `viewer` block for the current visitor with `can_review`, a `reason` when `can_review` is false, whether the visitor would be verified, and the visitor's own review for the product when it exists. The reason SHALL be one of `disabled`, `product_unavailable`, `login_required`, `purchase_required` and `already_reviewed`.

#### Scenario: Guest
- **WHEN** a guest reads the reviews of a product
- **THEN** the viewer block has `can_review` false with reason `login_required`

#### Scenario: Customer who can review
- **WHEN** a logged-in customer with a delivered order for the product reads its reviews and `review_permission` is `verified_buyers`
- **THEN** the viewer block has `can_review` true and says the review would be verified

#### Scenario: User who already reviewed
- **WHEN** a logged-in user who already reviewed the product reads its reviews
- **THEN** the viewer block has `can_review` false with reason `already_reviewed`, and it includes their own review with its status

#### Scenario: Reviews are off
- **WHEN** `is_enabled_reviews` is off
- **THEN** the viewer block has `can_review` false with reason `disabled`

## MODIFIED Requirements

### Requirement: Merchants choose who can review
The system SHALL have the product settings `review_permission` with the values `logged_in` and `verified_buyers`, and `review_moderation` with the values `auto` and `manual`. A store that has not set `review_permission`, or that holds a value that is no longer in the list, SHALL use `verified_buyers`. The settings update API SHALL validate and sanitize both keys, and SHALL refuse any other value. The existing keys `is_enabled_reviews` and `is_enabled_star_ratings` SHALL keep their meaning and their stored values.

#### Scenario: Save a permission
- **WHEN** an admin saves the product settings with `review_permission` set to `logged_in`
- **THEN** the setting is stored and later reads return `logged_in`

#### Scenario: Unknown value
- **WHEN** an admin saves `review_permission` with a value that is not in the list, such as `anyone`
- **THEN** the system answers 422 and the stored value does not change

#### Scenario: Existing store after upgrade
- **WHEN** a store upgrades from a version that has no review settings
- **THEN** `is_enabled_reviews` and `is_enabled_star_ratings` keep their old values
- **AND** the new keys read as their defaults without any stored data being rewritten

#### Scenario: Stored value is no longer allowed
- **WHEN** a development store holds `review_permission` as `anyone`
- **THEN** the review rules use `verified_buyers`

### Requirement: Eligibility answer and submit use one rule
The submit endpoint SHALL apply the same eligibility rule as the viewer block of the public review list. A refused submit SHALL answer with the status of the reason: `login_required` 401, `purchase_required` and `disabled` 403, `product_unavailable` 404, and `already_reviewed` 409.

#### Scenario: Answer and submit agree
- **WHEN** the viewer block says `can_review` is false for a reason
- **THEN** a submit from the same visitor for that product is refused for the same reason

#### Scenario: Status follows the reason
- **WHEN** a submit is refused with reason `purchase_required`
- **THEN** the response status is 403

## REMOVED Requirements

### Requirement: The permission setting is enforced on the server
**Reason**: The `anyone` value and guest reviews are removed.
**Migration**: Replaced by "Only logged-in customers can review". A guest gets 401 under every setting.

### Requirement: Eligibility answer for a product
**Reason**: The separate eligibility endpoint is merged into the public review list, which the product page reads anyway.
**Migration**: Replaced by "The review list tells the viewer if they can review". Read `viewer` from `GET /products/{id}/reviews` in place of `GET /products/{id}/reviews/eligibility`. The `requires_guest_fields` field is gone.
