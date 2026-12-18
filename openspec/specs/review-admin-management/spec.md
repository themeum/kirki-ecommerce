# review-admin-management Specification

## Purpose

Defines how a merchant manages reviews in the admin: the review list with its filters, search and status counts, the store-wide rating summary and work counters, status changes, bulk actions, and who may use these endpoints.

## Requirements

### Requirement: Review management is for administrators only
The system SHALL allow only administrators to use the admin review list, summary, bulk action and reply endpoints. A guest SHALL get 401 and a logged-in user who is not an administrator SHALL get 403.

#### Scenario: Customer calls the admin list
- **WHEN** a logged-in customer requests the admin review list
- **THEN** the system answers 403 and returns no review

#### Scenario: Guest calls the admin list
- **WHEN** a guest requests the admin review list
- **THEN** the system answers 401

### Requirement: Admin review list
The system SHALL return reviews of all products, one page at a time, newest first by default. Each entry SHALL hold the review fields including its status, the product ID, name, slug and image, the customer name, email, user ID and verified flag, the ID and number of the order the review is verified against or null, whether the review has a reply, and its replies, oldest first, each with its text, author and dates. The author email SHALL be visible here only. The list SHALL load the replies and orders of a page without one query per review.

#### Scenario: List shows all products
- **WHEN** an administrator requests the list
- **THEN** reviews of every product appear, each with its product and customer data

#### Scenario: Replied flag
- **WHEN** a review has a reply
- **THEN** its entry shows that it has a reply and holds the text of each reply

#### Scenario: Sort by rating
- **WHEN** an administrator sorts by rating
- **THEN** the page is ordered by rating in the chosen direction, and an unknown sort field falls back to newest first

#### Scenario: Verified against an order
- **WHEN** a review is verified against an item of order 1042
- **THEN** its entry holds that order's ID and the number 1042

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

### Requirement: Status counts in the list response
The list response SHALL have two keys: `reviews`, the paginated list, and `counts`. `counts` SHALL hold the number of reviews for each status, for all statuses together except spam, and for `pending`, `approved`, `spam` and `hidden` alone. The counts SHALL NOT change with the filters and the search.

#### Scenario: Counts next to a filtered list
- **WHEN** an administrator filters by rating 5
- **THEN** the status counts still cover all reviews of the store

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

### Requirement: Bulk actions on reviews
The bulk endpoint SHALL be the only admin endpoint that changes the status of reviews or deletes them, for one review or for many. It SHALL accept a list of one or more review IDs and one action: `approve`, `unapprove`, `spam`, `hide` or `delete`. `approve` SHALL set the status to `approved`, `unapprove` to `pending`, `spam` to `spam`, and `hide` to `hidden`. `delete` SHALL delete the reviews and their replies. The system SHALL apply the action to every existing ID in the list in one atomic step, SHALL answer with the number of affected reviews, and SHALL refuse an unknown action and an empty list with 422. Setting a status that a review already has SHALL succeed and change nothing.

#### Scenario: Approve many
- **WHEN** an administrator sends five pending review IDs with the action `approve`
- **THEN** all five become `approved`

#### Scenario: Delete many
- **WHEN** an administrator sends three IDs with the action `delete`
- **THEN** the three reviews and their replies are deleted

#### Scenario: Unknown action
- **WHEN** an administrator sends the action `archive`
- **THEN** the system answers 422 and changes nothing

#### Scenario: Publish one review
- **WHEN** an administrator sends one pending review ID with the action `approve`
- **THEN** the review becomes `approved` and shows in the public list and the rating summary

#### Scenario: Hide one review
- **WHEN** an administrator sends one approved review ID with the action `hide`
- **THEN** the review leaves the public list and the rating summary and stays in the admin list

#### Scenario: Delete one review
- **WHEN** an administrator sends one review ID with the action `delete`
- **THEN** the review and its reply no longer exist and the author may review the product again
