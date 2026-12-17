## ADDED Requirements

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

## MODIFIED Requirements

### Requirement: Bots are stopped on public submit
The system SHALL limit review submit requests per visitor, and SHALL reject a submit request that fills the hidden honeypot field. A rejected honeypot request SHALL NOT store a review.

#### Scenario: Honeypot is filled
- **WHEN** a submit request has a value in the honeypot field
- **THEN** the system stores nothing and does not tell the sender why

#### Scenario: Too many submissions
- **WHEN** a visitor sends more submit requests than the limit in the time window
- **THEN** the system answers 429

## REMOVED Requirements

### Requirement: One review per shopper and product
**Reason**: Guests can no longer review, so the per-email rule for guests is gone.
**Migration**: Replaced by "One review per customer and product". The per-user rule and its 409 answer stay.

### Requirement: Guests give a name and email
**Reason**: Only logged-in customers can review.
**Migration**: Replaced by "Name and email come from the account". Clients stop sending `author_name` and `author_email`.

### Requirement: A shopper can review several delivered items of one order
**Reason**: The order-only submit route duplicates the product submit route.
**Migration**: Replaced by "One submit request holds one or more reviews". Send `POST /account/reviews` with `reviews: [{product_id, rating, title, content}]` in place of `POST /account/orders/{id}/reviews` and `POST /products/{id}/reviews`.
