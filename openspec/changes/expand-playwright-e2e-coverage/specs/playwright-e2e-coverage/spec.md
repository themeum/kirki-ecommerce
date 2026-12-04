## Purpose

Provides V8 JavaScript code coverage reporting for Kirki eCommerce Playwright E2E runs across merchant dashboard and storefront TypeScript sources, together with a requirement-driven SQA testing discipline and strict known-bug regression tracking.

## ADDED Requirements

### Requirement: Opt-in local and CI V8 JavaScript coverage collection
The E2E harness SHALL collect Chromium V8 JavaScript execution coverage across merchant dashboard and storefront pages when `E2E_COVERAGE=1` is enabled and generate a human-readable HTML coverage report mapped back to original TypeScript sources under `resources/app/` and `resources/site/ts/`.

#### Scenario: Running E2E suite locally with coverage enabled
- **WHEN** a developer runs `npm run test:e2e:coverage` (setting `E2E_COVERAGE=1`)
- **THEN** the runner collects V8 JS coverage for every executed browser page across merchant and storefront specs
- **AND** outputs an HTML coverage report and summary under a gitignored directory inside `tests/e2e/` mapped to original `resources/app/` and `resources/site/ts/` source files

#### Scenario: Normal local E2E runs skip coverage overhead
- **WHEN** a developer runs `npm run test:e2e`, `npm run test:e2e:merchant`, or `npm run test:e2e:storefront` without `E2E_COVERAGE=1`
- **THEN** V8 coverage collection does not run and normal local execution speed is preserved

#### Scenario: Storefront sourcemaps stay out of production builds
- **WHEN** `E2E_COVERAGE=1` builds `resources/site/` with sourcemaps for coverage source mapping
- **THEN** generated `.map` files are removed after the coverage run finishes and normal `npm run build --prefix resources/site` and `bin/make-package.sh` builds do not emit or package sourcemaps

### Requirement: SQA requirement-first testing standard
Every E2E spec SHALL assert expected product behavior and user-facing requirements rather than adapting assertions to work around buggy application code.

#### Scenario: Newly discovered application bug is never masked by workarounds
- **WHEN** an E2E spec exercising expected feature behavior fails due to a confirmed defect in Kirki eCommerce
- **THEN** the test keeps its strict requirement-based assertions without adding application-bug workarounds
- **AND** the failing test case is documented with reproduction details and annotated with Playwright `test.fail(true, '<bug summary>')` until the underlying defect is fixed in a separate change

### Requirement: Dedicated known-bug regression tracking
The E2E suite SHALL include a dedicated `known-bugs` spec verifying confirmed unfixed Kirki eCommerce defects using Playwright `test.fail()` so each bug is continuously re-tested and automatically flagged when fixed.

#### Scenario: Confirmed pre-existing defects reproduce under strict assertions
- **WHEN** the `known-bugs` spec runs against the current codebase
- **THEN** it executes strict user-facing assertions for the product delete-redirect 404 (`resources/app/features/products/services/product.ts`), the unassociated coupon code label (`resources/app/features/coupons/components/fields/coupon-code-field.tsx`), and the rapid checkout shipping country/state `PUT /cart` race (`resources/site/ts/components/checkout.ts`)
- **AND** each case is annotated with Playwright `test.fail()` so CI remains green while the defects persist and immediately flags an unexpected pass when a defect is fixed
