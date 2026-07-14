# 0011 — Flexible Content: how the layout name is stored and read

Status: accepted
Slice: C3 (FR-FLEX)
Date: 2026-07-13

## Context

Slice C3 adds `flexible_ext` (Flexible Content (Extended)) — a repeater whose
rows can each use a different named layout, every layout owning its own
subfields. The whole point of the field is template parity: `have_rows()`,
`get_row_layout()` and `get_sub_field()` must work exactly as they do with ACF
Pro, on data that ACF Pro itself could read.

Reading ACF free's own loop API (`includes/api/api-template.php`) pins down what
"exactly" means:

- `have_rows()` builds its loop from `get_field_object( $selector, $post_id,
  false )` — i.e. the **raw, unformatted** value (`load_value` output). The rows
  it iterates are therefore the raw rows, not the formatted ones.
- `get_row_layout()` reads `$row['acf_fc_layout']` off that raw row. Nothing
  else. If the key is absent it returns `false`.
- `get_sub_field()` → `get_row_sub_field()` → `acf_get_sub_field( $selector,
  $loop['field'] )`, which searches `$field['sub_fields']` and then reads the
  value with `get_row_sub_value( $sub_field['key'] )` — i.e. **raw rows must be
  keyed by subfield KEY**.

## Decision 1 — ACF Pro's meta shape, matched exactly

`ARGE\Flexible\LayoutStore` (pure, zero WordPress calls, mirroring
`Repeater\RowStore`) maps rows ↔ meta as:

- `{field}`                     = ordered **array of layout names**, one per row
- `_{field}`                    = field key (reference)
- `{field}_{index}_{sub_name}`  = subfield value
- `_{field}_{index}_{sub_name}` = subfield key (reference)

The repeater stores a row **count** under `{field}`; flexible content stores the
layout-name **array** — that array is both the row count (`count()`) and the
per-row layout. `update_value()` returns that array, so ACF persists it as the
field's own meta value and `load_value()` reads it straight back.

Rows whose layout is unknown (a layout deleted from the settings) are dropped at
write time and skipped at read time, and the surviving rows are re-indexed
contiguously — so the layout-name array and the `{field}_{i}_{sub}` keys can
never drift apart. Nothing is ever written under a guessed layout.

## Decision 2 — the layout name travels in `acf_fc_layout`, on both raw and formatted rows

- **Admin POST:** each row renders a hidden input
  `acf[{field_key}][{i}][acf_fc_layout]` carrying its layout name. The JS rewrites
  the `[{i}]` segment on every add / remove / duplicate / reorder, exactly as the
  repeater does, so the layout always travels with its row.
- **Raw rows (`load_value`)** are keyed by subfield **key** — ACF's loop reads sub
  values by key — plus `acf_fc_layout` => layout name. This is what makes
  `get_row_layout()` and `get_sub_field()` work: **parity confirmed**, no shim.
- **Formatted rows (`format_value`)** are keyed by subfield **name**, each value
  run through `acf_format_value()`, and **also** carry `acf_fc_layout`, so
  `get_field('sections')` returns rows a template can `switch` on — matching ACF
  Pro's output.

The constant `LayoutStore::LAYOUT_KEY` holds `acf_fc_layout`. It is ACF's key, not
ours; renaming it would silently break `get_row_layout()`.

## Decision 3 — sub field lookup is narrowed to the current row's layout

`acf_get_sub_field()` searches `$field['sub_fields']` and stops at the **first
name match**. Two layouts commonly define the same subfield name (e.g. both a
`hero` and a `quote` have a `title`), and their keys differ — so the flat search
would hand back the other layout's subfield, whose key is absent from this row,
and `get_sub_field('title')` would return `null` on half the rows.

`load_field()` therefore exposes the flattened union of every layout's subfields
as `$field['sub_fields']` (so a lookup outside a loop still resolves), and the
field additionally hooks `acf/get_sub_field/type=flexible_ext` to resolve the
selector **within the layout of the row the active loop is currently on** (read
from `acf_get_loop('active')`). That is the single behaviour that makes
same-named subfields across layouts correct.

## Decision 4 — layout definitions are option-backed (ADR 0003)

Layouts (name, label, display mode, per-layout min/max, and their subfields) live
in the per-field option `arge_flexible_layouts_{field_key}`, written by the
`arge_save_flexible_layouts` AJAX endpoint in `src/Admin/Ajax.php` — the same
security shape as `save_subfields`: `arge_flexible_layouts` nonce,
`manage_options`, layout/subfield names through `sanitize_key`, labels through
`sanitize_text_field`, subfield types through an allowlist, display mode through
an allowlist, min/max through `absint`, and hard caps (20 layouts, 50 subfields
each). ACF free's field-group save pipeline does not reliably persist complex
custom settings, so the option — not the field config — is the source of truth.

`FlexibleContentField::resolve_layouts()` reads it and is called by **every**
value-lifecycle method (render / load / update / format / validate). Bypassing the
resolver in any one of them is exactly the class of bug that previously caused
fatals in the repeater.

Subfield keys default to `field_` + a 16-char hash of *field key + layout name +
subfield name*, so two layouts that both define `title` never share a key, and the
same definition always resolves to the same key across requests.

## Decision 5 — min/max is a validation error, never a truncation

Overall min/max (reusing the pure `Repeater\RowRules::validateCount()`) is checked
first, then each layout's own min/max (`LayoutStore::validateLayoutCounts()`).
A violation returns an ACF validation error naming the layout; rows are never
silently dropped. Client-side, the Add Row menu disables a layout that has hit its
own Max — a convenience, not the gate.

Save sanitization runs every subfield value through the `acf/update_value`
**filter** (never a field object's `update_value()` method, which core field
classes such as text do not define → fatal).

## Consequences

- Data written by this field is byte-compatible with ACF Pro's flexible content:
  installing ACF Pro later reads the same rows, and `get_row_layout()` works
  today with no template changes.
- **Limitation:** layouts cannot nest another `flexible_ext` or `repeater_ext`
  inside them. Both keep their values across many meta keys derived from their own
  field name, which the `{field}_{i}_{sub}` cell cannot express; the layouts
  editor only offers scalar/media subfield types. Nested layouts are a separate
  slice, deliberately not half-implemented.
- Deleting a layout from the settings hides its rows (they are skipped on load)
  but does **not** delete their meta — no destructive rewrite; re-adding the
  layout under the same name brings the rows back.
- Row-level pagination and the client-side row filter built for the repeater (A2)
  are not carried over here; the flexible field ships add/reorder (drag +
  keyboard)/collapse/duplicate/remove.
