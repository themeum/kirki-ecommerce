# Payment Gateway Catalog

Online payment gateways (Stripe, Mollie, and so on) are separate WordPress
plugins. They are not bundled with the store. **Settings → Payments → Payment
Gateways** lists the gateways a remote server offers, and **Add** downloads,
installs and activates one. When the server has a newer version of an
installed gateway, the store shows it on the WordPress Plugins page and in the
Payments settings, and it can update the gateway.

The "server" is a public S3 bucket. It holds the plugin zips, the logos, one
details file for each gateway and one catalog file. No server code runs.

This page explains how the plugins are built and published, what the catalog
file must contain, and what the store checks before it installs or updates
anything.

- [1. Quick start](#1-quick-start)
- [2. Building the zips](#2-building-the-zips)
- [3. The catalog contract](#3-the-catalog-contract)
- [4. Publishing to S3](#4-publishing-to-s3)
- [5. Releasing a gateway update](#5-releasing-a-gateway-update)
- [6. Changing the bucket](#6-changing-the-bucket)
- [7. How an install works](#7-how-an-install-works)
- [8. How an update works](#8-how-an-update-works)
- [9. Adding a new gateway](#9-adding-a-new-gateway)
- [10. Slug rename (1.0.4)](#10-slug-rename-104)
- [11. Where this differs from WordPress.org plugins](#11-where-this-differs-from-wordpressorg-plugins)

---

## 1. Quick start

You need Docker and the [AWS CLI](https://aws.amazon.com/cli/) on your path.

```bash
npm run s3:up                     # starts a local S3 (RustFS) with the public bucket "kirki-payments"
npm run publish:payments -- --dev --full # builds every gateway and uploads it to the local S3
```

`build:payments` and `publish:payments` target production by default. With
`--dev` they target the local S3 (section 2, "Environments").

The store reads the real bucket by default. To make the Docker dev store read
the local S3, run one command:

```bash
npm run payments:local
```

It starts the local S3, uploads every gateway (`--full`), sets
`KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL=http://host.docker.internal:9000/kirki-payments`
in `.env` (the dev WordPress runs in Docker, where `localhost` is the container
itself), restarts the stack with `bin/dev-up`, and clears the cached catalog. It
always uploads to the local S3, even when `.env` holds a real bucket. Then open
**Settings → Payments → Payment Gateways** and press **Add**.

To go back to the real bucket, run `npm run payments:cloud`. It empties
`KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL` in `.env`, restarts the stack, and clears
the cached catalog. The local S3 keeps running; stop it with `npm run s3:down`.

On a WordPress outside Docker, define `KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL` in
`wp-config.php` yourself.

`npm run s3:down` stops the local S3. Its console is at `http://localhost:9001`
(user and password: `minioadmin`). Set `S3_PORT` and `S3_CONSOLE_PORT` to change
the host ports.

### Developing an installed gateway

An installed gateway is a copy of its source. To send your changes in
`payments/` to the Docker dev store without a new publish, install the gateway
from the catalog one time, then run this command and keep it open:

```bash
npm run watch:payments
```

Each second it compares every installed gateway with
`payments/kirki-ecommerce-<name>/` and copies the differences. It also deletes
installed files that are no longer in the source. It prints each file that it
changes. PHP can serve the old file for 2 more seconds (OPcache).

- **The source always wins**, also at the start. If your branch has an older
  version than the store, the store gets the older version. Reinstall the
  gateway from the catalog to go back.
- It copies one way only and never writes to `payments/`. Do not symlink a
  gateway into `wp-content/plugins`: a plugin delete in WordPress follows the
  link and erases your source. The command skips a symlinked gateway.
- It does not install a gateway, and it does not touch `vendor/`. After a
  change to the Composer dependencies, publish the gateway and reinstall it.
- It skips a gateway whose main file is not in `payments/` on your branch.

To debug a gateway, set `XDEBUG_MODE=debug` in `.env` and run `bin/dev-up`. In
VS Code, install the PHP Debug extension and use this `.vscode/launch.json`
(the file is not in git):

```json
{
  "version": "0.2.0",
  "configurations": [
    {
      "name": "Listen for Xdebug (Docker)",
      "type": "php",
      "request": "launch",
      "port": 9003,
      "pathMappings": {
        "/var/www/html/wp-content/plugins/kirki-ecommerce": "${workspaceFolder}",
        "/var/www/html/wp-content/plugins": "${workspaceFolder}/payments"
      }
    }
  ]
}
```

The second mapping covers every gateway. Set the breakpoint in
`payments/kirki-ecommerce-<name>/`, and keep `npm run watch:payments` open, so
that the line numbers of the source and the installed copy are the same.

---

## 2. Building the zips

`npm run build:payments` reads each `payments/kirki-ecommerce-*` folder and writes the
gateways that it builds:

```
gateways/
  payments                             the catalog file (section 3), always written
  kirki-ecommerce-stripe/
    kirki-ecommerce-stripe-1.0.0.zip   installable plugin, one top-level kirki-ecommerce-stripe/ folder
    logo.svg                           copied from assets/logo.svg
    meta.json                          catalog values, changelog, sha256, source_sha256
```

### Which gateways are built

Without a flag, the build is **incremental**. It downloads the live catalog
from `{PAYMENT_ICON_BASE_URL}/payments` and builds a gateway only when:

- the live catalog has no entry for its slug (a new gateway), or
- its `Version` header is different from the live `version`.

For each other gateway, it keeps the live zip and writes no folder. The kept
entry also keeps the live `id`, `name`, `description` and `requires_*` values,
because they describe the live zip. A header change, such as a new `Requires
Kirki eCommerce` value, ships only with a new `Version`. Only `Order` comes from
the source. The new catalog lists all gateways. At the end, the build prints the folders that
it wrote, the gateways that it kept, the gateways that it removed (a live entry
with no folder in `payments/`), and "upload it last" for the catalog.

The build stops, writes nothing, and tells you to use `--full` when:

- it cannot load the live catalog,
- a live entry has no `slug` or no `source_sha256` (a catalog from before
  incremental builds), or
- a kept `download_url` does not match the current `PAYMENT_BASE_URL`.

`npm run build:payments:full` builds every gateway and ignores the live
catalog. Use it for the first release after this feature, after you change
`PAYMENT_BASE_URL`, or for a new bucket.

**A change needs a version bump.** The build hashes the source of each gateway
(`source_sha256`, without `vendor/`, `node_modules/`, `.git` and `.DS_Store`).
When a kept gateway has a different source hash from the live one, the build
prints a warning: the code changed but the version did not, so the change is
not shipped. Change its `Version` header and build again.

### Plugin headers

| Header | Catalog field | Notes |
|--------|---------------|-------|
| `Plugin Name` | `name` | Required. A leading "Kirki " is removed, so `Kirki Stripe` shows as `Stripe`. |
| `Version` | `version` | Required. Also part of the zip name, so only letters, digits, `.`, `+` and `-`. |
| `Description` | `description` | |
| `Order` | sort order | Optional whole number. WordPress ignores this line. |
| `Requires Kirki eCommerce` | `requires_kirki_ecommerce` | Optional. Lowest Kirki eCommerce version the gateway needs. |
| `Requires at least` | `requires_wp` | Optional. Lowest WordPress version. |
| `Requires PHP` | `requires_php` | Optional. Lowest PHP version. |

- `id` is the provider id the plugin registers (`$this->id = '...'`).
- `sha256` is the hash of the zip.
- `changelog` in `meta.json` is the text of `CHANGELOG.md` in the gateway
  folder, or empty. The store shows it in the "View details" popup (section 8).
  Use `## <version>` headings and `-` list items.
- When a gateway has a `composer.json`, the script copies the gateway to a
  temporary folder and runs `composer install --no-dev` there (`composer update`
  with a warning when there is no `composer.lock`). Your source folder is not
  changed.
- A folder without `<slug>.php` is skipped with a warning. A gateway without
  `assets/logo.svg` stops the build.

The command needs `composer` and `zip` on your path. `gateways/` is git-ignored.

### URLs

Two environment values set the URLs written into the catalog:

| Value | Used by | Default (local S3) |
|-------|---------|--------------------|
| `PAYMENT_BASE_URL` | The store (PHP). Catalog, details and zip downloads. | `http://host.docker.internal:9000/kirki-payments` (port from `S3_PORT`) |
| `PAYMENT_ICON_BASE_URL` | The browser (logos), and the build (live catalog). | `http://localhost:9000/kirki-payments` (port from `S3_PORT`) |

On a real bucket both values are the public bucket URL. The build reads the
live catalog from `PAYMENT_ICON_BASE_URL`, because `PAYMENT_BASE_URL` can be a Docker-only host
that your machine cannot reach.

### Environments

| Run | Reads | Target |
|-----|-------|--------|
| Without `--dev` | `.env.production` only (committed) | The production bucket |
| With `--dev` | `.env` | The values in `.env`, normally the local S3 |

`.env.production` holds only public values: `S3_ENDPOINT` (empty, so AWS S3),
`S3_BUCKET`, `S3_PREFIX`, `AWS_DEFAULT_REGION`, `PAYMENT_BASE_URL` and
`PAYMENT_ICON_BASE_URL`. It never holds credentials. A production publish reads
the AWS keys from the shell or the AWS CLI profile (`~/.aws/credentials`,
`AWS_PROFILE`), never from `.env`. The file is in a public repository, so every
command without `--dev` stops when `.env.production` sets `AWS_ACCESS_KEY_ID`,
`AWS_SECRET_ACCESS_KEY` or `AWS_SESSION_TOKEN`.

For `--dev`, copy the payment block from `.env.example` into `.env` (`S3_*`,
`AWS_*`, `PAYMENT_BASE_URL`, `PAYMENT_ICON_BASE_URL`).

In both modes a value that you set in the shell wins over the file. The command
stops when the file is missing, or when `PAYMENT_BASE_URL` is set neither in the
file nor in the shell.

---

## 3. The catalog contract

The store sends `GET {base}/payments` and expects a JSON list. On S3 this is an
object with the key `payments` (no file extension) and `Content-Type: application/json`.

```json
[
  {
    "id": "stripe",
    "slug": "kirki-ecommerce-stripe",
    "name": "Stripe",
    "description": "Stripe payment gateway for Kirki eCommerce.",
    "version": "1.0.0",
    "requires_kirki_ecommerce": "",
    "requires_wp": "",
    "requires_php": "",
    "icon_url": "https://example.com/bucket/kirki-ecommerce-stripe/logo.svg",
    "download_url": "https://example.com/bucket/kirki-ecommerce-stripe/kirki-ecommerce-stripe-1.0.0.zip",
    "sha256": "<64 hex characters>",
    "source_sha256": "<64 hex characters>"
  }
]
```

The build writes this file. The list is sorted by `order`, lowest first.
Gateways with the same `order` sort by name A to Z. Gateways without `order`
come last, also A to Z. A new gateway needs no list edit.

The store drops any entry whose `id` is not `[a-z0-9_-]`, whose `slug` is
missing or not `[a-z0-9-]`, whose `sha256` is not 64 hex characters, or whose
`download_url` is not under the base URL. A `requires_*` value that is not a
version string (such as `1.1` or `7.4.0`) is read as "no requirement". An
`icon_url` that is not `http(s)` is ignored. The browser loads icons, so they
may use a different host than the base URL. `source_sha256` is for the build
only. The store ignores it.

The installed plugin of a gateway must be at `<slug>/<slug>.php`. The store
uses this path to find the installed version.

---

## 4. Publishing to S3

### Manual upload

After `npm run build:payments`, upload what the build printed:

1. Each written `gateways/<slug>/` folder (the zip, `logo.svg` and `meta.json`).
2. `gateways/payments`, **last**, as the object `payments` with
   `Content-Type: application/json`.

Do not delete the older zips in the bucket. Each version has its own zip name,
so a store with an older cached catalog still downloads the zip that matches
its hash, and a rollback is only a catalog upload (section 5).

### With the script

`npm run publish:payments` runs the same build (pass `-- --full` for a full
build), then uploads with the AWS CLI. It does not use the output of an earlier
`npm run build:payments:full`: its own build deletes `gateways/` first. To
publish a full build, run `npm run publish:payments -- --full`.

The script uploads:

1. The folders that the build wrote: zips, logos and `meta.json` files.
2. The `payments` catalog, last, with `Content-Type: application/json` and
   `Cache-Control: max-age=60`.

It never deletes objects.

| Value | Meaning | Default |
|-------|---------|---------|
| `S3_ENDPOINT` | S3 endpoint URL. Set it to an empty string for AWS S3. | `http://localhost:9000` (local S3, port from `S3_PORT`) |
| `S3_BUCKET` | Bucket name. | `kirki-payments` |
| `S3_PREFIX` | Folder inside the bucket, for example `gateways`. `PAYMENT_BASE_URL` and `PAYMENT_ICON_BASE_URL` must end with the same folder. | empty (bucket root) |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY` | Credentials. | `minioadmin` for the local S3 only |

The defaults in the table apply when the selected env file does not set the
value. To publish to production, run the command without `--dev`, with
production AWS credentials:

```bash
AWS_PROFILE=kirki-ecommerce npm run publish:payments -- --full
```

The script prints the target (`s3://<bucket>/<prefix>/` and the endpoint, or
"AWS S3") before the first upload. To publish to another bucket, set the values
for one run; they win over `.env.production`:

```bash
S3_BUCKET=my-bucket S3_PREFIX= \
PAYMENT_BASE_URL=https://my-bucket.s3.amazonaws.com PAYMENT_ICON_BASE_URL=https://my-bucket.s3.amazonaws.com \
npm run publish:payments
```

The command stops if you point it at another endpoint without
`PAYMENT_BASE_URL` and `PAYMENT_ICON_BASE_URL`, so it cannot publish a catalog
with local URLs. An empty `S3_ENDPOINT` means AWS S3. In `.env` (for `--dev`),
do not remove the line to get this: with no value at all, the script uses the
local S3.

The bucket must allow public reads (`s3:GetObject` for everyone) and must not
allow public writes. Do not turn on compression that changes zip bytes (some
CDNs do this), because the hash would not match.

---

## 5. Releasing a gateway update

1. Change the code in `payments/kirki-ecommerce-<name>/`.
2. Increase its `Version` header, for example `1.0.0` to `1.0.1`.
3. Add a `## 1.0.1` section to its `CHANGELOG.md`.
4. If the new code needs a newer core, set `Requires Kirki eCommerce:` to that version.
5. Run `npm run build:payments` (no `--dev`, so it reads the production URLs from
   `.env.production`). Check that it lists only the gateways you changed and
   prints no "source changed" warning.
6. Upload the printed folders, then `gateways/payments` last (section 4).

**First release with incremental builds:** the live catalog has no `slug` and
no `source_sha256` yet, so the build asks for `--full`. Run
`npm run build:payments:full` once and upload every folder, then the
catalog.

**Rollback:** upload an earlier `payments` file. Its zips are still in the
bucket. Stores that already updated keep the newer version. A store does not
downgrade.

---

## 6. Changing the bucket

The base URL comes from the constant `KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL`. The
plugin file `kirki-ecommerce.php` defines it as the real bucket
(`https://kirki-ecommerce.s3.us-east-1.amazonaws.com/gateways`). Change it there and the
list, the logos, the details and the downloads all come from the new bucket. A
definition in `wp-config.php` wins, because the plugin file defines the constant
only when it is not set yet. The store has no other default.

The list is cached with the framework `Cache` for 15 minutes. After that, the
old list (kept up to 7 days) is shown at once and refreshed after the response.
With no copy and a bucket that is down, the dialog shows an error with a retry
button. The cache key does not include the base URL, so after you change the
base URL, wait for the cache to expire or install a gateway (an install clears it).

For a new bucket, build with `--full` (section 2).

---

## 7. How an install works

`POST /online-payments/install` takes only the gateway `id`. A `download_url`
sent by the browser is ignored.

1. The store refuses a gateway that is already installed or not in the catalog.
2. It checks that the catalog `download_url` is under the base URL. HTTPS is
   required. Plain HTTP works only for `localhost`, `127.0.0.1`, `host.docker.internal` and `*.test`.
3. It downloads the zip to a temporary file and compares its SHA-256 with the
   catalog value. On a mismatch it deletes the file and stops (400).
4. It installs and activates the plugin from that same verified file, with the
   framework `Extension::install()`.
5. It confirms the provider is registered and clears the list cache.

The hash comes from the same bucket as the zip. It catches a damaged or
swapped file. It does not protect against someone who can write to the bucket.

### Bundled gateways (PayPal)

PayPal is part of Kirki eCommerce, not a catalog package.
`GET /online-payments/installable` adds it at the top of the catalog list, with
its local logo, `version` `""`, no update fields, and `is_installed` false only
when the merchant removed it. A catalog entry with the id `paypal` is dropped.
When the catalog cannot be loaded, the endpoint still fails, and PayPal is not
returned alone.

`POST /online-payments/install` with `id` `paypal` takes PayPal out of the
`removed_providers` list of the `payment` settings option. It does not read the
catalog and does not download anything. When PayPal is listed, it returns 409,
the same as for any installed gateway.

### Removing a gateway

`DELETE /online-payments/{id}` deactivates the gateway plugin and deletes its
files. The settings dialog asks for confirmation first. The plugin is found from
the file of the provider class, so only a gateway that lives in its own plugin
folder can be removed this way. Unknown ids return 404. The saved gateway
settings stay in the database, so adding the gateway again restores them.

A bundled gateway (PayPal) has no plugin. `DELETE /online-payments/paypal` adds
`paypal` to `removed_providers` and returns 200. PayPal is then not registered,
so it is not in any list, not at checkout, and its webhook URL returns 404,
until it is added again. A second `DELETE` returns 404.

---

## 8. How an update works

A gateway has an update when its plugin `<slug>/<slug>.php` is installed and
the catalog `version` is greater than the plugin `Version` header. A gateway
that is still installed under its old `kirki-<name>` slug always has an
update, which moves it (section 10).

### Requirements

The store compares `requires_kirki_ecommerce`, `requires_wp` and `requires_php` with the
running kirki-ecommerce, WordPress and PHP versions. When one is not met, the
update is **blocked**: it is not shown on the Plugins page, the endpoint
refuses it, and the dialog shows the reason (for example "This update needs Kirki eCommerce 1.1.0 or newer (you have
1.0.0). Update Kirki eCommerce first, then update this gateway.").

| Requirement | What the admin must do |
|---|---|
| `requires_kirki_ecommerce` | Update Kirki eCommerce, then update the gateway. |
| `requires_wp` | Update WordPress, then update the gateway. |
| `requires_php` | Ask the hosting provider to upgrade PHP, then update the gateway. |

### On the WordPress update screens

The core plugin adds the gateway updates to the WordPress plugin update data
(`pre_set_site_transient_update_plugins`). Thus they show on the Plugins page
and on Dashboard → Updates, and WordPress auto-updates work for them. An
installed gateway with no update is listed as up to date, so the auto-update
toggle shows.

For a catalog plugin, the catalog is the only update source. An update entry
from WordPress.org for the same plugin is removed.

"View version X details" opens a popup with the name, version, requirements,
description and changelog. The changelog comes from `{base}/<slug>/meta.json`
and is cached for 15 minutes. If `meta.json` cannot be loaded, the popup shows
the other values.

### Package check

The core plugin checks every download from the catalog server
(`upgrader_pre_download`). For a URL under the base URL, it downloads the file,
compares the SHA-256 with the catalog, and gives the verified file to
WordPress. A URL that is not in the catalog, a catalog that cannot be loaded,
or a hash mismatch fails the update, and the installed gateway does not
change. Downloads from other servers are not changed.

### In the Payments settings

- In the **Add a payment method** dialog, a gateway with an update shows an
  **Update Available** badge in place of "Added", and a small **Update**
  button. The button calls `POST /online-payments/update` with the gateway
  `id`. While it runs, a spinner replaces the button, and the other **Add** and
  **Update** buttons are disabled.
- When a requirement blocks the update, the row shows the **Update Available**
  badge and an info icon in place of the button. The tooltip of the icon gives
  the reason and what to do (for example "This update needs Kirki eCommerce
  1.1.0 or newer (you have 1.0.0). Update Kirki eCommerce first, then update
  this gateway.").
- Each installed gateway row in the Payments list with an offered update shows
  an **Update now** button next to the gateway name. The button updates the
  gateway without opening the dialog. A blocked update shows nothing in the
  list; the dialog shows the reason.

`POST /online-payments/update` takes only the gateway `id`. A `download_url`
sent by the browser is ignored. It clears the list cache, then:

| Case | Result |
|------|--------|
| Gateway not installed (no registered provider) | 404 |
| No newer version | 409 |
| Update blocked by a requirement | 400 with the reason |
| Hash mismatch | 400 |
| Success | The catalog version is installed, the plugin stays active, the settings stay. |

---

## 9. Adding a new gateway

1. Create `payments/kirki-ecommerce-<name>/` with `kirki-ecommerce-<name>.php`
   (plugin header, `Plugin Name: Kirki eCommerce <Name>`, PHP functions
   prefixed `kirki_ecommerce_<name>_`) and `assets/logo.svg`. Add a
   `CHANGELOG.md` if you want a changelog in the details popup.
2. Run `npm run build:payments`. The new gateway is built because the live
   catalog does not have it. The other gateways are kept.
3. Upload `gateways/kirki-ecommerce-<name>/`, then `gateways/payments` last (section 4).
   Or run `npm run publish:payments` (production) with the AWS credentials.
4. Add the changelog and API pages of the provider to
   `.claude/skills/gateway-api-monitor/sources.json`. A weekly check compares these
   pages and reports API changes to Slack. The skill in the same folder tells how to
   choose the pages. Without an entry, the report lists the gateway as "Not monitored".

The gateway appears in the dialog when the store cache refreshes (up to 15
minutes, plus the `max-age=60` of the catalog object).

### Settings fields

A gateway declares its settings with `set_admin_fields()` in `init_admin_fields()`. The types are `text`,
`password`, `select`, `checkbox`, and `option_list`. The dialog shows a field named `sandbox` after all
other fields, under a separator and before the webhook URL.

Use `option_list` when the merchant chooses from many options, such as payment methods:

```php
[
    'name' => 'payment_methods',
    'label' => __('Payment options', 'my-gateway'),
    'type' => 'option_list',
    'options' => [
        ['value' => 'promptpay', 'label' => 'PromptPay', 'group' => 'QR payments'],
        [
            'value' => 'applepay',
            'label' => 'Apple Pay',
            'group' => 'Wallets',
            'fields' => [
                ['name' => 'applepay_merchant_id', 'label' => 'Merchant ID', 'type' => 'text', 'required' => true],
            ],
        ],
    ],
]
```

- The saved value is a list of option values: `['promptpay', 'applepay']`. Keep only the values that you
  know when you sanitize it.
- `group` and `fields` are optional. The values of the option fields save under their own names, next to
  the other settings. They stay when the merchant removes the option.
- An added option shows "Needs setup" while a `required` field of it is empty. This does not block a save,
  so check the values before you offer the option.
- A search shows when there are more than 10 options.
- Do not set `required` on the `option_list` field itself. The setup checklist supports it only for text.
- An older Kirki eCommerce version does not show the field. Set `Requires Kirki eCommerce` to a version
  that has it.

---

## 10. Slug rename (1.0.4)

Gateways released before Kirki eCommerce 1.0.4 used the slug `kirki-<name>`
(`kirki-stripe/kirki-stripe.php`). They now use `kirki-ecommerce-<name>`. The
provider `id` and the settings key did not change (`stripe`), so saved settings
and orders still match.

The 17 old slugs are a fixed list in `App\Payment\LegacyPaymentGateways`:
`kirki-amazon-pay`, `kirki-authorizenet`, `kirki-bkash`, `kirki-eway`, `kirki-klarna`,
`kirki-mollie`, `kirki-payfast`, `kirki-paymongo`, `kirki-paystack`,
`kirki-payu`, `kirki-quickpay`, `kirki-razorpay`, `kirki-redsys`,
`kirki-square`, `kirki-sslcommerz`, `kirki-stripe` and `kirki-twocheckout`.
No other plugin is changed. Remove the class in 2.0.0.

### How a gateway moves

1. The store installs the new-slug package from the catalog, with the usual
   SHA-256 check, and does not activate it.
2. If the old plugin was active, the store replaces the old basename with the
   new one in `active_plugins`. The new code loads from the next request. It
   never loads in the same request as the old code. On multisite, a
   network-active old gateway gets the same swap in `active_sitewide_plugins`,
   so the new gateway stays network-active.
3. The store deletes the old folder.

If a step fails, the old gateway stays installed with the same active state,
and checkout still works. A partly moved gateway (both folders present) still
counts as old, so the next move finishes it.

### When it moves

- **Only from the Payments settings.** An old gateway always shows **Update
  available**, whatever its version. **Update** runs the move. The button is in
  the gateway's row of the Payments list and in the available-gateways popover.
- **Not on the core update.** The core update does not move, change or delete an
  old gateway, and it makes no catalog request for it. The old gateway keeps
  working, with its settings, until the owner presses **Update**. Until then it
  gets no gateway updates, because the catalog lists only the new slugs.
- **Not from WordPress updates.** An old gateway never shows an update on the
  Plugins page or in auto-updates. The WordPress updater would delete the old
  folder and then fail to reactivate the plugin, so the gateway would turn off.

There is no admin notice. The Payments settings list only active gateways, so an
inactive old gateway shows no **Update**. Activate it first; it works as before,
and **Update** shows.

### Order icons

Orders keep the gateway icon URL from checkout time
(`…/plugins/kirki-stripe/assets/logo.svg`). The order API responses return
such a URL with the new folder in its place. The stored order is not changed.

### Release order

Publish the new-slug catalog first, then release core 1.0.4. If core comes
first, the catalog has no new slugs yet, so the Payments settings offer no move
until the new catalog is published. Stores on core 1.0.3 or older show no update
for old gateways. Their gateways keep working, and a new install gets the new
slug.

---

## 11. Where this differs from WordPress.org plugins

- **Own bucket.** Gateways are not on WordPress.org. The catalog is a plain
  JSON object that you host.
- **No server code.** Nothing filters or builds the list at request time. A
  build writes it. A gateway that you do not publish is not listed.
- **No signatures.** Integrity is a SHA-256 hash from the catalog, not a
  signed package.
- **Update checks follow the WordPress schedule.** The Plugins page shows a
  new version only after the next WordPress update check (about every 12
  hours, or "Check again" on Dashboard → Updates). The Payments dialog uses
  the catalog cache (up to 15 minutes).
- **One version per catalog.** The store always offers the catalog version.
  It cannot pin a version, and it cannot downgrade. There is no rollback
  screen; a rollback is a catalog upload (section 5).
- **No `Update URI` header yet.** The gateways do not declare `Update URI`, so
  WordPress still sends them in its WordPress.org update request. The store
  removes any WordPress.org entry for a catalog plugin, so the result is the
  same.
- **Old zips stay.** The build and the publish script never delete objects.
  There is no cleanup of old versions.
- **Inactive gateways.** A gateway plugin that is installed but not active
  shows its update on the Plugins page, but not in the Payments dialog.
- **No admin-supplied URLs.** Only catalog entries can be installed or
  updated.
- **No "Coming Soon".** A gateway that is not built and uploaded is not
  listed. PayPal is built into the store, so it is not in the catalog. The
  installable list adds it (section 7).
- **Base URL is code.** There is no settings screen for the bucket address.
