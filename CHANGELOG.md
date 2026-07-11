# Changelog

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
