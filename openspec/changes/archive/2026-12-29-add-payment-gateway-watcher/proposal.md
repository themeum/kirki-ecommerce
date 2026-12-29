## Why

An installed payment gateway in the Docker dev store is a copy from the catalog zip. A change in `payments/kirki-ecommerce-<slug>/` has no effect until the developer publishes every gateway again and reinstalls it. Breakpoints in `payments/` also do not work, because PHP runs the installed copy and the debugger has no path mapping for it.

## What Changes

- Add `npm run watch:payments`. While it runs, it copies each source change in `payments/kirki-ecommerce-*` to the matching gateway plugin that is installed in the Docker store.
- The copy goes one way only, from the source to the installed plugin. The command never writes to `payments/`.
- The command does not install or activate a gateway, and it does not change the `vendor/` folder of an installed gateway.
- Add an Xdebug path mapping, so that a breakpoint in `payments/` stops in the installed copy.
- Document the watch and debug workflow in `docs/payment-gateways.md`.

## Capabilities

### New Capabilities

None. This is developer tooling. No product behaviour changes, so the change sets `skip_specs: true`.

### Modified Capabilities

None.

## Impact

- New files: `bin/watch-payments`, `bin/test/watch-payments.test.js`.
- Changed files: `package.json` (one script), `docs/payment-gateways.md`.
- Local file, not in git: `.vscode/launch.json` (one path mapping line).
- No new dependency. No change to the Docker images or to `docker-compose.yml`.
- No released public surface changes. `bin/` is not part of the release package.
