## Context

See proposal.md (Why). The current state that shapes the approach:

- A gateway add-on registers a provider whose `id` and `settings_key` have no slug prefix (`stripe`). Saved settings and orders refer to that ID, not to the plugin folder.
- WordPress keeps active plugins by basename in `active_plugins` (and `active_sitewide_plugins` on multisite). If an active basename disappears, WordPress turns the plugin off without asking.
- `PaymentGatewayUpdates::state()` finds an install only at `<catalog-slug>/<catalog-slug>.php`. `InjectPaymentGatewayUpdates` adds each state to the WordPress update transient. `OnlinePaymentService::update_plugin()` installs the catalog package over the install.
- `config/version-updates.php` runs on `admin_init` (priority 5), through the framework `VersionUpdateManager`. That includes `admin-ajax.php` requests. Each version key runs once. It runs again only when its callback throws.
- The gateways' Composer autoloader class (`ComposerAutoloaderInit<suffix>`) uses the `composer.lock` content-hash as its suffix. Two copies of one gateway can declare the same class, so loading both in one request gives a PHP fatal error.
- No gateway has an `uninstall.php` or an uninstall hook, so `delete_plugins()` deletes only files.
- Orders store `payment_metadata.payment_provider.icon` as a full URL into the gateway folder (`PaymentProvider::icon_url()`).
- The live catalog has 16 gateways. `payments/kirki-paddle/` has only `assets/`, was never published, and is not part of this change.

## Goals / Non-Goals

**Goals:**

- All legacy knowledge (the old slugs and the slug, basename and URL mapping) lives in one class, so the 2.0.0 cleanup removes one class and its callers.
- The move reuses the current install path (catalog lookup, checksum, `Extension::install`).

**Non-Goals:**

- No change to provider IDs, settings keys, REST routes, response shapes or Kirki eCommerce options.
- No change to `vendor/libraries/framework/`.
- No new migration for `payments/kirki-paddle/`. It is a leftover folder; tell the user and do not delete it.
- No change to API idempotency keys (`kirki-stripe-`, `kirki-square-`, `kirki-paypal-`).
- No change to `dev-tools/load-kirki-payment-gateways/` and `payments/.gitignore`. Their `kirki-*` globs also match the new folders.

## Decisions

### 1. One class for the legacy mapping: `App\Payment\LegacyPaymentGateways`

It holds the `SLUGS` constant (17 old slugs: the 16 catalog gateways and Amazon Pay, released in 1.0.3) and small static helpers:

- `old_slug(string $new_slug): ?string`: gives `kirki-<x>` for `kirki-ecommerce-<x>` only when `kirki-<x>` is in `SLUGS`.
- `installed(): array<string, string>`: old basename => plugin name, for each `<old>/<old>.php` that exists. It uses `file_exists()` on 16 paths and reads the header only for the files it finds. Thus the admin notice does not scan all plugins on each admin page. — **Removed (user decision):** with no notice and no automatic move (Decisions 5 and 6), nothing calls it.
- `icon_url(?string $url): ?string`: when `$url` starts with `plugins_url('<old>/')` for an old slug, it gives the URL with `plugins_url('<new>/')` in place. Otherwise it returns `$url` unchanged.

Alternatives: a catalog `legacy_slugs` field (changes the catalog format and the build), or deriving the old slug from any `kirki-<x>` (can match an unrelated plugin). The user chose the fixed list.

### 2. `PaymentGatewayUpdates::state()` reports old installs

When the old basename of `LegacyPaymentGateways::old_slug($slug)` is installed (whether or not the new one is), the state has `plugin` = the old basename, `installed_version` = its version, a new key `is_legacy` = `true`, and `update_available` = (`blocked_reason === null`). There is no version compare, because the move is the update. All other states get `is_legacy` = `false`. Adding a key to the returned array is additive for this released public method.

When both the old and the new basename are installed (a partial move), the state is still a legacy state, so the Payments page offers "Update" again and the next move deletes the old folder.

`InjectPaymentGatewayUpdates::handle()` skips states with `is_legacy`, so WordPress never runs a move.

### 3. The move lives in `OnlinePaymentService`

- `install_package(string $download_url, bool $activate = true)`: the new optional parameter is passed to `Extension::install()`. It is a protected method, so the signature change is internal.
- `move_plugin(array $gateway, string $old_plugin)` (protected): `install_package($gateway['download_url'], false)` → swap the basename in the active lists → `Extension::remove($old_plugin)`.
- `update_plugin()`: when the state `is_legacy`, call `move_plugin()` instead of `install_package()`. It then returns `find_or_fail($id)`, which is still the old provider instance in this request.
- **Correction (user decision):** there is no `move_legacy_plugins()`. Only `update_plugin()` calls `move_plugin()` (see Decision 5).

**Correction during implementation (user decision):** the move ships single-site first. `move_plugin()` stops before any change when the old plugin is active but not in `active_plugins` (that is, network-active), so the gateway stays a legacy install with the "Update" button and the notice. The `active_sitewide_plugins` swap comes with the framework site-option methods (task 4.9). Until then the `1.0.4` callback does not move network-active gateways on multisite. — Done in task 4.9 with themeum/framework 3.4.0 (`Option::get_site()` / `Option::set_site()`): the guard is gone, and a network-active gateway moves with the same key order and activation time.

### 4. Activate by swapping the basename, not by `activate_plugin()`

`activate_plugin()` loads the new main file in the same request as the old code. A matching autoloader class name then gives a fatal error on `admin_init`, which can lock the owner out of wp-admin. Instead, the move replaces the old basename with the new one at the same position in `active_plugins` (read and write with `Option::get/set(..., $with_prefix = false)`). On multisite, it moves the key in `active_sitewide_plugins`. The new plugin loads from the next request. The gateway activation hooks only register the provider, which `plugins_loaded` also does, so skipping them loses nothing.

The new gateways also get new function names (`kirki_ecommerce_<x>_*`) and a new Composer package name (`kirki-apps/kirki-ecommerce-<x>`). That changes the content-hash and the autoloader suffix, so a store owner who activates both copies by hand gets no fatal error.

Alternative: `Extension::deactivate()` + `Extension::activate()`. Rejected because of the same-request fatal error.

### 5. No automatic move (user decision)

The old gateways keep working with this core, because the provider ID and the settings key did not change. Thus the move starts only when the owner presses "Update" on the Payments page. The core update does not move, change or delete an old gateway, and it makes no catalog request for it. The `'1.0.4'` key in `config/version-updates.php` stays, with an empty body, because the version-update manager needs each version key.

Earlier drafts had a one-time automatic move in the version-update callback. It was removed: it ran a slow download during `admin_init`, and it changed plugins that the owner did not ask to change.

Trade-off: an old gateway gets no more updates (the catalog lists only the new slugs) until the owner moves it.

### 6. No admin notice (user decision)

There is no admin notice for old gateways. The Payments settings are the only place that offers the move: the row of the gateway in the Payments list and the available-gateways popover show "Update".

Known limit: an inactive old gateway registers no provider, so the Payments settings show no "Update" for it. It stays installed and inactive. When the owner activates it, it works, and "Update" shows.

### 7. Order icon URLs are fixed at read time

The four order resources wrap the stored icon in `LegacyPaymentGateways::icon_url()`. The match is on the prefix `plugins_url('<old>/')`, so a custom `WP_PLUGIN_URL` works, and a URL that only contains the slug somewhere else is not changed. The user chose this over a rewrite of the stored order data.

### 8. Build and dev scripts

- `bin/build-payment-zips.js`: `SLUG_PREFIX = 'kirki-ecommerce-'`. The `id` is the slug without it.
- `bin/lib/payment-catalog.js`: `stripBrandPrefix` removes `^kirki(\s+ecommerce)?\s+` (case-insensitive).
- `payments/gulpfile.js`: the `clean`, `copy` and `composerInstall` filters use `kirki-ecommerce-`. This also makes `clean` stop deleting unrelated `kirki-*` plugins in the dev plugins folder. Developers delete their old `kirki-*` copies once, by hand.

### 9. "Update" button in the Payments list row

`SortablePaymentMethod` gets the row status (`getGatewayRowStatus()`) of its gateway in place of `hasUpdate`. For `update-available` it shows a small secondary "Update now" button next to the gateway name, and no badge. The button calls `useUpdateOnlinePaymentPluginMutation` with the gateway id directly, and the popover does not open. During the request the button shows a spinner at its center and keeps its size. For `update-blocked` the row shows nothing; the popover shows the reason. `payment-methods.tsx` passes the status and the update handler. The popover keeps its own "Update" button.

## Risks / Trade-offs

- [Framework gap] `Option` has no site-option methods, so `active_sitewide_plugins` needs `get_site_option()` / `update_site_option()`. CLAUDE.md §2a says: do not work around the framework → decision: the user adds site-option support to `themeum/framework` first. The multisite swap waits for that framework version. Do not use a native call. — Resolved: themeum/framework 3.4.0 adds `Option::get_site()` / `Option::set_site()`. `composer.lock` pins 3.4.1.
- [Silent delete failure] `delete_plugins()` returns `null` (not a `WP_Error`) when it has no filesystem access, so `Extension::remove()` reports success → the old folder stays inactive and is still a legacy install, so the "Update" button stays until a move deletes it.
- [Response after a move] The update endpoint returns the old provider instance, because the new code loads only on the next request → the front end already refetches the lists after success.
- [Third-party checks] Code that checks `is_plugin_active('kirki-stripe/kirki-stripe.php')` stops finding the gateway → no known consumer. Listed as BREAKING for add-ons in the proposal.
- [Old cores] Stores on ≤ 1.0.2 get no more gateway updates until they update core → their gateways keep working. A new install on those cores gets the new slug and works.

## Migration Plan

1. Merge the gateway renames and the build changes. Bump each gateway's `Version` (patch) and add a `CHANGELOG.md` entry.
2. Publish the catalog with `--full`. The old-slug entries leave the catalog, and their zips stay in the bucket.
3. Release Kirki eCommerce 1.0.4. Each store owner moves each old gateway with "Update" on the Payments page.

Rollback: if 1.0.4 is rolled back to 1.0.3, the moved gateways keep working (1.0.3 finds them by their new catalog slug). The old slugs cannot come back without a reinstall. Releasing core before the catalog is safe: the catalog then has no new-slug entries, so the Payments page offers no move until the new catalog is published.
