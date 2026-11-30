# admin-order-coupon-editor Specification

## Purpose

Defines how the admin discount editor lists, adds, removes, excludes and restores coupons when an admin creates or edits a manual order, including automatic coupons.

## Requirements

### Requirement: The discount editor lists every coupon of a new order
When an admin creates a new manual order, the discount editor SHALL list every coupon of the latest calculation result's `coupons` list: the codes the admin selected and the automatic coupons the calculation applied. Each automatic coupon SHALL be listed once.

#### Scenario: A new order with a selected code and an automatic coupon
- **WHEN** the admin selected one code coupon and the latest calculation also applied one automatic coupon
- **THEN** the discount editor lists both coupons

#### Scenario: A new order with only an automatic coupon
- **WHEN** the admin selected no coupon and the latest calculation applied one automatic coupon
- **THEN** the discount editor lists that automatic coupon

### Requirement: Removing a coupon from a new order
On a new manual order, removing a coupon that the admin selected SHALL remove its code from `coupon_codes`. Removing an automatic coupon SHALL add its code to `excluded_coupon_codes` and SHALL NOT add it to `coupon_codes`. The form SHALL send `excluded_coupon_codes` in the calculation request and in the order create request.

#### Scenario: Admin removes a selected code
- **WHEN** the admin removes a code coupon in the discount editor and applies the change
- **THEN** the next calculation request does not hold that code in `coupon_codes`

#### Scenario: Admin removes an automatic coupon
- **WHEN** the admin removes an automatic coupon in the discount editor and applies the change
- **THEN** the next calculation request holds its code in `excluded_coupon_codes`
- **AND** the calculation result does not list that coupon

#### Scenario: Admin creates the order after excluding a coupon
- **WHEN** the admin creates the order after removing an automatic coupon
- **THEN** the create request holds its code in `excluded_coupon_codes` and the order has no such coupon

#### Scenario: Admin cancels the editor
- **WHEN** the admin removes a coupon in the discount editor and then cancels
- **THEN** `coupon_codes` and `excluded_coupon_codes` do not change

### Requirement: The discount editor search lists coupons of every method
The discount editor search SHALL list active coupons of every method. On a new manual order, selecting an automatic coupon whose code is in `excluded_coupon_codes` SHALL remove that code from `excluded_coupon_codes`. Selecting an automatic coupon SHALL NOT add its code to `coupon_codes` on a new order.

#### Scenario: Admin restores an excluded automatic coupon
- **WHEN** the admin excluded an automatic coupon, then selects it in the search and applies the change
- **THEN** the next calculation request does not hold its code in `excluded_coupon_codes`
- **AND** the calculation result lists the coupon when it is valid for the order

#### Scenario: Search shows an automatic coupon
- **WHEN** the admin searches for the code of an active automatic coupon
- **THEN** the search results include that coupon

### Requirement: An automatic coupon that the admin restored but the calculation did not apply is shown as rejected
On a new manual order, when the admin restores an automatic coupon and the next calculation result does not list it, the discount editor SHALL show that code as rejected, in the same way as a code coupon that the calculation did not accept.

#### Scenario: Restored automatic coupon is not valid for the order
- **WHEN** the admin restores an automatic coupon that is not valid for the order
- **THEN** the next calculation result does not list it
- **AND** the discount editor shows its code as rejected

### Requirement: The discount editor shows coupon amounts from base-currency money objects
The discount editor SHALL render every coupon amount from `base_*_money_object` fields: the selected code coupons, the automatic coupons from the calculation, and the search results. It SHALL NOT render `display_*` or `invoiced_*` money objects.

#### Scenario: Rows from different sources
- **WHEN** the discount editor lists a selected fixed-amount code coupon and a fixed-amount automatic coupon from the calculation
- **THEN** both rows show their amounts from `base_*` money objects in the store's base currency

### Requirement: Order edit keeps the stored coupons in the selected list
When an admin edits an existing order, the discount editor SHALL keep every stored coupon of the order, automatic or code, in `coupon_codes`. Removing any coupon SHALL remove it from `coupon_codes`. The form SHALL NOT send `excluded_coupon_codes` for an order edit.

#### Scenario: Admin removes a stored automatic coupon during edit
- **WHEN** the admin edits an order that has an automatic coupon and removes it in the discount editor
- **THEN** the update request does not hold that code in `coupon_codes`
- **AND** the request holds no `excluded_coupon_codes`
