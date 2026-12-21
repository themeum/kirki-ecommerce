# review-eligibility Specification

## Purpose

Defines who may write a review for a product: the permission and moderation settings, how a verified buyer is found, the eligibility answer that the storefront reads, and the list of delivered items that can still be reviewed.

## Requirements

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

### Requirement: A verified buyer has a delivered order for the product
The system SHALL treat a logged-in user as a verified buyer of a product when an order of that user's customer record has an item for that product, and the order's fulfillment status is `delivered`. The order's payment status SHALL NOT change the result. A guest SHALL NOT be a verified buyer. The system SHALL store the verified flag and the matching order item on the review when it is created, and SHALL use the most recently delivered matching order item.

#### Scenario: Buyer with a delivered order
- **WHEN** a logged-in user with a delivered, paid order for a product submits a review
- **THEN** the review is stored with the verified flag on and linked to that order item

#### Scenario: Delivered order that was refunded
- **WHEN** the user's delivered order for the product has the payment status `refunded`
- **THEN** the user is still a verified buyer of that product

#### Scenario: Order not delivered yet
- **WHEN** the user's only order for the product is shipped but not delivered
- **THEN** the user is not a verified buyer of that product

#### Scenario: Verified badge under a looser permission
- **WHEN** `review_permission` is `logged_in` and the user has a delivered order for the product
- **THEN** the review is still marked verified

#### Scenario: Guest order merged after login
- **WHEN** a guest order was merged into the user's account after login
- **THEN** that order counts for the user's verified status

#### Scenario: Order item is removed later
- **WHEN** the order item linked to a review is deleted
- **THEN** the review stays, keeps its verified flag, and the link becomes empty

### Requirement: Eligibility answer and submit use one rule
The submit endpoint SHALL apply the same eligibility rule as the viewer block of the public review list. A refused submit SHALL answer with the status of the reason: `login_required` 401, `purchase_required` and `disabled` 403, `product_unavailable` 404, and `already_reviewed` 409.

#### Scenario: Answer and submit agree
- **WHEN** the viewer block says `can_review` is false for a reason
- **THEN** a submit from the same visitor for that product is refused for the same reason

#### Scenario: Status follows the reason
- **WHEN** a submit is refused with reason `purchase_required`
- **THEN** the response status is 403

### Requirement: Delivered items that wait for a review
The system SHALL provide an endpoint for the logged-in customer that lists items of their delivered orders that are not reviewed yet. Each entry SHALL hold the order, the order item, the product name, slug and image, and the delivery time. The list SHALL show each product once, SHALL leave out products that are not published or that the user already reviewed, and SHALL be newest delivery first. It SHALL return nothing when reviews are off.

#### Scenario: One delivered item is waiting
- **WHEN** a customer has one delivered order with one unreviewed product
- **THEN** the list has one entry for that product with its order and delivery time

#### Scenario: Product already reviewed
- **WHEN** the customer already reviewed a product from a delivered order
- **THEN** that product is not in the list

#### Scenario: Same product in two orders
- **WHEN** the customer received one product in two delivered orders and has not reviewed it
- **THEN** the list has one entry, for the most recent delivery

#### Scenario: Not logged in
- **WHEN** a guest calls the endpoint
- **THEN** the system answers 401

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
