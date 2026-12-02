# Product Reviews

A shopper can rate a product from 1 to 5 stars and write a short review. A
merchant approves reviews, answers them, and sees the ratings of the whole
store. Only **approved** reviews are public and counted in ratings.

This page describes the backend and its REST API. The storefront and admin
screens read this API. The Bruno requests for every route, with tests, are in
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
- [10. Where this differs from WooCommerce](#10-where-this-differs-from-woocommerce)

---

## 1. Quick start

1. Go to **Settings → Product** and turn on **Reviews**.
2. Choose who can review (`review_permission`) and how new reviews are
   published (`review_moderation`). See section 2.
3. A shopper who may review sends a review for a product. With the default
   moderation the review waits as `pending` until a merchant approves it.

---

## 2. Settings

All review settings are in the product settings group (`product`).

| Key                       | Values                                  | Default          | Meaning                                                                 |
| ------------------------- | --------------------------------------- | ---------------- | ----------------------------------------------------------------------- |
| `is_enabled_reviews`      | `true`, `false`                         | existing setting | Master switch. When off, nobody can review and no review data is shown. |
| `is_enabled_star_ratings` | `true`, `false`                         | existing setting | Returned to the storefront so it can decide whether to draw stars. The backend always stores a rating. |
| `review_permission`       | `anyone`, `logged_in`, `verified_buyers` | `verified_buyers` | Who may write a review.                                                 |
| `review_moderation`       | `auto`, `manual`                        | `manual`         | `auto` publishes a new review at once. `manual` holds it as `pending`.  |

- `anyone`: every visitor can review. A guest sends a name and an email.
- `logged_in`: only a logged-in user can review.
- `verified_buyers`: only a logged-in user with a delivered order for the
  product can review.

The two new keys have defaults in the settings JSON. A store that upgrades keeps
its stored values. Nothing is rewritten.

---

## 3. What is stored

Two tables hold the data. There is no table for rating totals: counts and
averages are computed from the approved reviews each time they are read, so they
are always correct.

Table `kirki_ecommerce_reviews`:

| Column          | Meaning                                                                                  |
| --------------- | ---------------------------------------------------------------------------------------- |
| `product_id`    | The reviewed product. The review is deleted with the product.                            |
| `user_id`       | The WordPress user. `NULL` for a guest, or after the user is deleted.                    |
| `order_item_id` | The delivered order item the review was verified against. `NULL` when none, or when the item is deleted. |
| `author_name`   | The name shown on the review.                                                            |
| `author_email`  | Lower-cased. Never returned by a storefront endpoint. At most 191 characters.            |
| `rating`        | A whole number from 1 to 5.                                                              |
| `title`         | Optional, up to 150 characters.                                                          |
| `content`       | Optional text.                                                                           |
| `is_verified`   | Saved when the review is written. A later order change does not remove it.               |
| `status`        | `pending`, `approved`, `spam` or `hidden`.                                               |

Table `kirki_ecommerce_review_replies`:

| Column      | Meaning                                                                               |
| ----------- | ------------------------------------------------------------------------------------- |
| `review_id` | The review that is answered. The reply is deleted with the review.                    |
| `user_id`   | The administrator who wrote the reply. `NULL` after that user is deleted. The reply stays. |
| `content`   | The reply text.                                                                       |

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

One rule decides this, and the eligibility endpoint and every submit endpoint
use it. The checks run in this order, and the first one that fails gives the
`reason`:

| # | Check                                                       | Reason                | Status of a refused submit |
| - | ----------------------------------------------------------- | --------------------- | -------------------------- |
| 1 | Reviews are on (`is_enabled_reviews`)                       | `disabled`            | 403                        |
| 2 | The product exists and is published                         | `product_unavailable` | 404                        |
| 3 | The permission needs a login and the visitor is a guest     | `login_required`      | 401                        |
| 4 | The logged-in user has no review of this product yet        | `already_reviewed`    | 409                        |
| 5 | The permission is `verified_buyers` and the user is not one | `purchase_required`   | 403                        |

An unknown stored `review_permission` is treated as `verified_buyers`.

**Verified buyer.** A logged-in user is a verified buyer of a product when an
order of their customer record has an item for that product, the order is
**delivered**, and its payment is not `failed` or `refunded`. A guest is never a
verified buyer. A guest order that is merged into the account at login counts.
When a review is written, `is_verified` and `order_item_id` are saved from the
most recently delivered matching item. A logged-in buyer gets the badge under
every permission, not only `verified_buyers`.

**Waiting for a review.** For a logged-in customer, the system can list items of
delivered orders that are not reviewed yet. Each product appears once, with its
latest delivery. Unpublished products and products the customer already reviewed
are left out. The list is empty when reviews are off.

---

## 5. Writing, editing and deleting a review

**Rating and text.** A review has a rating from 1 to 5. The title is optional
and up to 150 characters. The text is optional, but when it is given it must be
20 to 1500 characters. All text is sanitized. A title or text of only spaces is
stored as empty.

**Author.** A logged-in user's name and email come from the account, and a name
or email in the request is ignored. A guest must send a name and an email. The
email is saved in lower case and is never returned by a storefront endpoint.

**First status.** `review_moderation` decides it. `auto` publishes the review
(`approved`). `manual` holds it as `pending` until a merchant approves it.

**One review per shopper.** A second review for the same product is refused with
**409**, whatever the status of the first one. This holds for a logged-in user
and for a guest email, in any letter case. Deleting a review frees the slot.

**Several items of one order.** A customer can send reviews for several products
of one of their orders in one request. The rules are the same as for one review.
It is all or nothing: if one entry is refused, no review is stored. A product
that is not in the order, or an order of another customer, answers 404. The
review is linked to the item of that order when the order is delivered.

**Editing.** Only the author, only while logged in. The rating, title and text
can change. The verified flag does not change. With `manual` moderation an edited
review goes back to `pending`, unless it is `spam` or `hidden`. With `auto` it keeps its
status. Another user's review answers 404.

**Deleting.** The author can delete their own review. A deleted review takes its
replies with it and the author may write a new review for that product.

**Hooks.** Developers can listen to these actions:

| Action                                 | Arguments                          | When                                  |
| -------------------------------------- | ---------------------------------- | ------------------------------------- |
| `kirki_ecommerce_review_created`       | the review                         | A review is stored.                   |
| `kirki_ecommerce_review_status_changed`| the review, the previous status    | The status changes.                   |
| `kirki_ecommerce_review_deleted`       | the review                         | A review is deleted.                  |
| `kirki_ecommerce_review_reply_created` | the reply, the review              | An administrator adds a reply.        |

For a request that stores several reviews, the created action fires for each
review after all of them are stored.

---

## 6. Storefront API

All routes are under `/wp-json/kirki/ecommerce/v1`. Responses use the project
shape `{ "success": true, "data": ..., "message": "..." }`. A product `{id}` and
a review `{id}` must be digits.

| Method and path                           | Who               | Purpose                                         |
| ----------------------------------------- | ----------------- | ----------------------------------------------- |
| `GET /products/{id}/reviews`              | public            | Page of approved reviews, summary and flags.    |
| `GET /products/{id}/reviews/eligibility`  | public            | Can the current visitor review this product?    |
| `POST /products/{id}/reviews`             | public, throttled | Submit one review.                              |
| `POST /account/orders/{id}/reviews`       | logged in         | Submit reviews for several items of one order.  |
| `GET /account/reviewable-items`           | logged in         | Delivered items that wait for a review.         |
| `PUT /account/reviews/{id}`               | logged in         | Edit your own review.                           |
| `DELETE /account/reviews/{id}`            | logged in         | Delete your own review.                         |

A guest on a logged-in route gets **401**.

### 6.1 List reviews

`GET /products/{id}/reviews`

| Parameter    | Meaning                                                                                  |
| ------------ | ---------------------------------------------------------------------------------------- |
| `rating`     | Only reviews with this rating, 1 to 5.                                                   |
| `verified`   | `1` shows verified reviews only.                                                         |
| `sort_by`    | `created_at` (default) or `rating`. Any other value gives the default.                   |
| `sort_order` | `asc` or `desc` (default). Any other value gives the default.                            |
| `page`       | Page number, from 1.                                                                     |
| `limit`      | Page size. Default 10, no maximum.                                                       |

Reviews with the same sort value are listed newest first. `data` holds:

- `reviews`: the usual paginated list (`results`, `total`, `count`, `per_page`,
  `current_page`, `last_page`, `from`, `to`, `has_more_pages`). Each entry of
  `results` has `id`, `rating`, `title`, `content`, `author_name`,
  `is_verified`, `created_at` and `replies`. There is no email, no status and no
  user ID.
- `summary`: `count`, `average` (one decimal place, `null` with no reviews),
  `breakdown` (the count for each rating from `5` to `1`) and `verified_count`.
  The summary covers all approved reviews and does not change with the filters.
- `is_enabled_reviews` and `is_enabled_star_ratings`.

A missing or unpublished product answers **404**. When reviews are off the list
is empty, the summary is zero and `is_enabled_reviews` is `false`.

### 6.2 Eligibility

`GET /products/{id}/reviews/eligibility` answers 200 with `can_review`,
`reason` (one of the reasons in section 4, or `null`), `would_be_verified`,
`requires_guest_fields` and `own_review` (the visitor's review, with its
`status`, or `null`).

### 6.3 Submit one review

`POST /products/{id}/reviews`

| Field          | Rule                                                           |
| -------------- | -------------------------------------------------------------- |
| `rating`       | Required, whole number 1 to 5.                                 |
| `title`        | Optional, up to 150 characters.                                |
| `content`      | Optional, 20 to 1500 characters.                               |
| `author_name`  | Guests only: required, up to 255 characters.                   |
| `author_email` | Guests only: required, valid, up to 191 characters.            |
| `hp_url`       | Honeypot. Leave it empty; see below.                           |

Answers **201** with the review (`id`, `product_id`, `rating`, `title`,
`content`, `is_verified`, `status`, `created_at`, `updated_at`) and a message
that says if the review is published or waits for approval. A refused submit
answers 401, 403, 404 or 409 as in section 4, and a bad field answers 422. The
fields are checked first, so a request with a bad field answers 422 even when
the visitor could not review. A guest must send a name and an email, so a guest
who is refused for a reason needs a full body to see that reason.

**Bots.** Each visitor can send 5 submissions per minute; more answers **429**.
A request with a value in `hp_url` stores nothing and answers 201 like a success
with `status` `pending`, so a bot learns nothing.

### 6.4 Several items of one order

`POST /account/orders/{id}/reviews` with `reviews`, a list of entries with
`product_id`, `rating`, `title` and `content` (same rules as above). It answers
**201** with the list of stored reviews. If one entry is invalid, the answer is
422 and nothing is stored. A product that is not in the order, or an order of
another customer, answers **404**.

### 6.5 Waiting items

`GET /account/reviewable-items` returns a list of `order_id`, `order_number`,
`order_item_id`, `delivered_at` and `product` (`id`, `title`, `slug`, `image`),
newest delivery first.

### 6.6 Edit and delete

`PUT /account/reviews/{id}` takes `rating` (required), `title` and `content`.
`DELETE /account/reviews/{id}` deletes the review. Both answer **404** for a
review of another user. See section 5 for the status rules after an edit.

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
- A product card that comes from another list, such as the wishlist, shows `0`
  and `null`, because that list does not load the numbers.

---

## 8. Admin API

Only administrators can use these routes. A guest gets **401** and a logged-in
user who is not an administrator gets **403**. `{id}` must be digits. The static
paths `/reviews/summary` and `/reviews/bulk` are matched before `/reviews/{id}`.

| Method and path                  | Purpose                                                   |
| -------------------------------- | --------------------------------------------------------- |
| `GET /reviews`                   | List with filters, search, sort, page and status `counts`. |
| `GET /reviews/summary`           | Store-wide rating summary and the work counters.          |
| `GET /reviews/{id}`              | One review with its replies.                              |
| `PATCH /reviews/{id}/status`     | Set the status.                                           |
| `POST /reviews/bulk`             | Apply one action to many reviews.                         |
| `DELETE /reviews/{id}`           | Delete one review and its replies.                        |

### 8.1 List

`GET /reviews` takes these parameters:

| Parameter    | Meaning                                                                                              |
| ------------ | ---------------------------------------------------------------------------------------------------- |
| `status`     | `pending`, `approved`, `spam` or `hidden`. Another value answers **422**. Without it, `spam` is not listed.    |
| `rating`     | Only reviews with this rating, 1 to 5.                                                               |
| `product_id` | Only reviews of this product.                                                                        |
| `search`     | Text found in the title, text, author name or author email.                                          |
| `sort_by`    | `created_at` (default) or `rating`. Another value gives the default.                                 |
| `sort_order` | `asc` or `desc` (default). Another value gives the default.                                          |
| `page`       | Page number, from 1.                                                                                 |
| `limit`      | Page size. Default 10, no maximum.                                                                   |

The filters and the search combine. Reviews with an equal sort value are listed
newest first. `data` has two keys. `reviews` is the usual paginated list (`results`, `total`,
`count`, `per_page`, `current_page`, `last_page`, `from`, `to`, `has_more_pages`)
with one more key, `has_records`: `true` when the store has any review, also when the
filters or the search match none. `counts` is the number of reviews with keys `all` (every status except spam),
`pending`, `approved`, `spam` and `hidden`. The counts do not change with the filters or
the search.

Each entry of `reviews.results` has `id`, `status`, `rating`, `title`, `content`,
`is_verified`, `order_item_id`, `product` (`id`, `title`, `slug`), `customer`
(`name`, `email`, `user_id`), `reply_count`, `has_reply`, `created_at` and
`updated_at`. This is the only API that shows the author email.

### 8.2 Summary

`GET /reviews/summary` returns `count`, `average`, `breakdown` and
`verified_count` for all approved reviews of the store (same shape as the public
summary), and two counters:

- `pending_count`: reviews that wait to be published.
- `needs_reply_count`: approved reviews with rating 1 or 2 that have no reply.

Spam and pending reviews are not in the rating numbers.

### 8.3 One review

`GET /reviews/{id}` returns the entry from 8.1 with `replies`, oldest first. A
missing review answers **404**.

### 8.4 Status

`PATCH /reviews/{id}/status` with `status` set to `pending`, `approved` or
`spam`. It returns the review. A bad value answers **422** and a missing review
**404**. Setting the status the review already has succeeds and changes nothing.
A status change fires `kirki_ecommerce_review_status_changed`.

### 8.5 Bulk actions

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
N the number of reviews that existed. The hooks fire after the changes are saved.

### 8.6 Delete

`DELETE /reviews/{id}` deletes a review of any status, with its replies. A
missing review answers **404**. The author can then review the product again.

---

## 9. Replies

An administrator can answer a review. A review can hold more than one reply.

| Method and path                           | Purpose                  |
| ----------------------------------------- | ------------------------ |
| `POST /reviews/{id}/replies`              | Add a reply.             |
| `PUT /reviews/{id}/replies/{reply_id}`    | Change the text.         |
| `DELETE /reviews/{id}/replies/{reply_id}` | Delete one reply.        |

These routes follow the rules of section 8: a guest gets **401**, a customer
**403**. The `{id}` and `{reply_id}` must be digits.

- **Text.** `content` is required, 1 to 1500 characters, and sanitized. An empty
  text, a text of only spaces, a text that is too long, or no text answers **422**.
- **Add** answers **201** with the reply: `id`, `review_id`, `content`,
  `user_id` and `author_name` (the administrator), `created_at`, `updated_at`.
  A review that does not exist answers **404**. The action
  `kirki_ecommerce_review_reply_created` fires once, with the reply and the
  review.
- **Edit and delete** act on one reply and leave the other replies of the review.
  A reply that does not exist, or that belongs to another review, answers **404**.
- A reply counts in `reply_count` and `has_reply` of the admin list, and an
  approved review with rating 1 or 2 leaves `needs_reply_count` after its first
  reply.

**What shoppers see.** The public review list (section 6.1) holds the replies of
each review, oldest first. A public reply has only `id`, `content`,
`author_name` and `created_at`. The author is the store name from the general
settings (`store_name`); the name, email and ID of the administrator are never
public. The public list holds approved reviews only, so a reply under a `pending`,
`hidden` or `spam` review is not public. The replies of a whole page load with one query.

**What is removed with what.** Deleting a review deletes its replies. Deleting
the administrator who wrote a reply keeps the reply, and its `user_id` becomes
empty.

---

## 10. Where this differs from WooCommerce

Do not expect parity with WooCommerce reviews. These are the gaps:

- **No photos and no helpful votes.** A review holds a rating, a title and text.
- **Verified means delivered.** WooCommerce marks a review verified when the
  order has the product. Here the order must be **delivered** and not failed or
  refunded.
- **One review per shopper and product.** WooCommerce lets one customer write
  several reviews of one product. Here a second review answers 409, by account
  and by email.
- **The default is strict.** New stores start with `verified_buyers` and `manual`
  moderation. WooCommerce's default is that anyone can comment, with approval
  needed only when the store asks for it.
- **A rating is always required.** WooCommerce can allow a comment with no
  rating. Here `is_enabled_star_ratings` only tells the storefront whether to draw
  stars; the backend still stores a rating.
- **No trash status.** The statuses are `pending`, `approved`, `spam` and `hidden`, and a
  delete is permanent.
- **No import.** Existing WooCommerce reviews are not imported, and the
  WooCommerce review options are not mapped.
