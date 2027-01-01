---
name: kirki-ecommerce-phpcs
description: Refactor the PHP code in a target path of Kirki eCommerce so that it matches phpcs.xml.dist (PSR12, required docblocks, FilterHook/ActionHook) and the conventions of app/ (protected not private, static:: not self::, [] not array(), snake_case, no final, long-form Alpine). Syntax only, no business-logic change. Scans first, lists violations by category, asks the developer which categories to fix, then fixes and verifies with phpcs. Use this whenever someone in the kirki-ecommerce repo wants to refactor, clean up, lint-fix, "phpcs-fix", standardize, or make PHP code "follow our coding standard" or "look like app/" — a folder, a file, a gateway plugin, tests, or views — even if they do not say "phpcs".
---

# Kirki eCommerce PHPCS refactor

Refactor the PHP files in one target path so they follow `phpcs.xml.dist` and the
conventions that `app/` follows. The developer selects which categories to fix.

The goal is a diff that a reviewer can approve without reading for behaviour
changes. So every edit must keep the runtime behaviour identical. When an edit
could change behaviour (see "Safety checks"), skip it and report it.

Write all text to the developer in ASD-STE100 (Simplified Technical English).

## How to ask questions

Every question in this skill (target path, git state, categories, released
names, skipped hits) follows these rules:

- **Graphical interface:** ask with the `AskUserQuestion` tool, so the
  developer selects an answer. Do not ask questions as plain text in the reply.
- **One by one:** one question per `AskUserQuestion` call. Wait for the answer
  before you ask the next question, because an answer can change the next one.
- **Always recommend:** put the best choice first and add "(Recommended)" to
  its label. Give the reason in its description. When more than one option is
  correct (a `multiSelect` question), mark each correct option.

Do not call `/grill-me` or a grilling skill: ask inline.

## Rule sources

Read these at the start of each run. They are the source of truth; this skill
only summarises them.

- `phpcs.xml.dist` — PSR12 (minus `PSR1...CamelCapsMethodName`, `Generic...LineLength`,
  `PSR12...ConstantVisibility`), `RequiredDocblockSniff`, and the
  `Generic.PHP.ForbiddenFunctions` hook ban with its include-patterns.
- `.claude/rules/php-standards.md` — the app/ conventions and the docblock format.
- One or two classes in `app/` near the kind of code you refactor (a service,
  a model, a DTO) when you need a style example. Never use
  `vendor/libraries/framework/src/` as a reference.

## Workflow

### 1. Get the target

Use the path the developer gave. If they gave none, ask for it. Offer the
likely options (`app/`, `database/`, `resources/views/`, a folder in `gateways/`)
and let them type another path. Accept a folder or a single `.php` file. Refuse
paths in `vendor/`, `node_modules/` or `vendor_prefixed/`.

All edits stay in the target, with one exception: callers of a renamed member
(step 6).

### 2. Check git state

Run `git status --short -- <target>`. If there are uncommitted changes, show
them and ask: continue (the refactor mixes with those changes) or stop (the
developer commits or stashes first). Never commit, push, or stash yourself.

### 3. Check the tools

phpcs and phpcbf run only in the docker `php` container (host PHP exits
silently because of the `ABSPATH` guard). Use this form from the plugin root:

```bash
docker compose exec -T php bash -lc "cd /var/www/html/wp-content/plugins/kirki-ecommerce && php -d xdebug.mode=off -d auto_prepend_file=bootstrap/abspath.php vendor/bin/phpcs --report=full <target>"
```

`phpcbf` uses the same form with `vendor/bin/phpcbf`. `php -l <file>` also
runs in the container.

If the container is down or `vendor/bin/phpcs` does not exist (dev dependencies
are not installed), stop. Tell the developer what is missing and how to fix it
(start docker; run `composer install` in the container). Do not install
dependencies yourself, because `composer install` also runs the framework scope
script and rewrites `vendor/`.

### 4. Scan

Scan only `.php` files in the target. Collect each category below with its
`file:line` hits. Use phpcs for the categories it checks and `grep -rn` for the
rest, then read each grep hit to drop false positives (hits in strings,
comments, and docblocks are not violations).

| # | Category | How to find it | Where it applies |
|---|----------|----------------|------------------|
| 1 | PSR12 format | phpcs, sniffs that are not the two below | everywhere |
| 2 | Missing or incomplete docblocks | phpcs `KirkiEcommerce.Commenting.RequiredDocblock` in app/ and database/; elsewhere read the declarations | everywhere |
| 3 | Raw hooks → `FilterHook`/`ActionHook` | phpcs `Generic.PHP.ForbiddenFunctions` | only files in `app/`. Raw `apply_filters`/`add_filter`/`do_action`/`add_action` are correct everywhere else: do not list them and do not change them |
| 4 | `private` → `protected` | `\bprivate\b` | everywhere |
| 5 | `self::` → `static::` | `\bself::` | everywhere |
| 6 | `array(` → `[` | `\barray\s*\(` (not the `array` type hint) | everywhere |
| 7 | `final` class removal | `^\s*final\s+class` | everywhere, except classes that only hold public constants (`App\Constants\*`) |
| 8 | camelCase local variables and parameters → snake_case | `\$[a-z]+[A-Z]` | everywhere |
| 9 | camelCase methods, properties, functions → snake_case | `function\s+[a-z]+[A-Z]`, camelCase property declarations | everywhere, with the exceptions below |
| 10 | Alpine shorthand → long form | `\s@[a-z]` and `\s:[a-z-]+=` inside HTML attributes | `.php` files with markup (resources/views, markup in PHP) |

Name exceptions for category 9 — keep these camelCase, because PHP, PHPUnit or
WordPress needs the exact name: native interface methods (`getIterator`,
`jsonSerialize`, `offsetGet`, `offsetSet`, `offsetExists`, `offsetUnset`,
`count`), magic methods, PHPUnit hooks (`setUp`, `tearDown`,
`setUpBeforeClass`, `tearDownAfterClass`), and methods that override a
parent or interface method from outside this repo.

### 5. Report and ask

Show a short table: category, number of hits, number of files. Do not list
categories with zero hits.

Then ask which categories to fix with `AskUserQuestion` and `multiSelect: true`.
One question can hold only 4 options, so ask in groups, one group at a time, and
only with the categories that have hits:

1. Syntax: `private`→`protected`, `self::`→`static::`, `array()`→`[]`, `final` removal
2. Names: local variables/parameters, methods/properties/functions
3. Format and docs: PSR12 format, docblocks, hooks, Alpine

Recommend all categories: mark each option label "(Recommended)". Fix only what
the developer selects.

### 6. Released members (only if category 9 is selected)

A renamed method, property, function, or class constant breaks its callers and
can break live stores (CLAUDE.md §4). For each name to rename:

1. Run `git fetch origin main dev` once.
2. Run `git grep -n "<name>" origin/main -- '*.php'`.
3. If the name exists on `origin/main`, it is released. Do not rename it. List
   these names and ask the developer: skip them, or rename them with a
   deprecated wrapper as CLAUDE.md §4.4 describes (old name calls the new one,
   `_deprecated_function()`, `@deprecated <version> Use <new>.`).
4. If the name is not released, rename it and update every caller in the repo
   (`app`, `database`, `resources/views`, `routes`, `bootstrap`, `config`,
   `tests`, `gateways`, `payments`). Search for `->name`, `::name`,
   `'name'` (callables as strings and arrays), and `name(`.

### 7. Apply

Fix in this order, so phpcbf formats your hand edits last:

1. Hand edits for categories 2–10 that the developer selected.
2. phpcbf on the target, only if PSR12 format is selected.

Rules for the hand edits:

- **Docblocks:** follow the format in `.claude/rules/php-standards.md`. Use
  `@since 1.0.0` for declarations that already exist. Use `mixed` when you
  cannot prove a type; never guess. Do not add native type declarations.
- **Hooks (only in `app/`):** `apply_filters` → `FilterHook::apply`, `add_filter` →
  `FilterHook::add`, `do_action` → `ActionHook::fire`, `add_action` →
  `ActionHook::add`. Same arguments. Add
  `use Kirki\Ecommerce\Framework\Wordpress\FilterHook;` or `...\ActionHook;`
  in sorted position.
- **Alpine:** `@click` → `x-on:click`, `:class` → `x-bind:class`; keep the
  modifiers (`x-on:click.outside`).

### Safety checks

Before each change below, check the condition. If the check fails, skip that
hit and list it in the report with the reason.

- **`self::` → `static::`:** late static binding changes the result when a
  subclass overrides the constant, static property, or static method. Find
  subclasses (`grep -rn "extends <Class>"`) and skip when one overrides the
  member. Also skip `self::` in a `new self` / return-type position and in
  closures bound to another scope.
- **`private` → `protected`:** a subclass that declares the same name as
  `private`, or with an incompatible signature, causes a fatal error. Check
  subclasses first.
- **Local variable renames:** skip variables used by `compact()`, `extract()`,
  `$$name`, `global`, `get_defined_vars()`, and variables a view gets from its
  data array (renaming those breaks the template). Rename every use in the
  same scope, including `use ($var)` in closures and string interpolation.
- **`add_filter`/`add_action` → `::add`:** the wrappers type-hint `callable`,
  the native calls do not. Skip a hit when the callback is not callable at
  that point (for example a non-public method, or a class that is not loaded
  yet).
- **`final` removal:** skip classes that hold only public constants.
- Never change a string value, a hook name, an option or meta key, a database
  column name, an array key, a REST field, or a CSS class. These are data,
  not syntax.

If "Kirki" names this plugin in code you touch, report it (CLAUDE.md §1c). Do
not rename it.

### 8. Verify

1. `php -l` on every changed file (in the container).
2. phpcs on the target. For each selected category, expect zero errors. If an
   error stays, fix it or explain why you skipped it. Outside `app/`,
   `Generic.PHP.ForbiddenFunctions` errors are expected: raw hooks stay there.
3. `git diff --stat -- <target>` and the caller files from step 6.

Do not run the unit or integration tests unless the developer asks.

### 9. Final report

Write in ASD-STE100:

- **Changed:** per category, number of edits and files.
- **Skipped:** each skipped hit with file:line and the reason (safety check,
  released name, developer choice).
- **Verification:** the `php -l` and phpcs results.
- **Backward compatibility:** each released public surface you changed and how
  it stays compatible, or "No released public surface changed." (CLAUDE.md §4.2).
- **"Kirki" name:** places where this plugin is called "Kirki", if any.

Do not commit. The developer reviews the diff.
