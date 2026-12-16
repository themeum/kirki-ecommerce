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
