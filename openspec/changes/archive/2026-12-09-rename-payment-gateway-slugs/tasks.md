## 1. Rename the gateway add-ons

- [x] 1.1 For each of the 16 gateways, `git mv payments/kirki-<x>` to `payments/kirki-ecommerce-<x>` and rename its main file to `kirki-ecommerce-<x>.php`. Do not touch `payments/kirki-paddle/` (only `assets/`, never published); tell the user about it.
- [x] 1.2 In each main file: `Plugin Name: Kirki eCommerce <X>`, functions `kirki_<x>_*` → `kirki_ecommerce_<x>_*` (all callers), bump `Version` one patch step, and add a `CHANGELOG.md` entry ("Renamed the plugin slug to kirki-ecommerce-<x>.").
- [x] 1.3 In each `composer.json`: `"name": "kirki-apps/kirki-ecommerce-<x>"`.
- [x] 1.4 Keep the idempotency-key strings (`'kirki-stripe-'`, `'kirki-square-'`) unchanged.
- [x] 1.5 Update the test paths that `require` gateway sources: `tests/Unit/Payment/{Bkash,Sslcommerz,GatewayCurrencySupport}Test.php`, `tests/Integration/{ConcurrencySafety,EscapedOutput}Test.php`.
- [x] 1.6 Verify: `git grep -nE "kirki_(authorizenet|bkash|eway|klarna|mollie|payfast|paymongo|paystack|payu|quickpay|razorpay|redsys|square|sslcommerz|stripe|twocheckout)_" -- payments ':!**/vendor/**'` is empty; `bash kirki-ecommerce-test unit`; `npm run typecheck && npm test` (from resources/app/).

- [x] 1.7 Rename `payments/kirki-amazon-pay/` to `kirki-ecommerce-amazon-pay/` in the same way (folder, main file, header, function prefix, composer name, version 1.0.1). Amazon Pay was released in 1.0.3 on `origin/main`, so add `kirki-amazon-pay` to the old-slug list (17 slugs). Keep the refund key seed `'kirki-amazon-pay|'` unchanged (see 1.4). Update its test paths and `docs/amazon-pay.md`.

## 2. Build and dev scripts

- [x] 2.1 `bin/build-payment-zips.js`: `SLUG_PREFIX = 'kirki-ecommerce-'`.
- [x] 2.2 `bin/lib/payment-catalog.js`: `stripBrandPrefix` removes `^kirki(\s+ecommerce)?\s+` (case-insensitive).
- [x] 2.3 `payments/gulpfile.js`: the `clean`, `copy` and `composerInstall` filters use `kirki-ecommerce-`.
- [x] 2.4 `bin/test/payment-catalog.test.js`: change the fixture slugs to `kirki-ecommerce-*`; add cases for `stripBrandPrefix` ("Kirki eCommerce Stripe" → "Stripe", "Kirki Stripe" → "Stripe", "PayFast" → "PayFast").
- [x] 2.5 Verify: run the bin tests (`node --test bin/test`), and a local `--full` build against the local S3 (`npm run s3:up`) gives `gateways/kirki-ecommerce-<x>/kirki-ecommerce-<x>-<version>.zip` with top folder `kirki-ecommerce-<x>/` and catalog ids without the prefix; `npm run typecheck && npm test` (from resources/app/).

## 3. Framework site options (blocking)

- [x] 3.1 STOP: ask the user for the `themeum/framework` version that adds site-option support (`get_site_option` / `update_site_option`), and its method names. Do not continue to 4.3 until that version is installed with `composer install` and re-scoped. — Note: 3.4.0 adds `Option::get_site()`, `Option::set_site()` and `Option::delete_site()`. `composer.lock` pins 3.4.1.
- [x] 3.2 Verify: the new methods exist under `vendor/libraries/framework/src/`; `npm run typecheck && npm test` (from resources/app/).

## 4. Core: legacy mapping and move

- [x] 4.1 Add `app/Payment/LegacyPaymentGateways.php` (`@since 1.0.4`): `SLUGS` (16 old slugs), `old_slug()`, `installed()`, `icon_url()` as design Decision 1 describes. Add a docblock note that the class goes in 2.0.0.
- [x] 4.2 `PaymentGatewayUpdates::state()`: add the legacy branch and the `is_legacy` key (design Decision 2). Update its `@return` docblock.
- [x] 4.3 `OnlinePaymentService`: add `$activate` to `install_package()`, add `move_plugin()` (install inactive → swap the basename in `active_plugins` with `Option::get/set(..., false)` and in `active_sitewide_plugins` with the framework site-option methods → `Extension::remove()`), make `update_plugin()` call it for legacy states, and add `move_legacy_plugins()` (catalog flush, per-gateway `try/catch`, never throws). — Note (user decision): single-site only for now. A network-active old gateway is skipped before any change (it stays a legacy install with the fallback); the `active_sitewide_plugins` swap is task 4.9.
- [x] 4.4 `InjectPaymentGatewayUpdates::handle()`: skip states with `is_legacy`.
- [x] 4.5 `config/version-updates.php`: add `'1.0.4' => function () { (new OnlinePaymentService())->move_legacy_plugins(); }`.
- [x] 4.6 Tests in `tests/Integration/PaymentGatewayUpdatesTest.php` (change the fixtures to `kirki-ecommerce-payfast`): an old install is an update whatever its version; old + new installed is still legacy; an unrelated `kirki-pro` is ignored; a blocked requirement blocks the move; the transient filter skips legacy states.
- [x] 4.7 Tests for the move (new `tests/Integration/PaymentGatewaySlugMigrationTest.php`, with a catalog stub and a stubbed package install): an active old gateway → the new basename is at the same position in `active_plugins` and the old one is gone; an inactive old gateway → the new one is installed but not active; a failed install leaves `active_plugins` and the old folder unchanged; one failure does not stop the next gateway; `move_legacy_plugins()` does not throw when the catalog fails; network-active on multisite (skip when not multisite). — Note: the network-active test asserts "not moved yet" until 4.9; an untrusted-package test was added. The install is stubbed in the test service.
- [x] 4.9 After 3.1: in `move_plugin()`, replace the network-active guard with the swap of the basename key in `active_sitewide_plugins` (framework site-option methods). Change the network-active test to expect the new key and the deleted old folder. — Note: the test runs only with `WP_MULTISITE=1`; `bash kirki-ecommerce-test` does not set it, so it skips there.
- [x] 4.10 `move_legacy_plugins()`: return before the catalog flush when `LegacyPaymentGateways::installed()` is empty (design Decision 5). A fresh install, or a store with no old gateway, then makes no catalog request in the version update. Add a test to `tests/Integration/PaymentGatewaySlugMigrationTest.php`: with no old gateway file installed, `move_legacy_plugins()` does not read the catalog stub. Verify: `bash kirki-ecommerce-test integration --filter='PaymentGatewaySlugMigration'`; phpcs on `app/Services/OnlinePaymentService.php`.
- [x] 4.8 Verify: `bash kirki-ecommerce-test integration --filter='PaymentGateway'`; phpcs (`phpcs-wporg.xml.dist`, and the RequiredDocblock sniff) on the changed PHP files; `npm run typecheck && npm test` (from resources/app/).

## 5. Admin notice and order icons

- [x] 5.1 Add `WPHookNames::ADMIN_NOTICES = 'admin_notices'`, and `app/Wordpress/Hooks/Actions/ShowLegacyPaymentGatewayNotice.php` (design Decision 6) with escaped output and translatable text that says "Kirki eCommerce". Register it in `config/hooks.php`. — Note: the constant was not added. The framework `HookNames` (the parent of `WPHookNames`) already has `ADMIN_NOTICES`.
- [x] 5.2 Wrap `payment_provider_icon` in `LegacyPaymentGateways::icon_url()` in `app/Resources/Order/OrderResource.php`, `app/Resources/Order/OrderListResource.php`, `app/Resources/Site/Order/OrderResource.php` and `app/Resources/Site/Order/OrderListResource.php`.
- [x] 5.3 Unit tests for `LegacyPaymentGateways::icon_url()`: an old-slug URL is changed; a new-slug URL, a built-in icon URL, `null` and a URL that has the slug outside the plugins prefix are unchanged. — Note: written as integration tests (`tests/Integration/LegacyPaymentGatewaysTest.php`), because the unit suite has no `plugins_url()`.
- [x] 5.4 Integration test for the notice: it shows for an admin when an old gateway file exists, and it does not show for a user without `install_plugins` or when no old gateway exists.
- [x] 5.5 Verify: `bash kirki-ecommerce-test unit`; `bash kirki-ecommerce-test integration --filter='Legacy|Notice'`; phpcs on the changed files; `npm run typecheck && npm test` (from resources/app/).

## 6. Docs

- [x] 6.1 `docs/payment-gateways.md`: change the paths and slugs to `kirki-ecommerce-*`, and add a numbered section "Slug rename (1.0.4)" that covers the old slugs, the move steps, the fallback, the notice, the icon rewrite, the release order (catalog first, then core), and that WordPress's own updater does not move old gateways.
- [x] 6.2 `README.md` (`cd payments/kirki-ecommerce-stripe`), `.claude/skills/payment-gateway/{SKILL,architecture,definition-of-done,lifecycle}.md` (`payments/kirki-ecommerce-<slug>/`, `kirki-ecommerce-<slug>.php`, id = slug without `kirki-ecommerce-`, function prefix `kirki_ecommerce_<slug>_`), and the icon examples in `docs/ecommerce/orders/*.yml`.
- [x] 6.3 Verify: `git grep -nE "payments/kirki-[a-z]" -- . ':!openspec/changes/archive' ':!openspec/specs' ':!.review' ':!**/vendor/**'` shows only `kirki-ecommerce-*` paths (and `kirki-paddle`); `npm run typecheck && npm test` (from resources/app/). — Note: the grep also matches `tests/Unit/Payment/PaymentGatewayCatalogTest.php` (`kirki-payments/kirki-stripe/logo.svg`, a bucket URL fixture, not a `payments/` folder) and history text in this change. The skill header example now says `Kirki eCommerce <Name>`.

## 7. Manual check (user)

- [x] 7.1 Ask the user to check on a test site that has `kirki-stripe` (active) and `kirki-bkash` (inactive) from the live catalog: update core to 1.0.4 and load one admin page. Confirm that both old plugins are still installed, that Stripe still works at checkout with its settings, and that no admin notice shows. Then press "Update" in the Stripe row of the Payments list (not in the popover). Confirm that `kirki-ecommerce-stripe` is active, that `kirki-stripe/` is gone, that the settings are the same, and that old orders show the Stripe icon. — *Done: the user reported on 2026-12-09 that the test passed.*

## 8. No automatic move, no notice, row "Update" button (user decision)

- [x] 8.1 `config/version-updates.php`: change the body of `'1.0.4'` to `//` (keep the key), and remove the `OnlinePaymentService` import (design Decision 5).
- [x] 8.2 `OnlinePaymentService`: delete `move_legacy_plugins()`. `LegacyPaymentGateways`: delete `installed()` (no caller is left). In `tests/Integration/PaymentGatewaySlugMigrationTest.php`, drive the move through `update_plugin()` in place of `move_legacy_plugins()`, and delete the tests for "the next gateway still moves", "a catalog failure does not throw" and "no catalog request". Add a test: the `1.0.4` version-update callback leaves an installed old gateway unchanged and does not read the catalog.
- [x] 8.3 Delete `app/Wordpress/Hooks/Actions/ShowLegacyPaymentGatewayNotice.php` and its entry and import in `config/hooks.php`. In `tests/Integration/LegacyPaymentGatewaysTest.php`, delete the notice tests and the `installed()` tests (design Decision 6).
- [x] 8.4 Front end (design Decision 9): `sortable-payment-method.tsx` takes the row status in place of `hasUpdate`; for `update-available` it shows a small secondary "Update now" button next to the gateway name, with no badge and a centered spinner during the request; for `update-blocked` nothing. `payment-methods.tsx` passes the status (from `getGatewayRowStatus()`) and calls `useUpdateOnlinePaymentPluginMutation` with the gateway id; the row no longer opens the popover. Add tests for the row: the button shows only for `update-available`, and pressing it calls the update with the id.
- [x] 8.5 `docs/payment-gateways.md` §10: remove the automatic move and the notice; say that old gateways keep working until the owner presses "Update" (row or popover), and that an inactive old gateway must be activated first.
- [x] 8.6 Verify: `bash kirki-ecommerce-test integration --filter='PaymentGateway|Legacy'`; phpcs on the changed PHP files; `git grep -n "move_legacy_plugins\|ShowLegacyPaymentGatewayNotice\|LegacyPaymentGateways::installed" -- . ':!openspec'` is empty; `npm run typecheck && npm test` (from resources/app/).
