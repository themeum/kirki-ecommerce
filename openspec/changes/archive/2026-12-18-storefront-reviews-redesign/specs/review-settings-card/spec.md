## MODIFIED Requirements

### Requirement: Review before publishing
The card body SHALL have a "Review before publishing" switch with no divider before it and the description "New reviews with a title or text stay Pending until you publish them from the Reviews page. A star rating alone is published at once." The switch on SHALL store `review_moderation` as `manual`, and off SHALL store `auto`. A store that has not set the value SHALL show the switch on. Changing the switch SHALL NOT change the status of reviews that exist.

#### Scenario: Turn off review before publishing
- **WHEN** the merchant turns the switch off and saves, and the store has 3 pending reviews
- **THEN** `review_moderation` is `auto`, new reviews are published at once, and the 3 reviews stay pending

#### Scenario: Description names the rating-only exception
- **WHEN** the merchant opens Settings › Products
- **THEN** the switch description says a star rating alone is published at once
