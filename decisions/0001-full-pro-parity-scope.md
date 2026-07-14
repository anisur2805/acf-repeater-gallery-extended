# 0001 — Full ACF Pro parity scope

- **Status:** Accepted
- **Date:** 2026-07-12

## Context

`PRD.md` §2 (Non-goals) explicitly excludes every ACF Pro field type except Repeater and Gallery — Flexible Content, Clone, Options Pages, ACF Blocks, oEmbed were all out of scope for v1. The plugin currently ships core Repeater + Gallery parity only.

The project owner has since decided to expand scope to **full ACF Pro parity**: every Pro-only capability, not just Repeater + Gallery.

## Decision

Supersede PRD §2 non-goals. Build, in this order:

1. Remaining Repeater power features (collapsed rows, pagination, inline-table editing, spreadsheet paste, duplicate, collapse/expand-all, row search).
2. Remaining Gallery features (inline per-image metadata, library filters, insert position, bulk metadata apply, bulk sort, Gutenberg block).
3. New Pro field types: **oEmbed**, **Clone**, **Flexible Content** (each namespaced `*_ext`).
4. Non-field subsystems: **Options Pages**, **ACF Blocks** framework.

The clean-room rule is retained: implement against the public ACF field-type / hook API only; no ACF Pro source copied; GPLv2-or-later.

## Consequences

- Large multi-slice effort (~10 slices). Shipped slice-by-slice, each independently green — not one pass.
- PRD §4 scope and §10 release plan are now a subset of the real roadmap; `tasks.md` is the authoritative plan.
- New field types reuse the option-backed complex-config pattern (see [0003](0003-new-field-types-option-backed-config.md)).
- README/CHANGELOG must not advertise a feature before its slice ships green (PRD §0 guardrail retained).
