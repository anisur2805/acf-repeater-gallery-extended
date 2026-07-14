# 0006 — Gallery inline metadata persists via the field save; link lives in namespaced post meta

- **Status:** Accepted
- **Date:** 2026-07-12

## Context

Slice B1 (FR-GAL-5) adds inline per-image metadata editing to the Gallery
(Extended) field: title, caption, alt, description, and a link. Two questions had
no obvious answer:

1. **How is the metadata written on save** — through a dedicated nonce-guarded
   AJAX endpoint, or piggy-backed on the normal ACF field save?
2. **Where does the field-scoped link live** — the native attachment fields have
   an obvious home (the attachment post), but the link does not. ACF Pro's
   gallery stores no such per-field link.

## Decision

**Metadata is persisted through the normal field save**, not a custom AJAX call.
The inline inputs are rendered inside `render_field()` with names under a single
top-level key, `arge_gallery_meta[{field_key}][{attachment_id}][{prop}]`, which
ACF ignores. `GalleryField::update_value()` reads that `$_POST` payload and
writes it:

- **Native attachment metadata** (title → `post_title`, caption →
  `post_excerpt`, description → `post_content` via `wp_update_post`; alt →
  `_wp_attachment_image_alt` post meta) is written to the **shared attachment
  post**, but only after a per-attachment `current_user_can( 'edit_post', $id )`
  check. Attachments the current user cannot edit are skipped, never written.
- **The field-scoped link** is stored in a **single namespaced post-meta entry
  on the edited post**: `_arge_gallery_links_{field_name}` holds an
  `attachment_id => url` map. It is read back in `render_field()` (to repopulate
  the input) and in `format_value()` (to expose `link` in the array return
  format). Because it hangs off the edited post and field name, the same image
  can carry a different link in a different field or post — which is exactly what
  "field-scoped" means, and what the attachment post cannot represent.

## Why not AJAX

A separate AJAX endpoint (the B2 plan migrates bulk ops to `src/Admin/Ajax.php`)
would need its own nonce + capability handshake and a second write path that can
drift from the value the user is about to submit. The field save already runs
inside ACF's nonce-verified POST (`acf_verify_nonce`), so the metadata travels
atomically with the gallery value in one request. The one guarantee AJAX would
add — a capability check — is enforced here explicitly per attachment, satisfying
FR-SEC-2 / FR-ADMIN-3. Bulk metadata operations (B2) are a genuinely different
interaction and can still get their own endpoint later without disturbing this
inline path.

## Consequences

- No new AJAX surface, nonce, or endpoint for inline editing; one write path.
- Native metadata edits are shared (they change the attachment everywhere it is
  used) and are capability-gated; the link is local to the post+field and is not.
- The link map is deleted when empty, so it never leaves orphaned meta.
- `GalleryValue` stays pure: it only shapes IDs+lookup data and evaluates the
  filter predicate. All WordPress reads/writes (attachment posts, link meta,
  capability checks) live in `GalleryField`.
- Non-post contexts (e.g. options pages, where `post_id` is not numeric) simply
  skip link storage; native attachment writes still work by attachment ID.
