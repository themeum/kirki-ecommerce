## 1. Playwright Onboarding Project Dependency Chain

- [x] 1.1 Split `tests/e2e/merchant/onboarding.spec.ts` into a `merchant-onboarding` project in `tests/e2e/playwright.config.ts` (`dependencies: ['setup']`), update `merchant-dashboard` to ignore `merchant/onboarding.spec.ts` and depend on `merchant-onboarding`, and make `storefront` depend on `['setup', 'merchant-onboarding']` when `CI` is set (keeping `['setup']` locally)
- [x] 1.2 Update `test:merchant` and `test:headed` in `tests/e2e/package.json` to include `--project=merchant-onboarding` alongside `--project=setup` and `--project=merchant-dashboard`
- [x] 1.3 Verify project ordering locally with `npm run typecheck --prefix tests/e2e`, `npm run test:e2e:merchant`, `npm run test:e2e:storefront`, and `npm run typecheck && npm test` from `resources/app/`

## 2. GitHub Actions E2E CI Job

- [x] 2.1 Add the `e2e-tests` job to `.github/workflows/tests.yml` (non-draft PRs and pushes to `main`/`dev`, `timeout-minutes: 25`, PHP 7.4 + Composer install, Node 20 + `npm ci` in `resources/app`, `resources/site`, and `tests/e2e`)
- [x] 2.2 Configure Playwright Chromium caching (`~/.cache/ms-playwright`) with unconditional `playwright install-deps chromium`, and Docker Buildx GHA layer caching (`COMPOSE_PROJECT_NAME: kirki-e2e`, `kirki-e2e-php:latest`)
- [x] 2.3 Add Docker Compose startup (`mariadb`, `php`, `nginx`), synchronous `wordpress-init`, HTTP readiness wait for `http://localhost:20100/wp-login.php`, `npm run test:e2e` execution, `actions/upload-artifact@v4` uploads (7-day retention for HTML report always, plus `test-results/` and `wordpress-debug.log` on failure), and `if: always()` `docker compose down -v` teardown
- [x] 2.4 Validate `.github/workflows/tests.yml` YAML syntax and run `npm run typecheck --prefix tests/e2e` and `npm run typecheck && npm test` from `resources/app/`

## 3. Documentation & Full Verification

- [x] 3.1 Update `docs/e2e-testing.md` to document the GitHub Actions `e2e-tests` job, caching strategy, uploaded artifacts, and the `setup -> merchant-onboarding -> merchant-dashboard / storefront` project chain
- [x] 3.2 Run full local E2E suite (`npm run test:e2e`) plus `npm run typecheck --prefix tests/e2e`, `npm run typecheck --prefix resources/site`, `npm test --prefix resources/site`, and `npm run typecheck && npm test` from `resources/app/`
