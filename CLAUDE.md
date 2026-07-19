# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

WordPress plugin that adds `Repeater (Extended)` and `Gallery (Extended)` field types to ACF **free** (features normally in ACF Pro). PHP 8.1+, ACF ≥ 6.0. PSR-4: `ARGE\` → `src/`. Product spec lives in `PRD.md`. Roadmap/progress in `tasks.md`; decisions in `decisions/` (ADRs).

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

## Agent Reasoning Guidelines (Karpathy+ Community)

- **Simplicity via Slices:** Only implement logic for the active slice (currently v0.2). Refuse any work on deferred or future slices unless explicitly instructed.
- **DoD as Success Criteria:** Use the "Definition of Done" section as your absolute finish line. No task is "complete" until every DoD point is verified.
- **Fail Loud on CRUD:** Since we are "HPOS-first, CRUD-only", if any WC CRUD operation fails or returns an error, surface it immediately. Never assume success.
- **Read Caller Context:** Before adding any new method or REST endpoint, read the DI container and existing controllers to ensure no redundancy.
- **Incremental Commits:** Follow the Git Workflow strictly. Commit after every passing feature or green-gate fix. Do not wait for the entire slice to finish.

# CLAUDE.md

Behavioral guidelines to reduce common LLM coding mistakes. Merge with project-specific instructions as needed.

**Tradeoff:** These guidelines bias toward caution over speed. For trivial tasks, use judgment.

## 1. Think Before Coding

**Don't assume. Don't hide confusion. Surface tradeoffs.**

Before implementing:
- State your assumptions explicitly. If uncertain, ask.
- If multiple interpretations exist, present them - don't pick silently.
- If a simpler approach exists, say so. Push back when warranted.
- If something is unclear, stop. Name what's confusing. Ask.

## 2. Simplicity First

**Minimum code that solves the problem. Nothing speculative.**

- No features beyond what was asked.
- No abstractions for single-use code.
- No "flexibility" or "configurability" that wasn't requested.
- No error handling for impossible scenarios.
- If you write 200 lines and it could be 50, rewrite it.

Ask yourself: "Would a senior engineer say this is overcomplicated?" If yes, simplify.

## 3. Surgical Changes

**Touch only what you must. Clean up only your own mess.**

When editing existing code:
- Don't "improve" adjacent code, comments, or formatting.
- Don't refactor things that aren't broken.
- Match existing style, even if you'd do it differently.
- If you notice unrelated dead code, mention it - don't delete it.

When your changes create orphans:
- Remove imports/variables/functions that YOUR changes made unused.
- Don't remove pre-existing dead code unless asked.

The test: Every changed line should trace directly to the user's request.

## 4. Goal-Driven Execution

**Define success criteria. Loop until verified.**

Transform tasks into verifiable goals:
- "Add validation" → "Write tests for invalid inputs, then make them pass"
- "Fix the bug" → "Write a test that reproduces it, then make it pass"
- "Refactor X" → "Ensure tests pass before and after"

For multi-step tasks, state a brief plan:
```
1. [Step] → verify: [check]
2. [Step] → verify: [check]
3. [Step] → verify: [check]
```

Strong success criteria let you loop independently. Weak criteria ("make it work") require constant clarification.

---

**These guidelines are working if:** fewer unnecessary changes in diffs, fewer rewrites due to overcomplication, and clarifying questions come before implementation rather than after mistakes.
