## Context

See proposal.md for the motivation. These facts shape the approach:

- The repository is bind-mounted in the `php` container at `wp-content/plugins/kirki-ecommerce`. The gateway sources are thus already visible in the container, at `kirki-ecommerce/payments/<slug>`.
- Installed gateways are in the `wordpress_data` volume, at `wp-content/plugins/<slug>`. The host cannot see them.
- An installed gateway has a `vendor/` folder that the build made with `composer install --no-dev --optimize-autoloader`. The source normally has none.
- A source folder can be incomplete. On this branch, `payments/kirki-ecommerce-global-payments/` contains only `vendor/`, because the branch does not track that gateway, but the gateway is installed in the store.
- `.vscode/launch.json` maps only `wp-content/plugins/kirki-ecommerce`. It is in `.gitignore`.

## Goals / Non-Goals

**Goals:**

- A saved source file is active in the store in a few seconds, with no publish and no reinstall.
- A breakpoint in `payments/<slug>/` stops when the installed gateway runs.

**Non-Goals:**

- Install, activate or remove a gateway. Use the catalog for this.
- Run Composer. If a gateway gets a new Composer dependency, publish it and reinstall it.
- Replace the catalog workflow. Test the install, the update and the package from the local S3 before a release.
- Support a WordPress outside Docker.

## Decisions

### 1. Copy files, do not symlink or bind-mount

WordPress deletes a plugin folder recursively. With a symlink or a bind mount, a plugin delete can erase the source in `payments/`. This already caused a loss of uncommitted code. With a copy, a plugin delete removes only the copy.

If the installed folder is a symlink, the command skips it and prints a warning.

### 2. A polling shell script in the `php` container

`npm run watch:payments` runs `bin/watch-payments` in the container with `docker compose exec php`. Each second, the script compares every installed gateway with its source and copies the differences.

Alternatives:

- `docker compose watch`: Compose does not monitor a path that is already in a bind mount, and `payments/` is.
- `fs.watch` in Node on the host: it needs debounce, event handling and one `docker` call for each change. Polling needs none of these, and it corrects itself if one pass reads a file that is only partly saved.
- `payments/gulpfile.js`: it copies once to the parent folder of the repository and deletes the installed gateways first. It does not fit the Docker volume.

### 3. Rules for one pass

For each folder `kirki-ecommerce-*` in `wp-content/plugins`:

1. Skip it if `payments/<slug>/<slug>.php` does not exist. This protects an installed gateway whose source is absent or incomplete on the current branch.
2. Skip it if the installed main file does not exist (an install is in progress).
3. Copy each source file that is new or different.
4. Delete each installed file that is no longer in the source.
5. Print one line for each file that it copied or deleted.

Steps 3 and 4 ignore `vendor`, `node_modules`, `.git`, `.DS_Store` and `composer.lock`, as the build does. New classes load without a new autoload dump, because the optimized Composer autoloader falls back to PSR-4 for a class that is not in its class map.

The first pass runs at start, so the store gets the changes that were made while the command was off. Copied files get the owner `33:33`, so WordPress can still update or delete the plugin.

### 4. One path mapping for all gateways

Add this line to `pathMappings`:

```json
"/var/www/html/wp-content/plugins": "${workspaceFolder}/payments"
```

The PHP Debug extension uses the longest matching prefix in both directions. The main plugin keeps its own, longer mapping, and each installed gateway maps to its source. No new line is necessary for a new gateway.

`launch.json` is not in git, so the docs show the complete configuration.

## Risks / Trade-offs

- [The source is older than the installed gateway, for example after a branch change] → The source wins. The command prints each file that it changes. A reinstall from the catalog restores the published version.
- [A syntax error in a saved file stops the store] → This is the same as for the main plugin. The next save corrects it.
- [OPcache serves the old file for up to 2 seconds (`opcache.revalidate_freq`)] → Accepted. The docs give this delay.
- [A breakpoint is on a line that is not copied yet] → The watcher must run during a debug session. The docs say so.
- [Other plugins, for example Loco Translate, map to a path in `payments/` that does not exist] → The debugger cannot open their source. It could not do this before either.
