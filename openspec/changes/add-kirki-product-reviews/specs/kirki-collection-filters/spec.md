# Spec Delta

## Purpose

Defines how the module's filter and sort elements work with any collection source that declares filters, not only product collections.

## ADDED Requirements

### Requirement: Filters follow the collection source
The module SHALL render, count and apply filter and sort elements for any linked collection whose source declares filters or sorts. The options of a filter SHALL come from that source. A filter element SHALL NOT change a collection of another source.

#### Scenario: Review collection gets a rating filter
- **WHEN** a designer links a filter element with key `review_rating` to a review collection
- **THEN** the filter shows the options 5 to 1 stars with their review counts, and picking one reloads only the review collection

#### Scenario: Product filters stay the same
- **WHEN** a page has product filters linked to a product collection
- **THEN** their options, counts, chips, URL keys and reload behave as before this change

### Requirement: Single-choice filters
A filter option list SHALL support single choice. Picking an option of a single-choice filter SHALL clear the other picked options of the same key.

#### Scenario: Pick a second star value
- **WHEN** a shopper picks "5 stars" and then "4 stars" in the rating filter
- **THEN** only "4 stars" stays picked and the list shows 4-star reviews

### Requirement: Review filter keys do not collide with product keys
The review filters and sort SHALL use the URL keys `review_rating`, `review_verified` and `review_sort`. A change of a review filter SHALL NOT change a product filter, the product `sort` or `q`.

#### Scenario: Product page with related products and reviews
- **WHEN** a shopper sorts reviews by "Highest" on a product page that also shows related products
- **THEN** the URL gets `review_sort`, the review list reloads, and the related products do not change
