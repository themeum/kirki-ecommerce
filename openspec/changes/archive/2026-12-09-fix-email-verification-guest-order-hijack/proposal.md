# Proposal

## Why

A logged-in customer can take over another buyer's guest orders. The attacker asks for a verification email (sent to the attacker's address), changes the account email to the victim's address through the core WordPress REST API, then opens their own verification link. The link is still valid, so the plugin marks the new email as verified and attaches every guest order placed with that email to the attacker. The attacker can then read the order details, including addresses.

The cause: changing a user's email does not reset the verification state or the pending token. The merge reads the account's current email at the time of verification, not the email the link was sent to. Both Kirki eCommerce 1.0.0 and 1.0.3 have this flaw.

## What Changes

- When a WordPress user's email changes, by any route, the plugin deletes the pending verification token and marks the email as unverified.
- A profile update that does not change the email leaves the token and the verified state as they are.
- After an email change, a customer verifies the new address by requesting a new verification email. Guest orders for the new address merge only after that.
- Add automated tests: the full attack sequence, plus the normal verification flow.
- No new stored data, no new column, no new meta key, no new public API. The existing token and verified-flag meta keys are only cleared or reset.

## Capabilities

### New Capabilities

None.

### Modified Capabilities

- `guest-order-merge`: add requirements that a guest order merges only for an email that the user proved, and that a verification link never works for an address other than the one it was sent to.

## Impact

- Code: a new `profile_update` hook class in `app/Wordpress/Hooks/Actions/`, registered in `config/hooks.php`. `app/Wordpress/User.php` and `OrderService` keep their signatures.
- Behavior: a user whose email was verified becomes unverified after changing the email, and must verify again. The account page then shows the verify banner again. This is the intended security behavior.
- Tests: new integration test in `tests/Integration/`.
- Not in scope: the related observations in the report (automatic customer link on `user_register`, unpaid orders that hold stock and coupons). They need separate changes.
