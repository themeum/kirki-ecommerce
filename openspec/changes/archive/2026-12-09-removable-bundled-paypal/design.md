## Context

- `PaymentManager::init_registry()` always passes `new PayPal()` into the
  `kirki_ecommerce_payment_providers` filter. It adds to `$providers_registry`
  and never clears it.
- `OnlinePaymentService::uninstall()` throws 400 when `find_plugin_basename()`
  returns null, which is the case for PayPal.
- `OnlinePaymentService::install()` throws 409 when `Payment::get_provider($id)`
  is set, then reads the remote catalog. `all_installable_providers()` sets
  `is_installed` from `Payment::get_provider($id)`.
- The React mutations for install and uninstall already update the list, the
  popover and the toasts. The only React blockers are `UNDELETABLE_METHOD_IDS`
  and the plugin-specific confirmation text.
- `AppSettings::set()` merges into the option, so writing `removed_providers`
  does not touch `methods_order` or `offline_payments`.
- PayPal is on `origin/main`, so this is a released surface.
- The main `payment-methods-list` spec names an "existing empty state", but
  `payment-methods.tsx` renders nothing when the list is empty.

## Goals / Non-Goals

**Goals:**

- A merchant removes PayPal from the list and adds it again from the popover.
- Existing stores see no change until they remove PayPal.

**Non-Goals:**

- Keeping refunds, webhooks or return URLs of past PayPal orders working while
  PayPal is removed (decided: same as a deleted gateway plugin).
- Showing PayPal in the popover when the catalog is down.
- An `is_bundled` field in REST responses.
- A general "hide" option for third-party providers that come from plugins.

## Decisions

1. **Storage: `removed_providers` in the `payment` option.** It is a list of
   provider IDs, read with `settings(OptionKeys::PAYMENT_SETTINGS)->get('removed_providers')`.
   Non-array values become `[]`, and non-string items are ignored. There is no
   migration and no default in `payment.json`: a missing key means nothing is
   removed. Alternatives: an `is_removed` flag in PayPal's option (rejected:
   `save_settings()` rebuilds that array) or a new option (rejected: one more
   option to manage).

2. **Bundled list in `PaymentManager`.** Add
   `public function bundled_providers()`, which returns `[new PayPal()]` (all
   bundled online providers, removed or not), and
   `public function removed_provider_ids()`. `init_registry()` resets
   `$providers_registry` to `[]`, then filters `bundled_providers()` against
   the removed IDs before the hook. A removed PayPal is not given to the filter,
   so it is fully unregistered. The reset makes a call to `init_registry()`
   after a remove drop PayPal in the same request. Before this change, the
   method only added entries, so the reset changes nothing for the existing
   callers.

3. **Reuse the existing routes.** In `OnlinePaymentService`:
   - `uninstall($id)`: after `find_or_fail`, if `$id` is a bundled ID, append
     it to `removed_providers` (unique), call `Payment::init_registry()`, and
     return true. Plugin gateways keep their current path.
   - `install($id)`: keep the 409 "already installed" check first. Then, if
     `$id` is a bundled ID, remove it from `removed_providers`, call
     `init_registry()`, and return `find_or_fail($id)`. No catalog flush,
     lookup or download.
   - `all_installable_providers()`: load the catalog first (a failure throws as
     before), drop entries whose ID is bundled, and prepend one entry per
     bundled provider: `id`, `name` = `title()`, `description`, `icon_url` =
     `icon()`, `version` = `''`, `is_installed` = registered,
     `installed_version` = null, `update_available` = false,
     `update_blocked_reason` = null. `InstallableOnlinePaymentListResource`
     needs no change.

4. **The UI keys off nothing new.** Remove `UNDELETABLE_METHOD_IDS` so every
   row is deletable. Change the online confirmation description to "Customers
   will no longer be able to pay with this gateway at checkout. Its settings are
   saved, so you can add it back at any time with the Add button." The popover already renders installable entries and calls install.

5. **The `methods_order` entry stays in place.** When PayPal is removed, its ID
   stays in `methods_order`. `order_providers()` ignores IDs it cannot match,
   and re-add puts PayPal back in its old position, as a reinstalled plugin
   gateway does.

6. **Empty state reuses the tax-state-rows pattern.** It is an inner dark card
   (`cardStyles.innerDarkCard` and `innerDarkContent`) with `PaymentIcon` and a
   muted line, as in `tax-state-rows.tsx`. It is rendered when `orderedMethods`
   is empty, so the optimistic delete shows it at once. There is no second Add
   button: the header Add stays the only action.

   *Correction during implementation:* the 24px `PaymentIcon` was too small and
   too generic. The empty state uses a new 56px `PaymentEmptyStateIcon` in
   `icons/empty-state.tsx`: a bank card with the "+" badge, in the same style as
   the other admin empty-state icons. For WCAG contrast, its glyph and badge use
   `#6b6b6b` (4.89:1 on the `#f5f5f5` card), not `#bbb` (1.76:1). The text uses
   `Text color="secondary"` (8.84:1), not `text.subdued` (4.83:1).

## Risks / Trade-offs

- **A customer who is on the PayPal page when the merchant removes PayPal**
  returns to a 404 at `/payment/webhook/paypal`, and the order stays unpaid.
  This is the same behaviour as a deleted gateway plugin, and it was accepted
  in the grilling step.
- **Refunds of past PayPal orders** cannot go through PayPal while it is
  removed. Re-adding PayPal fixes this. Docs must say so.
- **`PUT /settings` with key `payment` can overwrite `removed_providers`.** This
  route is admin-only, and `methods_order` has the same exposure. No new rule.
- **The catalog must be up to re-add PayPal.** This was accepted. A store with
  no catalog access must wait, or call `POST /online-payments/install`
  directly: the bundled path does not need the catalog, but the popover does.
