## ADDED Requirements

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

## MODIFIED Requirements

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
