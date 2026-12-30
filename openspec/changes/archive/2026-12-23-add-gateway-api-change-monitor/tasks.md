## 1. Script

- [x] 1.1 Add `.claude/skills/gateway-api-monitor/scripts/check.js` with the `check` command: read `sources.json`, download each page with a timeout, check the status and the `expect` text, convert it to text, compare it with the snapshot, and write the diffs and `result.json` (changed, first snapshot, not checked with reason, not monitored, entry without code)
- [x] 1.2 Add the `accept` command: move the pending pages over the snapshots
- [x] 1.3 Add `bin/test/gateway-api-monitor.test.js` against a local HTTP server and temporary folders: changed text, markup-only change, first snapshot, 403, 200 without `expect`, failed page keeps its snapshot, a second `check` without `accept` finds the same change, `accept` clears it, missing entry, entry without code
- [x] 1.4 Verify: `npm run test:payments`, then `npm run typecheck && npm test` in `resources/app/`

## 2. Page list

- [x] 2.1 Find the official pages for PayPal and the 26 add-ons, and write `.claude/skills/gateway-api-monitor/sources.json`. Open each page and confirm that it covers the API product and version that our code uses
- [x] 2.2 For each site that refuses requests or needs JavaScript (known: Paystack, SSLCommerz, Payfast), find another official source, or set `unavailable` with the reason
- [x] 2.3 Run `check`, `accept`, then `check` again. Replace each page that shows a change in the second run
- [x] 2.4 Read the deprecation notices that are already published for each gateway, and compare them with our code and pinned versions. Give the findings to the user. Do not fix gateway code in this change
- [x] 2.5 Verify: `check` reports all 27 gateways as checked or as not checked with a reason, and none as not monitored. Then `npm run typecheck && npm test` in `resources/app/`

## 3. Skill

- [x] 3.1 Add `.claude/skills/gateway-api-monitor/SKILL.md`: the run steps, the relevance rules and severities, the report format, the untrusted-text rule, and the stop when no channel is given
- [x] 3.2 Add the setup steps to `SKILL.md`: separate clone of `main`, weekly local task, example prompt with a channel placeholder, only the Slack connector enabled, first "Run now"
- [x] 3.3 Test the analysis without Slack: edit saved snapshots to simulate one change that affects a gateway, one that does not, and one with an instruction in the text. Confirm that the report draft contains only the first
- [x] 3.4 Verify: `npm run test:payments`, then `npm run typecheck && npm test` in `resources/app/`

## 4. New gateway workflow and docs

- [x] 4.1 Add an item to `.claude/skills/payment-gateway/definition-of-done.md` section 8: add the gateway's pages to `sources.json`, and read the notices that are already published
- [x] 4.2 Add the same step to `docs/payment-gateways.md` section 9, with a link to the skill
- [x] 4.3 Confirm that the plugin package does not contain `.claude/`
- [x] 4.4 Verify: `openspec validate add-gateway-api-change-monitor --strict`, `npm run test:payments`, then `npm run typecheck && npm test` in `resources/app/`

## 5. Start (manual, by the user, after the release to `main`)

- [ ] 5.1 Make the separate clone and create the weekly task with the Slack channel in its prompt
- [ ] 5.2 Use "Run now", approve the permissions, and confirm that the first report arrives in Slack
- [ ] 5.3 Confirm that the next scheduled run finishes without a permission prompt
