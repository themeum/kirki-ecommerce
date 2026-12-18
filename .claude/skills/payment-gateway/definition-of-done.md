# Definition of Done

Use these groups as the task groups in `tasks.md`. The model is
`openspec/changes/archive/2026-11-09-add-sslcommerz-payment-gateway/tasks.md`.
Each group ends with its verification task:

```
bash kirki-ecommerce-test unit --filter=<Name>Test
cd resources/app && npm run typecheck && npm test
```

The test runner uses Docker on PHP 7.4.

Test environment traps:

- The Unit suite loads only the WordPress function stubs in
  `tests/Support/StubsWordPressFunctions.php`. A new WordPress function in the
  gateway needs a stub there (`if (!function_exists(...))`), or use a PHP
  native function. `new <Name>()` does not run in Unit tests (`icon_url()`
  needs `wp_normalize_path`); build the provider as in `AmazonpayTest::make_provider()`
  and test the real constructor in `tests/Integration/ConcurrencySafetyTest.php`.
  `Sanitizer::BOOL` needs `rest_sanitize_boolean`, which the Unit suite lacks.
- The Integration suite needs `bash kirki-ecommerce-test install` once, and the
  `kirki_ecommerce_test` database, which the installer does not create:
  `docker compose exec -T mariadb mariadb -uroot -proot -e "CREATE DATABASE IF NOT EXISTS kirki_ecommerce_test; GRANT ALL PRIVILEGES ON kirki_ecommerce_test.* TO 'wordpress'@'%';"`.
- A new worktree has no `node_modules`: run `npm ci` in `resources/app/` before
  `npm run typecheck`.

## 1. Skeleton

- [ ] `payments/kirki-ecommerce-<slug>/kirki-ecommerce-<slug>.php` with the full header
      (`architecture.md` section 2), next free `Order`, and the registration function
- [ ] `composer.json` with the PSR-4 map (`require` only for an official SDK)
- [ ] `assets/logo.svg` from the user. If it is missing, leave this task open and say so.
      If the user asks you to find it: official sources only (brand page, the gateway's CDN, its
      own WordPress.org plugin, its SDK repositories, its GitHub avatar). The admin shows it at
      20×20, so prefer a square mark to a wide wordmark; crop margins at most, never redraw. Check it
      has no script, event attribute or external reference, and render it at 20×20
- [ ] `CHANGELOG.md` with `## 1.0.0` and `- First release.`
- [ ] `src/<Name>Constant.php`: hosts, paths, statuses, field limits,
      `TIMEOUT_SECONDS`, `DEFAULT_EXCEPTION_CODE = 0`, outcomes, check delays (only with a check job)
- [ ] `src/<Name>.php`: id, admin fields, `sanitize_settings`, `validate_settings`,
      `supported_currencies`, `get_client()` that checks credentials
- [ ] Test: id, online, currencies, missing `sandbox` = sandbox host

- [ ] For a GraphQL API: download the official schema and check every document
      against it before the client tests
- [ ] For gateway scripts: pin the version and keep it in the constants class

## 2. Client

- [ ] `<Name>Client` on `Http`, with timeout; Rejected/Unknown exceptions
- [ ] Test each response class: success, final error, 5xx, timeout, non-JSON
- [ ] Test: no secret and no credentialed URL in any message or log

## 3. Starting a payment

- [ ] `<Name>TransactionBuilder`: amount at currency scale, field fallbacks, cuts
- [ ] `pay()` per `lifecycle.md` section 3
- [ ] Test: payload with and without shipping, JPY-style 0-decimal and
      3-decimal amounts (or the currency block), attempt id format, return
      URLs, missing credentials, disabled gateway, rejected create, logged error

- [ ] For an add-on browser script (`assets/*.js`): `node --check`, ES2017 at most (`const`/`let`, arrow functions, no `var`), no
      `innerHTML` with data, no `<form>` in the PHP markup (test it), one global
      function, strings from the config

## 4. Confirmation and settlement

- [ ] Order lookup from the attempt id, with `hash_equals`
- [ ] Confirm + locked settlement per `lifecycle.md` section 5
- [ ] Test: match, wrong amount, wrong currency, foreign attempt id, repeat,
      second payment on a settled order, cancelled order, refunded order,
      metadata merge, `set_transaction_id` called, risk flag
- [ ] Add a case to `tests/Integration/ConcurrencySafetyTest.php`: two
      confirmations settle one payment once

## 5. Return, webhook, failure

- [ ] `webhook()`, `handle_return()`, signature check, failure path
- [ ] Test: success, fail, cancel, unknown attempt (no HTTP call), forged
      failure on a paid order, unknown result goes to the success page,
      ignored webhook event returns true, bad signature

## 6. Check job (only when the gateway has no webhook for the state)

Skip this group when a webhook covers payments (`lifecycle.md` section 7), and
write "no check job: <reason>" in `design.md`.

- [ ] `<Name>PaymentCheckJob` + `run_payment_check()`
- [ ] Test: settled order makes no call, late success, older attempt, all
      delays, last check, queue error does not stop `pay()`

## 7. Refunds

- [ ] `refund()` per `lifecycle.md` section 8 (or the "not supported" throw)
- [ ] Refund that finishes later: the refund webhook completes it (`confirm_refund()`);
      `<Name>RefundCheckJob` only when the gateway has no refund webhook
- [ ] Test: full, partial, rejected, unknown, missing transaction id,
      same reference on a repeat, refund webhook outcomes (completed, failed, still open,
      unknown result answers 4xx, missing or settled row makes no call)

## 8. Docs, API examples, standards

- [ ] `docs/<slug>.md` in the structure of `docs/sslcommerz.md`: table of
      contents, 1. Quick start, 2. Settings (+ sandbox test data),
      3. Requirements and limits, 4. Payment flow, 5. Refunds,
      6. Troubleshooting, and last "Where this differs from the official
      <Name> plugin" (be honest about every gap)
- [ ] Bruno files: `docs/ecommerce/online-payments/Install/<Name>.yml`,
      `Edit/<Name>.yml`, `Set Enabled/<Name>.yml`, copied from the bKash files,
      placeholder sandbox values only
- [ ] `docs/payments.md` section 6 table: add a row if the gateway declares currencies
- [ ] phpcs: `phpcs-wporg.xml.dist` excludes `payments/*`, so run phpcs with a
      temporary copy of the config without that exclude, inside the php
      container and with the ABSPATH prepend, or phpcs exits silently with no
      output: `php -d auto_prepend_file=bootstrap/abspath.php vendor/bin/phpcs
      --standard=<copy> --report=json payments/kirki-ecommerce-<slug>`. Check that the
      report lists every file. Fix all findings; an `ExceptionNotEscaped`
      finding takes a justified `phpcs:ignore`, not `esc_html__()`. Delete the copy
- [ ] `openspec validate add-<slug>-payment-gateway --strict`
- [ ] Full `bash kirki-ecommerce-test unit`, then `npm run typecheck && npm test`

## 9. Sandbox checks (manual, with the user's sandbox credentials)

- [ ] Success, failure, cancel, and session expiry in a browser
- [ ] One real webhook through a tunnel (`KECOM_WEBHOOK_BASE_URL` in dev mode)
- [ ] Full and partial refund
- [ ] Every "docs silent" question from research: record the answer as a
      "Correction during implementation" note in `design.md`
- [ ] Update this skill with anything new (SKILL.md "Keep this skill current")

### Cheap way to run the sandbox checks (Docker stack of the worktree)

Do not rediscover this each time.

- Call the gateway API with `curl` first, with the same headers as the client.
  Then call it through the add-on in the container. If only the container fails,
  compare headers (the `User-Agent` first).
- `wp` is not in the `php` container. Use the tools container, whose entrypoint
  already runs `wp`: `docker compose --profile tools run --rm -T wpcli <wp args>`.
  For PHP, pass the code as one argument: `... wpcli eval "$(cat file.php)"`.
- Install the add-on without a copy by symlinking the mounted folder, then
  activate it: `docker compose --profile tools run --rm -T --entrypoint sh wpcli -c
  'ln -sfn /var/www/html/wp-content/plugins/kirki-ecommerce/payments/kirki-<slug>
  /var/www/html/wp-content/plugins/kirki-<slug> && wp --allow-root plugin activate
  kirki-<slug>'`. Edits in `payments/` then show at once. **Trap:** `icon_url()` reads
  the real path of the class file, so a symlinked add-on gets an empty icon (the real
  path is inside `kirki-ecommerce/`, which has no `assets/logo.svg`). To see the logo
  in the admin, deactivate, remove the link, `cp -R` the folder into
  `wp-content/plugins/`, and activate. Copy it again after each code change.
  `composer dump-autoload` in the add-on folder first, because `vendor/` is not in git.
- `wp eval` takes code with no `<?php` tag. Run phpcs with `docker compose exec -T -w
  /var/www/html/wp-content/plugins/kirki-ecommerce php php -d
  auto_prepend_file=bootstrap/abspath.php vendor/bin/phpcs ...`: without `-w` the
  container cannot find `vendor/bin/phpcs`. On macOS, `sed -i` needs `sed -i ''`.
- The shared stub `wp_strip_all_tags` in `tests/Support/StubsWordPressFunctions.php`
  mirrors WordPress core (script and style blocks go with their content).
- The dev stack reads `KECOM_WEBHOOK_BASE_URL` from `.env` (default
  `http://localhost:20100`). A gateway that calls the store back needs a public tunnel
  URL there, and the gateway's own domain list may need the tunnel domain.
- Save settings with `wp eval`: `$p = new Provider(); $p->save_settings([...]);
  $p->set_is_enabled(true);`. Call protected methods with `ReflectionMethod`.
  This tests the client, a token and a charge with a sandbox test nonce, with no
  browser and no product.
- For an end-to-end run with the real client, write a temporary integration test
  (extend `ConcurrencySafetyTest`: it has `create_order()`), read the credentials
  from a temporary file next to it, and delete both when you finish. The test
  calls `new <Name>()`, `save_settings()`, `set_is_enabled(true)`, `pay()`, drives
  the simulator with PHP `curl`, and then calls `handle_return()` and `webhook()`
  with `$_GET`/`$_POST` set. `git status` must show neither file.
- Keep credentials in a file in the scratchpad, never in the repo, and delete the
  file when you finish. Ask the user to rotate keys that they pasted in chat.
- Unit tests: `bash kirki-ecommerce-test unit --filter <Name>`. On the host,
  `vendor/bin/phpunit` prints nothing.
- The store has no products or orders by default. A browser checkout needs a
  product first, and the project forbids the browser unless the user allows it
  (CLAUDE.md section 0). When allowed, run one flow and reuse it after each fix.

## Release (only when the user asks)

`npm run build:payments`, check it lists only the new gateway, then
`npm run publish:payments`. See `docs/payment-gateways.md`.
