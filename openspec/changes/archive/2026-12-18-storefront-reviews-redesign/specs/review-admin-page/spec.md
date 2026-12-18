## MODIFIED Requirements

### Requirement: Work tiles
The summary card SHALL show a "To publish" tile with the number of pending reviews, and a "Need a reply" tile with the number of published reviews that have no reply or whose newest reply is from the customer. Clicking "To publish" SHALL filter the table to pending reviews. Clicking "Need a reply" SHALL filter the table to those published reviews. A tile with a count of 0 SHALL show "All caught up" and SHALL NOT be clickable.

#### Scenario: Jump to pending
- **WHEN** the store has 7 pending reviews and the administrator clicks "To publish"
- **THEN** the table lists the 7 pending reviews and the other filters are cleared

#### Scenario: Jump to need a reply
- **WHEN** the administrator clicks "Need a reply"
- **THEN** the table lists only published reviews with no reply or with a customer reply as the newest reply, at any rating

#### Scenario: Nothing to do
- **WHEN** no review is pending
- **THEN** the "To publish" tile shows "All caught up" and has no click action

### Requirement: Review table
The page SHALL list reviews in a table, 20 per page, newest first. The columns SHALL be: the review (star row, a status badge when the review is not published, the title, the first line of the text, and a "Replied" mark when it has a store reply), the product name, the customer name with a verified-buyer badge when the review is verified, the date, and a row menu. The status `approved` SHALL be shown as "Published". With no status filter, spam reviews SHALL NOT be listed. A deleted product SHALL show as "Deleted product".

#### Scenario: Pending row
- **WHEN** a review is pending
- **THEN** its row shows a "Pending" badge beside the stars

#### Scenario: Published row
- **WHEN** a review is published
- **THEN** its row shows no status badge

#### Scenario: Verified customer
- **WHEN** a review is verified
- **THEN** the customer cell shows a verified-buyer badge with the label "Verified buyer"

#### Scenario: Only a customer reply
- **WHEN** a review has a customer reply and no store reply
- **THEN** its row shows no "Replied" mark

### Requirement: Store replies in the modal
The modal SHALL show every reply under the review, oldest first. A store reply SHALL show the initials and name of the administrator who wrote it and the reply date. A customer reply SHALL show the initials and name of the review author, a "Customer" label, and the reply date. Edit and delete icon buttons SHALL show at the right of a store reply line when the reply is hovered or has keyboard focus, and always on a touch screen. A customer reply SHALL show only the delete icon button. Edit SHALL open a text box in place of the reply text, with "Save reply" and "Cancel" buttons. Deleting a reply SHALL ask for a confirm.

Unless the review is spam, the modal SHALL always show a "Write a public reply" box after the replies, beside the initials of the current administrator, also when the review has replies and while a reply is being edited. The box SHALL be one line high while it is empty and not focused, SHALL expand to four lines when it is focused or has text, grow with longer text, and let the administrator change its height by dragging. The empty box SHALL show "Optional" when the review is pending or hidden. Saving an empty reply SHALL show an error on the box.

The footer SHALL show one primary button: for a pending or hidden review it is "Publish", or "Publish and reply" when the box has text; for a published review it is "Post reply"; for a spam review it is "Not spam". "Publish and reply" SHALL publish the review and save the reply.

#### Scenario: Publish and reply
- **WHEN** a review is pending, the administrator writes a reply and clicks "Publish and reply"
- **THEN** the review is published, the reply is saved, the modal closes, and the message "Review published and reply posted" shows

#### Scenario: Add another reply
- **WHEN** a published review has a reply, the administrator writes a new one and clicks "Post reply"
- **THEN** the new reply shows after the first one, the modal stays open with an empty box, and the message "Reply posted" shows

#### Scenario: Edit a reply
- **WHEN** the administrator edits a store reply and clicks "Save reply"
- **THEN** only that reply changes, the modal stays open, and the message "Reply updated" shows

#### Scenario: Customer reply in the modal
- **WHEN** a review has a customer reply by "Priya Shah"
- **THEN** the reply shows "Priya Shah" with a "Customer" label and only a delete icon button

#### Scenario: Spam review
- **WHEN** the modal shows a spam review
- **THEN** there is no reply box and a note says replies are off for spam

#### Scenario: Empty reply
- **WHEN** the administrator clicks "Post reply" with only spaces in the box
- **THEN** nothing is saved and the box shows an error
