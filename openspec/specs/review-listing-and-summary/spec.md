# review-listing-and-summary Specification

## Purpose

Defines what a shopper can read about reviews: the public review list of one product with its filters and sort, the rating summary, and the rating average and review count on shop and product responses.

## Requirements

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

### Requirement: The list can be filtered and sorted
The system SHALL let the visitor filter the list by one rating from 1 to 5, and by verified reviews only, and sort it by creation time or by rating in either direction. The default order SHALL be newest first. In an order by creation time, reviews with no title and no text SHALL come after all other reviews. An unknown sort field or direction SHALL fall back to the default order. The page size SHALL have a default and a maximum.

#### Scenario: Filter by rating
- **WHEN** a visitor filters by rating 5
- **THEN** only approved reviews with rating 5 are listed

#### Scenario: Filter verified only
- **WHEN** a visitor asks for verified reviews only
- **THEN** only approved reviews with the verified flag on are listed

#### Scenario: Sort by highest rating
- **WHEN** a visitor sorts by rating, descending
- **THEN** the 5-star reviews come first, and reviews with the same rating are newest first

#### Scenario: Unknown sort field
- **WHEN** a visitor sorts by a field that is not allowed
- **THEN** the list is newest first and no error is raised

#### Scenario: Page size too large
- **WHEN** a visitor asks for more reviews per page than the maximum
- **THEN** the page holds the maximum

### Requirement: The summary counts all approved reviews
The system SHALL return a rating summary with the number of approved reviews, the average rating rounded to one decimal place, the count for each rating from 1 to 5, and the count of verified reviews. The summary SHALL cover all approved reviews of the product and SHALL NOT change with the list filters. A rating with no reviews SHALL have a count of 0. A product with no approved reviews SHALL have an average of null.

#### Scenario: Summary of three reviews
- **WHEN** a product has approved reviews with ratings 5, 5 and 4
- **THEN** the summary has count 3, average 4.7, and breakdown 5:2, 4:1, 3:0, 2:0, 1:0

#### Scenario: Summary ignores the filter
- **WHEN** a visitor filters the list by rating 5
- **THEN** the summary still covers all three approved reviews

#### Scenario: New review is counted at once
- **WHEN** a review is approved
- **THEN** the next read of the summary includes it, with no delay and no manual refresh

#### Scenario: No reviews
- **WHEN** a product has no approved reviews
- **THEN** the summary has count 0, average null, and every breakdown count 0

### Requirement: Product responses carry the rating
The storefront shop list and single product responses SHALL include the average rating and the review count of each product, counted from approved reviews only. The shop list SHALL load them for all products of a page with a fixed number of database queries, whatever the page size. When `is_enabled_reviews` is off the fields SHALL hold a count of 0 and an average of null, and no review query SHALL run.

#### Scenario: Shop list with ratings
- **WHEN** a visitor opens a shop list page of 12 products
- **THEN** every product has its review count and average rating
- **AND** the page does not run one review query for each product

#### Scenario: Product without reviews
- **WHEN** a product has no approved reviews
- **THEN** its count is 0 and its average is null

#### Scenario: Reviews are off
- **WHEN** `is_enabled_reviews` is off
- **THEN** every product has count 0 and average null

#### Scenario: Existing consumers are not broken
- **WHEN** a client reads the shop list response that it read before this change
- **THEN** every field that existed before keeps its name and value, and the rating fields are additions

### Requirement: The list can be limited to low ratings
The public review list SHALL accept a highest rating from 1 to 5 and then return only reviews with that rating or lower. Another value SHALL answer 422. Without it the list does not change.

#### Scenario: Critical reviews
- **WHEN** a visitor asks for reviews with a highest rating of 2
- **THEN** only approved reviews with rating 1 or 2 are listed, and the summary does not change

### Requirement: The list can answer with rendered HTML
The public review list SHALL accept `format=html` and then return the reviews of the page as the same HTML that the product page shows, with the total and whether more pages exist. The data SHALL obey the same rules as the normal answer. Without it the answer does not change.

#### Scenario: Second page as HTML
- **WHEN** the product page asks for page 2 with five reviews per page and `format=html`
- **THEN** the answer holds the HTML of reviews 6 to 10, the total and the more-pages flag

#### Scenario: Own review
- **WHEN** a logged-in customer with a published review asks for the list with `format=html`
- **THEN** the customer's own review is not in the rows, because the page shows it first
