# AGENTS.md

This file provides guidance to Codex (Codex.ai/code) when working with code in this repository.

## Project

WordPress plugin that adds `Repeater (Extended)` and `Gallery (Extended)` field types to ACF **free** (features normally in ACF Pro). PHP 8.1+, ACF ≥ 6.0. PSR-4: `ARGE\` → `src/`. Product spec lives in `PRD.md`; spec-change workflow in `openspec/`.

## Commands

```bash
composer install                 # required before anything PHP
composer run test:unit           # PHPUnit unit suite (Brain Monkey, no WordPress)
composer run lint:php            # PHPCS (WPCS)
composer run fix:php             # PHPCBF auto-fix
composer run static:php          # PHPStan level 5

# Single test
vendor/bin/phpunit -c phpunit.xml --filter RowStoreTest
vendor/bin/phpunit -c phpunit.xml --filter test_method_name

# JS/CSS (wp-scripts; entries in webpack.config.js → build/)
npm run build
npm run start                    # watch mode
npm run lint:js
npm run lint:css

# Integration tests (need Docker)
npx wp-env start
npm run test:integration
npx wp-env stop
```

CI (`.github/workflows/ci.yml`) runs PHPCS + PHPStan + unit tests on PHP 8.1/8.2, JS build + lint, and wp-env integration tests. All must pass.

## Architecture

**Bootstrap chain:** `acf-repeater-gallery-extended.php` (constants, autoload, lifecycle hooks, template tag `arge_render_gallery()`) → `arge_init()` on `plugins_loaded` checks ACF ≥ 6.0 (`arge_is_acf_active()`); if missing it shows an admin notice and never inits — the plugin must never fatal without ACF. Otherwise `ARGE\Plugin::instance()->init()` registers both field types on `acf/include_field_types` and wires admin assets, the shortcode, and the subfields AJAX endpoint.

**Field types** (`src/Fields/`) extend `\acf_field`. The base class auto-hooks lifecycle methods by name (`load_field`, `load_value`, `update_value`, `format_value`, `validate_value`, `render_field`, `render_field_settings`) — defining the method is enough.

**Repeater storage** is ACF Pro-compatible post meta, produced/parsed by the pure class `src/Repeater/RowStore.php`:
- `{field}` = row count, `_{field}` = field key
- `{field}_{index}_{subfield}` = value, `_{field}_{index}_{subfield}` = subfield key

Min/max validation lives in pure `src/Repeater/RowRules.php`. Both are unit-tested without WordPress; keep them free of WP function calls.

**Subfield definitions are NOT stored in the field config.** ACF free's field-group save pipeline doesn't reliably persist custom complex settings, so the settings-screen subfield editor saves definitions to the option `arge_repeater_subfields_{field_key}` via AJAX (`wp_ajax_arge_save_subfields` in `Plugin.php`), bypassing ACF's save flow entirely. `RepeaterField::resolve_sub_fields()` treats that option as the source of truth (config `sub_fields` is only a fallback). **Every** value-lifecycle method must go through `resolve_sub_fields()` — regressions here have caused fatals before.

**Row value keying convention** (matches ACF Pro, required for `have_rows()`/`get_sub_field()` parity):
- Raw/loaded rows: keyed by subfield **key** (`load_value` returns key-keyed rows; ACF's loop API reads by key).
- Formatted rows: keyed by subfield **name** (`format_value` converts, running each value through `acf_format_value()`).
- Posted rows may arrive key-keyed (admin POST) or name-keyed (programmatic `update_field`); `normalize_posted_rows()` accepts both.

**Subfield sanitization on save:** run values through the `acf/update_value` filter, never call a field object's `update_value()` method directly — core field classes (e.g. text) don't define it and a direct call fatals.

**Frontend:** `src/Gallery/GalleryRenderer.php` (static render of attachment IDs → escaped HTML) used by both the `arge_render_gallery()` template tag and the shortcode in `src/Frontend/Shortcode.php`.

**Admin assets:** source in `assets/src/admin/{repeater,gallery}/` (`RepeaterApp.js`, `GalleryApp.js` + SCSS), built by wp-scripts into `build/`, enqueued centrally by `src/Admin/Assets.php` (field types' `input_admin_enqueue_scripts()` are intentionally empty).

## Testing & static analysis notes

- Unit tests (`tests/Unit/`) use Brain Monkey/Mockery — no WordPress loaded; only test pure classes there.
- Integration tests (`tests/Integration/`) run inside wp-env against a real WP + ACF install.
- PHPStan runs against stubs in `tests/stubs/`. Any new ACF or plugin global used in `src/` must be stubbed in `tests/stubs/acf-stubs.php` / `arge-stubs.php` or PHPStan fails.

## Data lifecycle rules

- Activation only writes the `arge_version` option; deactivation removes nothing; uninstall deletes plugin options only — never post meta field values.
