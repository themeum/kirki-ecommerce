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

| File | Read it for |
|---|---|
| [architecture.md](architecture.md) | Core contract, folder layout, the patterns, which gateway to copy |
| [lifecycle.md](lifecycle.md) | Pay, confirm, settle, fail, refund, check jobs: the exact rules |
| [research.md](research.md) | What to find out from the gateway's docs before you design |
| [definition-of-done.md](definition-of-done.md) | Definition of Done: code, tests, docs, packaging |

## The reference gateways

Copy **only** `payments/kirki-ecommerce-sslcommerz/`, `payments/kirki-ecommerce-bkash/` and
`payments/kirki-ecommerce-amazon-pay/`, and their tests in `tests/Unit/Payment/`. They
follow every rule in `lifecycle.md`. Amazon Pay is the model for signed API
requests (RSA-PSS without a library), a checkout that the gateway's script
starts, AWS SNS notifications, and a PEM key in a settings field.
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
   **Ask the user how a lost return or webhook is recovered** (use the
   question tool, and give your recommendation first):
   - **Webhook only** (no payment check job). Offer it as the recommendation
     only when the docs guarantee all of these: a payment event for every way
     a payment can end (paid, failed, expired), a retry policy for failed
     deliveries, and a way to verify the event or to read the payment by ID.
   - **Webhook + one delayed check** (one job, about 1 hour). The
     recommendation when the docs guarantee some events but not all, or give no
     retry policy.
   - **Scheduled checks** (5 jobs, `lifecycle.md` section 7). The
     recommendation when there is no webhook, or the docs say that delivery is
     not guaranteed and the browser return is the only other signal.
   Show the user what the docs say about delivery, with the link. Record the
   answer in `design.md` and plan the check-job tasks to match. A gateway with
   no webhook cannot use "webhook only". Never choose this for the user.
4. **Plan with OpenSpec.** This project plans every change with OpenSpec. Run
   the `opsx:propose` workflow for a change named
   `add-<slug>-payment-gateway`. Model the artifacts on
   `openspec/changes/archive/2026-11-09-add-sslcommerz-payment-gateway/`:
   - `proposal.md`: what and why, non-goals;
   - `design.md`: gateway facts, then numbered decisions (client, hosts,
     return and webhook routing, order lookup, confirmation, settlement,
     failure, check job, refund, payload builder);
   - `specs/<slug>-payment-gateway/spec.md`: requirements with scenarios,
     like `openspec/specs/sslcommerz-payment-gateway/spec.md`;
   - `tasks.md`: the groups in `definition-of-done.md`. Every group ends with a
     verification task.
5. **Stop.** Ask the user to run `/opsx:apply` themselves. Do not implement
   from the proposal step.
6. **When you implement** (during `/opsx:apply`), follow `lifecycle.md` and
   tick `definition-of-done.md`.

## Hard rules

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
