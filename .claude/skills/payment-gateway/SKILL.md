---
name: payment-gateway
description: Add a new online payment gateway add-on to Kirki eCommerce (payments/kirki-ecommerce-<slug>/), or change an existing one, following the bKash/SSLCommerz standard. Holds the full architecture, payment lifecycle, gateway research questions and Definition of Done, so no session needs to re-scan the gateways. Use whenever the user asks to add, integrate, support, build, or plan a payment gateway / payment method / PSP (Stripe, Adyen, Paytm, Alipay, Flutterwave, Mercado Pago, any provider), asks how payments work in this plugin, or works inside payments/kirki-ecommerce-*.
---

# Payment gateway

Kirki eCommerce takes online payments through **gateway add-ons**: one small
WordPress plugin per gateway in `payments/kirki-ecommerce-<slug>/`. Each add-on extends the
core `PaymentProvider` class and registers itself through a filter. The store
installs add-ons from a remote catalog (S3).

Read these files before you write anything. They replace a scan of the
gateways:

| File                                           | Read it for                                                                                            |
| ---------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| [architecture.md](architecture.md)             | Core contract, folder layout, the patterns, which gateway to copy                                      |
| [lifecycle.md](lifecycle.md)                   | Pay, confirm, settle, fail, refund, webhook first (check jobs only without a webhook): the exact rules |
| [research.md](research.md)                     | What to find out from the gateway's docs before you design                                             |
| [definition-of-done.md](definition-of-done.md) | Definition of Done: code, tests, docs, packaging                                                       |

## The reference gateways

Copy **only** `payments/kirki-ecommerce-sslcommerz/`, `payments/kirki-ecommerce-bkash/`,
`payments/kirki-ecommerce-amazon-pay/` and `payments/kirki-ecommerce-mercado-pago/`, and their
tests in `tests/Unit/Payment/`. They follow every rule in `lifecycle.md`. Amazon Pay is the model for signed API
requests (RSA-PSS without a library), a checkout that the gateway's script
starts, AWS SNS notifications, and a PEM key in a settings field. Mercado Pago
is the model for a Bearer-token JSON API, an HMAC-signed webhook that is only a
hint, a payment search by our reference, an account-bound currency, and a
hosted page where the shopper can retry.
`payments/kirki-ecommerce-braintree/` is the model for pattern D+ (payment fields and
wallets in the page, a server charge of a nonce), a GraphQL API, several
methods in one dialog, delayed settlement and form-posted XML webhooks. Its
sandbox checks are still open, so check `design.md` "Corrections during
implementation" of its change before you copy a detail.
The other 14 add-ons are older and break some rules (see "Known gaps" in
`architecture.md`). Read them only to see a pattern (signed form, JS widget,
SDK), never to copy their settlement or refund code.

## Workflow

1. **Inputs from the user.** Ask only for what you cannot find yourself:
   - the gateway name, and a link to its API docs (or find the docs yourself);
   - `assets/logo.svg`. If the user does not give it, leave the task open and
     say so. Never draw or copy a substitute;
   - sandbox credentials, for the manual checks only. Never put real
     credentials in a file.
2. **Research.** Read the gateway's docs and answer every question in
   `research.md`. Write the answers down. Where the docs say nothing, say so
   and mark it as an open question for the sandbox check.
3. **Choose the pattern** (A–D in `architecture.md`) and the confirmation
   method. Choose the closest reference gateway.
   **If the gateway has a webhook, ask the user if they want webhook only**
   (use the question tool, and give your recommendation first):
   - **Yes, webhook only:** the webhook handles the payment and the refund.
     Add no payment check job and no refund check job.
   - **No:** use scheduled checks (`lifecycle.md` section 7).
     A gateway with no webhook uses scheduled checks, and needs no question.
     Show the user what the docs say about events and delivery, with the link.
     Record the answer in `design.md` and plan the tasks to match. Never choose
     this for the user.
4. **Plan with OpenSpec.** This project plans every change with OpenSpec. Run
   the `opsx:propose` workflow for a change named
   `add-<slug>-payment-gateway`. Model the artifacts on
   `openspec/changes/archive/2026-11-09-add-sslcommerz-payment-gateway/`:
   - `proposal.md`: what and why, non-goals;
   - `design.md`: gateway facts, then numbered decisions (client, hosts,
     return and webhook routing, order lookup, confirmation, settlement,
     failure, webhook or check job (with the reason), refund, payload builder);
   - `specs/<slug>-payment-gateway/spec.md`: requirements with scenarios,
     like `openspec/specs/sslcommerz-payment-gateway/spec.md`;
   - `tasks.md`: the groups in `definition-of-done.md`. Every group ends with a
     verification task.
5. **Stop.** Ask the user to run `/opsx:apply` themselves. Do not implement
   from the proposal step.
6. **When you implement** (during `/opsx:apply`), follow `lifecycle.md` and
   tick `definition-of-done.md`.

## Sub-agents

A gateway is a lot of work, and much of it can run in parallel. Use sub-agents
when the user allows it, and keep the parts that must agree with each other in
one hand:

- **Research** (one agent, a fast model such as Sonnet, in the background): give
  it the questions of `research.md` and the official doc URLs. Require a link
  for every fact and "docs silent" where the docs say nothing. Ask for a short
  report, not page dumps. While it runs, read the reference gateway yourself.
- **Design and core code** stay with you: constants, client, builder, provider,
  and the OpenSpec artifacts. These parts must agree, and a hand-off loses
  detail.
- **Browser script** (one agent, the strongest model): hand it the exact config
  contract (the PHP class that builds it), the downloaded vendor script files to
  verify every API name, and the hard rules (ES2017 at most with `const`/`let`
  and arrow functions and no `var`, `textContent`, no form in the markup). It must report what it could not verify; those become sandbox checks.
- **Tests** (one agent per test file, Sonnet for small pure classes such as a
  client or verifier, the strongest model for the provider suite): name the
  harness to copy (`AmazonpayTest::make_provider()`), the cases from `tasks.md`,
  and the files the agent may not touch. Allow a minimal production fix only
  with a reason in the report; never a weaker test.
- **Docs, API collection files, skill updates, integration cases**: do them
  yourself while the agents run.
- Give each agent its own files. Two agents never edit the same file. Read every
  report, re-run the tests yourself, and record any design change in
  `design.md` "Corrections during implementation".

## Hard rules

- Webhook first. If the gateway has a webhook for a state (paid, failed or
  expired, refund done), rely on it and add no check job. Add a job only when
  there is no webhook for that state (`lifecycle.md` section 7). Read the
  webhook events and the retry rule from the official docs before you decide.
- No core change in a gateway change. If the gateway needs one (a new field
  type, a hook, authorize-then-capture, a new order state), stop and ask. Core
  is released code, and CLAUDE.md §4 applies to it.
- PHP 7.4 syntax only. No `match`, nullsafe `?->`, constructor promotion, union
  types, enums or `readonly`. Typed properties are allowed.
- Use the framework: `Http`, `Cache`, `Log`, `DB`, `Sanitizer`, `Validator`,
  `Superglobals`, queue jobs. No `wp_remote_*`, no transients, no `$_POST`.
- Gateway plugins call `add_action`/`add_filter` natively. They act as third
  parties, so the core `FilterHook` rule does not apply to them
  (`.claude/rules/php-standards.md`). Do not use `FilterHook::` or
  `ActionHook::`. They first shipped in Kirki eCommerce 1.0.3. Stores on
  1.0.0–1.0.2 can install a gateway from the same catalog, and they would get
  a "Class not found" fatal error. Also, the top-level `plugins_loaded` hook
  runs before `kirki-ecommerce/` loads. Change this only after the gateways
  require Kirki eCommerce 1.0.3 or later.
- User-facing text says "Kirki eCommerce", never "Kirki" alone, for the core
  plugin. The add-on's own name ("Kirki Paytm") is fine.
- No Yoda conditions.
- Add-on browser scripts (`assets/*.js`) are not built, so they ship as
  written. Write them in ES2017 at most: `const`/`let` (never `var`), arrow
  functions, no optional chaining or `??`. This is safe because the storefront
  bundle (`resources/site`, Vite 6, no `build.target`) already compiles to ES2020
  and needs a modern browser anyway. Keep the one IIFE with `'use strict'`.
- Send your own `User-Agent` (`Kirki <Name>/<version>`) on every gateway API
  request. Braintree answers the default WordPress User-Agent with a
  `SERVICE_AVAILABILITY` "Request timed out" error, while the same request works
  from `curl`. If a request works in `curl` and times out in the container, test
  the User-Agent first, and record the cause in `design.md` before you build a
  workaround such as another API or an SDK.
- Never log or show a secret, a full request URL with credentials, or a card
  or wallet number.

## Keep this skill current

This skill grows with each gateway. When you learn something that a later
gateway needs, update these files in the same change:

- a new pattern, API style or trap: add it to `architecture.md` or `research.md`;
- a better rule for settlement or refunds: change `lifecycle.md`, and say in
  your reply which older gateways do not follow it yet;
- a step that you missed: add it to `definition-of-done.md`;
- a core gap that is fixed: remove it from "Known gaps", and remove its
  workaround.

Tell the user which skill files you changed and why.
