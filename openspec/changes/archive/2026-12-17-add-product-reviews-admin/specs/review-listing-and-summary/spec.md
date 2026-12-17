## MODIFIED Requirements

### Requirement: Public review list of a product
The system SHALL provide a public endpoint that returns the approved reviews of one published product, one page at a time. Each review SHALL hold its ID, rating, title, text, author name, verified flag, creation time, and its replies. The reviews SHALL be one paginated list under the key `reviews`, with the pagination data beside the results. The response SHALL also hold the rating summary of the product, a flag that tells whether reviews are on, and the `viewer` block for the current visitor. The response SHALL NOT hold a star-rating flag, because every review has a star rating. A product that is missing or not published SHALL answer 404.

#### Scenario: List with reviews
- **WHEN** a visitor requests the reviews of a published product that has three approved reviews
- **THEN** the response has a paginated `reviews` list with the three reviews, the summary, and the `viewer` block

#### Scenario: Hidden reviews are not listed
- **WHEN** the product also has a `pending` review and a `spam` review
- **THEN** neither is in the list

#### Scenario: Product not published
- **WHEN** a visitor requests the reviews of a draft product
- **THEN** the system answers 404

#### Scenario: Reviews are off
- **WHEN** `is_enabled_reviews` is off
- **THEN** the response has no reviews, a zero summary, and a flag that tells the storefront that reviews are off

#### Scenario: Own pending review
- **WHEN** a logged-in customer has a pending review on the product
- **THEN** the review is not in the `reviews` list and is in the `viewer` block as their own review
