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
- `installed(): array<string, string>`: old basename => plugin name, for each `<old>/<old>.php` that exists. It uses `file_exists()` on 16 paths and reads the header only for the files it finds. Thus the admin notice does not scan all plugins on each admin page.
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
- `move_legacy_plugins()` (public): flush the catalog, then for each legacy state call `move_plugin()` in a `try/catch (Exception)`. A failure skips that gateway. This method never throws.

**Correction during implementation (user decision):** the move ships single-site first. `move_plugin()` stops before any change when the old plugin is active but not in `active_plugins` (that is, network-active), so the gateway stays a legacy install with the "Update" button and the notice. The `active_sitewide_plugins` swap comes with the framework site-option methods (task 4.9). Until then the `1.0.3` callback does not move network-active gateways on multisite. — Done in task 4.9 with themeum/framework 3.4.0 (`Option::get_site()` / `Option::set_site()`): the guard is gone, and a network-active gateway moves with the same key order and activation time.

### 4. Activate by swapping the basename, not by `activate_plugin()`

`activate_plugin()` loads the new main file in the same request as the old code. A matching autoloader class name then gives a fatal error on `admin_init`, which can lock the owner out of wp-admin. Instead, the move replaces the old basename with the new one at the same position in `active_plugins` (read and write with `Option::get/set(..., $with_prefix = false)`). On multisite, it moves the key in `active_sitewide_plugins`. The new plugin loads from the next request. The gateway activation hooks only register the provider, which `plugins_loaded` also does, so skipping them loses nothing.

The new gateways also get new function names (`kirki_ecommerce_<x>_*`) and a new Composer package name (`kirki-apps/kirki-ecommerce-<x>`). That changes the content-hash and the autoloader suffix, so a store owner who activates both copies by hand gets no fatal error.

Alternative: `Extension::deactivate()` + `Extension::activate()`. Rejected because of the same-request fatal error.

### 5. The automatic attempt is the `1.0.3` version-update callback

`'1.0.3' => function () { (new OnlinePaymentService())->move_legacy_plugins(); }`. The callback never throws, so it runs once. A store where it fails gets the Payments-page "Update" button and the admin notice.

A fresh install runs every version callback one time, so this callback must be cheap when there is nothing to move. `move_legacy_plugins()` first calls `LegacyPaymentGateways::installed()`, which checks only the 17 known plugin files on disk. When none exists, it returns before the catalog flush and the S3 request. Only stores that have an old gateway read the catalog.

It runs without a capability check, as WordPress auto-updates do: it takes no input, it installs only checksum-checked catalog packages, and a check could use up the single attempt in a request from a non-admin user.

Alternatives: a cron job (fails on hosts that need FTP credentials, the same as here) or a retry on each admin load (repeats a slow download). The user chose one attempt plus the fallback.

### 6. Admin notice

A new action hook class `App\Wordpress\Hooks\Actions\ShowLegacyPaymentGatewayNotice` on `admin_notices` (add `WPHookNames::ADMIN_NOTICES`), registered in `config/hooks.php`. It returns early unless `current_user_can('install_plugins')` and `LegacyPaymentGateways::installed()` is not empty. It prints a `notice notice-warning` with the escaped plugin names and a link to `admin.php?page=kirki-ecommerce#/settings/payments`. It cannot be dismissed, because it goes away when the move is done.

**Correction during implementation:** an inactive old gateway does not register its provider, so the Payments settings show no "Update" button for it. If its automatic move fails, the notice is the only path. The notice therefore also says "To move an inactive one, activate it first." (user decision; no new code path).

**Correction during implementation:** `ADMIN_NOTICES` already exists in the framework `HookNames`, which `WPHookNames` extends, so no constant was added. `InjectPaymentGatewayUpdates` still removes any WordPress.org entry for an old-slug plugin before it skips it, so a WordPress.org plugin with the same slug cannot replace the gateway.

### 7. Order icon URLs are fixed at read time

The four order resources wrap the stored icon in `LegacyPaymentGateways::icon_url()`. The match is on the prefix `plugins_url('<old>/')`, so a custom `WP_PLUGIN_URL` works, and a URL that only contains the slug somewhere else is not changed. The user chose this over a rewrite of the stored order data.

### 8. Build and dev scripts

- `bin/build-payment-zips.js`: `SLUG_PREFIX = 'kirki-ecommerce-'`. The `id` is the slug without it.
- `bin/lib/payment-catalog.js`: `stripBrandPrefix` removes `^kirki(\s+ecommerce)?\s+` (case-insensitive).
- `payments/gulpfile.js`: the `clean`, `copy` and `composerInstall` filters use `kirki-ecommerce-`. This also makes `clean` stop deleting unrelated `kirki-*` plugins in the dev plugins folder. Developers delete their old `kirki-*` copies once, by hand.

## Risks / Trade-offs

- [Framework gap] `Option` has no site-option methods, so `active_sitewide_plugins` needs `get_site_option()` / `update_site_option()`. CLAUDE.md §2a says: do not work around the framework → decision: the user adds site-option support to `themeum/framework` first. The multisite swap waits for that framework version. Do not use a native call. — Resolved: themeum/framework 3.4.0 adds `Option::get_site()` / `Option::set_site()`. `composer.lock` pins 3.4.1.
- [Timeout] A slow download can hit the PHP time limit during `admin_init`. A fatal timeout is not caught, so the version key is not recorded and the next admin request tries again → each try finishes at least the gateways before the slow one. The moved gateways are no longer legacy, so the tries stop.
- [Race] Two admin requests can run the `1.0.3` callback at the same time → both install the same package with overwrite. The basename swap is the same in both. `Extension::remove()` of an already-deleted folder fails inside the `try/catch`. The end state is correct.
- [Silent delete failure] `delete_plugins()` returns `null` (not a `WP_Error`) when it has no filesystem access, so `Extension::remove()` reports success → the old folder stays inactive and is still a legacy install, so the notice and the "Update" button stay until a move deletes it.
- [Response after a move] The update endpoint returns the old provider instance, because the new code loads only on the next request → the front end already refetches the lists after success.
- [Third-party checks] Code that checks `is_plugin_active('kirki-stripe/kirki-stripe.php')` stops finding the gateway → no known consumer. Listed as BREAKING for add-ons in the proposal.
- [Old cores] Stores on ≤ 1.0.2 get no more gateway updates until they update core → their gateways keep working. A new install on those cores gets the new slug and works.

## Migration Plan

1. Merge the gateway renames and the build changes. Bump each gateway's `Version` (patch) and add a `CHANGELOG.md` entry.
2. Publish the catalog with `--full`. The old-slug entries leave the catalog, and their zips stay in the bucket.
3. Release Kirki eCommerce 1.0.3. The `1.0.3` callback moves the gateways on the first admin request.

Rollback: if 1.0.3 is rolled back to 1.0.2, the moved gateways keep working (1.0.2 finds them by their new catalog slug). The old slugs cannot come back without a reinstall. Releasing core before the catalog is safe: the callback finds no new-slug entries and moves nothing, but its single attempt is then used up, and only the fallback remains. So keep the order above.
