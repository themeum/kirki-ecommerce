## Why

Kirki eCommerce connects to 27 payment gateways: PayPal in core and 26 add-ons in `payments/`. Providers change, deprecate and retire their APIs, and today nobody finds out until a store has a failed payment. Almost all gateways call the provider API directly, without an SDK, so dependency update tools do not help.

## What Changes

- Add a project skill, `gateway-api-monitor`, that a weekly local scheduled task in the Claude desktop app runs. It uses a Claude subscription and the Slack connector. It needs no API key and no MCP server.
- Add a list of official changelog, deprecation and API pages for each gateway.
- Add a script that downloads those pages, compares them with the last snapshot, and outputs only the changed text.
- Claude compares each change with the gateway code on `main` and posts one Slack report. The report contains only changes that affect our gateways, pages that could not be checked, and gateways that are not monitored.
- Find gateways on `main` that are not in the list, and list entries whose gateway no longer exists.
- Add one item to the Definition of Done of the `payment-gateway` skill: add the pages of a new gateway to the list.

Non-goals:

- The `dev` branch. Only released code on `main` is checked.
- Sandbox API calls. A change that the provider did not publish is not found.
- Automatic code fixes, issues or pull requests.
- New provider features that we do not use.
- Currency exchange-rate providers.

## Capabilities

### New Capabilities

- `gateway-api-change-monitor`: finds published provider API changes that affect the released payment gateways, and reports them to Slack.

### Modified Capabilities

None.

## Impact

- **New:** `.claude/skills/gateway-api-monitor/` (instructions, page list, script) and `bin/test/gateway-api-monitor.test.js`.
- **Changed:** `.claude/skills/payment-gateway/definition-of-done.md` and `docs/payment-gateways.md` section 9.
- **Dependencies:** none. The script uses Node.js and git.
- **Backward compatibility:** no released surface changes. This is a development tool and is not part of the plugin package.
- **Operation:** the task belongs to one person's Claude account and computer. It can start only after this change is on `main`.
