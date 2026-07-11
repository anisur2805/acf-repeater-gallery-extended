# Changelog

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
