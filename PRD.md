# PRD — ACF Repeater & Gallery Extended

**Document:** 00 — Product Requirements
**Status:** Draft for build
**Owner:** Anisur Rahman
**Last updated:** 2026-07-11

---

## 0. Purpose & guardrails

**One-line:** A WordPress plugin that adds full-featured **Repeater** and **Gallery** custom field types to **ACF free** — features that are normally locked behind ACF Pro — plus a set of power-user enhancements on top, built test-first.

**Guardrails (non-negotiable, override everything below on conflict):**

- **Clean-room.** No ACF Pro source code is copied, adapted, or bundled. Field types are implemented against the **public ACF field-type API** (`acf_register_field_type`, the `acf_field` base class, documented hooks/filters) only. GPLv2-or-later, same license family as ACF.
- **TDD is mandatory.** Every functional requirement below is delivered red→green→refactor: a failing test is written first, then the minimum code to pass, then cleanup. No production code lands without a test that exercises it. CI must be green (all tests pass) before any slice is "done".
- **ACF free is the only hard dependency.** The plugin registers its field types through ACF's field-type API and requires ACF (free) ≥ 6.0 to be active. If ACF is absent, the plugin self-deactivates with an admin notice and never fatals.
- **Do not advertise a feature before it ships.** README/UI reflect only what exists in the repo with passing tests.
- **No overclaim.** Docs describe built behavior, not aspiration.

---

## 1. Background & problem

ACF (Advanced Custom Fields) ships a free edition and a Pro edition. Two of the most-requested field types — **Repeater** (repeatable groups of subfields) and **Gallery** (an ordered set of media attachments with metadata) — are **Pro-only**. Teams on ACF free either upgrade, hand-roll fragile `functions.php` loops, or abuse other field types.

This plugin closes that gap: it provides its own **Repeater** and **Gallery** field types that register into ACF free, reaching feature parity with the common Pro use-cases, and then extends them with enhancements ACF Pro itself does not offer (inline table editing, bulk gallery metadata, richer row controls, first-class frontend rendering for galleries).

**Why this is worth building (and worth reviewing as senior work):** it demonstrates deep knowledge of the ACF field-type extension API, correct WordPress meta storage semantics (how repeater rows and gallery attachment lists persist), a non-trivial admin JS surface, and a disciplined TDD workflow with both pure-unit and WordPress-integration layers.

---

## 2. Goals / Non-goals

### Goals

1. Register a **Repeater** field type into ACF free with parity for the standard Pro feature set (subfields, add/remove/reorder rows, min/max, collapsed rows, layout modes) **plus** enhancements.
2. Register a **Gallery** field type into ACF free with parity for the standard Pro feature set (multi-attach, reorder, per-image metadata, min/max, mime/size limits) **plus** enhancements.
3. Correct, ACF-compatible **storage and retrieval** so values are readable via the normal ACF API (`get_field`, `have_rows`/`the_row`, `get_sub_field` for repeater; array of attachment data for gallery).
4. **Frontend rendering** for galleries: template function, shortcode, and a Gutenberg block (grid + optional lightbox).
5. **TDD throughout**: pure-unit tests (no WordPress) for all logic + WordPress-integration tests (real ACF save/load) for the field lifecycle. 100% of functional requirements covered by a passing test.

### Non-goals (explicitly out of scope for v1)

- Reimplementing **every** ACF Pro field (Flexible Content, Clone, Options Pages, etc.). Only Repeater + Gallery.
- Migrating existing ACF Pro Repeater/Gallery data into these field types (a one-way import may be a later slice, not v1).
- A block/page builder, a media manager replacement, or an image CDN/optimizer.
- Multisite network-admin field management, WPML/Polylang deep integration, REST write endpoints for third parties.
- Supporting ACF < 6.0 or the legacy ACF4 API.

---

## 3. Users & personas

- **Site builder (primary):** builds custom post types and edit screens on ACF free; needs repeatable content blocks and image galleries without upgrading.
- **Theme developer:** reads field values in templates; needs the values to behave exactly like ACF's own API so existing patterns (`have_rows`, `get_field`) work.
- **Content editor:** fills in repeater rows and galleries in wp-admin; needs fast, forgiving, accessible inputs (drag reorder, bulk edit, keyboard support).

---

## 4. Scope — field types & features

### 4.1 Field type: **Repeater** (`type = repeater_ext`)

Registered field-type name is namespaced (`repeater_ext`) to avoid collision if ACF Pro is also active. If ACF Pro is detected, the plugin still registers its own type but marks it clearly in the field picker (`Repeater (Extended)`).

**Parity features**

- Define N **subfields** of any ACF field type inside the repeater.
- **Add / remove / reorder** rows (drag handle + buttons).
- **Min / Max rows** enforcement (add disabled at max, remove disabled at min, validation on save).
- **Collapsed rows**: choose a subfield whose value labels the collapsed row.
- **Layout modes**: `table`, `block`, `row`.
- **Button label** customization for "Add row".
- **Pagination** of rows for large sets (load-more or paged) — configurable page size.

**Enhancements (beyond Pro)**

- **Inline table editing**: spreadsheet-style grid — keyboard navigation (arrow/tab/enter), fill-down, and multi-cell paste from a spreadsheet into rows.
- **Duplicate row** and **collapse/expand all** controls.
- **Row search/filter** within a large repeater (client-side).

### 4.2 Field type: **Gallery** (`type = gallery_ext`)

**Parity features**

- **Multi-select** attachments from the media library and via **bulk upload**.
- **Drag reorder** of images; **remove** image.
- **Per-image metadata** editing inline: title, caption, alt, description, link.
- **Min / Max** image count enforcement (validation on save).
- **Library filters**: restrict to uploaded-to-post, mime types (e.g. `image/*`), min/max file size/dimensions.
- **Insert position**: prepend / append new selections.
- Return format configurable: array of attachment data, or array of IDs, or array of URLs.

**Enhancements (beyond Pro)**

- **Bulk metadata apply**: set caption/alt/link across all or selected images in one action.
- **Bulk reorder helpers**: sort by filename, date, or reverse.
- **Frontend render** first-class (see 4.3).

### 4.3 Frontend rendering (gallery)

- **Template function:** `arge_render_gallery( $field_name, $args )` returning safe HTML.
- **Shortcode:** `[arge_gallery field="images" post_id="" columns="3" lightbox="true"]`.
- **Gutenberg block:** `arge/gallery` that picks an ACF gallery field of the current post and renders grid + optional lightbox (vanilla JS, no external libs).
- All output **escaped**; images use responsive `srcset` via `wp_get_attachment_image`.

---

## 5. Functional requirements

IDs are referenced by tests (each FR maps to ≥1 test in §8). "MUST" = release-gating.

### Core / lifecycle (CORE)

- **FR-CORE-1** — On load, the plugin MUST verify ACF (free) ≥ 6.0 is active; if not, it MUST NOT register field types, MUST show an admin notice, and MUST NOT fatal.
- **FR-CORE-2** — The plugin MUST register both field types via `acf_register_field_type` during the `acf/include_field_types` action.
- **FR-CORE-3** — Each field type MUST declare its `name`, `label`, `category`, and `defaults`, and MUST appear in the ACF field-type picker.
- **FR-CORE-4** — Activation MUST be idempotent; deactivation MUST remove no user data; uninstall MUST remove only plugin options (never field values).

### Repeater (REP)

- **FR-REP-1** — Value load MUST return rows as an ordered `array<int, array<subfield_name, value>>`, compatible with `have_rows()` / `get_sub_field()`.
- **FR-REP-2** — Value save MUST persist row count + each subfield value using ACF-compatible meta keys so ACF's own reader can read them.
- **FR-REP-3** — Min/Max rows MUST be enforced server-side at validation; violations MUST return an ACF validation error, not a silent truncate.
- **FR-REP-4** — Reorder MUST persist the new order deterministically.
- **FR-REP-5** — Duplicate-row MUST deep-copy subfield values into a new adjacent row.
- **FR-REP-6** — Collapsed-row label MUST resolve from the configured subfield's formatted value.
- **FR-REP-7** — Inline-table paste MUST map a tab/newline-delimited block onto rows×columns, creating rows up to Max and ignoring overflow.
- **FR-REP-8** — Pagination MUST return only the requested page of rows on the server without loading all rows into the DOM.

### Gallery (GAL)

- **FR-GAL-1** — Value load MUST return an ordered list per the configured return format (attachment array | IDs | URLs).
- **FR-GAL-2** — Value save MUST persist an ordered list of attachment IDs.
- **FR-GAL-3** — Min/Max image count MUST be enforced at validation with an ACF error.
- **FR-GAL-4** — Library filters (mime, size, dimensions) MUST be applied both in the picker query and re-validated on save.
- **FR-GAL-5** — Per-image metadata edits MUST write to the attachment post (title/caption/alt/description) and to field-scoped link data.
- **FR-GAL-6** — Bulk metadata apply MUST update all targeted images atomically and report a per-image success/failure list.
- **FR-GAL-7** — Reorder + sort helpers MUST produce a deterministic new order.

### Frontend (FRONT)

- **FR-FRONT-1** — `arge_render_gallery()` MUST return escaped HTML with responsive images and MUST return an empty string (no notice) when the field is empty/missing.
- **FR-FRONT-2** — The shortcode MUST sanitize all attributes and MUST resolve `post_id` default to the current post.
- **FR-FRONT-3** — The Gutenberg block MUST render server-side (dynamic block) using the same renderer as the template function (one code path).
- **FR-FRONT-4** — Lightbox JS MUST be dependency-free, keyboard-navigable (Esc/arrows), and MUST no-op if disabled.

### Admin UX / accessibility (ADMIN)

- **FR-ADMIN-1** — All interactive controls MUST be keyboard operable and screen-reader labeled (WCAG 2.1 AA).
- **FR-ADMIN-2** — Drag-reorder MUST have a keyboard-accessible fallback (move up/down buttons).
- **FR-ADMIN-3** — All admin AJAX MUST verify a nonce and the editor's `edit_post` capability for the target post.

### Security (SEC)

- **FR-SEC-1** — Every input sanitized on write; every output escaped on render.
- **FR-SEC-2** — Attachment operations MUST check `current_user_can('edit_post', $attachment_id)` (or `upload_files` for new uploads).
- **FR-SEC-3** — No field value is exposed to users lacking capability to view the underlying post.

---

## 6. Architecture & tech

- **PHP 8.1+**, WordPress latest stable, **ACF free ≥ 6.0**.
- **Composer** PSR-4 autoloading (`ARGE\` namespace) + dev tooling.
- **Field types** implemented as classes extending `acf_field`, each overriding: `initialize()`, `render_field_settings()`, `render_field()`, `load_value()`, `update_value()`, `format_value()`, `validate_value()`, and enqueueing assets via `input_admin_enqueue_scripts()`.
- **Admin JS/CSS** built with `@wordpress/scripts` (no jQuery-plugin sprawl); vanilla + `@wordpress/element` where a component helps. Drag reorder via the HTML Drag-and-Drop API with a keyboard fallback (no external DnD lib).
- **Rendering** centralized in one `GalleryRenderer` service used by the template function, shortcode, and dynamic block — single source of truth (FR-FRONT-3).
- **Separation for testability:** all business logic (validation math, value transforms, paste-grid mapping, sort/reorder, metadata diffing) lives in **pure classes with no WordPress calls**, so they are unit-testable with Brain Monkey. WordPress-touching glue is thin and covered by integration tests.

### Suggested file layout

```
acf-repeater-gallery-extended/
├── acf-repeater-gallery-extended.php   # bootstrap, guard (FR-CORE-1), autoload
├── composer.json
├── package.json
├── PRD.md                              # this file
├── README.md
├── CHANGELOG.md
├── src/
│   ├── Plugin.php                      # wires hooks
│   ├── Fields/RepeaterField.php        # extends acf_field
│   ├── Fields/GalleryField.php         # extends acf_field
│   ├── Repeater/RowStore.php           # pure: value <-> meta transforms
│   ├── Repeater/PasteMapper.php        # pure: tab/newline grid -> rows
│   ├── Repeater/RowRules.php           # pure: min/max, duplicate, reorder
│   ├── Gallery/GalleryValue.php        # pure: return-format + reorder/sort
│   ├── Gallery/MetadataBatch.php       # pure: bulk metadata diff/plan
│   ├── Gallery/GalleryRenderer.php     # HTML render (escaped)
│   ├── Frontend/Shortcode.php
│   ├── Frontend/Block.php
│   └── Admin/Ajax.php                  # nonce+cap guarded endpoints
├── assets/src/                         # admin JS/CSS (repeater grid, gallery)
└── tests/
    ├── Unit/                           # Brain Monkey, no WP
    └── Integration/                    # wp-env + ACF, real save/load
```

---

## 7. Data model & storage

Storage stays **ACF-compatible** so `get_field()` / `have_rows()` keep working.

- **Repeater** persists like ACF's repeater: a meta key holding the **row count** (`{field}`), and per-row/per-subfield meta (`{field}_{index}_{subfield}`), with the field reference meta (`_{field}...`) pointing to field keys. `RowStore` (pure) owns the value↔meta mapping and is unit-tested against known-good fixtures.
- **Gallery** persists as an **ordered array of attachment IDs** in the field meta. Per-image title/caption/alt/description live on the **attachment post** (native WP fields); field-scoped extras (e.g. custom link) live in a namespaced meta on the field value. `GalleryValue` (pure) owns return-format shaping.
- **Uninstall** removes plugin **options** only; field values (post meta) are never deleted (FR-CORE-4).

---

## 8. TDD strategy, test stack & test cases

### 8.1 Stack

- **Unit (no WordPress):** PHPUnit + **Brain Monkey** (mock WP functions). Targets every pure class in `src/**` that contains logic. Fast, run on every commit.
- **Integration (real WordPress + ACF):** **wp-env** provisions WP + ACF free; PHPUnit with the WP test framework. Registers the field types, saves values through the ACF API, and asserts they read back via `get_field`/`have_rows`. This is where FR storage/validation guarantees are proven end-to-end.
- **Static gates:** PHPCS (WordPress-Extra), PHPStan (≥ level 5 on `src/`). ESLint on admin JS.

### 8.2 Method (red→green→refactor)

For each FR: (1) write the failing test naming the FR, (2) write minimum code to pass, (3) refactor with tests green. A PR/slice is not "done" until its FRs each have a passing test and the full suite is green.

### 8.3 Representative test cases (each MUST exist and pass)

**Unit — Repeater**

- `RowStore` maps a 3-row value to the exact expected meta key/value set, and back (round-trip) → **FR-REP-1, FR-REP-2**.
- `RowRules::validate` rejects < min and > max with an error object; accepts in-range → **FR-REP-3**.
- `RowRules::duplicate` deep-copies row *i* to *i+1*, shifting later rows → **FR-REP-5**.
- `RowRules::reorder` applies a new index order deterministically; rejects out-of-range indices → **FR-REP-4**.
- `PasteMapper` turns `"a\tb\nc\td"` into 2 rows × 2 cols; caps at Max rows; handles ragged rows → **FR-REP-7**.
- Collapsed-label resolver returns the chosen subfield's formatted value; falls back to "Row N" when empty → **FR-REP-6**.

**Unit — Gallery**

- `GalleryValue::format` returns IDs / URLs / attachment-arrays per config; empty input → empty array → **FR-GAL-1**.
- Count validation rejects < min / > max → **FR-GAL-3**.
- `GalleryValue::sort` by filename/date/reverse is deterministic and stable → **FR-GAL-7**.
- `MetadataBatch::plan` produces a per-image change set and a success/failure report shape → **FR-GAL-6**.
- Library filter predicate accepts/rejects by mime/size/dimensions → **FR-GAL-4**.

**Unit — Frontend**

- `GalleryRenderer` escapes captions/links, emits `srcset` markup, returns `''` for empty field → **FR-FRONT-1**.
- Shortcode attribute sanitizer coerces `columns` to int, `lightbox` to bool, defaults `post_id` → **FR-FRONT-2**.

**Integration — WordPress + ACF**

- Field types appear in `acf_get_field_types()` after `acf/include_field_types` → **FR-CORE-2, FR-CORE-3**.
- Save a repeater value through ACF update, then `have_rows()`/`get_sub_field()` read the same data → **FR-REP-1/2**.
- Saving beyond Max returns an ACF validation error, value unchanged → **FR-REP-3**.
- Save a gallery of 4 IDs; `get_field()` returns them in order per return format → **FR-GAL-1/2**.
- Bulk metadata apply updates attachment alt/caption on real attachments → **FR-GAL-5/6**.
- AJAX endpoint rejects a request with a bad nonce (403) and one from a user lacking `edit_post` → **FR-ADMIN-3, FR-SEC-2**.
- Dynamic block render output equals template-function output for the same field (shared renderer) → **FR-FRONT-3**.
- Plugin does not register field types and shows a notice when ACF is inactive → **FR-CORE-1**.

**CI gate (must be green to ship any slice):** Unit + Integration + PHPCS + PHPStan + ESLint.

---

## 9. Cross-cutting requirements

- **Security:** sanitize on input, escape on output, nonce + capability on every AJAX/write (FR-SEC-*, FR-ADMIN-3). No raw SQL; use WP/ACF APIs.
- **i18n:** all user-facing strings textdomained `acf-repeater-gallery-extended`; ship a `.pot`.
- **Accessibility:** WCAG 2.1 AA — keyboard operable, ARIA labels, drag has button fallback (FR-ADMIN-1/2).
- **Performance:** repeater pagination avoids loading thousands of rows into the DOM (FR-REP-8); gallery render uses `wp_get_attachment_image` with responsive sizes; no N+1 attachment queries (batch with `_prime_post_caches`).
- **Compatibility:** namespaced type keys avoid collision with ACF Pro; graceful when both are active.

---

## 10. Release plan (vertical slices — ship each complete & green)

Build horizontal concerns (tests, CI, docs) only as far as the current slice needs.

- **v0.1 — Foundation + Repeater core.** Bootstrap + ACF guard (FR-CORE-1..4), `RepeaterField` registered, add/remove/reorder rows, min/max, save/load round-trip, `RowStore`/`RowRules` fully unit-tested + integration save/load. Green CI.
- **v0.2 — Repeater power features.** Collapsed rows, layout modes, duplicate, pagination, inline-table editing + paste (`PasteMapper`), row search. Tests for FR-REP-5..8.
- **v0.3 — Gallery core.** `GalleryField` registered, multi-attach/upload, reorder, min/max, per-image metadata, return formats, library filters. `GalleryValue`/`MetadataBatch` unit-tested + integration. Tests for FR-GAL-1..5.
- **v0.4 — Gallery bulk + frontend.** Bulk metadata apply, sort helpers, `GalleryRenderer`, template function, shortcode, dynamic Gutenberg block, lightbox. Tests for FR-GAL-6/7, FR-FRONT-1..4.
- **Deferred (not scheduled):** one-way import from ACF Pro repeater/gallery data; Flexible-Content-style layouts; REST read endpoints.

---

## 11. Definition of Done (every slice)

Feature works · field types register cleanly against ACF free · ACF-compatible storage (readable via `get_field`/`have_rows`) · sanitized + escaped · nonce + capability on writes · translation-ready · **pure-unit tests for all logic + integration tests for the ACF lifecycle, written test-first** · PHPCS/PHPStan/ESLint pass · full test suite green in CI · README + CHANGELOG updated for the slice.

---

## 12. Risks & mitigations

- **Storage-format drift vs ACF's reader.** *Mitigation:* `RowStore` round-trip unit tests + an integration test that reads saved data back through ACF's own `have_rows()` — parity is asserted, not assumed.
- **Collision when ACF Pro is active.** *Mitigation:* namespaced type keys (`repeater_ext`, `gallery_ext`) and a labeled picker entry.
- **Reimplementation scope creep** (Pro has many edge features). *Mitigation:* v1 targets the common feature set enumerated in §4; anything else is Deferred (§10) and must not be advertised until built.
- **ACF API changes across 6.x.** *Mitigation:* pin a tested ACF version range in CI; integration tests catch breakage early.
- **Legal/licensing.** *Mitigation:* clean-room against the public API, GPLv2-or-later, no Pro code — stated in §0.

---

## 13. Open questions

None blocking. Resolved during intake:

- **ACF edition:** extend **ACF free** by registering our own Repeater + Gallery field types (Pro-equivalent), not requiring Pro.
- **Feature scope:** full Repeater (inc. inline table edit + row power-ups) and full Gallery (inc. bulk metadata) with **frontend gallery rendering**.
- **Surface:** admin field UI **and** frontend render (template + shortcode + block).
- **Test depth:** PHPUnit **unit (Brain Monkey) + integration (wp-env)**.
