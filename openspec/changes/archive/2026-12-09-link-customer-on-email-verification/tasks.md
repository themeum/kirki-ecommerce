# Tasks

## 1. Link on verification

- [x] 1.1 In `OrderService::merge_guest_orders()`, call `$customer_service->attach_wordpress_user($user->get_email(), $user_id)` before `find_by_user_id()`. Update the method docblock. Verify: new test in `GuestOrderMergeTest` passes (unlinked customer with the user's email is linked, guest orders attach to it, `Customer` count for that email stays 1).
- [x] 1.2 Remove `AttachCustomerToNewWordPressUser` from `config/hooks.php` (the `use` line and the list entry). Delete `app/Wordpress/Hooks/Actions/AttachCustomerToNewWordPressUser.php`. Verify: `grep -rn AttachCustomerToNewWordPressUser app config tests` finds nothing, and `composer phpcs:docblocks` and `composer phpcs:hooks` pass.
- [x] 1.3 Update `CustomerWordPressUserSyncTest::test_new_wordpress_user_attaches_to_matching_unlinked_customer`: after creating the user the customer stays unlinked; after `mark_email_as_verified()` it is linked. Note: the already-linked case is not added as a verification test. WordPress forbids two users with one email, so it cannot happen through verification. The existing `test_attach_wordpress_user_does_not_overwrite_an_existing_link` covers the guard that the new call uses. Verify: `./kirki-ecommerce-test integration --filter=CustomerWordPressUserSyncTest` passes.

## 2. Wrap-up

- [x] 2.1 Run the full PHP suites. Verify: `./kirki-ecommerce-test all` passes.
- [x] 2.2 Run `composer phpcs:wporg`, `composer phpcs:docblocks`, `composer phpcs:hooks` on the changed files. Verify: no new error.
- [x] 2.3 Search `docs/` for text that says a registered user is linked to a customer at registration. Verify: `grep -rniE "link|attach" docs/*.md` shows no such statement, or fix it.
- [x] 2.4 Run `npm run typecheck && npm test` in `resources/app/`. Verify: both pass.

## Workflow follow-up

- Add a changelog line (use the `changelog` skill).
- Archive the change after review.
