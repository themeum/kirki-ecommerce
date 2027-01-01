# Spec Delta

## Purpose

Defines how the Builder shows reviews and ratings: the review collection, the rating summary on products, review totals, and review data for visibility conditions.

## ADDED Requirements

### Requirement: Review collection
The module SHALL provide a review collection source. On a product page it SHALL list the approved reviews of that product, with the review filters, sort and Kirki pagination. Each review item SHALL provide the rating, title, text, author name, verified flag, time ago, the first store reply with the store name, and whether the review belongs to the current visitor. It SHALL NOT provide the author email or the status.

#### Scenario: Product with reviews
- **WHEN** a shopper opens a product with 12 approved reviews and the collection shows 10 a page
- **THEN** the collection shows the 10 newest reviews and "Load more reviews" shows the other 2

#### Scenario: Reviews are off
- **WHEN** `is_enabled_reviews` is off
- **THEN** the review collection is empty and no review query runs

### Requirement: Rating summary
The rating metas SHALL show the average rating (one decimal place) and the approved review count of the product. The rating breakdown SHALL show the count and percent for each rating from 5 to 1, and each row SHALL be a rating filter option. When `is_enabled_star_ratings` is off, the star elements SHALL render nothing.

#### Scenario: Summary
- **WHEN** a product has 4 reviews rated 5, 5, 4 and 2
- **THEN** the average shows 4.0, the count shows 4, and the 5-star row shows 2 and 50%

#### Scenario: Click a breakdown row
- **WHEN** a shopper clicks the 4-star row
- **THEN** the review list shows only 4-star reviews

### Requirement: Review totals
The module SHALL provide metas for the total review count and "Showing X of Y reviews". They SHALL update after a filter change, a load more and a submit.

#### Scenario: Load more
- **WHEN** a shopper loads the second page of a list with 12 reviews
- **THEN** the meta shows "Showing 12 of 12 reviews"

### Requirement: Review visibility conditions
The module SHALL add the condition source `kirki-ecommerce` to Kirki visibility conditions, with the review fields `is_verified`, `has_reply` and `is_mine`, and the settings `is_enabled_reviews` and `is_enabled_star_ratings`. An element with such a condition SHALL render only when the condition is true for its review item.

#### Scenario: Verified badge
- **WHEN** a badge has the condition "is_verified is true"
- **THEN** it shows on verified reviews and not on guest reviews

#### Scenario: Own review links
- **WHEN** the Change and Delete links have the condition "is_mine is true"
- **THEN** they show only on the current visitor's review

### Requirement: Sample data in the editor
On the editor canvas, the review collection and the rating metas SHALL show sample data when there is no product with approved reviews.

#### Scenario: Empty catalog in the editor
- **WHEN** a designer inserts the review section on a template with no reviews
- **THEN** the canvas shows 3 sample reviews and sample summary numbers
