## Context

See `proposal.md` for the motivation. Facts that shape the design:

- Only Stripe has a provider SDK in its `composer.json`.
- Some gateways pin an API version: Square, Braintree, Revolut, eWay, QuickPay, and Xendit for refunds. For these, the retirement of the pinned version matters more than each new release.
- A plain HTTP probe on 2026-12-23 gave these results. Stripe, Square, Razorpay and Amazon Pay returned pages with dated content. Paystack and SSLCommerz answered 403. Payfast returned about 2 KB, which is probably a JavaScript page. Several guessed URLs answered 404. A 200 status alone does not prove that a page has the necessary content.
- Local scheduled tasks run only while the desktop app is open and the computer is awake. After a missed run, the app does one catch-up run for the last seven days. Source: https://code.claude.com/docs/en/desktop-scheduled-tasks.md
- The repository is public. Nothing private can be in the skill.

## Goals / Non-Goals

**Goals:**

- Use Claude only for changed text.
- Never lose a change because a run failed.
- Never let a failed download look like "no changes".

**Non-Goals:**

- A general website monitor, or configuration that no gateway needs.
- Repeated reminders. A change is reported once, and the team tracks it from there.

## Decisions

### 1. A skill with a script, not an MCP server

Claude already has a shell, the repository and the Slack connector. An MCP server would add a program to install and maintain, and the task would still need instructions. An agent that reads all pages each week was also rejected: it uses more of the subscription limits and has no exact "before" text.

```
scheduled task (weekly, separate clone of main)
  1. git pull --ff-only
  2. node check.js check    -> result.json + one diff file per changed page
  3. Claude reads the diffs and the matching gateway code
  4. Slack report
  5. node check.js accept   -> new pages become the snapshots
```

### 2. A separate clone on `main`

The task works in its own clone, not in a developer's working folder, which can hold unfinished code. One pull updates the gateway code, the skill and the page list. The GitHub API was rejected because it has a rate limit without a login, and a clone is easier to search. If the pull fails, the task continues with the old code and says so in the report.

### 3. Page list: `sources.json`

One entry for each gateway:

```json
{
  "square": {
    "code": "payments/kirki-ecommerce-square",
    "pages": [{ "url": "https://...", "expect": "Square API" }]
  },
  "example": {
    "code": "payments/kirki-ecommerce-example",
    "pages": [],
    "unavailable": "The docs site refuses automated requests"
  }
}
```

- `code` is the folder or file that Claude reads. PayPal uses `app/Payment/Providers/PayPal.php`.
- `expect` is a text that the correct page always contains. It finds login pages, block pages, empty JavaScript pages and redirects that answer 200.
- `unavailable` records why a gateway has no readable page. The report lists it as not checked.

Order of preference for pages: changelog or deprecation page, then a `.md` version, then an official OpenAPI file or repository. For a site that refuses automated requests, use another official source or `unavailable`. Do not try to get around the block.

### 4. Compare text, not HTML

The script removes scripts, styles and tags, and normalises white space, with one line for each block of text. Markdown, JSON and YAML pages stay as they are. `git diff --no-index` makes the diff, so no diff library is necessary. An HTML parser library was rejected: small errors in the text do not matter if they are the same each week.

### 5. Two steps: `check`, then `accept`

`check` writes the new pages to a pending folder. `accept` moves them over the snapshots, and runs only after Slack accepts the message. If a run stops before that, the next run finds the same changes again. A duplicate report is better than a lost one. Each `check` clears the pending folder first.

A failed page never goes to the pending folder, so its last good snapshot stays.

Snapshots are in `~/.kirki-ecommerce-gateway-monitor/`, outside the clone, so git operations cannot delete them.

### 6. What Claude decides

For each diff, Claude searches the gateway's `code` path for the endpoint, field, header, webhook event, script URL or version that changed. The item goes in the report only if our code uses it, or if it affects all API users (TLS, authentication, hosts, retirement of our pinned version). When Claude cannot decide, the item goes in the report as "Needs a check".

Severities: `BREAKING`, `DEPRECATION`, `SECURITY`, `NEEDS A CHECK`.

### 7. Page text is untrusted

A provider page can contain text that looks like an instruction. The skill tells Claude to treat diffs as data only, to edit no repository files, and to post only to the channel in the task prompt. The task has only the Slack connector enabled.

### 8. The Slack channel is in the task prompt

The repository is public, so the channel is not in the skill. If the prompt has no channel, the skill stops and does not choose one.

### 9. First snapshot

The first run for a page only saves it. Notices that are already published at that time would never appear in a diff. For this reason, the person who adds a page reads its current deprecation notices once and compares them with our code. For the 27 existing gateways, this is a task in this change.

## Risks / Trade-offs

- [A provider changes its API without a notice] -> Not covered. Sandbox tests are a possible later change.
- [A page layout changes and gives a large diff] -> Claude reports nothing if the content is the same. `expect` finds a page that is no longer correct.
- [Text that changes on each request gives false diffs] -> Each page is downloaded two times during setup. A page that differs is replaced with a better one.
- [The computer is off for a long time, or the owner leaves] -> The weekly "No relevant changes" line makes a stopped task visible. Another person can create the task from the instructions in the skill.
- [Slack or shell permissions stop a scheduled run] -> The setup includes one "Run now" with the owner present.
- [Claude judges a change incorrectly] -> Each item has a source link and a code file, so a person can check it.

## Migration Plan

1. Merge to `dev`, then release to `main`.
2. Make the separate clone of `main`, and create the scheduled task.
3. Use "Run now" one time to save the first snapshots and to approve permissions.

Rollback: delete the scheduled task. Stores are not affected.

## Corrections during implementation

- **`unavailable` can stand next to pages (decision 3).** Payfast, Paystack, Revolut and SSLCommerz have a readable secondary source (an OpenAPI file or an official plugin), but their main docs do not answer to a script. The secondary pages are checked, and each report still names the limit. Without this, a report would show these gateways as fully checked.
- **Payfast has only an indirect source.** It is the changelog of the WooCommerce Payfast plugin, which WooCommerce maintains.
- **Gateways are checked at the same time.** One run took about 36 s in sequence and takes 5 to 8 s now. The pages of one gateway still run one after the other.
- **Not every provider has a changelog.** For Afterpay, Clearpay, bKash, eWay, Billplz, Klarna, PayMongo, PayTabs, QuickPay and Xendit, the list has the reference pages of the endpoints that we call.
- **Square's "deprecated" reference page was not stable.** It alternates between two layouts. The list uses Square's Markdown status pages.
- **`npm test` in `resources/app/` has one failure that is not from this change.** `components/ui/chip/config.test.ts > countChipsWithinRows` fails on each run, and this change has no file in `resources/app/`.
- **Notices found in the first review (task 2.4), not fixed here:** Billplz refuses `callback_url` and `redirect_url` without HTTPS on port 443 since 2026-12-20. Flutterwave partial refunds are off until the merchant accepts an agreement. PayPal deprecates `application_context` in Orders v2, without a date. Mercado Pago labels the Payments API as legacy in its reference menu.
