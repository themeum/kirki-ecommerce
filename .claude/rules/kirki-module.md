---
paths:
  - "kirki/**"
---

# Kirki builder module (`kirki/`)

`kirki/` connects Kirki eCommerce to **Kirki**, the visual site builder (a different plugin, at `../kirki` on a
dev machine). It adds the ecommerce Builder elements, the product/category/brand/wishlist collections, the
`kirki-ecommerce` library provider (preset templates) and the store page templates, and renders them on the
frontend.

## Read first

| Task | Read |
|---|---|
| Any module change: elements, renderers, Resources, presets, filters, global assets | `kirki/docs/ecommerce-module.md` |
| What the module uses from Kirki: page data, `window.kirki`, collections, library assets, templates, SEO | `kirki/docs/kirki-core.md` |
| Product Details prebuilt, node by node | `kirki/docs/product-details.md` |
| Directory map | `kirki/README.md` |
| Writing preset template JSON | `kirki/assets/presets/templates/create.md` |

## Rules for this folder

Module PHP follows the plugin's PHP code style: `phpcs.xml.dist` (PSR-12) and the syntax rules of
`app/` (`protected`, not `private`; `static::`, not `self::`; `[]`, not `array()`; snake_case methods; class and
method braces on a new line, control-structure braces on the same line). Module JS follows Kirki's code style.
`react-standards.md` and section 2a of `CLAUDE.md` (themeum/framework first) do not apply here.

- Namespace `Kirki\EcommerceElements\`, loaded by this plugin's Composer autoloader (PSR-4 entry in
  `composer.json`: `Kirki\EcommerceElements\X\Y` is `kirki/core/X/Y.php`). Do not add a separate autoloader.
- Only `kirki/core/Resource/*Resource.php` may call this plugin's code (`Kirki\Ecommerce\App\...` models, DTOs,
  resources, services). Renderers, collections and controllers get plain arrays from a Resource. Need new
  data? Add it to the matching Resource.
- In a Resource, call the plugin's existing Service methods (`app(BrandService::class)->paginated(...)`) and DTOs
  (`ListFilterDTO::from_array(...)`). Query a model directly only when no Service method fits.
- Never format or convert money in the module. Copy the plugin's `display_*` values.
- All rendering goes through `kirki/core/ElementGenerator.php` and the `kirki-ecom-*` elements. Never rewrite a
  template's blocks before render, and never special-case asset ids. Users edit templates in Library Edit.
- An outer element passes its data to the elements inside it as a render option (`ecom_form`, `ecom_filter`,
  `kirki_ecommerce_cart`, ...): add a key to that option. Never walk up `parentId` through `$props['elements']`
  to find an ancestor. Link elements by id (`collectionFilter.collectionId`) only when one can sit outside the
  other. Details: "Rendering rules" in `kirki/docs/ecommerce-module.md`.
- After you change a template in `kirki/assets/presets/templates/`, bump the asset's version in
  `kirki/assets/presets/index.json`.
- Module JS uses Kirki only through `window.kirki` (editor) and `kirki/src/preview/kirki.js` (frontend). Never
  import Kirki's source.
- PHP: 4 spaces, `defined('ABSPATH') || exit;` after the namespace and `use` lines, PSR-12 spacing. Check with
  `php -d auto_prepend_file=bootstrap/abspath.php vendor/bin/phpcs kirki` (0 errors; the PSR1 side-effect warnings
  come from the ABSPATH guard, as in `app/`). JS: tabs, single quotes, print width 120. Match the file you edit.
- Check values that can be missing with `!empty()`, `isset()` or `??`: follow "Missing Keys and Null Objects" in
  `.claude/rules/php-standards.md`.
- Text domain is `kirki-ecommerce` in PHP (`__('...', 'kirki-ecommerce')`) and JS
  (`window.wp.i18n.__( '...', 'kirki-ecommerce' )`). `kirki/core/Asset.php` loads the JS translations of both
  bundles with `wp_set_script_translations()`. Do not change the `'kirki'` script handle or `?action=kirki`.
- Do not run build commands or JS linters for the module. The developer builds.
- Do not edit Kirki (`../kirki`) unless the user asks. If the module needs a Kirki change, say what and where.
- In this folder "Kirki" means the builder. Product-name rule 1c of `CLAUDE.md` still applies to this plugin.

## Loading

- Kirki eCommerce owns and maintains the module. Kirki core no longer loads it. Kirki's old `Ecommerce/` folder
  is not used and will be deleted. Never edit it.
- `kirki-ecommerce.php` calls `KirkiCore::bootstrap()` (`kirki/core/KirkiCore.php`) on `plugins_loaded`, only
  when Kirki is active (`Extension::is_active('kirki/kirki.php')`, the framework wrapper of WordPress's
  `is_plugin_active()`). `bootstrap/app.php` adds `kirki/routes/api.php` with the same check. Use this check for
  "is Kirki active", not `KIRKI_VERSION`. Kirki loads after this plugin, so do not use Kirki classes or
  constants at file load time.
- `KirkiCore::bootstrap()` defines the module constants (`KIRKI_ECOM_ELEMENTS_PATH`, `KIRKI_ECOM_ELEMENTS_URL`)
  and registers every hook. Add new hooks there.
- REST URLs come only from `core/Helpers/UrlHelper.php` (PHP: `UrlHelper::api()`; JS: `apiRoute()` in
  `src/utils/apiRoute.js`). Never write a REST path or namespace in PHP or JS. A new call gets a named route in
  `UrlHelper::ROUTES` first.
- REST routes: `kirki/routes/api.php`, loaded by the plugin's router (`bootstrap/app.php`). Use
  `Kirki\Ecommerce\Framework\Route`; each controller method takes one `Kirki\Ecommerce\Framework\Http\Request`.
  Do not add a module router. Details: "Filters and sorts" section of `kirki/docs/ecommerce-module.md`.
- Script and style versions use `KIRKI_ECOMMERCE_VERSION`.

## Status of the move

- `kirki/` came in as a git subtree from Kirki's `Ecommerce/` folder (commit `367e19fa`).
- JS build: not set up in this plugin yet. Kirki's webpack (`builder/config/webpack.common.js`) still has
  entries for `../kirki/Ecommerce/src`. The built bundles `kirki/assets/js/{editor,preview}.min.js` and
  `kirki/assets/css/preview.min.css` are gitignored.
- Some code comments in `kirki/` still say `Ecommerce/...`. Read them as `kirki/...`.

Update this section when the JS build moves to this plugin.
