## ADDED Requirements

### Requirement: Package carries the catalog URL of the selected environment

The package command SHALL accept `--dev`. In both modes it SHALL write the
`PAYMENT_BASE_URL` of the selected environment (see `build-environment-targets`)
as the default value of `KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL` in the staged
`kirki-ecommerce.php`. A definition in `wp-config.php` SHALL still win over that
default. With `--dev`, the zip SHALL be named
`build/kirki-ecommerce-<version>-dev.zip`. Both modes SHALL ship in production
mode. The command SHALL NOT change the catalog URL in the source
`kirki-ecommerce.php`. `--dev` SHALL work together with `--version` and
`--keep-source`.

#### Scenario: Production package

- **WHEN** a maintainer runs `npm run make:package`
- **THEN** the staged `kirki-ecommerce.php` reads the catalog from the
  `PAYMENT_BASE_URL` in `.env.production`, and the zip is
  `build/kirki-ecommerce-<version>.zip`

#### Scenario: Development package

- **WHEN** `.env` sets `PAYMENT_BASE_URL=http://host.docker.internal:9000/kirki-payments`
  and a maintainer runs `npm run make:package -- --dev`
- **THEN** the staged `kirki-ecommerce.php` reads the catalog from
  `http://host.docker.internal:9000/kirki-payments`, its mode is production, and
  the zip is `build/kirki-ecommerce-<version>-dev.zip`

#### Scenario: wp-config.php override

- **WHEN** a site that runs either package defines
  `KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL` in `wp-config.php`
- **THEN** the plugin reads the catalog from the `wp-config.php` value

#### Scenario: Source file is left untouched

- **WHEN** the package is built with or without `--dev`
- **THEN** the catalog URL in the working-tree `kirki-ecommerce.php` does not change

#### Scenario: Catalog URL cannot be written

- **WHEN** the command cannot find the catalog URL default in the staged entry file
- **THEN** it stops with an error, and no zip is created
