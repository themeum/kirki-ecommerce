# storefront-review-display Specification

## Purpose

Shows shoppers the rating and the published reviews of a product, on the shop cards and on the product page.

## Requirements

### Requirement: Shop cards show the rating
Each product card of the shop list and of the account wishlist SHALL show stars filled to the average rating, and the number of published reviews in parentheses. A product with no published review SHALL show no stars and no count. The stars SHALL have a text alternative that gives the average and the count.

#### Scenario: Product with reviews
- **WHEN** a shopper opens the shop and a product has 12 published reviews with an average of 4.3
- **THEN** its card shows stars filled to 4.3 and "(12)"
- **AND** a screen reader gets "Rated 4.3 out of 5 from 12 reviews"

#### Scenario: Product without reviews
- **WHEN** a product has no published review
- **THEN** its card shows no stars and no "(0)"

#### Scenario: Cards loaded without a page reload
- **WHEN** a shopper sorts, searches or changes the page of the shop list
- **THEN** the new cards show the rating in the same way

### Requirement: Product page shows the rating near the price
The product page SHALL show the stars, the average with one decimal place, and the number of reviews under the price. The text SHALL be a link that moves the page to the Customer Reviews section. With no published review this row SHALL NOT show.

#### Scenario: Rating row
- **WHEN** a product has 12 published reviews with an average of 4.3
- **THEN** the page shows the stars, "4.3" and "12 reviews", and a click moves to the Customer Reviews section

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

### Requirement: Five reviews at a time
The section SHALL show five reviews first. While more reviews match, a "Load more reviews" button SHALL add the next five under the ones already shown. The section SHALL say how many are shown, for example "Showing 5 of 12 reviews".

#### Scenario: Load more
- **WHEN** a product has 12 published reviews and the shopper clicks "Load more reviews" two times
- **THEN** 10 and then 12 reviews show, and the button is gone after the last page

#### Scenario: Loading fails
- **WHEN** the request for more reviews fails
- **THEN** the shown reviews stay, an error message shows, and the shopper can try again

### Requirement: Reviews off hides every rating
When the merchant turns reviews off, the storefront SHALL show no stars, no counts, no Customer Reviews section and no review button, also for products that already have reviews. The stored reviews SHALL stay, and SHALL show again when the merchant turns reviews on.

#### Scenario: Turned off after reviews exist
- **WHEN** a product has 12 published reviews and the merchant turns reviews off
- **THEN** the shop card and the product page show no sign of reviews

#### Scenario: Turned on again
- **WHEN** the merchant turns reviews on again
- **THEN** the same 12 reviews, the average and the count are back
