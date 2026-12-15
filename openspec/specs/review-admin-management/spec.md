# review-admin-management Specification

## Purpose

Defines how a merchant manages reviews in the admin: the review list with its filters, search and status counts, the store-wide rating summary and work counters, status changes, bulk actions, and who may use these endpoints.

## Requirements

### Requirement: Review management is for administrators only
The system SHALL allow only administrators to use the review list, review detail, summary, status change, bulk action, delete and reply endpoints. A guest SHALL get 401 and a logged-in user who is not an administrator SHALL get 403.

#### Scenario: Customer calls the admin list
- **WHEN** a logged-in customer requests the admin review list
- **THEN** the system answers 403 and returns no review

#### Scenario: Guest calls the admin list
- **WHEN** a guest requests the admin review list
- **THEN** the system answers 401

### Requirement: Admin review list
The system SHALL return reviews of all products, one page at a time, newest first by default. Each entry SHALL hold the review fields including its status, the product ID, name and slug, the customer name, email, user ID and verified flag, the number of replies, and whether the review has a reply. The author email SHALL be visible here only.

#### Scenario: List shows all products
- **WHEN** an administrator requests the list
- **THEN** reviews of every product appear, each with its product and customer data

#### Scenario: Replied flag
- **WHEN** a review has at least one reply
- **THEN** its entry shows that it has a reply and the number of replies

#### Scenario: Sort by rating
- **WHEN** an administrator sorts by rating
- **THEN** the page is ordered by rating in the chosen direction, and an unknown sort field falls back to newest first

### Requirement: Admin list filters and search
The system SHALL let an administrator filter the list by status, by rating, and by product, and search the review title, text, author name and author email. The default status filter SHALL show all statuses except `spam`. Filters SHALL combine with each other and with the search.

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

### Requirement: Status counts in the list response
The list response SHALL have two keys: `reviews`, the paginated list, and `counts`. `counts` SHALL hold the number of reviews for each status, for all statuses together except spam, and for `pending`, `approved`, `spam` and `hidden` alone. The counts SHALL NOT change with the filters and the search.

#### Scenario: Counts next to a filtered list
- **WHEN** an administrator filters by rating 5
- **THEN** the status counts still cover all reviews of the store

### Requirement: Store-wide summary and work counters
The system SHALL provide an admin endpoint that returns, for all approved reviews of the store, the number of reviews, the average rating rounded to one decimal place, and the count for each rating from 1 to 5. It SHALL also return the number of `pending` reviews, called to publish, and the number of approved reviews with rating 1 or 2 that have no reply, called need a reply.

#### Scenario: Counters
- **WHEN** the store has 7 pending reviews and 27 approved 1-star or 2-star reviews without a reply
- **THEN** the summary shows to publish 7 and need a reply 27

#### Scenario: Reply removes a review from need a reply
- **WHEN** an administrator replies to an approved 2-star review
- **THEN** the need a reply count drops by one

#### Scenario: Spam and pending are not rated
- **WHEN** the store has spam and pending reviews
- **THEN** they are not in the average, the count or the breakdown

### Requirement: Admin changes the status of a review
The system SHALL let an administrator set the status of one review to `pending`, `approved`, `spam` or `hidden`. A review that does not exist SHALL answer 404. Setting the status it already has SHALL succeed and change nothing.

#### Scenario: Approve a pending review
- **WHEN** an administrator approves a pending review
- **THEN** the review becomes `approved` and shows in the public list and the rating summary

#### Scenario: Hide a review
- **WHEN** an administrator sets an approved review to `hidden`
- **THEN** the review leaves the public list and the rating summary and stays in the admin list

#### Scenario: Mark as spam
- **WHEN** an administrator marks an approved review as spam
- **THEN** the review leaves the public list and the rating summary

### Requirement: Bulk actions on reviews
The system SHALL accept a list of review IDs and one action: `approve`, `unapprove`, `spam`, `hide` or `delete`. `unapprove` SHALL set the status to `pending`. `hide` SHALL set the status to `hidden`. The system SHALL apply the action to every existing ID in the list in one atomic step, and SHALL refuse an unknown action and an empty list with 422.

#### Scenario: Approve many
- **WHEN** an administrator sends five pending review IDs with the action `approve`
- **THEN** all five become `approved`

#### Scenario: Delete many
- **WHEN** an administrator sends three IDs with the action `delete`
- **THEN** the three reviews and their replies are deleted

#### Scenario: Unknown action
- **WHEN** an administrator sends the action `archive`
- **THEN** the system answers 422 and changes nothing

### Requirement: Admin deletes a review
The system SHALL let an administrator delete one review of any status. The replies of the review SHALL be deleted with it.

#### Scenario: Delete a review
- **WHEN** an administrator deletes a review
- **THEN** the review and its replies no longer exist and the author may review the product again
