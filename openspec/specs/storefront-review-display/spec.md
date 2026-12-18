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
While reviews are on, the product page SHALL have a separate Customer Reviews section below the product tabs. It SHALL show the total, the average, and a bar with the count for each rating from 5 to 1. Each review SHALL show the author name, a Verified Buyer icon with a tooltip when it is verified, the date, the date of the last edit when the author changed it, the stars, the title and text when they exist or the note "Rating only, no written review", and the replies of the store, oldest first. The first page of reviews SHALL be in the HTML that the server sends.

#### Scenario: Section with reviews
- **WHEN** a shopper opens a product with published reviews
- **THEN** the section shows the summary, the bars and the newest reviews

#### Scenario: Reviews that are not published
- **WHEN** a product also has pending, hidden and spam reviews of other customers
- **THEN** none of them is in the list or in the numbers

#### Scenario: No reviews yet
- **WHEN** reviews are on and the product has no published review
- **THEN** the section shows "No reviews yet" with no summary, filters or sort menu

#### Scenario: Store reply
- **WHEN** a review has a reply
- **THEN** the reply shows under the review with the store name and its date, and never the name of the administrator

#### Scenario: Edited review
- **WHEN** the author changed the rating, title or text of a published review
- **THEN** the review shows "Edited on" with the date of the change, below its original date

#### Scenario: HTML in a review
- **WHEN** a review title or text holds HTML or script code
- **THEN** it shows as plain text

### Requirement: Five reviews at a time
The section SHALL show five reviews first. While more reviews match, a "Load more reviews" button SHALL add the next five under the ones already shown. The section SHALL say how many are shown, for example "Showing 5 of 12 reviews".

#### Scenario: Load more
- **WHEN** a product has 12 published reviews and the shopper clicks "Load more reviews" two times
- **THEN** 10 and then 12 reviews show, and the button is gone after the last page

#### Scenario: Loading fails
- **WHEN** the request for more reviews fails
- **THEN** the shown reviews stay, an error message shows, and the shopper can try again

### Requirement: Filter and sort the reviews
The section SHALL have the filters All, Verified, 5 stars and Critical (1 and 2 stars), each with its count. All SHALL always show; another filter SHALL show only when its count is above zero. A click on a rating bar SHALL filter by that rating. The shopper SHALL be able to sort by most recent (the default), highest rated and lowest rated. Most recent SHALL show reviews with a title or text first, and rating-only reviews last. A new filter or sort SHALL start again with the first five reviews. The summary SHALL NOT change with the filter.

#### Scenario: Critical reviews
- **WHEN** a shopper chooses Critical
- **THEN** only published reviews with 1 or 2 stars show

#### Scenario: Rating bar
- **WHEN** a shopper clicks the bar of 4 stars
- **THEN** only 4-star reviews show

#### Scenario: Rating-only reviews
- **WHEN** a product has a written review and a newer review with only a rating
- **THEN** the written review shows first, and both count in the average, the bars and the total

#### Scenario: Sort
- **WHEN** a shopper chooses "Highest rated"
- **THEN** the 5-star reviews come first, and equal ratings are newest first

### Requirement: Reviews off hides every rating
When the merchant turns reviews off, the storefront SHALL show no stars, no counts, no Customer Reviews section and no review button, also for products that already have reviews. The stored reviews SHALL stay, and SHALL show again when the merchant turns reviews on.

#### Scenario: Turned off after reviews exist
- **WHEN** a product has 12 published reviews and the merchant turns reviews off
- **THEN** the shop card and the product page show no sign of reviews

#### Scenario: Turned on again
- **WHEN** the merchant turns reviews on again
- **THEN** the same 12 reviews, the average and the count are back
