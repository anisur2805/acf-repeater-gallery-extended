# Changelog

## 0.1.2 — Security + stability hardening

- **Security:** AJAX subfield save endpoint now requires `manage_options` capability, caps defs at 50, and whitelists subfield names (sanitize_key), labels (sanitize_text_field), types (allowlist), and keys (field_ regex).
- **Fix:** Repeater row reindex — `updateIndices` now rewrites numeric indices (not just `__INDEX__`), so add/remove/reorder produces correct sequential input names. Previously, deleting row 0 caused the second row's data to silently overwrite it on save.
- **Fix:** Subfield `sanitize_rows` no longer calls `$type->update_value()` directly (core field classes don't define it, causing fatal on every save). Uses `acf/update_value` filter instead.
- **Fix:** `load_field` hook injects option-defined subfields into the field config, making `have_rows()`/`get_sub_field()` template loop work.
- **Fix:** Raw rows key-keyed (ACF Pro convention), `format_value` converts to name-keyed formatted output.
- **Fix:** `acf_validate_field()` merges field-type defaults (fixes textarea `new_lines` warnings).
- Gallery admin: missing attachments now show a removable placeholder instead of disappearing silently.
- Shortcode: `sanitize_text_field` replaces `sanitize_key` (preserves field name case).
- Uninstall: cleans up `arge_repeater_subfields_*` options via direct SQL.
- Settings editor: uses `acf_render_field_setting()` (ACF persists natively), div-based markup instead of `<tr>` (ACF 6 compatibility).
- Post editor: reworked SCSS — card rows, grip handle, layout modes (table/block/row) produce distinct layouts.
- RepeaterField settings editor: null-guarded JS, textarea selected by data-attribute (avoids ACF DOM restructuring), DOM API only (no innerHTML).

## 0.1.1 — v0.1 correctness fixes

- Repeater save/load: accept rows keyed by subfield **name** (programmatic `update_field`/`acf_update_value`) as well as by subfield **key** (admin POST). Name-keyed rows were previously dropped, wiping subfield values on save.
- Repeater: route each subfield value through its own field type on save (per-type sanitize/normalize) and add `format_value` so `have_rows()`/`get_sub_field()` return formatted values.
- Gallery load: return an item for every stored attachment, falling back to the plain URL when a full-size image src is unavailable, instead of silently dropping non-image attachments.
- Persist the `arge_version` option on activation so uninstall removes a real plugin option (FR-CORE-4).
- Ship `languages/acf-repeater-gallery-extended.pot`; commit `package-lock.json` so `npm ci` works in CI.

## 0.1.0 — Foundation + Repeater Core

- Bootstrap plugin with ACF ≥ 6.0 guard, admin notice, and lifecycle hooks.
- Register `repeater_ext` and `gallery_ext` field types via `acf_register_field_type`.
- Implement repeater save/load with ACF-compatible meta keys.
- Fix repeater admin subfield input prefix so form data saves correctly.
- Implement server-side min/max row validation and deterministic reorder.
- Add admin repeater UI: add/remove rows, move up/down, drag-and-drop reorder.
- Implement gallery save/load with ordered attachment IDs and return formats (array/URL/ID).
- Add admin gallery UI: media picker, remove images, drag-to-reorder, min/max validation.
- Add unit tests for `RowStore` and `RowRules`.
- Add integration tests for plugin guard, field registration, repeater lifecycle, and gallery lifecycle.
- Add PHPCS, PHPStan, PHPUnit, ESLint, and GitHub Actions CI configuration.
