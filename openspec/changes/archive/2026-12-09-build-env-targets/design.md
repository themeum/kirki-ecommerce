## Context

See proposal.md for the motivation.

- `bin/lib/load-env.js` loads the repo `.env` into `process.env` with
  `process.loadEnvFile()`. A shell value wins, because `loadEnvFile()` does not
  replace a variable that is already set (checked on Node 24). An empty value
  (`S3_ENDPOINT=`) is loaded as an empty string.
- `build-payment-zips.js` and `publish-payment-gateways.js` call `loadEnv()`.
  `readBaseUrls()` falls back to local S3 URLs when `PAYMENT_BASE_URL` is not set.
  The publish script targets the local S3 when `S3_ENDPOINT` is not set.
- `bin/make-package.sh` does not read any env file. The staged
  `kirki-ecommerce.php` keeps the production catalog URL default from the source
  (`defined(...) || define('KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL', '...')`).
- `bin/payments-catalog local` already sets every local value in the shell, then
  runs `npm run publish:payments -- --full`.
- `.gitignore` ignores `.env` by exact name, so `.env.production` can be committed.
- `KIRKI_ECOMMERCE_MODE = development` loads the admin app from the Vite dev
  server (`EnqueueAdminScripts`). A zip in that mode does not work on another site.

## Goals / Non-Goals

**Goals:**

- One flag, `--dev`, selects the local values in all three commands.
- A production run never reads a value from the developer's `.env`.

**Non-Goals:**

- Preset data URLs (`KIRKI_ECOMMERCE_PRESETS_URL`, `publish:presets`). There is
  no local presets S3, so both modes keep the production presets URL.
- A dev zip in development mode (user decision: production mode in both).
- A staging bucket. `--dev` means the local Docker S3 (user decision).

## Decisions

### 1. Production reads `.env.production` only

Without `--dev`, `loadEnv()` loads `.env.production` and does not load `.env`.
AWS credentials then come from the shell or the AWS CLI credential chain
(`~/.aws/credentials`, `AWS_PROFILE`).

Alternative: load `.env.production` first, then `.env` to fill the credentials.
Rejected: `.env` holds `minioadmin` and the local `S3_PORT`, so a missing
production value would silently take a local one.

### 2. One loader, mode passed by the caller

`loadEnv({ dev })` picks the file. Each script reads `--dev` from its own
`process.argv` and passes it. The loader stops with an error that names the
file when the file is missing or `PAYMENT_BASE_URL` is set neither in the shell
nor in the file. The publish script passes `--dev` on to the build it runs.

### 3. make-package.sh writes the catalog URL in both modes

The script reads `PAYMENT_BASE_URL` from the shell, else from the selected file
(a small `env_get`, like the one in `bin/payments-catalog`). It checks the value
against `^https?://[A-Za-z0-9._:/-]+$` before it uses it in `sed`, writes it into
the staged `define('KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL', '...')`, and checks
with `grep` that the staged file now holds it (same pattern as `set_version`).
The `defined(...) ||` guard stays, so `wp-config.php` still wins.

Alternative: change the URL only with `--dev`. Rejected: then `.env.production`
would not control the production zip, and the two production values could drift.
One code path for both modes is also simpler.

### 4. `-dev` zip name

`--dev` appends `-dev` to the zip name, so a dev zip is not uploaded to
WordPress.org by mistake. The staged folder stays `build/kirki-ecommerce/`, so
the plugin slug does not change.

### 5. Publish prints its target

Before the first upload, the publish script prints the endpoint (or "AWS S3"),
bucket and prefix. This is the only guard against the new production default;
see Risks.

## Risks / Trade-offs

- [`npm run publish:payments` without flags now targets production] →
  Production has no credentials in any repo file, so a run without real AWS
  credentials fails at the first upload. The script prints the target first.
  The docs and `.env.example` say it.
- [A dev zip with `host.docker.internal` works only in the Docker stack] →
  Documented. A test site elsewhere can set the URL in `wp-config.php`.
- [A shell `export S3_ENDPOINT=...` wins in production too] → By design (the
  same rule as now). The printed target shows it.
- [The source default in `kirki-ecommerce.php` and `.env.production` can drift]
  → The production zip takes `.env.production`, so the zip stays right. The
  source default matters only for a checkout without `wp-config.php` override.

## Migration Plan

No store migration. Maintainers:

1. `bin/payments-catalog local` passes `--dev`; no action.
2. Use `npm run publish:payments -- --full` (no `--dev`) for the 1.0.4
   new-slug catalog publish, with production AWS credentials in the shell.

Rollback: revert the commit. The old commands read `.env` again.
