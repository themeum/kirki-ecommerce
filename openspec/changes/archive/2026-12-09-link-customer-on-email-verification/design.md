# Design

## Context

See proposal.md. Today `AttachCustomerToNewWordPressUser` runs on `user_register` and calls `CustomerService::attach_wordpress_user(email, user_id)`, which sets `user_id` on an unlinked customer with that email. The guest-order merge runs on `kirki_ecommerce_user_email_verified` (`MergeGuestOrder` -> `OrderService::merge_guest_orders`). If the user has no customer, `merge_guest_orders` creates one. Customer emails are unique, so creating a customer with the email of an unlinked customer would fail.

The hook class and its registration in `config/hooks.php` are on `origin/main` (released). Customers created by `CreateCustomerAction` link to a WordPress user themselves (existing user found by email), so that flow does not depend on the registration hook.

## Goals / Non-Goals

**Goals:**
- A customer record links to a user only after the user proves the email.
- Verification does not create a duplicate customer.

**Non-Goals:**
- Changing customer creation from the admin or at checkout (`CreateCustomerAction`).
- Changing existing links.
- Adding a new verification flow. This change reuses the existing event.

## Decisions

**1. Link inside `merge_guest_orders`, before it looks for or creates a customer.**
One call to `attach_wordpress_user($user->get_email(), $user_id)` goes first. The order is then fixed by the code: link, then find or create, then merge. Registering a second hook on the verified event would depend on the order of the hook list.
- Alternative: a new hook class on the verified event. Rejected: the order depends on the config order, and it adds a class for one call.

**2. Delete the old hook class, with no deprecation step.**
It is a released class (CLAUDE.md 4.4 normally asks for a deprecation first). The owner decided to remove it directly, because no add-on or other code depends on it. Remove the file and its entry in `config/hooks.php`.

**3. Keep `attach_wordpress_user()` unchanged.**
It already refuses to overwrite a link and does nothing when no customer matches. Its signature and tests stay.

## Risks / Trade-offs

- [A registering user no longer sees an existing customer's data until verification] -> This is the intended behavior. The account page already offers the verify button.
- [A user whose email changes to another customer's email gets that customer's data after verifying it] -> The user must open a link sent to that address. The hijack fix resets verification on every email change, so the proof is for the current address.
- [Customer emails are unique, so a verified user who already has a linked customer with the same email finds that customer, which has a link, so nothing changes] -> No double link.

## Migration Plan

No migration. Existing links stay. Users who registered earlier and were never linked get linked when they verify.

Backward compatibility: no route, option, column or meta key changes. The released class `AttachCustomerToNewWordPressUser` is deleted, on the owner's decision (no add-on uses it). The visible change is the link timing, which needs the owner's approval (CLAUDE.md 4.5, default behavior). The owner approved it in the session.
