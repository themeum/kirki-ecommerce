# Product Reviews

A shopper can rate a product from 1 to 5 stars and write a short review. A
merchant approves reviews, answers them, and sees the ratings of the whole
store. Only **approved** reviews are public and counted in ratings.

This page describes the storefront display, the backend, its REST API, and the
admin **Reviews** page. The review request email is in
[Transactional Emails](emails.md#7-review-request-email). The Bruno requests for every route, with tests, are in
`docs/ecommerce/reviews/`. See [`docs/ecommerce/README.md`](ecommerce/README.md)
to run them.

- [1. Quick start](#1-quick-start)
- [2. Settings](#2-settings)
- [3. What is stored](#3-what-is-stored)
- [4. Who can review](#4-who-can-review)
- [5. Writing, editing and deleting a review](#5-writing-editing-and-deleting-a-review)
- [6. Storefront API](#6-storefront-api)
- [7. Rating fields on product responses](#7-rating-fields-on-product-responses)
- [8. Admin API](#8-admin-api)
- [9. Replies](#9-replies)
- [10. Admin Reviews page and settings card](#10-admin-reviews-page-and-settings-card)
- [11. Storefront display](#11-storefront-display)
- [12. Where this differs from WooCommerce](#12-where-this-differs-from-woocommerce)

---

## 1. Quick start

1. Go to **Settings → Products** and turn on the **Reviews** card.
2. Choose **Who can review** and turn **Review before publishing** on or off.
   See section 2.
3. A logged-in customer who may review sends a review. With the default
   moderation a review with a title or text waits as `pending` until you
   publish it on the **Reviews** page (section 10). A star rating alone is
   published at once.

---

## 2. Settings

All review settings are in the product settings group (`product`).

| Key                       | Values                                  | Default          | Meaning                                                                 |
| ------------------------- | --------------------------------------- | ---------------- | ----------------------------------------------------------------------- |
| `is_enabled_reviews`      | `true`, `false`                         | existing setting | Master switch. When off, nobody can review and no review data is shown. |
| `is_enabled_star_ratings` | `true`, `false`                         | existing setting | Kept for stores that have it. No screen shows it and no review code reads it. |
| `review_permission`       | `logged_in`, `verified_buyers`          | `verified_buyers` | Who may write a review.                                                 |
| `review_moderation`       | `auto`, `manual`                        | `manual`         | `auto` publishes a new review at once. `manual` holds a review with a title or text as `pending`; a rating alone is published. |

- `logged_in`: every logged-in customer can review.
- `verified_buyers`: only a logged-in customer with a delivered order for the
  product can review.

Guests can never review. The two new keys have defaults in the settings JSON. A
store that upgrades keeps its stored values. Nothing is rewritten. A save from
the settings card sends only the keys it shows, and the stored
`is_enabled_star_ratings` stays.

---

## 3. What is stored

Two tables hold the data. There is no table for rating totals: counts and
averages are computed from the approved reviews each time they are read, so they
are always correct.

Table `kirki_ecommerce_reviews`:

| Column          | Meaning                                                                                  |
| --------------- | ---------------------------------------------------------------------------------------- |
| `product_id`    | The reviewed product. The review is deleted with the product.                            |
| `user_id`       | The WordPress user. `NULL` after the user is deleted.                                    |
| `order_item_id` | The delivered order item the review was verified against. `NULL` when none, or when the item is deleted. |
| `author_name`   | The name shown on the review.                                                            |
| `author_email`  | Lower-cased. Never returned by a storefront endpoint. At most 191 characters.            |
| `rating`        | A whole number from 1 to 5.                                                              |
| `title`         | Optional, up to 150 characters.                                                          |
| `content`       | Optional text.                                                                           |
| `is_verified`   | Saved when the review is written. A later order change does not remove it.               |
| `status`        | `pending`, `approved`, `spam` or `hidden`.                                               |

Table `kirki_ecommerce_review_replies`:

| Column        | Meaning                                                                                  |
| ------------- | ---------------------------------------------------------------------------------------- |
| `review_id`   | The review that is answered. The reply is deleted with the review.                       |
| `user_id`     | The user who wrote the reply. `NULL` after that user is deleted. The reply stays.        |
| `author_type` | `store` (an administrator) or `customer` (the review author). It stays when the user is deleted. |
| `content`     | The reply text.                                                                          |

**One review per shopper.** The database enforces it with two unique keys:
`(product_id, user_id)` for logged-in users and `(product_id, author_email)` for
everyone. A logged-in user's account email is stored too, so one email cannot
hold two reviews of a product by either path. A deleted review frees the slot.

**Statuses.** Only `approved` reviews are shown to shoppers and counted in
ratings. `pending` reviews wait for a merchant. `hidden` reviews were hidden by a
merchant and can be shown again. `spam` reviews are spam. There
is no trash: deleting a review removes it for good.

---

## 4. Who can review

One rule decides this. The `viewer` block of the public list (section 6.1) and
the submit endpoint use it. The checks run in this order, and the first one that fails gives the
`reason`:

| # | Check                                                       | Reason                | Status of a refused submit |
| - | ----------------------------------------------------------- | --------------------- | -------------------------- |
| 1 | Reviews are on (`is_enabled_reviews`)                       | `disabled`            | 403                        |
| 2 | The product exists and is published                         | `product_unavailable` | 404                        |
| 3 | The visitor is a guest                                      | `login_required`      | 401                        |
| 4 | The logged-in user has no review of this product yet        | `already_reviewed`    | 409                        |
| 5 | The permission is `verified_buyers` and the user is not one | `purchase_required`   | 403                        |

An unknown stored `review_permission`, also an old `anyone`, is treated as
`verified_buyers`.

**Verified buyer.** A logged-in user is a verified buyer of a product when an
order of their customer record has an item for that product, the order is
**delivered**. The payment status does not matter. A guest order that is merged into the account at login counts.
When a review is written, `is_verified` and `order_item_id` are saved from the
most recently delivered matching item. A buyer gets the badge under both
permissions, not only `verified_buyers`.

**Waiting for a review.** For a logged-in customer, the system can list items of
delivered orders that are not reviewed yet. Each product appears once, with its
latest delivery. Unpublished products and products the customer already reviewed
are left out. The list is empty when reviews are off.

---

## 5. Writing, editing and deleting a review

**Rating and text.** A review has a rating from 1 to 5. The title is optional
and up to 150 characters. The text is optional, but when it is given it must be
20 to 1500 characters. All text is sanitized. A title or text of only spaces is
stored as empty. A review with no title and no text is a **rating-only review**.
It counts in the average, the bars and the total like any other review.

**Author.** The name and email come from the customer's account. The request
cannot set them. The email is saved in lower case and is never returned by a
storefront endpoint.

**First status.** `review_moderation` decides it. `auto` publishes the review
(`approved`). `manual` holds a review with a title or text as `pending` until a
merchant approves it. A review with only a rating (no title and no text) is
published at once under `manual` too, because it holds nothing to check. The
rule depends only on whether there is text, never on the number of stars. When
one request stores several reviews, the message says they wait for approval if
at least one of them is `pending`.

**One review per shopper.** A second review for the same product is refused with
**409**, whatever the status of the first one. Deleting a review frees the slot.

**Several products in one request.** One submit request holds one or more
reviews, each for a different product. Each entry is checked with the rules of
section 4. It is all or nothing: if one entry is refused, no review is stored.
Each review is linked to the customer's latest delivered item of that product.

**Editing.** Only the author, only while logged in. The rating, title and text
can change. The verified flag does not change. With `manual` moderation a review
goes back to `pending` when its title or text changes, unless it is `spam` or
`hidden`. When the change removes the title and the text, the rating is
published (`approved`), as a new rating-only review is. A change of only the
rating keeps the status. With `auto` the status
never changes. Another user's review answers 404.

**Edit date.** `updated_at` is the time of the author's last change. A save that
changes nothing, and a status change by the merchant, do not change `updated_at`.
The product page does not show it.

**Deleting.** The author can delete their own review. A deleted review takes its
replies with it and the author may write a new review for that product. A
`hidden` or `spam` review answers **403**, because a new review would get past
the merchant's decision. The merchant can still delete it.

**Hooks.** Developers can listen to these actions:

| Action                                 | Arguments                          | When                                  |
| -------------------------------------- | ---------------------------------- | ------------------------------------- |
| `kirki_ecommerce_review_created`       | the review                         | A review is stored.                   |
| `kirki_ecommerce_review_status_changed`| the review, the previous status    | The status changes.                   |
| `kirki_ecommerce_review_deleted`       | the review                         | A review is deleted.                  |
| `kirki_ecommerce_review_reply_created` | the reply, the review              | An administrator or the review author adds a reply. An edit does not fire it. Read `author_type` on the reply to know who. |

For a request that stores several reviews, the created action fires for each
review after all of them are stored.

---

## 6. Storefront API

All routes are under `/wp-json/kirki/ecommerce/v1`. Responses use the project
shape `{ "success": true, "data": ..., "message": "..." }`. A product `{id}` and
a review `{id}` must be digits.

| Method and path                   | Who                  | Purpose                                              |
| --------------------------------- | -------------------- | ---------------------------------------------------- |
| `GET /products/{id}/reviews`      | public               | Page of approved reviews, summary, and the `viewer`. |
| `POST /account/reviews`           | logged in, throttled | Submit one or more reviews.                          |
| `GET /account/reviewable-items`   | logged in            | Delivered items that wait for a review.              |
| `PUT /account/reviews/{id}`       | logged in            | Edit your own review.                                |
| `DELETE /account/reviews/{id}`    | logged in            | Delete your own review.                              |

A guest on a logged-in route gets **401**.

### 6.1 List reviews

`GET /products/{id}/reviews`

| Parameter    | Meaning                                                                                  |
| ------------ | ---------------------------------------------------------------------------------------- |
| `rating`     | Only reviews with this rating, 1 to 5.                                                   |
| `max_rating` | Only reviews with this rating or less, 1 to 5.                                           |
| `verified`   | `1` shows verified reviews only.                                                         |
| `sort_by`    | `created_at` (default) or `rating`. Any other value gives the default.                   |
| `sort_order` | `asc` or `desc` (default). Any other value gives the default.                            |
| `page`       | Page number, from 1.                                                                     |
| `limit`      | Page size. Default 10, no maximum.                                                       |
| `format`     | `html` returns `results` as ready HTML rows. The visitor's own review is then left out of the rows and of `total`, because the product page shows it apart. |

Reviews with the same sort value are listed newest first. In a sort by
`created_at`, rating-only reviews come after all written reviews. `data` holds:

- `reviews`: the usual paginated list (`results`, `total`, `count`, `per_page`,
  `current_page`, `last_page`, `from`, `to`, `has_more_pages`). Each entry of
  `results` has `id`, `rating`, `title`, `content`, `author_name`,
  `is_verified`, `created_at`, `updated_at` (later than `created_at`
  when the author edited the review) and `replies`. There is no email, no status and no user ID.
- `summary`: `count`, `average` (one decimal place, `null` with no reviews),
  `breakdown` (the count for each rating from `5` to `1`) and `verified_count`.
  The summary covers all approved reviews and does not change with the filters.
- `is_enabled_reviews`.
- `viewer`: what the current visitor can do. It has `can_review`, `reason` (one
  of the reasons in section 4, or `null`), `would_be_verified` and `own_review`
  (the visitor's review, with its `status`, or `null`). A guest gets
  `can_review: false` and `reason: "login_required"`.

A missing or unpublished product answers **404**. When reviews are off the list
is empty, the summary is zero and `is_enabled_reviews` is `false`.

### 6.2 Submit reviews

`POST /account/reviews` with `reviews`, a list of one or more entries:

| Field          | Rule                                                           |
| -------------- | -------------------------------------------------------------- |
| `product_id`   | Required, whole number. Each product only once in the list.    |
| `rating`       | Required, whole number 1 to 5.                                 |
| `title`        | Optional, up to 150 characters.                                |
| `content`      | Optional, 20 to 1500 characters.                               |

Beside `reviews`, the request can hold `website`, a honeypot. Leave it empty; see
below.

Answers **201** with the list of stored reviews (`id`, `product_id`, `rating`,
`title`, `content`, `is_verified`, `status`, `created_at`, `updated_at`)
and a message that says if the reviews are published or wait for approval. A missing
or empty list, a product sent twice, or a bad field answers **422**. A refused
entry answers 403, 404 or 409 as in section 4. The fields are checked first, so
a request with a bad field answers 422 even when the customer could not review.
Nothing is stored unless every entry passes.

**Bots.** Each visitor can send 5 submissions per minute; more answers **429**.
A request with a value in `website` stores nothing and answers 201 with an
empty list and the "waiting for approval" message, so a bot learns nothing.

### 6.3 Waiting items

`GET /account/reviewable-items` returns a list of `order_id`, `order_number`,
`order_item_id`, `delivered_at` and `product` (`id`, `title`, `slug`, `image`),
newest delivery first.

### 6.4 Edit and delete

`PUT /account/reviews/{id}` takes `rating` (required), `title` and `content`.
`DELETE /account/reviews/{id}` deletes the review. Both answer **404** for a
review of another user. `DELETE` answers **403** for a `hidden` or `spam` review.
See section 5 for the status rules after an edit.

### 6.5 Review state of an order

Each order of `GET /account/orders` has a `review` field: `reviewed_count`,
`rating` (the average of the customer's ratings for the reviewed products, with one
decimal, `null` when none), `products`, the products that wait for a review (`id`, `title`, `slug`, `image`
as an address), and `updatable_products`, the same fields with the customer's
`review` (`id`, `rating`, `title`, `content`) when that review is older than the
delivery of this order. It is `null` when the order is not delivered, when no product
can be reviewed, or when reviews are off. Each product counts once.

---

## 7. Rating fields on product responses

Two new fields are added to product responses. Every field that existed before
keeps its name and value.

| Field            | Type            | Meaning                                                        |
| ---------------- | --------------- | -------------------------------------------------------------- |
| `review_count`   | integer         | Number of approved reviews. `0` when there are none.           |
| `rating_average` | number or `null`| Average of approved ratings, one decimal place. `null` when there are no approved reviews. |

They are on the storefront shop list (`GET /shop/products`, each item), the
storefront single product page data, and the admin product response
(`ProductResource`). Only `approved` reviews count.

- The shop list loads both values for the whole page inside the product query,
  so the number of database queries does not grow with the page size.
- When `is_enabled_reviews` is off, both fields are `0` and `null` and no review
  query runs.
- The admin product response reads the numbers with one extra query when the
  product was not loaded with them.
- The account wishlist (`GET /account/wishlist` and the wishlist page) loads both
  values in the same way.
- A product card that comes from any other list shows `0` and `null`, because
  that list does not load the numbers.

---

## 8. Admin API

Only administrators can use these routes. A guest gets **401** and a logged-in
user who is not an administrator gets **403**. `{id}` must be digits. The static
paths `/reviews/summary` and `/reviews/bulk` are matched before `/reviews/{id}`.

| Method and path                  | Purpose                                                    |
| -------------------------------- | ---------------------------------------------------------- |
| `GET /reviews`                   | List with filters, search, sort, page and status `counts`. |
| `GET /reviews/summary`           | Store-wide rating summary and the work counters.           |
| `POST /reviews/bulk`             | Apply one action to one or many reviews.                   |
| `POST /reviews/{id}/replies`     | Add a reply to a review (section 9).                       |
| `PUT /reviews/{id}/replies/{reply_id}` | Change the text of a reply (section 9).              |
| `DELETE /reviews/{id}/replies/{reply_id}` | Delete a reply (section 9).                       |

There is no route for one review, for one status change, or for one delete. Use
the list, and `POST /reviews/bulk` with one ID.

### 8.1 List

`GET /reviews` takes these parameters:

| Parameter     | Meaning                                                                                              |
| ------------- | ---------------------------------------------------------------------------------------------------- |
| `status`      | `pending`, `approved`, `spam` or `hidden`. Another value answers **422**. Without it, `spam` is not listed.    |
| `needs_reply` | `1` lists approved reviews with no reply, or whose newest reply is from the customer, at any rating. It replaces `status`. |
| `rating`      | Only reviews with this rating, 1 to 5.                                                               |
| `product_id`  | Only reviews of this product.                                                                        |
| `search`      | Text found in the title, text, author name or author email.                                          |
| `sort_by`     | `created_at` (default) or `rating`. Another value gives the default.                                 |
| `sort_order`  | `asc` or `desc` (default). Another value gives the default.                                          |
| `page`        | Page number, from 1.                                                                                 |
| `limit`       | Page size. Default 10, no maximum.                                                                   |

The filters and the search combine. Reviews with an equal sort value are listed
newest first. `data` has two keys. `reviews` is the usual paginated list (`results`, `total`,
`count`, `per_page`, `current_page`, `last_page`, `from`, `to`, `has_more_pages`)
with one more key, `has_records`: `true` when the store has any review, also when the
filters or the search match none. `counts` is the number of reviews with keys `all` (every status except spam),
`pending`, `approved`, `spam` and `hidden`. The counts do not change with the filters or
the search.

Each entry of `reviews.results` has `id`, `status`, `rating`, `title`, `content`,
`is_verified`, `order_item_id`, `order` (`id`, `order_number`, or `null` when
the review has no delivered order item), `product` (`id`, `title`, `slug`, `image`,
or `null` after the product is deleted), `customer` (`name`, `email`, `user_id`),
`has_reply`, `replies` (section 9, oldest first), `created_at` and `updated_at`. This
is the only API that shows the author email.

### 8.2 Summary

`GET /reviews/summary` returns `count`, `average`, `breakdown` and
`verified_count` for all approved reviews of the store (same shape as the public
summary), and two counters:

- `pending_count`: reviews that wait to be published.
- `needs_reply_count`: approved reviews with no reply, or whose newest reply is from the customer, at any rating.

Spam and pending reviews are not in the rating numbers.

### 8.3 Bulk actions

`POST /reviews/bulk` with `action` and `ids` (a list with at least one ID).

| Action      | Result                                      |
| ----------- | ------------------------------------------- |
| `approve`   | Status `approved`.                          |
| `unapprove` | Status `pending`.                           |
| `spam`      | Status `spam`.                              |
| `hide`      | Status `hidden`.                            |
| `delete`    | The review and its replies are deleted.     |

An unknown action, a missing list or an empty list answers **422**. An ID that
matches no review is ignored. All changes are saved together; if a database
error stops the action, nothing changes. The answer is `{ "affected": N }`, with
N the number of reviews that existed. A review that already has the new status
does not change and fires no hook. The hooks fire after the changes are saved. A
deleted review frees the slot, so its author can review the product again.

---

## 9. Replies

An administrator can answer a review, and the author of a published review can
answer under it. A review can hold more than one reply. Store replies and
customer replies are one thread, oldest first.

### 9.1 Store replies (admin API)

| Method and path                           | Purpose           |
| ----------------------------------------- | ----------------- |
| `POST /reviews/{id}/replies`              | Add a reply.      |
| `PUT /reviews/{id}/replies/{reply_id}`    | Change the text.  |
| `DELETE /reviews/{id}/replies/{reply_id}` | Delete one reply. |

These routes follow the rules of section 8: a guest gets **401**, a customer
**403**. The `{id}` and `{reply_id}` must be digits.

- **Text.** `content` is required, 1 to 1500 characters, and sanitized. An empty
  text, a text of only spaces, a text that is too long, or no text answers **422**.
- **Add** answers **201** with the reply: `id`, `review_id`, `content`,
  `author_type` (`store`), `user_id` and `author_name` (the administrator who
  wrote it), `created_at`, `updated_at`. A review that does not exist answers **404**. The action
  `kirki_ecommerce_review_reply_created` fires once, with the reply and the
  review.
- **Edit and delete** act on one reply and leave the other replies of the review.
  An edit does not change the author. A reply that does not exist, or that
  belongs to another review, answers **404**.
- **Customer replies.** An administrator can delete a customer reply, but an
  edit of it answers **404**. The admin list shows it with `author_type: customer`.
- `has_reply` is true when the review has at least one store reply. A review
  leaves `needs_reply_count` when its newest reply is a store reply, and comes
  back when the customer answers after it.

### 9.2 Customer replies (account API)

The logged-in author of an **approved** review can reply under it, many times,
and can edit and delete their own replies. A customer reply is public at once;
there is no moderation of replies.

| Method and path                                   | Purpose                              |
| ------------------------------------------------- | ------------------------------------ |
| `POST /account/reviews/{id}/replies`              | Add a reply. Five per minute at most. |
| `PUT /account/reviews/{id}/replies/{reply_id}`    | Change the text of an own reply.     |
| `DELETE /account/reviews/{id}/replies/{reply_id}` | Delete an own reply.                 |

- **Text.** The same rules as a store reply: 1 to 1500 characters, sanitized.
- **Who.** A guest gets **401**. A review of another customer answers **404**.
  A review that is `pending`, `hidden` or `spam` answers **422** to an add.
  While reviews are off, an add answers **403**. A store reply cannot be changed
  or deleted here: it answers **404**.
- **Answer.** Add (**201**) and edit answer `data.reply` (the public reply
  shape, below) and `data.html`, the reply rendered as the author sees it, so a
  page can show it without a reload. The action
  `kirki_ecommerce_review_reply_created` fires for an add.

### 9.3 What shoppers see

The public review list (section 6.1) holds the replies of each review, oldest
first. A public reply has only `id`, `content`, `author_type`, `author_name` and
`created_at`. The author of a store reply is the store name from the general
settings (`store_name`); the name, email and ID of the administrator are never
public. The author of a customer reply is the author name of the review. The
author of a review also sees its replies while the review is not published. The public list holds approved reviews only, so a reply under a `pending`,
`hidden` or `spam` review is not public. The replies of a whole page load with one query.

### 9.4 What is removed with what

Deleting a review deletes its replies. Deleting the user who wrote a reply keeps
the reply, its `user_id` becomes empty, and its `author_type` stays.

---

## 10. Admin Reviews page and settings card

**Menu.** **Kirki eCommerce → Reviews** opens `#/reviews`. The menu item is
always there, also when reviews are off, so you can manage the reviews that
already exist.

**Summary card.** The card shows the average rating, the published count, and a
bar for each rating from 5 to 1. Click a bar to filter the table by that rating;
click it again to clear the filter. Two tiles show the work: **To publish**
(pending reviews) and **Need a reply** (published reviews with no reply, or
with a customer reply as the newest reply). Click
a tile to filter the table; a tile with nothing to do shows "All caught up". The
card is hidden while the store has no published review.

**Table.** Search finds text in the title, text, name or email. The filter
button holds status, rating and product. The status list also has **Need a
reply**, the same filter as the tile. The product list shows 20 products and
its search asks the server, so every product can be found. Each row shows the
rating, status, title, text, product, customer (with a mark for a verified
buyer) and date. The row menu holds the actions for the status: reply, publish,
hide, mark as spam or "Not spam", and delete. Select rows to apply one action
to many reviews; a delete asks first.

**Review window.** Click a row to open it. It shows the product, the order
link, the customer, the date and the full review. You can publish, hide, mark as
spam or delete. You can write, edit and delete public replies. A customer reply shows the customer's name with a "Customer" label, and you can only delete it. The box for a new reply is always
there, and an edit opens in the reply itself. For a pending
review, **Publish and reply** does both. Replies are off for spam until you
choose **Not spam**.

**Settings card.** **Settings → Products → Reviews** has a header switch for
`is_enabled_reviews`. While it is on, the card shows **Who can review**
(`review_permission`) and **Review before publishing** (`review_moderation`:
on is `manual`, off is `auto`).

---

## 11. Storefront display

**Shop page and wishlist.** Each product card shows the stars and the number of
reviews in parentheses. A product without published reviews shows nothing.

**Product page.** Under the price there is a row with the stars, the average and
the count. It links to the **Customer reviews** section at the bottom of the
page. The section has two columns, which stack on a narrow screen:

- **Summary column.** The average, the stars, "Based on N reviews", a bar for
  each rating from 5 to 1, and the review action of the visitor (table below).
  The bars are not buttons. With no published review it shows "No reviews yet"
  and "Be the first to review this product.", with no stars and no bars.
- **List column.** The reviews, most recent first (written reviews before
  rating-only reviews), and **Load more reviews**, which adds five reviews at a
  time. There are no filters and no sort list. Each review shows the stars, the
  title, the name, the date, "Verified purchase", the text with **Read more**
  when it is long, and the thread of replies. A store reply is labelled "Reply
  from {store name}"; a customer reply is labelled "Reply from {customer name}".

**The customer's own review** is at the top of the list, with a "Your review"
chip and its status when it is not published. **Reply**, **Edit** and
**Delete** are below the text, and open in the card, with no dialog:

- **Edit** opens a form in the card for the rating, the title and the text.
  **Save changes** stores them and loads the page again.
- **Delete** opens a bar in the card: **Delete review** or **Keep**. A hidden or
  spam review has no delete.
- **Reply** (only while the review is published) opens a reply box in the card.
  Each reply of the customer has its own ellipsis menu with **Edit** and
  **Delete**, and shows as "Your reply" to the customer. Escape closes an open form.

**Where a customer writes.** One window is used everywhere:

| Place | What the window holds |
| ----- | --------------------- |
| Product page | This product |
| Dashboard, orders page, order details | Every product of a delivered order that waits for a review. The customer can skip products. |
| The same places, for a repeat order | **Update Your Review**: when no product waits, the reviews that are older than the delivery of this order. Other reviewed orders show the badge "Reviewed · 4.5★" with the customer's average rating. When only some products wait, the button is still "Write a Review". |

Above each product title the window shows the purchase, for example "Delivered
12 Dec 2026 · Order #1815", and below it the variant, for example "Blue · L". On
the product page this is the most recently delivered purchase. When the customer
has no delivered purchase (possible with `logged_in`), the window shows "Not a
verified purchase. Your review will show without the Verified purchase badge."
When one order has the product as two variants, the window shows the first one.

The public order tracking page has no review action. The product page shows the
action that fits the visitor:

| Visitor | What the section shows |
| ------- | ---------------------- |
| Guest | **Write a review**, which goes to the login page and comes back to the window |
| Can review | **Write a review** |
| Already reviewed | No button. The own review at the top of the list has the actions. |
| Bought it, not delivered yet | A note with a link to the order |
| Did not buy it, with `verified_buyers` | No button and no note |

Add `?write_review=1` to the address of a product or of an order details page to
open the window at once. After the window opens, the argument is removed from the
address.

**Reviews off.** The stars, the counts, the section, the review actions and the
rating in the structured data all disappear. The reviews stay in the database
and come back when you turn reviews on again. Customers can still delete their
own review through the API.

**Structured data.** The product JSON-LD has `aggregateRating` only while the
product has published reviews and reviews are on, so it always matches the page.

**Themes.** A theme that replaces the shop or product page shows no stars until
it includes the parts itself. The parts are in `resources/views/site/reviews/`:

```php
use function Kirki\Ecommerce\Framework\app;
use function Kirki\Ecommerce\Framework\include_view;

// Stars. `count` is optional and is used for the screen reader text.
include_view('site.reviews.stars', ['rating' => 4.5, 'count' => 12, 'size' => 16]);

// The full section. The data is null when reviews are off. It uses the parts
// `item`, `reply`, `reply-form`, `list`, `stars` and `modal`.
$section = app(\Kirki\Ecommerce\App\Services\ReviewService::class)->storefront_section($product, get_current_user_id());

if ($section) {
    include_view('site.reviews.section', $section);
}
```

`$product` is a `Product` model. The section prints the review window itself.

---

## 12. Where this differs from WooCommerce

Do not expect parity with WooCommerce reviews. These are the gaps:

- **No photos and no helpful votes.** A review holds a rating, a title and text.
- **No guest reviews.** WooCommerce can let any visitor review. Here a customer
  must log in.
- **Replies are a short thread, not a discussion.** WooCommerce replies are
  comments, so any shopper can answer any review, and the replies are moderated
  like comments. Here only the store and the author of the review can reply,
  the thread is flat (no reply to a reply), and customer replies are not
  moderated: they are public at once. There is no email to the store when a
  customer replies; use the "Need a reply" tile.
- **No filters or sort on the product page.** The list is always most recent
  first. The public API still takes the filter and sort parameters.
- **Verified means delivered.** WooCommerce marks a review verified when the
  order has the product. Here the order must be **delivered**.
- **One review per shopper and product.** WooCommerce lets one customer write
  several reviews of one product. Here a second review answers 409, by account
  and by email.
- **The default is strict.** New stores start with `verified_buyers` and `manual`
  moderation. WooCommerce's default is that anyone can comment, with approval
  needed only when the store asks for it.
- **A star rating alone skips approval.** With WooCommerce comment moderation
  every review waits, also one with no text. Here `manual` holds only reviews
  with a title or text.
- **A rating is always required.** WooCommerce can allow a comment with no
  rating. Here there is no star switch: every review has a rating.
- **No trash status.** The statuses are `pending`, `approved`, `spam` and `hidden`, and a
  delete is permanent.
- **Reviews are not in a tab.** They have their own section below the product.
- **The structured data has no single reviews.** WooCommerce also prints some
  reviews as `Review` items. Here there is only the `aggregateRating`.
- **No widgets or blocks.** There is no "recent reviews" or "top rated" block,
  and the shop cannot be sorted by rating.
- **No import.** Existing WooCommerce reviews are not imported, and the
  WooCommerce review options are not mapped.
