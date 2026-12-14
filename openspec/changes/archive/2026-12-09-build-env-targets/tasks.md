## 1. Environment files and loader

- [x] 1.1 Add `.env.production` with `S3_ENDPOINT=`, `S3_BUCKET=kirki-ecommerce`, `S3_PREFIX=gateways`, `AWS_DEFAULT_REGION=us-east-1`, `PAYMENT_BASE_URL` and `PAYMENT_ICON_BASE_URL` set to `https://kirki-ecommerce.s3.us-east-1.amazonaws.com/gateways`. No credentials. Confirm `git check-ignore .env.production` prints nothing.
- [x] 1.2 Change `bin/lib/load-env.js` to `loadEnv({ dev })`: `dev` loads `.env`, else `.env.production` only. Stop with an error that names the file when it is missing or `PAYMENT_BASE_URL` is not set in the shell or the file (design Decision 1 and 2). — *Correction: `bin/publish-presets.js` also calls `loadEnv()` and presets are out of scope, so `loadEnv()` stays as it was and the new behaviour is a second export, `loadTargetEnv(dev, root)`.*
- [x] 1.3 Add `bin/test/load-env.test.js`: production ignores `.env`, dev reads `.env`, shell value wins, missing file and missing `PAYMENT_BASE_URL` throw. Make `loadTargetEnv` take the root folder as an optional argument so the test uses temp files.
- [x] 1.4 Verify: `npm run test:payments` passes, then `npm run typecheck && npm test` in `resources/app/`.

## 2. Gateway build and publish

- [x] 2.1 `bin/build-payment-zips.js`: read `--dev` from `process.argv` and call `loadTargetEnv(dev)`.
- [x] 2.2 `bin/publish-payment-gateways.js`: read `--dev`, call `loadTargetEnv(dev)`, pass `--dev` on to the build, and print the endpoint (or "AWS S3"), bucket and prefix before the first upload.
- [x] 2.3 `bin/payments-catalog`: pass `--dev` in the `local` branch (`npm run publish:payments -- --dev --full`).
- [x] 2.4 Verify: `npm run build:payments -- --full` writes production URLs into `gateways/payments`; `npm run build:payments -- --dev --full` writes the `.env` URLs. Run `npm run test:payments`, then `npm run typecheck && npm test` in `resources/app/`.

## 3. Plugin package

- [x] 3.1 `bin/make-package.sh`: accept `--dev` (update `usage`). Read `PAYMENT_BASE_URL` from the shell, else from `.env` (dev) or `.env.production`. Stop before the build when the file or the value is missing, or the value fails `^https?://[A-Za-z0-9._:/-]+$`.
- [x] 3.2 Write the URL into the staged `KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL` default, keep the `defined(...) ||` guard, and stop when `grep` does not find the new value in the staged file.
- [x] 3.3 With `--dev`, name the zip `kirki-ecommerce-<version>-dev.zip`.
- [x] 3.4 Verify: `npm run make:package` → staged file has the production URL and `KIRKI_ECOMMERCE_MODE` is `production`; `npm run make:package -- --dev` → staged file has the `.env` URL, mode `production`, `-dev` zip name; `git diff kirki-ecommerce.php` is empty after both. Run `composer install` after, then `npm run typecheck && npm test` in `resources/app/`. — *Done. Note: each run empties `build/`, so a `--dev` run deletes an earlier production zip (behaviour from before this change).*

## 4. Docs

- [x] 4.1 `docs/release-package.md`: add `--dev` to the quick start and the flags; add a "Where this differs" line that a dev zip works only in the Docker stack.
- [x] 4.2 `docs/payment-gateways.md`: sections 1, 2 and 4 say that commands target production by default, that `--dev` reads `.env`, that credentials come from the shell or the AWS CLI profile, and that `.env.production` holds the public values.
- [x] 4.3 `.env.example`: say that the payment block is for `--dev` only and that production values live in `.env.production`.
- [x] 4.4 Verify: `npm run typecheck && npm test` in `resources/app/`.
