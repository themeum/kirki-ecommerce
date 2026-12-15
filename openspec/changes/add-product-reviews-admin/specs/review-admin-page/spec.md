## Purpose

Defines the admin Reviews page: the sidebar item, the rating summary and work tiles, the review table with search, filters, row actions and bulk actions, the review modal with the store reply, and the empty state.

## ADDED Requirements

### Requirement: Reviews item in the admin sidebar
The system SHALL add a "Reviews" item to the Kirki eCommerce admin menu, after "Customers". The item SHALL open the `#/reviews` page. The item SHALL be visible to administrators whether reviews are on or off. When reviews are off, the page SHALL still list and manage the reviews that exist.

#### Scenario: Open the page
- **WHEN** an administrator clicks "Reviews" in the sidebar
- **THEN** the Reviews page opens at `#/reviews`

#### Scenario: Reviews are turned off
- **WHEN** `is_enabled_reviews` is off and the store has reviews
- **THEN** the sidebar still shows "Reviews" and the page lists those reviews with all actions

### Requirement: Rating summary
When the store has at least one published review, the page SHALL show a summary card with the average rating of all published reviews to one decimal place, a star row, the number of published reviews, and one bar for each rating from 5 to 1 with its count and its share of published reviews. Clicking a bar SHALL filter the table by that rating. Clicking the active bar again SHALL remove the rating filter. The summary SHALL NOT change with the table filters or the search.

#### Scenario: Summary numbers
- **WHEN** the store has published reviews rated 5, 5 and 4, and one pending review rated 1
- **THEN** the summary shows 4.7, 3 published reviews, and the counts 5: 2, 4: 1, 3: 0, 2: 0, 1: 0

#### Scenario: Filter by a bar
- **WHEN** the administrator clicks the 4-star bar
- **THEN** the table lists only 4-star reviews and the bar shows as active

#### Scenario: Clear by the same bar
- **WHEN** the administrator clicks the active 4-star bar again
- **THEN** the rating filter is removed

#### Scenario: No published reviews
- **WHEN** the store has reviews but none is published
- **THEN** the summary card is not shown

### Requirement: Work tiles
The summary card SHALL show a "To publish" tile with the number of pending reviews, and a "Need a reply" tile with the number of published reviews that have no reply. Clicking "To publish" SHALL filter the table to pending reviews. Clicking "Need a reply" SHALL filter the table to published reviews with no reply. A tile with a count of 0 SHALL show "All caught up" and SHALL NOT be clickable.

#### Scenario: Jump to pending
- **WHEN** the store has 7 pending reviews and the administrator clicks "To publish"
- **THEN** the table lists the 7 pending reviews and the other filters are cleared

#### Scenario: Jump to need a reply
- **WHEN** the administrator clicks "Need a reply"
- **THEN** the table lists only published reviews with no reply, at any rating

#### Scenario: Nothing to do
- **WHEN** no review is pending
- **THEN** the "To publish" tile shows "All caught up" and has no click action

### Requirement: Review table
The page SHALL list reviews in a table, 20 per page, newest first. The columns SHALL be: the review (star row, a status badge when the review is not published, the title, the first line of the text, and a "Replied" mark when it has a reply), the product name, the customer name with a verified-buyer badge when the review is verified, the date, and a row menu. The status `approved` SHALL be shown as "Published". With no status filter, spam reviews SHALL NOT be listed. A deleted product SHALL show as "Deleted product".

#### Scenario: Pending row
- **WHEN** a review is pending
- **THEN** its row shows a "Pending" badge beside the stars

#### Scenario: Published row
- **WHEN** a review is published
- **THEN** its row shows no status badge

#### Scenario: Verified customer
- **WHEN** a review is verified
- **THEN** the customer cell shows a verified-buyer badge with the label "Verified buyer"

### Requirement: Search reviews
The page SHALL have a search box that searches the review title, the review text, the author name and the author email. The search SHALL combine with the filters and SHALL go to the first page.

#### Scenario: Search by text
- **WHEN** the administrator types "zip broke"
- **THEN** after a short delay the table lists only reviews whose title, text, name or email contains "zip broke"

#### Scenario: Nothing matches
- **WHEN** the search and filters match no review
- **THEN** the table shows "No reviews match" and a button that clears the search and the filters

### Requirement: Filter popover
The page SHALL have a filter popover with three fields: status (all except spam, pending, published, hidden, spam, each with its count), rating (all ratings, or one rating from 5 to 1), and product. The product field SHALL show the first 20 products and SHALL load more matching products from the server when the administrator types a search term. The filters SHALL apply only when the administrator clicks "Apply Filter". The filter button SHALL show the number of applied filters, and "Clear" SHALL remove them.

#### Scenario: Filter by status
- **WHEN** the administrator picks "Hidden" and applies
- **THEN** the table lists only hidden reviews and the filter button shows 1

#### Scenario: Find a product by search
- **WHEN** the store has 300 products and the administrator types "hoodie" in the product field
- **THEN** the field asks the server for products that match "hoodie" and shows them

#### Scenario: Close without apply
- **WHEN** the administrator changes a field and closes the popover without applying
- **THEN** the table does not change

### Requirement: Row menu
Each row SHALL have a menu with these items. "Reply" opens the review modal with the reply box open, when the review has no reply and is not spam. "View reply" opens the modal, when the review has a reply. "View" opens the modal, when the review is spam. "Publish" publishes a pending or hidden review. "Not spam" publishes a spam review. "Hide from store" hides a published review. "Mark as spam" marks a review that is not spam. "Delete" deletes the review after the administrator confirms. After each change the page SHALL show a short message and SHALL refresh the table, the summary and the tiles.

#### Scenario: Publish a pending review
- **WHEN** the administrator chooses "Publish" on a pending review
- **THEN** the review becomes published, the message "Review published" shows, and the "To publish" count drops by one

#### Scenario: Delete needs a confirm
- **WHEN** the administrator chooses "Delete" and then "Cancel" in the confirm dialog
- **THEN** the review stays

### Requirement: Bulk actions
The table SHALL let the administrator select rows on the current page. While rows are selected, the page SHALL show the number selected and the actions that apply to them: "Publish" when a selected review is not published, "Hide" when a selected review is published, "Mark as spam" when a selected review is not spam, and "Delete". "Delete" SHALL ask for a confirm. The page SHALL NOT offer "select all matching" across pages.

#### Scenario: Publish many
- **WHEN** the administrator selects five pending reviews and applies "Publish"
- **THEN** the five reviews become published and the message "5 reviews published" shows

#### Scenario: Selection is cleared
- **WHEN** a bulk action succeeds
- **THEN** no row stays selected

### Requirement: Review modal
Clicking a row, or a menu item that opens it, SHALL open a centred modal. The modal SHALL show the product name, a link to the order when the review is verified against an order, the customer name, "Verified buyer" or "Not a verified buyer", the date, the status badge when not published, the stars, the title and the full text. It SHALL have a menu with "Hide from store", "Mark as spam" and "Delete review" where they apply. Escape and the close button SHALL close it.

#### Scenario: Open from a row
- **WHEN** the administrator clicks a row outside its checkbox and its menu
- **THEN** the modal for that review opens

#### Scenario: Order link
- **WHEN** a verified review is linked to order 1042
- **THEN** the modal shows "Order #1042" as a link to that order's page

### Requirement: Store reply in the modal
The modal SHALL show the store reply under the review, with the store name and the reply date, and edit and delete buttons. When there is no reply, it SHALL show a "Write a public reply" box. The primary footer button SHALL depend on the review: for a pending or hidden review it is "Publish", or "Publish and reply" when the reply box has text; for a published review it is "Post reply" when the reply box has text; when the administrator edits a reply it is "Save reply"; for a spam review it is "Not spam", and the reply box is not shown. "Publish and reply" SHALL publish the review and save the reply. Saving an empty reply SHALL show an error on the box. Deleting a reply SHALL ask for a confirm.

#### Scenario: Publish and reply
- **WHEN** a review is pending, the administrator writes a reply and clicks "Publish and reply"
- **THEN** the review is published, the reply is saved, the modal closes, and the message "Review published and reply posted" shows

#### Scenario: Edit a reply
- **WHEN** the administrator edits the reply and clicks "Save reply"
- **THEN** the reply text changes, the modal stays open, and the message "Reply updated" shows

#### Scenario: Spam review
- **WHEN** the modal shows a spam review
- **THEN** there is no reply box and a note says replies are off for spam

#### Scenario: Empty reply
- **WHEN** the administrator clicks "Post reply" with only spaces in the box
- **THEN** nothing is saved and the box shows an error

### Requirement: Empty state
When the store has no reviews at all, the page SHALL show only an empty state that says "No reviews yet" and that reviews from customers land here, with no summary, search or table.

#### Scenario: New store
- **WHEN** an administrator opens the Reviews page on a store with no reviews
- **THEN** the page shows the empty state
