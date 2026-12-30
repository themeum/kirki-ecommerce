# review-settings-card Specification

## Purpose

Defines the Reviews card in Settings › Products, where a merchant turns reviews on or off, chooses who can review, and chooses whether new reviews wait for approval.

## Requirements

### Requirement: Reviews card with a header switch
Settings › Products SHALL show a "Reviews" card with the description "Let customers review the products they bought, and manage them on the Reviews page." and a switch in the card header bound to `is_enabled_reviews`. When the switch is on, a divider SHALL separate the header from the card body. When the switch is off, the card body SHALL be hidden. The card SHALL save with the page save bar, like the other cards of the page.

#### Scenario: Turn reviews on
- **WHEN** the merchant turns the header switch on and saves
- **THEN** `is_enabled_reviews` is stored as on and the card body shows

#### Scenario: Turn reviews off
- **WHEN** the merchant turns the header switch off
- **THEN** the card body is hidden and the stored values of the fields in it do not change

### Requirement: Who can review
The card body SHALL have a "Who can review" select bound to `review_permission`, with the options "Verified buyers only" (`verified_buyers`) and "Any logged-in customer" (`logged_in`). An info tooltip on the label SHALL explain the choice: "Only customers with a delivered order for the product can review it." for verified buyers, and "Customers who bought the product still get a Verified buyer mark." for logged-in customers. A store that has not set the value SHALL show "Verified buyers only".

#### Scenario: Default value
- **WHEN** a store that never saved `review_permission` opens the card
- **THEN** the select shows "Verified buyers only"

#### Scenario: Choose logged-in customers
- **WHEN** the merchant chooses "Any logged-in customer" and saves
- **THEN** `review_permission` is stored as `logged_in`

### Requirement: Review before publishing
The card body SHALL have a "Review before publishing" switch with no divider before it and the description "New reviews with a title or text stay Pending until you publish them from the Reviews page. A star rating alone is published at once." The switch on SHALL store `review_moderation` as `manual`, and off SHALL store `auto`. A store that has not set the value SHALL show the switch on. Changing the switch SHALL NOT change the status of reviews that exist.

#### Scenario: Turn off review before publishing
- **WHEN** the merchant turns the switch off and saves, and the store has 3 pending reviews
- **THEN** `review_moderation` is `auto`, new reviews are published at once, and the 3 reviews stay pending

#### Scenario: Description names the rating-only exception
- **WHEN** the merchant opens Settings › Products
- **THEN** the switch description says a star rating alone is published at once

### Requirement: No star or photo settings on the card
The card SHALL NOT show a star-rating switch or a photos switch. Saving the page SHALL NOT change the stored value of `is_enabled_star_ratings`.

#### Scenario: Stored star value stays
- **WHEN** a store with `is_enabled_star_ratings` stored as on saves Settings › Products
- **THEN** `is_enabled_star_ratings` is still on
