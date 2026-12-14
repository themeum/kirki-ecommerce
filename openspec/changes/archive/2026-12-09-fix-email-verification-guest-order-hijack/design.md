# Design

## Context

See proposal.md for the problem. Current flow:

```
resend_verification_email -> token + expiry in user meta, link mailed to current email
verify_email_by_token     -> token equals stored token and not expired -> mark verified
mark_email_as_verified    -> fires kirki_ecommerce_user_email_verified
MergeGuestOrder           -> OrderService::merge_guest_orders(user) -> orders with
                             customer_id NULL and customer_email = CURRENT user email
```

The token meta does not hold the address. `profile_update` already drives `SyncCustomerEmailFromWordPressUser`, which compares the old and new email and copies the new email to the customer. WordPress core fires `profile_update` for every email change that goes through `wp_update_user()`: the REST API, wp-admin, and other plugins.

## Goals / Non-Goals

**Goals:**
- A token never verifies an address other than the one it was sent to.
- Close the hole for every route that changes the email, not only the REST route.
- Add regression tests that fail on the old code.

**Non-Goals:**
- Blocking or confirming email changes in WordPress core. That is core behavior.
- Changing `AttachCustomerToNewWordPressUser` (link on `user_register`) and the unpaid-order stock issue. Both are separate changes.
- Changing the merge query. It stays correct once verification is correct.

## Decisions

**1. Invalidate on email change instead of binding the token to an address.**
A new `profile_update` hook compares the old and new email. When they differ, it deletes the token and its time meta, and marks the email unverified when it was verified.
- Why: it closes the hole with no new stored data. A new meta key for the target address would be a stored-data change (CLAUDE.md 4.5), which needs a separate decision. After the reset, no token exists for the new address, so the attack sequence cannot finish.
- Alternative: store the target address with the token and compare at verify time. It is stronger against a token that is created after the email change by a path that skips `profile_update`. It needs a new meta key and a rule for old tokens. Not chosen now. It can be added later as defense in depth.

**2. New hook class, not a change to `SyncCustomerEmailFromWordPressUser`.**
That class syncs the customer record. Verification reset is a separate concern, and a class has one job. Register the new class in `config/hooks.php` next to it.

**3. Compare emails with strict inequality, same as the existing sync hook.**
A change that only alters letter case also resets verification. This is safe, and the user can verify again.

**4. Write `unverified` only when the user is verified.**
Clearing the token is always safe (delete of a missing meta is a no-op). Writing `0` for users who never verified would add meta rows to every user that changes email, for no gain.

## Risks / Trade-offs

- [A verified customer who changes email must verify again] -> This is the intended behavior. The account page already offers the resend button and shows the banner.
- [A token created after the change by a code path that skips `profile_update`] -> The token goes to the current address, so the holder of that mailbox decides. Not exploitable for this attack. Binding the token to an address (Decision 1 alternative) is the follow-up if we want defense in depth.
- [Another plugin sets the email with a direct database write] -> No `profile_update` fires. Out of scope: core and the plugin cannot cover direct writes.

## Migration Plan

No migration. No new stored data. Stores that already have users in the unsafe state (verified flag set while the email changed earlier) keep the flag. We do not reset them: no merge can run for them without a new verification event, and that event now requires a token for the current address.

Backward compatibility: no released public surface changes. Existing hooks, routes, meta keys, and class signatures stay the same. The only behavior change is the reset described in the proposal.
