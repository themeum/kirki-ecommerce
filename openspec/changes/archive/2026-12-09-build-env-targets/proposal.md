## Why

The build commands read their targets from the local `.env`, which holds local
Docker S3 values (`host.docker.internal`). A production gateway build or publish
can thus take local URLs by mistake, and there is no way to make a plugin zip
that reads the local catalog. The 1.0.4 release needs a full production publish
of the new-slug catalog, so the production values must be fixed and
committed, not typed by hand each time.

## What Changes

- Add a committed `.env.production` file with the public production values:
  `S3_ENDPOINT=` (AWS), `S3_BUCKET`, `S3_PREFIX`, `AWS_DEFAULT_REGION`,
  `PAYMENT_BASE_URL` and `PAYMENT_ICON_BASE_URL` (the production S3 bucket
  URL). It holds no secrets.
- `npm run build:payments` and `npm run publish:payments`: without `--dev`, they
  read `.env.production` and do not read `.env`. With `--dev`, they read `.env`,
  as now. A value set in the shell wins in both modes.
  **BREAKING (tooling only)**: `npm run publish:payments` without flags now
  targets the production bucket. Before, it targeted the local S3.
- `npm run make:package`: takes `--dev`. Both modes write the catalog URL
  (`PAYMENT_BASE_URL` from the selected env file) into the staged
  `kirki-ecommerce.php`. Without `--dev`, it comes from `.env.production`. With
  `--dev`, it comes from `.env`, and the zip is named
  `kirki-ecommerce-<version>-dev.zip`. Both packages stay in production mode.
- `bin/payments-catalog local` passes `--dev`.
- Update `docs/release-package.md`, `docs/payment-gateways.md` and
  `.env.example`.

## Capabilities

### New Capabilities

- `build-environment-targets`: how the build and publish commands choose
  between the production values and the local development values.

### Modified Capabilities

- `plugin-packaging`: the package command takes `--dev` and writes the catalog
  URL from the selected environment into the packaged entry file.
- `payment-gateway-packaging`: the gateway build and publish commands target
  production by default and the local values only with `--dev`.

## Impact

- Code: `bin/make-package.sh`, `bin/lib/load-env.js`, `bin/build-payment-zips.js`,
  `bin/publish-payment-gateways.js`, `bin/payments-catalog`, new `.env.production`,
  `bin/test/` (env loader test).
- CI: `.github/workflows/deploy.yml` runs `make-package.sh` without `--dev`, so it
  reads the committed `.env.production`. No workflow change.
- Runtime plugin code: no change. `KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL` keeps its
  name, its `wp-config.php` override and its production default in the source
  file.
- Released public surfaces: none. The commands are repository tooling and do
  not ship in the zip.
