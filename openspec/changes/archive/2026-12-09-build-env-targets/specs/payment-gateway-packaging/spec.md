## ADDED Requirements

### Requirement: Gateway build and publish target production by default

The gateway build command and the gateway publish command SHALL accept
`--dev`. Without it, they SHALL use the production values (see
`build-environment-targets`), so the catalog lists production URLs and the
publish uploads to the production bucket. With `--dev`, they SHALL use the
local `.env` values. The publish command SHALL pass `--dev` on to the build it
runs. The publish command SHALL print the target bucket and endpoint before it
uploads.

#### Scenario: Production build

- **WHEN** a maintainer runs `npm run build:payments -- --full`
- **THEN** every `icon_url` and `download_url` in `gateways/payments` starts
  with the `PAYMENT_ICON_BASE_URL` or `PAYMENT_BASE_URL` from `.env.production`

#### Scenario: Production publish

- **WHEN** a maintainer runs `npm run publish:payments -- --full` with AWS
  credentials in the shell or the AWS CLI profile
- **THEN** the command uploads to the production bucket and prefix from
  `.env.production`

#### Scenario: Development publish

- **WHEN** a maintainer runs `npm run publish:payments -- --dev --full` with the
  local S3 values in `.env`
- **THEN** the command uploads to the local S3, and the catalog lists the local URLs

#### Scenario: Local catalog switch

- **WHEN** a maintainer runs `npm run payments:local`
- **THEN** the gateways are published to the local S3 and the Docker store
  reads the local catalog, as before
