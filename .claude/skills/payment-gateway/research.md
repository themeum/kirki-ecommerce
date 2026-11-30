# Gateway research questions

Answer each question from the gateway's official API docs before you design.
Put the answers in the "Context" part of `design.md`, with a link for each fact.
When the docs do not answer, write "docs silent" and add the question to the
sandbox check tasks. Do not guess.

## 1. Product and API

- Which product do we integrate (hosted checkout, redirect API, drop-in
  widget, server-to-server)? Choose the one with a **hosted page**, so card
  data never touches the store. A server-side card API is out of scope.
- API version, and the sandbox and live base URLs.
- Is there a maintained official PHP SDK on Packagist? If not, or if it is a
  sample app, write the thin client on `Http`.
- Auth: API key, basic auth, HMAC per request, or an access token? Token
  lifetime and refresh rules?
- Request format: JSON, form, or query string? Are credentials in the URL?
  (Then no message may hold the URL.)
- Rate limits, IP allow-lists, and TLS rules.

## 2. Pattern (see `architecture.md` section 3)

- A, B, C or D? What does the shopper see?
- Does the payment need a server "execute" or "capture" after the shopper
  approves? (Pattern B, or known gap 4.)
- Session lifetime. What happens when it expires?

## 3. Money

- Amount format: minor units or decimal? Decimal places per currency?
- Supported currencies: a fixed list, or per merchant account? Is there an API
  that lists the account's currencies?
- Minimum and maximum amount.
- Does the gateway convert currency? Which fields hold the amount the store
  sent and the amount it settled?
- Does it report a fee per payment?
- Does it need line items, and must they add up to the total? (Then send one
  line for the order total, or check that the sum of items, shipping, tax and
  discount equals `invoiced_total`.)

## 4. Confirmation

- Return URLs: success, fail, cancel. GET or POST? Which fields come back?
- Webhook / IPN: does it exist, how is it set up (per request, dashboard, or
  API), what events, and what is its retry policy?
- Signature: algorithm, which bytes are signed (raw body, sorted fields),
  where the signature is, and a test vector from the docs.
- Server query API: by our reference or by the gateway's id? Which statuses
  mean paid, pending, failed, cancelled?
- Idempotency key support on create, capture and refund.
- Which field echoes our attempt id / reference back?
- Risk or fraud flags in the response.

## 5. Refunds

- Refund API: full and partial? More than one partial? In which currency?
- Synchronous or later? Is there a refund status API or a refund webhook?
- Deduplication field for a repeated refund request.
- Extra rules (IP allow-list, time limit after payment).

## 6. Store data

- Required customer fields, and their length limits. Phone or email required?
- Country as a code or a name? (`CountryData::get_country_name()`.)
- Characters that the gateway rejects.

## 7. Merchant setup

- Which credentials, and where in the dashboard does the merchant find them?
- What must the merchant set in the dashboard (webhook URL, return URL,
  allowed domains)? Can the plugin set it by API instead?
- How to get a sandbox account, and the test cards or wallets.

## 8. Result

Finish with a short table in `design.md`:

| Item | Decision |
|---|---|
| Pattern | A / B / C / D |
| Reference gateway to copy | SSLCommerz / bKash |
| Confirmation | query API / signed webhook / IPN + query / polling |
| Attempt id | format and the field that echoes it |
| Amount format | minor / decimal at currency scale / fixed 2 decimals |
| `supported_currencies()` | list or `[]` |
| Refund | sync / async + check job / not supported (throws) |
| Check job | yes (default) / no, and why |
| Core changes needed | none, or stop and ask |
