## MODIFIED Requirements

### Requirement: Admin list filters and search
The system SHALL let an administrator filter the list by status, by rating, by product, and by need a reply, and search the review title, text, author name and author email. The need a reply filter SHALL list approved reviews that have no reply, or whose newest reply is a customer reply. The default status filter SHALL show all statuses except `spam`. Filters SHALL combine with each other and with the search.

#### Scenario: Default hides spam
- **WHEN** an administrator requests the list with no status filter
- **THEN** `pending`, `approved` and `hidden` reviews are listed and `spam` reviews are not

#### Scenario: Filter pending
- **WHEN** an administrator filters by status `pending`
- **THEN** only pending reviews are listed

#### Scenario: Filter by product and rating
- **WHEN** an administrator filters by one product and rating 1
- **THEN** only 1-star reviews of that product are listed

#### Scenario: Search by email
- **WHEN** an administrator searches for part of an author email
- **THEN** the reviews written with a matching email are listed

#### Scenario: Unknown status value
- **WHEN** an administrator filters by a status that does not exist
- **THEN** the system answers 422

#### Scenario: Filter need a reply
- **WHEN** an administrator filters by need a reply
- **THEN** only approved reviews with no reply, or with a customer reply as the newest reply, are listed, at any rating

### Requirement: Store-wide summary and work counters
The system SHALL provide an admin endpoint that returns, for all approved reviews of the store, the number of reviews, the average rating rounded to one decimal place, and the count for each rating from 1 to 5. It SHALL also return the number of `pending` reviews, called to publish, and the number of approved reviews that have no reply or whose newest reply is a customer reply, at any rating, called need a reply.

#### Scenario: Counters
- **WHEN** the store has 7 pending reviews and 27 approved reviews without a reply
- **THEN** the summary shows to publish 7 and need a reply 27

#### Scenario: Reply removes a review from need a reply
- **WHEN** an administrator replies to an approved review that had no reply
- **THEN** the need a reply count drops by one

#### Scenario: Customer follow-up adds a review to need a reply
- **WHEN** a customer replies after the store reply on an approved review
- **THEN** the need a reply count goes up by one

#### Scenario: Customer reply alone
- **WHEN** an approved review has only a customer reply
- **THEN** it counts in need a reply

#### Scenario: Spam and pending are not rated
- **WHEN** the store has spam and pending reviews
- **THEN** they are not in the average, the count or the breakdown
