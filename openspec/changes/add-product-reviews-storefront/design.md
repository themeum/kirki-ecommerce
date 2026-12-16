## Context

See proposal.md for the motivation. The backend (`ReviewService`, `ReviewEligibilityService`, the storefront API) exists and has tests. These facts shape the approach:

- The storefront is PHP views with Alpine components. The shop and the account orders already load more rows by asking the API for `format=html`.
- `ShopProductResource` and `ProductResource` already hold `review_count` and `rating_average`, and give 0 and null while reviews are off.
- `EmailSettings::to_array()` fills a missing template from the defaults, so a released store gets a new template with no data change. For a stored template it returns only five fixed keys, so new keys are lost there today.
- Queued jobs support a delay. `SendOrderMailJob` checks that the email is on when it runs.
- `SiteAuthMiddleware` sends guests to the login page without a return address.
- `resources/site` has no focus-trap plugin.

Research on the "reviews off" case: `reports/Existing reviews when reviews are off.md` (local file, not in git).

## Goals / Non-Goals

**Goals:**
- One set of PHP partials for the stars, a review and the review window, used by every page and by `format=html`.
- One rule for who can review: every button, the email and the submit use `ReviewEligibilityService`.

**Non-Goals:**
- No new database table, column, migration or scheduled task.
- No front-end dependency.
- No change to the shop list query, which already loads the ratings.

## Decisions

### 1. Reviews off hides everything
WooCommerce, Magento, PrestaShop, OpenCart, Shopware, BigCommerce, Ecwid and Squarespace hide the stars, counts and list, and keep the data. The resources already return 0 and null in this state, so the views need one condition: show stars when the count is above zero. The section asks `is_enabled()`. Alternative: keep the stars and hide the list. Rejected: the shopper cannot check the number, and Google asks that the markup match visible content.

### 2. Server-rendered partials
New partials in `resources/views/site/reviews/`: `stars`, `section`, `item`, `modal`. The stars are one row of grey stars with a gold row over it, cut to `average / 5 * 100%`, with `role="img"` and an `aria-label`. `SiteController::shop_single_page` loads the summary, the first five reviews and the viewer answer, only while reviews are on. Later pages, filters and sorts ask the list API for `format=html` and insert the HTML. Alternative: render in JavaScript. Rejected: two templates for one review, and search engines get an empty section.

### 3. Filters use the existing list API
`verified=1`, `rating=5` and a new `max_rating=2` for Critical. The counts of the filters come from the summary. `max_rating` is a general limit, so the meaning of "critical" stays in the storefront.

### 4. The own review stands above the list
The section prints the logged-in customer's review first. The rows leave it out with a new optional argument of `paginated_for_product()`; only `format=html` and the page itself pass it, so the JSON answer does not change. The average and the count still include it when it is published. The line under the list then says "Showing 5 of 11 other reviews".

### 5. State of an order
`ReviewEligibilityService::order_review_states($orders, $user_id)` returns, for each delivered order, the reviewed count and the products that wait. It runs one query for the products and one for the user's reviews, whatever the number of orders. `get_current_customer_orders()` adds it to each order as a new `review` field, so the dashboard, the orders page and "Load More" all get it. The order details page and the email use the same method.

### 6. One review window
`modal.php` is printed one time on each page that needs it. A button sends an event with the products (ID, name, image) and, for a change, the own review. The Alpine component `reviewModal` holds one entry per product and posts to `POST /account/reviews`, or to `PUT /account/reviews/{id}`. It uses the native `<dialog>` element with the existing `kecom-modal-content` styles, because `showModal()` gives the focus trap, Escape and the return of focus. Errors show inside the window, because a toast is behind a native dialog. After a save, closing the window reloads the page: the stars, counts, list and buttons all come from the server. Alternative: update each part in place. Rejected: much more code for the same result.

### 7. Back to the form after login
The guest button links to `Url::get_login_url()` with the product URL and `?write_review=1`. The page opens the window when the argument is there and the customer can review, then removes the argument from the address. The email links to the order details page with the same argument. `SiteAuthMiddleware` passes the current URL to the login page only when this argument is there. Every other guest redirect stays as it is in the released version.

### 8. Settings of the review request email
The default entry in `email.json` has four extra keys: `delay_value` 3, `delay_unit` `days`, `is_reminder_enabled` false, `reminder_days` 5. `EmailSettings::to_array()` returns every extra key that the default entry of a template has, from the stored value or else the default. The other templates have no extra keys, so their shape does not change. The rules and filters for these keys are added for this template only. In the admin editor the form schema sends them only when the loaded template has them.

### 9. Sending
`SendOrderDeliveredNotificationsListener` also queues a new `SendReviewRequestJob` with the delay, when reviews and the template are on and the customer has a login. The job checks everything again when it runs (reviews on, template on, order still delivered, not unsubscribed, products that wait). After the first email it queues itself one more time as the reminder, if the reminder is on. So a reminder that is turned on later applies to first emails sent after that. The customer's login comes from the new `Order::get_customer_user_id()`, because `empty($order->customer->user_id)` is true while the relation is not loaded. Alternative: a daily task that searches for due orders. Rejected: it needs a "sent" mark on each order, and it would email old orders.

### 10. Unsubscribe
The link holds the user ID and a `wp_hash()` signature of a fixed purpose string and the ID, so no token is stored. The public site route `kirki-ecommerce-review-emails/{id}/{token}` shows the state and one button. The button calls `POST /review-emails/preference` (throttled), which checks the signature with `hash_equals()` and sets or deletes the user meta `kecom_review_emails_unsubscribed`. The page gets the privacy headers. `CustomerReviewRequestMail` adds the link to the footer of the default template, not to the message, so the merchant cannot remove it by accident.

### 11. Default email text
- Subject: `How was your order from {store_name}?`
- Heading: `What do you think of your purchase?`
- Message: `Hi {customer_name},` / `Your order {order_number} has been delivered. We hope everything arrived in good condition.` / `Would you share your honest opinion? A few words about quality, fit or daily use help other shoppers choose, and help us improve.` / `{review_items}` / `{review_button}` / `It takes about a minute. If something is wrong with your order, contact us at {store_email} and we will help.`

The button label is "Write a Review". The reminder uses the same text, so the merchant edits one template. The text does not ask for a good rating and offers no reward, because an email that steers customers to good ratings gives biased reviews, and consumer rules in many countries restrict it.

### 12. Structured data
`ProductJsonLd::build()` reads `review_count` and `rating_average` from the product array it already gets. No new query.

## Risks / Trade-offs

- [A store that already turned reviews on gets new visible parts after the update] → This is the purpose of the setting. The changelog must say it.
- [A theme with its own product or shop view shows no stars] → `docs/reviews.md` explains which partials to include.
- [A page cache can serve the guest version to customers] → Caches normally skip logged-in visitors. The server checks every submit.
- [WP-Cron runs late on a quiet store] → The email goes out at the next run. The docs say that the wait is a minimum.
- [A customer with two delivered orders of the same product can get two emails] → The second one is skipped when the product is reviewed by then.
- [If `wp_salt` changes, old unsubscribe links stop working] → The page shows an error. The next email has a valid link.

## Migration Plan

No migration. Rollback: the older version ignores the four extra keys and the user meta. Review request jobs still in the queue fail in the older version, because it does not know the class, and no email is sent.
