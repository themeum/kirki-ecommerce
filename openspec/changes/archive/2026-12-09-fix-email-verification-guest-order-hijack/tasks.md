# Tasks

## 1. Reset verification on email change

- [x] 1.1 Add `app/Wordpress/Hooks/Actions/ResetEmailVerificationOnEmailChange.php` on `profile_update` (2 args, same shape as `SyncCustomerEmailFromWordPressUser`). When the email differs from the old one, call `clear_email_verification_token()`, and call `mark_email_as_unverified()` only if `email_verified()` is true. Include docblocks with `@since 1.0.4`. Verify: `composer phpcs:docblocks` and `composer phpcs:wporg` pass for the file.
- [x] 1.2 Register the class in `config/hooks.php` under `actions`. Verify: `composer phpcs:hooks` passes and the hook is registered in the integration test of group 2.

## 2. Regression tests

- [x] 2.1 Add `tests/Integration/EmailVerificationTest.php`. Write the attack test first: create an unverified user, create a guest order for the victim email, generate a token, change the user email to the victim email with `wp_update_user()`, call `verify_email_by_token()` with the old token. Assert it returns false, the user is unverified, and the order has no `customer_id`. Verify: the test fails on the code without task 1 and passes with it (`bash bin/phpunit --testsuite Integration --filter EmailVerificationTest`).
- [x] 2.2 In the same file, add tests for: a verified user who changes email becomes unverified and loses the token; a profile update with the same email keeps the token and the verified state; a user who changes email, requests a new token (`generate_verification_token()`), and verifies gets the guest orders of the new email. Verify: the same filtered run passes.
- [x] 2.3 Run the full PHP suite. Verify: `composer test` passes, and the existing `GuestOrderMergeTest` still passes.

## 3. Wrap-up

- [x] 3.1 Run `composer phpcs:wporg`, `composer phpcs:docblocks`, and `composer phpcs:hooks`. Verify: all three report no new error.
- [x] 3.2 Confirm `docs/` has no text that says a verified email stays verified after an email change (a check of `docs/emails.md` found none). Verify: `grep -rni verif docs/*.md` shows no such statement.
- [x] 3.3 Run `npm run typecheck && npm test` in `resources/app/`, as the project rules ask. No React change is expected. Verify: both commands pass.

## Workflow follow-up

- Add a security line to the readme.txt changelog for the next release (use the `changelog` skill).
- Archive the change after review.
