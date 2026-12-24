## Why

The payment gateway add-ons use the slug prefix `kirki-` (`kirki-stripe`). "Kirki" is a different product, so the slugs, the PHP function prefixes and the plugin names must use `kirki-ecommerce-`. The gateways are released, and stores have them installed and active. A plain rename makes WordPress turn off the active gateway, and checkout stops. Thus the rename must move the installed gateways safely.

## What Changes

- Rename each gateway folder and main file in `payments/` from `kirki-<x>` to `kirki-ecommerce-<x>` (16 gateways, as in the live catalog).
- Rename the gateway PHP functions from `kirki_<x>_*` to `kirki_ecommerce_<x>_*`.
- Rename the plugin header `Plugin Name` from "Kirki <X>" to "Kirki eCommerce <X>". The catalog `name` stays "<X>", because the build removes the brand prefix.
- Keep the provider ID and `settings_key` (`stripe`). Saved settings and orders do not change.
- Keep the API idempotency keys (`'kirki-stripe-' . $order->uuid` and the others). They are not plugin names.
- Change the build scripts (`bin/build-payment-zips.js`, `bin/lib/payment-catalog.js`, `payments/gulpfile.js`) and their tests to use the new prefix.
- Core holds a fixed list of the 16 released old slugs.
- No automatic move. An old gateway keeps working with the new core until the owner presses "Update" on the Payments page. The core update makes no catalog request for it.
- The move: install the new package without activating it, replace the old basename with the new one in `active_plugins` (and `active_sitewide_plugins`), then delete the old folder. If a step fails, the old gateway stays installed and works.
- An old gateway shows an "Update now" button on the Payments page. The button runs the move.
- The Payments list row of a gateway with an offered update shows an "Update now" button next to the gateway name, so the owner does not have to open the available-gateways popover.
- There is no admin notice. An inactive old gateway shows no "Update" until the owner activates it.
- An old gateway is never put in the WordPress plugin update list, so the WordPress updater never runs the move.
- Orders store the gateway icon URL (`…/plugins/kirki-stripe/assets/logo.svg`). The order API responses change an old-slug icon URL to the new slug when they read it. The stored orders do not change.
- **BREAKING (gateway add-ons only)**: the plugin basename of each gateway changes (`kirki-stripe/kirki-stripe.php` → `kirki-ecommerce-stripe/kirki-ecommerce-stripe.php`). Code that checks the old basename (for example `is_plugin_active('kirki-stripe/kirki-stripe.php')`) no longer finds it. The move covers the stores.

## Capabilities

### New Capabilities

- `payment-gateway-slug-migration`: Find installed gateways that use an old `kirki-<x>` slug and move them to `kirki-ecommerce-<x>`, keeping their active state and settings. The move starts only from the Payments page.

### Modified Capabilities

- `payment-gateway-packaging`: the build reads gateway folders named `kirki-ecommerce-*`, and the catalog `name` removes the "Kirki eCommerce" prefix.
- `payment-gateway-updates`: an old-slug install counts as having an update, offered only on the Payments page and never in the WordPress update list. The update endpoint moves an old-slug install instead of updating it in place. The Payments list row has an "Update" button.

## Impact

- **Gateway add-ons**: `payments/kirki-*/` → `payments/kirki-ecommerce-*/` (folder, main file, header, function names). Each gateway gets a new version and a `CHANGELOG.md` entry.
- **Core PHP**: `app/Payment/PaymentGatewayUpdates.php`, `app/Services/OnlinePaymentService.php`, `app/Wordpress/Hooks/Filters/InjectPaymentGatewayUpdates.php`, the four order resources (`app/Resources/Order/Order{,List}Resource.php`, `app/Resources/Site/Order/Order{,List}Resource.php`), and a new legacy-mapping class.
- **Stored data**: the WordPress options `active_plugins` and `active_sitewide_plugins` (one basename replaced per moved gateway). The plugin settings, the order meta and the Kirki eCommerce options do not change.
- **REST API**: no new routes and no change to the response shape. `POST /online-payments/update` also moves old-slug installs. The admin and storefront order resources return the moved icon URL in `payment_provider_icon`.
- **Build and release**: the S3 catalog gets new slugs. The old-slug entries leave the catalog, and the old zips stay in the bucket. Publish the new catalog before core 1.0.4 is released.
- **Released cores (≤ 1.0.2)**: they show no update for old-slug gateways, and old-slug gateways keep working. New installs from these cores get the new slug.
- **Front end**: `features/settings/payment/components/list/sortable-payment-method.tsx` and `payment-methods.tsx`.
- **Docs**: `docs/payment-gateways.md`, `README.md`, `.claude/skills/payment-gateway/*`.
