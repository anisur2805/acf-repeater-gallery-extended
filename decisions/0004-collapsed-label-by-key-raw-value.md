# 0004 — Collapsed label stores subfield key and uses the raw value

- **Status:** Accepted
- **Date:** 2026-07-12

## Context

Slice A1 adds the "Collapsed" repeater setting (FR-REP-6): pick a subfield whose
value labels each collapsed row. Two design choices were non-obvious:

1. **What identifier the setting stores** — subfield `name` or `key`. Raw/loaded
   repeater rows are keyed by subfield **key** (ACF Pro convention; see
   `CLAUDE.md` and `RepeaterField::render_row()`), and the admin `<input>`
   `name` attributes carry the key segment.
2. **Which value labels the row** — the raw stored value or the ACF-formatted
   value. `format_value` can return non-scalars (image arrays, select
   label/value pairs), and running it per row per render is extra work.

The label resolver must stay pure (WP-free) so it unit-tests under Brain Monkey.

## Decision

- The `collapsed` setting stores the subfield **key**. This lets the same key
  index the key-keyed raw row in PHP (`render_row()`) and match the input
  `name` suffix `[<subfield_key>]` in JS for live label updates.
- The label is the **raw scalar value** of that subfield, trimmed; non-scalar or
  empty values fall back to "Row N". Logic lives in the pure
  `RowRules::collapsedLabel( array $row, string $subfield, string $fallback )`;
  the PHP render and the JS `updateRowLabel()` are thin glue that supply the
  row/value and the localized fallback.
- A collapse toggle is rendered on **every** row regardless of whether a
  collapsed subfield is chosen, so collapse/expand-all stays usable; without a
  chosen subfield the label is simply "Row N" and rows start expanded.

## Consequences

- Consistent keying with the rest of the repeater (raw rows, input names); no
  name→key translation needed at label time.
- Labels reflect stored values, not formatted output — for text subfields these
  are identical; for e.g. a select the raw value shows rather than its label.
  Acceptable for a row label and keeps the resolver pure and cheap. Formatting
  can be layered in later if a slice needs it.
- The resolver is fully unit-testable (value-returns and empty/non-scalar
  fallbacks) with no WordPress dependency.
