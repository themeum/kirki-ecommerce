## Context

See proposal.md. `HEAD~1` of commit `a6311911` equals `origin/main`, so it is the source for each full restore.

## Goals / Non-Goals

**Goals:** one webhook method, `webhook()`, with the released behaviour.

**Non-Goals:** no change to `has_webhook()`, the edit dialog, the REST response, or the `validate_fields()` and `payment_fields()` deprecations. No core version change.

## Decisions

- **Restore files, do not revert the commit.** `git revert` would also remove `has_webhook()`. Files that changed only for `handle_webhook()` come from `HEAD~1`; mixed files are edited by hand.
- **Version bump for 5 gateways only.** The other 16 have no change from the released code, so an update would give stores nothing.
- **Keep the corrected Afterpay and Clearpay tests.** Their `webhook()` returns `false`; the old tests expected `true` and were wrong.

## Risks / Trade-offs

- All requirements of `payment-webhook-handler` are removed, so the main spec is deleted during apply. Archive this change with `--skip-specs`.
