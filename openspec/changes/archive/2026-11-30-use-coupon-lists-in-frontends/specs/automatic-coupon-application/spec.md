## ADDED Requirements

### Requirement: Valid automatic coupons are applied to a new manual order unless the admin excludes them
The system SHALL apply every `automatic` coupon that is valid for a new manual order to that order's calculation and to the created order, with the same validation as a storefront cart. The order create and calculation requests SHALL accept an optional `excluded_coupon_codes` list. The system SHALL NOT apply an automatic coupon whose code is in that list. An automatic coupon that is not valid SHALL be skipped without an error. Order edit SHALL NOT attach automatic coupons on its own.

#### Scenario: Admin previews a new manual order
- **WHEN** an admin calculates a new manual order, an active automatic coupon is valid for it, and `excluded_coupon_codes` does not hold its code
- **THEN** the calculation result lists the coupon and its discount is in the totals

#### Scenario: Admin excludes an automatic coupon
- **WHEN** an admin calculates or creates a new manual order and `excluded_coupon_codes` holds the code of a valid automatic coupon
- **THEN** the result does not list that coupon and its discount is not in the totals

#### Scenario: An automatic coupon that is not valid for the manual order
- **WHEN** an admin calculates a new manual order and an automatic coupon fails validation for it
- **THEN** the coupon is not applied and the calculation returns no error for it

#### Scenario: Order edit does not attach automatic coupons
- **WHEN** an admin edits an order that has no automatic coupon, and an automatic coupon is valid for the order
- **THEN** the order is saved without that coupon

## REMOVED Requirements

### Requirement: Automatic coupons are not attached to manual orders
**Reason**: The backend now applies valid automatic coupons to a new manual order, and the admin removes one with `excluded_coupon_codes`.
**Migration**: See "Valid automatic coupons are applied to a new manual order unless the admin excludes them". Clients that want no automatic coupon on a new manual order send their codes in `excluded_coupon_codes`.
