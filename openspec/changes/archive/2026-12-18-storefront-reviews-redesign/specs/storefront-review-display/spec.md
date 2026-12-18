## MODIFIED Requirements

### Requirement: Customer Reviews section
While reviews are on, the product page SHALL have a separate Customer Reviews section below the product tabs, with the heading "Customer reviews". The section SHALL have two columns that stack on a narrow screen: a summary column and a review list column. The summary column SHALL show the average with one decimal place, stars filled to the average, "Based on N reviews", a bar with the count for each rating from 5 to 1, and the review action of the visitor. The rating bars SHALL fill in the dark text color and SHALL NOT be buttons. Colors and spacing SHALL come from the storefront design tokens.

Each review card SHALL show the stars, the title when it exists, a line with the author name, the date, "Verified purchase" with a check icon when it is verified, and a "Your review" chip on the visitor's own review, then the text when it exists with "Read more" when the text is long, then the replies thread. The thread SHALL show the store replies and the customer replies of the review, oldest first. A store reply SHALL be labelled "Reply from {store name}", or "Reply from the store" when the store name is empty. A customer reply SHALL be labelled "Reply from {review author name}", or "Your reply" for the author. Each reply SHALL show its date. The first page of reviews SHALL be in the HTML that the server sends.

#### Scenario: Section with reviews
- **WHEN** a shopper opens a product with published reviews
- **THEN** the section shows the summary column, the bars and the newest reviews

#### Scenario: Reviews that are not published
- **WHEN** a product also has pending, hidden and spam reviews of other customers
- **THEN** none of them is in the list or in the numbers

#### Scenario: No reviews yet
- **WHEN** reviews are on, the product has no published review and the visitor has no own review
- **THEN** the summary column shows no stars and no bars, the text "No reviews yet" and "Be the first to review this product.", and the review action of the visitor; "Write a review" opens the review window

#### Scenario: Store reply
- **WHEN** a review has a store reply and the store name is "Acme"
- **THEN** the reply shows under the review with "Reply from Acme" and its date, and never the name of the administrator

#### Scenario: Customer reply
- **WHEN** a review by "Priya Shah" has a store reply and then a reply by Priya
- **THEN** the store reply shows first, then Priya's reply labelled "Reply from Priya Shah"; Priya sees "Your reply"

#### Scenario: Rating bars do not filter
- **WHEN** a shopper clicks the bar of 4 stars
- **THEN** the list does not change

#### Scenario: HTML in a review
- **WHEN** a review title, text or reply holds HTML or script code
- **THEN** it shows as plain text

## REMOVED Requirements

### Requirement: Filter and sort the reviews
**Reason**: The new design shows one list, most recent first, with no filters and no sort menu.
**Migration**: None for stores; the feature is unreleased. The public REST list keeps its filter and sort parameters, so code that calls it is not affected. The storefront always asks for the most recent first.
