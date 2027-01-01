# Gateway research questions

Answer each question from the gateway's official API docs before you design.
Put the answers in the "Context" part of `design.md`, with a link for each fact.
When the docs do not answer, write "docs silent" and add the question to the
sandbox check tasks. Do not guess.

## 1. Product and API

- Which product do we integrate (hosted checkout, redirect API, drop-in
  widget, server-to-server)? Choose the one with a **hosted page**, so card
  data never touches the store. A server-side card API is out of scope.
- Does the gateway have two products with one name (Mercado Pago "Checkout
  Pro" with the Preferences API or with the Orders API)? Choose one, and check
  the URL of every docs page that you quote.
- Does the vendor keep a legacy product next to its new one (Xendit: the Invoice
  API is "legacy Payment Link", and Payment Sessions replaces it)? Read the
  vendor's migration guide, and check that the API pages of the product still
  exist (Xendit's invoice pages answer 404). Choose the current product. Many
  docs sites serve a page as plain text when you add `.md` to its URL
  (`docs.xendit.co/apidocs/create-session.md`); try that and the site's
  `llms.txt` index before you give up on a page.
- Is there a separate sandbox host, or do test credentials work on the live
  host? Does the credential prefix tell the mode?
- Did the docs fetch return the whole page? A summarising fetch tool can drop
  the part that you need (Billplz X Signature section). Fetch the raw page with
  `curl`, dump it to text with a small `python3 -I` script, and read the
  section yourself. Check a test vector with `openssl dgst -sha256 -hmac`.
- Which optional fields can make the gateway refuse the request (Billplz
  refuses a bill whose `mobile` it cannot read)? Send no optional field that you
  do not need. Test odd values with `curl` in the sandbox before you decide.
- Can you drive the sandbox without a browser? Many sandboxes have a payment
  simulator with plain HTTP links for success and failure (Billplz
  `/billplz_payment_faker/faker/<id>/success`). Script it with `curl` and a
  cookie jar, so you can test return, failure and retry for real.
- Can you read the docs at all? Some docs sites answer HTTP 403 to every
  automated fetch (`developer.revolut.com`, `developers.splitit.com`). **Do not go around the block**
  with a VPN, a proxy or a spoofed browser: it is the vendor's access control. Use these sources, in
  this order, and write the source of every fact in `design.md`: the vendor's official SDK repository
  on GitHub (generated SDKs list every model, enum and path); the vendor's own WordPress.org plugin
  (`downloads.wordpress.org/plugin/<slug>.latest-stable.zip`: its bundled SDK shows the newest API
  version, and its code shows how the vendor itself handles returns and webhooks); public Wayback
  Machine copies (`web.archive.org/web/<timestamp>id_/<url>` gives the raw page; read `llms.txt`
  for the page list; the archive can be offline); and, last, the official OpenAPI files. Do not trust
  OpenAPI files from API directories such as `apis.io`: the Splitit ones disagreed with the real SDK.
  A vendor can have two API versions at once (Splitit v3 and v4), and the docs archive may hold only
  the old one. Say which version each fact is from.
- Official OpenAPI files, when the docs site blocks you: look for the gateway's official
  OpenAPI files (Revolut: `github.com/revolut-engineering/revolut-openapi`, read
  with a small JSON script), and read the gateway's own WordPress.org plugin for
  details such as the webhook signature. Mark the source of each fact, and make
  every fact that you could not read in the docs a sandbox check.
- Which webhook events exist for a paid, a failed or expired and a refunded
  state, for a payment and for a refund? Does a refund send its own events?
  What is the retry rule (how many times, how long apart, after which answer)?
  Read it from the official API file, not from memory. These answers decide
  whether you need a check job (`lifecycle.md` section 7).
- What does each list or search endpoint return: a bare array or an object that wraps the
  array (Revolut `GET /api/webhooks` returns `{"webhooks": [...]}`)? Write the client and its
  test fixture from the official schema or one live answer, never from memory.
- Does test mode send webhooks? (Mercado Pago test payments send none; then the
  return must settle every test payment, or a check job is needed for test mode.)
- API version, and the sandbox and live base URLs.
- Is there a maintained official PHP SDK on Packagist? If not, or if it is a
  sample app, write the thin client on `Http`.
- Auth: API key, basic auth, HMAC per request, or an access token? Token
  lifetime and refresh rules?
- Request format: JSON, form, or query string? Are credentials in the URL?
  (Then no message may hold the URL.)
- Request signing: which algorithm (HMAC, RSA PKCS#1, RSA-PSS, Ed25519)? What
  is the canonical request (method, path, sorted query, which headers, body
  hash)? Salt length for PSS? Read the official SDK's signing code, because
  the docs often leave details out. Does PHP OpenSSL support it natively?
- Keys: who makes the key pair (merchant or gateway)? Which PEM format
  (PKCS#1 or PKCS#8)? Do key IDs carry the environment (for example a
  `SANDBOX-` prefix)?
- Rate limits, IP allow-lists, and TLS rules.
- Is any client widget or SDK deprecated (Braintree Drop-in was)? Check the
  dates before you choose one.
- GraphQL: get the official schema file and check every field against it. Which
  error classes mean "no change", and which leave the result unknown?
- Idempotency: header or request field? Which calls have none?

## 2. Pattern (see `architecture.md` section 3)

- Can the shopper try again on the gateway page after a rejection, or split a
  purchase over two payments? Then one rejected or one partial payment is not
  the final answer for the order.
- Does one account offer several payment methods (wallets, local bank methods,
  bank debit)? For each: how the merchant turns it on, how the browser can tell
  it is on (client configuration flags) and works (browser checks), its
  countries and currencies, and whether it settles at once or days later.
- Does a method need a mandate text or a domain file (ACH mandate, Apple Pay
  domain association)? Quote the exact text from the docs.

- A, B, C or D? What does the shopper see?
- Does the payment need a server "execute" or "capture" after the shopper
  approves? (Pattern B, or known gap 4.)
- Session lifetime. What happens when it expires?
- Does the server get a redirect URL, or must the gateway's script start the
  checkout? If the script creates the session, how does the store find the
  order on return (a merchant reference and a private metadata field)?
- Does the script need a user click, or can it start right after "Place
  order"? (Usually docs silent: a sandbox check.)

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
- Does the webhook **guarantee** a payment event for every end state (paid,
  failed, expired, for every payment method), and does the gateway retry a
  failed delivery? Quote the docs. Do two pages disagree? Write both. Show this
  answer to the user with the question in SKILL.md step 3 (webhook only, or
  scheduled checks).
- Signature: algorithm, which bytes are signed (raw body, sorted fields),
  where the signature is, and a test vector from the docs. Is it an AWS SNS
  envelope (then the message holds no state, and the store must read the
  object)?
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

| Item                          | Decision                                                                                            |
| ----------------------------- | --------------------------------------------------------------------------------------------------- |
| Pattern                       | A / B / C / D                                                                                       |
| Reference gateway to copy     | SSLCommerz / bKash                                                                                  |
| Confirmation                  | query API / signed webhook / IPN + query / polling                                                  |
| Attempt id                    | format and the field that echoes it                                                                 |
| Amount format                 | minor / decimal at currency scale / fixed 2 decimals                                                |
| `supported_currencies()`      | list or `[]`                                                                                        |
| Refund                        | sync / async + refund webhook / async + check job (no refund webhook) / not supported (throws)      |
| Webhook events and retry rule | events for paid, failed, expired, refund; retry count and delay                                     |
| Check job                     | no (default, when a webhook covers the state) / yes, and which reason from `lifecycle.md` section 7 |
| Core changes needed           | none, or stop and ask                                                                               |
