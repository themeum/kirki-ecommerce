## Why

The refund list that we read from Afterpay and Clearpay is not filtered. The Afterpay docs say that only a filtered read excludes pending and failed refunds. Thus a store can show a refund as completed when the customer did not get the money, most likely after a refund request with no clear result.

## What Changes

- The Afterpay and Clearpay refund reads (the scheduled refund check, and the search after an unclear refund result) use "Get Payment By Token" with `successfulRefundsOnly=true`.
- An order with no stored checkout token (for example, an order imported from WooCommerce):
  - The scheduled check reads by order ID, as it does now.
  - After an unclear result, no refund is accepted from the unfiltered list. The admin sees the "did not confirm" message.
- Add-on versions go from 1.0.1 to 1.0.2, with a changelog entry.

No breaking change. No database or setting change.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `afterpay-payment-gateway`: a refund is confirmed only from accepted refunds.
- `clearpay-payment-gateway`: the same.

## Impact

- `payments/kirki-ecommerce-afterpay` and `payments/kirki-ecommerce-clearpay`: the gateway class, the API client, the version and the changelog. Both add-ons are released.
- `tests/Unit/Payment`: the Afterpay and Clearpay gateway and client tests.
- Provider API: `successfulRefundsOnly` is documented for Afterpay. It is not documented for Clearpay.
