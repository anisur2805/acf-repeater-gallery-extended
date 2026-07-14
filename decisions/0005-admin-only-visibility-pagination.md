# 0005 — Repeater pagination is admin-only row visibility, never storage

- **Status:** Accepted
- **Date:** 2026-07-12

## Context

Slice A2 adds row pagination (FR-REP-8) so a large repeater does not overwhelm
the editor. The obvious optimisation — render/load only the current page of rows
into the DOM — is dangerous here. The repeater saves by reading the posted
inputs for every row and rewriting `{field}_{i}_{sub}` meta (see
`RepeaterField::update_value` → `RowStore::toMeta`, which sets the row count from
the posted rows). If a row has no inputs in the submitted form, it vanishes on
save. The CHANGELOG already records a past bug where missing/misindexed inputs
silently wiped subfield values (0.1.1, 0.1.2). Truncating the rendered rows would
reintroduce exactly that data-loss class.

`CLAUDE.md` and the slice brief also require that `have_rows()` /
`get_sub_field()` on the frontend keep reading the complete value —
`load_value` must return every row regardless of any page-size setting.

## Decision

Pagination is an **admin editing convenience only**; it changes nothing about
what is stored or read.

- A `page_size` field setting (0 = disabled) is added via
  `acf_render_field_setting`. It is passed to the admin markup as
  `data-page-size` and is never consulted by `load_value`, `update_value`, or
  `format_value`.
- `render_field()` still renders **every** row (full markup, real inputs) and an
  empty `.arge-repeater__pager` container. Because all rows remain in the DOM,
  every row's inputs post on save and the value round-trips intact.
- `RepeaterApp.js` toggles an `is-paged-hidden` class (`display:none`) so only
  the current page's rows are visible, and renders Prev / "Page X of Y" / Next
  controls. Hidden rows are still submitted. An active filter takes precedence:
  all matches show and the pager steps aside.

This is the "admin-only client/render paging that never changes what is stored
or what `load_value` returns" that the architecture rules call the simplest
correct approach.

## Consequences

- **No data-loss risk:** save/load semantics and the ACF meta layout are
  completely unchanged; the pure `RowStore`/`RowRules` classes are untouched.
- The frontend read is unaffected: `load_value` returns all rows, so
  `have_rows()`/`get_sub_field()` see the full set.
- **Deviation from the literal "don't load all rows into DOM" goal:** rows are
  still rendered into the DOM, only their visibility is paged. This is a
  deliberate trade — a truly server-paged editor would need either an AJAX
  page-load/partial-save protocol or hidden value-preserving inputs for off-page
  rows, both of which add real data-loss surface for a usability win. The
  visibility approach delivers the editor benefit (a large repeater no longer
  shows hundreds of rows at once) with zero storage risk. If DOM weight becomes
  a real problem for very large repeaters, a follow-up slice can layer an
  AJAX-backed partial editor on top of this same `page_size` setting without
  changing storage semantics.
- Paste/keyboard-grid editing operate on the visible-rows set, so they compose
  naturally with pagination.
