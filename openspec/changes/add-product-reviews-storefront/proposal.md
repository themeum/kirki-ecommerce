## Why

The review backend and the admin Reviews page exist, but shoppers see nothing. There are no stars in the shop, no reviews on the product page, and no place to write a review except the REST API. This change adds the storefront part, and an email that asks customers for a review after delivery.

## What Changes

- **Stars in the shop list and the wishlist:** each product card with published reviews shows stars for the average and the count in parentheses, for example `★★★★☆ (12)`.
- **Product page:** stars, average and count under the price, with a link to a new **Customer Reviews** section below the tabs. The section has the summary, filters (All, Verified, 5 stars, Critical, and the rating bars), a sort menu, five reviews at a time with **Load more reviews**, and the store replies.
- **Write a review** from the product page, the dashboard order list, the orders page and the order details page. One window handles one product or all products of an order. A customer can change or delete their own review on the product page.
- **Who can review** follows the existing settings. A guest is sent to the login page and comes back to the form. A logged-in customer whose order is not delivered yet sees a note with a link to the order. A customer who never bought the product sees no button and no note.
- **Reviews off:** stars, counts, the section, the review buttons, the structured data rating and the emails all stop. The stored reviews stay and come back when reviews are on again.
- **Review request email** under **Settings → Email → Customer Emails → Order**, off by default. The merchant can set the wait after delivery (hours or days, default 3 days) and one reminder (off by default, 5 days later). It goes only to customers with a login, and has an unsubscribe link.
- **Search engines:** the product structured data gets `aggregateRating` when the product has published reviews.
- **API additions:** `GET /products/{id}/reviews` accepts `max_rating` and `format=html`. A new public route stops or restarts review emails for a signed link.

Out of scope: the review popup card of the prototype, photos, helpful votes, guest reviews, and a "closed" mode that keeps old reviews visible.

## Capabilities

### New Capabilities
- `storefront-review-display`: stars and counts on shop cards and the product page, and the Customer Reviews section.
- `storefront-review-writing`: where and when a customer can write, change or delete a review, and the review window.
- `review-request-email`: the Review request email, its wait, its reminder, who gets it, and unsubscribe.

### Modified Capabilities
- `product-structured-data`: the JSON-LD prints `aggregateRating` from published reviews. It was forbidden, because the plugin stored no reviews.
- `review-listing-and-summary`: the public list can be limited to low ratings and can answer with rendered HTML.

## Impact

- **Storefront:** `resources/views/site/` (product card, single product, account orders), `resources/site/ts` and `resources/site/scss`, two icons in `assets/icons`.
- **PHP:** `SiteController`, `AccountController`, `ReviewEligibilityService`, the review list API, `ProductJsonLd`, the email classes, `EmailSettings`, `SettingsUpdateRequest`, the order-delivered listener, one site route and one API route.
- **Admin app:** the email label list and the edit page of this one email.
- **Stored data (approved):** four new keys in the `review_request` entry of the existing email option (`delay_value`, `delay_unit`, `is_reminder_enabled`, `reminder_days`), and one user meta value for customers who unsubscribed. No new table, column or migration, and no stored value is rewritten.
- **Compatibility:** additions only. A store with reviews off looks the same after the update. A store that already turned reviews on gets the new section and the review buttons. The email is off for every store. A theme that overrides the product or shop view keeps its own view and shows the stars only when it adds them.
- **Docs:** `docs/reviews.md`, `docs/emails.md`, the Bruno requests.
