# build-environment-targets Specification

## Purpose

Defines how the build and publish commands choose between the committed
production values and the local development values, so a production build
never takes local URLs from a developer's `.env`.

## Requirements

### Requirement: Production values are committed and hold no secrets

The repository SHALL contain a committed `.env.production` file with the public
production values: `S3_ENDPOINT` (empty, which means AWS S3), `S3_BUCKET`,
`S3_PREFIX`, `AWS_DEFAULT_REGION`, `PAYMENT_BASE_URL` and
`PAYMENT_ICON_BASE_URL`. `PAYMENT_BASE_URL` SHALL be the production S3 bucket
URL that the plugin reads the gateway catalog from. The file SHALL NOT contain
credentials.

#### Scenario: Production base URL

- **WHEN** a maintainer reads `.env.production`
- **THEN** `PAYMENT_BASE_URL` is
  `https://kirki-ecommerce.s3.us-east-1.amazonaws.com/gateways`

#### Scenario: No credentials in the file

- **WHEN** a maintainer reads `.env.production`
- **THEN** it has no `AWS_ACCESS_KEY_ID` and no `AWS_SECRET_ACCESS_KEY`

#### Scenario: Credentials added to the file

- **WHEN** `.env.production` sets `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`
  or `AWS_SESSION_TOKEN`, and a command runs without `--dev`
- **THEN** the command stops with an error that names the file, before it
  builds or uploads anything

### Requirement: Commands target production unless --dev is given

The package, gateway build and gateway publish commands SHALL read their
values from `.env.production` when they run without `--dev`, and SHALL NOT read
`.env` in that mode. With `--dev`, they SHALL read `.env`. In both modes, a value
set in the shell SHALL win over the file value.

#### Scenario: Production build ignores the local .env

- **WHEN** `.env` sets `PAYMENT_BASE_URL=http://host.docker.internal:9000/kirki-payments`
  and a command runs without `--dev`
- **THEN** the command uses the `PAYMENT_BASE_URL` from `.env.production`

#### Scenario: Development build reads the local .env

- **WHEN** `.env` sets `PAYMENT_BASE_URL=http://host.docker.internal:9000/kirki-payments`
  and a command runs with `--dev`
- **THEN** the command uses `http://host.docker.internal:9000/kirki-payments`

#### Scenario: Shell value wins

- **WHEN** the shell sets `PAYMENT_BASE_URL` and a command runs with or without `--dev`
- **THEN** the command uses the shell value

#### Scenario: Selected file is missing

- **WHEN** the selected env file does not exist, or it does not set
  `PAYMENT_BASE_URL` and the shell does not set it either
- **THEN** the command stops with an error that names the file, before it
  builds or uploads anything
