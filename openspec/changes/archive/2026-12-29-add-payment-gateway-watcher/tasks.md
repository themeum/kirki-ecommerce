## 1. Watch command

- [x] 1.1 Write `bin/test/watch-payments.test.js` with temporary folders and a single pass (`--once`). Cover: a changed file is copied; a new file is copied; a deleted file is removed; `vendor/` is not changed; a gateway that is not installed is not created; an installed gateway with no source main file is not changed; a symlinked installed folder is skipped; `payments/` is never changed
- [x] 1.2 Add `bin/watch-payments` with the rules in design.md, Decision 3
- [x] 1.3 Add the `watch:payments` script to `package.json` (`docker compose exec php sh wp-content/plugins/kirki-ecommerce/bin/watch-payments`)
- [x] 1.4 Run `npm run test:payments`. All tests pass
- [x] 1.5 Start the command in the Docker store. Change, add and delete a file in `payments/kirki-ecommerce-omise/`, and make sure that the installed copy follows. Restore the source. Make sure that Ctrl+C stops the process in the container too
- [x] 1.6 Run `npm run typecheck && npm test` in `resources/app/`

## 2. Debug and documentation

- [x] 2.1 Add the path mapping of design.md, Decision 4, to the local `.vscode/launch.json`
- [x] 2.2 Add a "Developing an installed gateway" part to section 1 of `docs/payment-gateways.md`: the watch command, its limits, the Xdebug values in `.env`, the complete `launch.json` configuration, and the OPcache delay
- [x] 2.3 Ask the user to make sure that a breakpoint in `payments/kirki-ecommerce-omise/src/Omise.php` stops in VS Code
- [x] 2.4 Run `npm run typecheck && npm test` in `resources/app/`
