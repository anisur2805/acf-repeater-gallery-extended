# 0007 — Admin AJAX consolidated in one class; bulk "atomicity" = apply-all + full per-image report

- **Status:** Accepted
- **Date:** 2026-07-12

## Context

Slice B2 (FR-GAL-6/7) adds bulk gallery operations: apply a metadata change set
(caption/alt/link) across many images in one action, and deterministic bulk
sorting. Two decisions needed recording.

1. **Where does the new bulk-apply AJAX endpoint live**, and what happens to the
   existing inline subfields AJAX handler that lives directly on `ARGE\Plugin`
   (`ajax_save_subfields`, action `arge_save_subfields`)?
2. **What does FR-GAL-6's "atomically" mean in a WordPress request** — where each
   attachment write is an independent `wp_update_post` / `update_post_meta` call
   with no shared transaction?

## Decision

**All admin-ajax writes now live behind one class, `src/Admin/Ajax.php`.** The
inline subfields handler was **moved verbatim** out of `Plugin.php` into
`Ajax::save_subfields()` — identical action name (`arge_save_subfields`), nonce
(`arge_subfields`), `manage_options` capability, 50-definition cap, and
name/label/type/key sanitization. `Plugin::init()` now calls
`( new Ajax() )->register()` inside the existing `is_admin()` guard instead of
adding the action itself. The settings-editor client JS in `RepeaterField.php`
is untouched: it still POSTs the same action + nonce, so the A-series repeater
settings editor keeps working with no contract change.

The new endpoint, `Ajax::bulk_apply()` (action `arge_gallery_bulk`), is guarded
in three layers (FR-SEC-2 / FR-ADMIN-3 / FR-GAL-6):

- verifies the `arge_gallery_bulk` nonce (`check_ajax_referer`);
- verifies `current_user_can( 'edit_post', $post_id )` for the edited post
  (403 otherwise);
- verifies `current_user_can( 'edit_post', $attachment_id )` **per attachment**
  before writing that attachment's shared native metadata. Attachments the user
  cannot edit are skipped and reported as failures, never written.

The field-scoped link is post-scoped (it lives in `_arge_gallery_links_{name}`
on the edited post, per ADR 0006), so it is guarded by the already-verified
edited-post capability, not the per-attachment one, and is merged into that map
in a single write.

**"Atomically" is interpreted as apply-all-and-report, not all-or-nothing.**
WordPress gives no cross-post transaction, so a true rollback is not available
without bespoke bookkeeping that could itself fail. Instead the pure
`Gallery\MetadataBatch` builds the plan and the **complete** per-image report
shape (one row per target), and the AJAX glue fills in each row's success or
failure as it executes. The endpoint always returns the full report plus a
`{ total, applied, failed }` summary — the operation never half-applies
*silently*; every outcome is accounted for and surfaced to the user, who sees a
per-image applied/failed marker.

## Consequences

- One place to reason about admin-ajax security; no ajax logic on `Plugin`.
- The migrated subfields endpoint keeps its exact security contract; the
  repeater settings editor is unaffected (verified by an integration test that
  drives `arge_save_subfields` through the new class).
- Bulk native-metadata writes are capability-gated per attachment exactly like
  the inline path (ADR 0006), so bulk cannot become a privilege-escalation hole.
- Because there is no rollback, a partial failure leaves earlier writes in place;
  this is intentional and made visible via the per-image report rather than
  hidden behind a misleading "all succeeded / all failed" boolean.
- The bulk client mirrors applied values back into each image's inline metadata
  inputs on success, so a subsequent normal field save does not overwrite the
  freshly bulk-applied caption/alt/link with the stale inline values.
- `Gallery\MetadataBatch` stays pure (plan, report shape, summary, sort order);
  all WordPress reads/writes and capability checks live in `Admin\Ajax`.
