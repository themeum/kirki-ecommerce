# Proposal

## Why

A new WordPress user is linked to an existing customer record with the same email at registration, and the plugin does not check that the user owns the email. A registration form that lets the user pick a password (a membership plugin, a theme form) lets anyone register with a customer's email and see that customer's saved addresses and orders. The guest-order merge already waits for email verification. The customer link should follow the same rule.

## What Changes

- Stop linking a customer to a WordPress user at registration (`user_register`).
- Link an unlinked customer with the user's current email when that email is verified. This runs just before the guest-order merge, so the merge reuses the existing customer and no duplicate is created.
- An already-linked customer is still never relinked.
- Remove `AttachCustomerToNewWordPressUser` (released in 1.0.0) and its entry in the hook list. The owner confirmed that no add-on depends on it, so there is no deprecation step. **BREAKING** for any third party that used the class directly.
- Update the existing registration test and add tests for the new flow.
- No new stored data, column, route or option.

**Behavior change for stores:** a new user who registers with the email of an existing customer sees that customer's addresses and orders only after the user verifies the email. Customers already linked stay linked.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `customer-wordpress-user-email-sync`: a customer is linked to a new WordPress user after email verification, not at registration.
- `guest-order-merge`: verification links an existing unlinked customer with the same email before it merges orders.

## Impact

- Code: `config/hooks.php`, `app/Services/OrderService.php` (`merge_guest_orders`), and the deletion of `app/Wordpress/Hooks/Actions/AttachCustomerToNewWordPressUser.php`.
- Tests: `tests/Integration/CustomerWordPressUserSyncTest.php`, `tests/Integration/GuestOrderMergeTest.php`.
- Related change: `fix-email-verification-guest-order-hijack` (a verified email is reset when it changes). This change depends on that rule, so a user cannot verify one address and then switch to a customer's address.
