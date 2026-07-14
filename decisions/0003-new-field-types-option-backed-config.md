# 0003 — New field types reuse option-backed complex config

- **Status:** Accepted
- **Date:** 2026-07-12

## Context

ACF free's field-group save pipeline does not reliably persist custom **complex** settings into the field config. The Repeater already works around this: subfield definitions are stored in a dedicated option `arge_repeater_subfields_{field_key}`, written over AJAX from the settings screen, and `RepeaterField::resolve_sub_fields()` treats that option as the source of truth (config `sub_fields` is only a fallback). See `CLAUDE.md` and `src/Fields/RepeaterField.php`.

Flexible Content (layout definitions) and Clone (target field/group selection) have the same problem: they need to persist complex nested config that ACF free won't reliably save.

## Decision

New field types with complex config reuse the **option-backed pattern**:

- Store the complex config in a dedicated per-field option, namespaced `arge_{type}_{field_key}` (e.g. `arge_flexible_layouts_{key}`, `arge_clone_targets_{key}`).
- Persist via a nonce + capability guarded AJAX endpoint (consolidated in `src/Admin/Ajax.php` once slice B2 extracts it from `Plugin.php`).
- A `resolve_*()` method treats the option as the source of truth, config as fallback, and **every** value-lifecycle method routes through it (regressions here have caused fatals before — see `CLAUDE.md`).

## Consequences

- Consistent, proven persistence path across Repeater, Flexible Content, Clone.
- Uninstall must clean up each new option prefix (extend the `arge_repeater_subfields_%` cleanup in `acf-repeater-gallery-extended.php::arge_uninstall()`).
- Options are per field key; renaming/duplicating a field group needs care (documented per slice).
- Slightly non-standard vs ACF Pro (which persists in field config), but required by ACF free's limitations.
