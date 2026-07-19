# 0014 — Group E: close the deferred parity gaps

Date: 2026-07-19
Status: accepted

## Context

The original roadmap (Groups A–D) shipped every ACF Pro subsystem, but four
gaps were deliberately deferred and documented rather than half-built:

1. **Seamless clone** was render-only — values always stored prefixed
   (ADR 0010), so `get_field('sub_name')` could not resolve a cloned field
   as a parent-level sibling the way ACF Pro's seamless mode does.
2. **Repeater pagination** shipped as admin visibility-only paging
   (ADR 0005) — every row stays in the DOM/POST — instead of ACF Pro's
   true server-side paged loading.
3. **Block field picker** was a plain TextControl (ADR 0008) because
   discovering the current post's `gallery_ext` fields needed REST infra.
4. **Nesting**: `repeater_ext`/`flexible_ext` could not nest inside a
   repeater or a flexible layout (their values span many meta keys derived
   from their own name).

## Decision

User approved (2026-07-19): complete **all four** gaps as Group E slices
E1–E4, run sequentially with the established one-sub-agent-per-slice
method, same Definition of Done. Also approved as E0 housekeeping:
untrack AI-agent tooling files from git and fix the `lint:js` baseline
(pin `typescript@5.3.3`; the npm-hoisted transitive `typescript@7` broke
`@typescript-eslint@6` loading).

Integration tests will be executed for real once Docker Desktop is
started on this machine (`npx wp-env start` + `npm run test:integration`)
— "written but not run" is no longer an acceptable end state for the
project.

## Consequences

- ADRs 0005, 0008, 0010 get superseded/amended notes as each slice lands.
- E2 must preserve the data-safety property that motivated ADR 0005:
  unsaved edits and off-page rows must never be lost by a save.
- E4 relaxes the documented "no nesting" limitation in README/ADR 0011.
