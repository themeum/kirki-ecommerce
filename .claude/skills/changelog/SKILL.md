---
name: changelog
description: Generate the Kirki eCommerce release changelog from git and write it into readme.txt's `== Changelog ==` section, under the version from kirki-ecommerce.php. Compares origin/main (base) with origin/dev (target) by default, or any two branches the user names. Use this whenever the user asks to write, generate, update, or refresh the changelog, release notes, "what's new", or the readme.txt changelog, or asks what changed between main and dev / between two branches for a release, even if they do not say "changelog".
---

# Changelog

Write a plain-language changelog for the next Kirki eCommerce release and store
it in `readme.txt`. The readers are store owners on WordPress.org, not
developers, so every line must make sense to someone who never saw the code.
The core principle: write what changed, not what the development team did.

All paths are relative to the plugin root (the folder that holds
`kirki-ecommerce.php` and `readme.txt`). Run git commands from there.

## 1. Pick the branches

- Default: **base** `origin/main`, **target** `origin/dev`.
- If the user names branches, use them. "from X to Y", "X..Y", or "between X
  and Y" means base X, target Y. A bare branch name like `release/1.1` gets the
  `origin/` prefix if a remote branch with that name exists.

Run `git fetch origin` first. Local remote refs are often old, and an old ref
gives a changelog that misses work.

## 2. Find the version

Read the version from the **target** branch, because the changelog describes
that branch, not whatever is checked out locally:

```bash
git show <target>:kirki-ecommerce.php | grep -m1 'Version:'
git show <base>:kirki-ecommerce.php   | grep -m1 'Version:'
```

If the target version equals the base version, nobody has bumped the version
yet. Stop and ask the user which version to use; do not guess, because writing
under the old version would overwrite the released entry.

## 3. Collect the changes

Use commits for intent and the diff for truth:

```bash
git log --merges --format='%s%n%b' <base>..<target>   # PR titles + bodies
git log --no-merges --format='%s' <base>..<target>    # direct commits
git diff --stat <base>...<target>
```

Merge commits like `Merge pull request #457 from themeum/feat/...` give one
unit of work each; the branch name (`feat/`, `fix/`, `perf/`) and the PR body
hint at the type. Where a title is vague ("update", "fix conflict"), look at
`git diff <base>...<target> -- <paths>` for that work to see what really
changed. Ignore "Merge branch 'dev' into ..." and conflict-fix commits; they
are not changes.

**Keep technical changes that reach the store**, even when nothing looks
different on screen: performance, security, data that changes or is deleted on
update, removed settings or features, changes to the data that search engines
read, currency or compatibility limits, and email or checkout behaviour. A store
owner needs to know about these, so describe them in plain words.

**Keep changes to the public extension API** that theme and add-on developers
use: new, deprecated, or removed hooks, template overrides, and REST routes.

**Leave out only internal work**, which has no effect on a running store or on
developers who extend it: tests, CI and deploy workflows, WP-CLI or other
developer commands, refactors and renames with no visible effect, `openspec/`,
`dev-tools/`, `docker/`, internal docs, lint/format, and dependency bumps with
no visible effect. If you are not sure whether a change reaches the store, keep
it and mention it in your report.

**One line per change.** Combine the commits of one change into one line (ten
commits on the bKash gateway are one line), and never combine different
significant changes, even when they are similar. Two new gateways are two
lines; a faster dialog and a hidden tax field are two lines. A reader scans
for the one change they care about, and a combined line hides it. Only small
related changes with the same purpose and the same effect on the store can
share one line.

**Only verified changes.** Every line names one specific change that you found
in the commits or the diff. Never write a catch-all line such as "Various
minor bugs", "Resolved all known issues", or "Overall improvements".

## 4. Write the entries

One line per change, in this exact form:

```
* Breaking: PHP 8.2 or later is now required.
* Security: Stronger permission checks for administrative actions.
* New: Braintree payment integration.
* Improvement: Faster bulk updates for product variants.
* Improvement: Checkout now hides payment methods that cannot accept the customer's currency.
* Improvement: The "Cancel fulfillment" action now marks orders as unfulfilled instead of canceled.
* Improvement: Renamed payment method plugins with migration support via the "Update now" option in Payments settings.
* Fix: Tax charged on variants with "Charge tax" turned off.
* Fix: Missing product images on the analytics page.
* Deprecated: Legacy template override filter. Use the new template override filter instead.
* Removed: Product schema profiles. Saved profiles are deleted on update.
```

These lines show the style only. Take every fact from the git history, never
from these examples.

### 4.1 Categories

Use only these categories, and only the ones the release needs:

| Category | Use for |
|----------|---------|
| `Breaking` | A change that is not backward compatible: a higher PHP, WordPress, or Kirki eCommerce requirement, or a change that breaks existing setups. |
| `Security` | A security hardening or a vulnerability fix. |
| `New` | A feature, function, or integration that did not exist. |
| `Improvement` | An existing feature works better or differently: speed, behaviour, design, usability. |
| `Fix` | Something was broken and now works. |
| `Deprecated` | A feature, hook, or function that will be removed later. |
| `Removed` | A feature, setting, or function that is no longer available. |

Never use other prefixes such as `Update`, `Added`, `Enhanced`, `Bugfix`, or
`Tweak`.

**Order** the list: Breaking, Security, New, Improvement, Fix, Deprecated,
Removed. Inside a category, put the change that affects the most stores first,
and keep related lines together.

### 4.2 How each category reads

The category already says what kind of change it is, so the description does
not repeat it. Do not start with "Added", "Improved", "Fixed", "Resolved an
issue where", or similar words.

- **New:** name the feature directly. "Braintree payment integration.",
  "Custom email templates.", "Support for multiple currencies."
- **Improvement:** name the better result or the new behaviour. "Faster
  loading of the product editor.", "The built-in PayPal payment method can now
  be removed.", "More accurate stock availability calculations."
- **Fix:** name the wrong behaviour that is now gone. "Incorrect currency
  formatting for negative amounts.", "Coupon discounts not being applied to
  eligible orders."
- **Security:** name the hardened area without details that help an attacker.
  "Stronger permission checks for administrative actions."
- **Breaking:** name the change, its effect, and what the owner must do.
- **Deprecated:** name the deprecated item and its replacement, if there is one.
- **Removed:** name what is gone, and what happens to its saved data.

### 4.3 Writing rules

- **Form** is `* <Category>: <Description>.` One space after the colon. No
  bold, no dash between the category and the description. End every line with
  a period. A line does not need to be a full sentence.
- **Short.** Remove filler words and introductory phrases ("Resolved an issue
  where", "Fixed a bug that caused", "We have added", "It is now possible to",
  "In order to", "Successfully implemented"). A changelog line tells the reader
  *that* something changed so they can decide if it matters to them; it is not
  documentation. Leave out side details and step-by-step use.
- **Customer outcome, not implementation.** "Faster checkout processing.", not
  "Refactored the checkout API and optimized database queries."
- **Specific.** Name the exact feature, screen, or behaviour. "Fix: Dashboard
  issues." or "Improvement: Better user experience." say nothing; "Fix:
  Missing product images in the low-stock list." names the change. If the
  commits do not tell you what changed, read the diff, but put only the result
  in the line.
- **No unverified claims.** Do not write "significantly", "much faster", or
  numbers, unless a commit or PR shows a measured result.
- **Required actions.** When the owner must do something (run a migration,
  change a setting, update a gateway), say what and where, for example: via the
  "Update now" option in Payments settings. For a complex migration or a
  Breaking change, add a link to the documentation if one exists.
- **Terminology.** Use the exact feature names and UI labels from the plugin,
  with consistent capital letters. Put a UI label, button, or action in
  straight double quotes ("Charge tax", "Update now"). Do not invent another
  name for an existing feature.
- **Brand names.** Payment gateways, shipping, tax, and similar features keep
  their real names and spelling (PayPal, Braintree, Afterpay, bKash,
  SSLCommerz, EU VAT), because owners search for those.
- **Tone.** Simple, neutral, professional American English. No marketing
  words, emojis, or exclamation marks. No "we", "our", or "you" unless the line
  is unclear without them.
- **No code.** No code names (functions, classes, fields, tables, options),
  file names or paths, commands, backticks, PR numbers, commit hashes, or
  branch names. Technical words a store owner does not know (API, endpoint,
  refactor, JSON-LD, migration table) become plain words: "search engine
  data", "deleted on update". A developer-facing line (a hook in `New` or
  `Deprecated`) describes the hook by what it does, not by its code name.
- Call the plugin "Kirki eCommerce", never just "Kirki". "Kirki" is a
  different product.

## 5. Write readme.txt

Save the bullet lines to a new temp file of your own (`mktemp`), so that two
runs at the same time cannot overwrite each other. Then run the bundled script. It finds the
`== Changelog ==` section, and either replaces the bullets of an existing
entry for this version (keeping its original date, so regenerating does not
move the release date) or adds a new entry at the top with today's date:

```bash
python3 .claude/skills/changelog/scripts/write_changelog.py \
  --readme readme.txt --version <version> --entries <entries-file>
```

Change nothing else in `readme.txt`. The script prints a warning when
`Stable tag:` differs from the version; pass that warning on to the user but do
not edit the tag.

## 6. Check, then report

Before you report, check every line against this list and fix what fails:

- Correct category, and the list is in category order.
- Short, with no words that repeat the category and no filler phrases.
- One significant change per line.
- Exact feature names, UI labels, and brand names.
- The outcome for the store is clear.
- Required actions are included.
- No vague, catch-all, or unverified claims.
- Same spelling, punctuation, and capital letters in all lines.
- The version and date are correct.

Then tell the user, briefly:

- the base and target used, and the version
- whether the entry was inserted or replaced
- the final entry block exactly as written
- the Stable tag warning, if any
- anything you left out that might be borderline (so they can ask for it back)
