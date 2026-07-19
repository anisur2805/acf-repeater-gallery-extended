# 0010 — Clone field: display modes, prefixed storage, and the seamless limitation

Status: accepted — **amended 2026-07-19 by Slice E1** (Decision 2's render-only
limitation is closed; see the Amendment section at the end)
Slice: C2 (FR-CLONE); amended by E1
Date: 2026-07-13

## Context

Slice C2 adds `clone_ext` (Clone (Extended)) — a field that reuses existing field
groups / fields on demand. ACF Pro's clone field has two display modes:

- **Group** — the cloned fields render inside a labelled group, and their values
  are stored under meta keys prefixed with the clone field's name
  (`{clone}_{sub}`), i.e. the clone is self-contained.
- **Seamless** — the cloned fields render as if they were direct fields of the
  parent field group, and (with name-prefixing off) their values are stored under
  their **own** names at the top level of the post, indistinguishable from real
  sibling fields.

Seamless-with-unprefixed-storage is the hard part. Making cloned fields behave as
true top-level siblings means intercepting ACF's field *resolution* (so
`get_field('sub_name')` finds a field that only exists inside a clone), its
*save* pipeline (so the parent's POST array contains fields the field group does
not know about), and its *validation* pass — and doing so without ever writing a
value to a meta key that a real sibling field also owns. Getting any of that
subtly wrong silently overwrites or orphans user data.

## Decision 1 — Storage is always prefixed and self-contained, in both modes

Cloned values are always stored on the edited post as:

- `{clone_field_name}_{cloned_sub_field_name}` = value
- `_{clone_field_name}_{cloned_sub_field_name}` = the cloned subfield's key
  (reference), mirroring ACF's own value/reference meta pair.

The cloned subfield's key is derived as `{clone_key}_{source_key}`
(`CloneConfig::cloneKey()`), so cloning one source group into two clone fields on
the same screen produces two distinct sets of inputs and DOM ids that cannot
collide.

Why: the clone field owns its own meta namespace, so it can never collide with,
overwrite, or orphan a real field's value — the failure mode that matters. It also
means adding, removing, or re-targeting a clone never rewrites data belonging to
another field. This is exactly ACF Pro's *prefixed* clone storage.

## Decision 2 — `seamless` is a render-only display mode in this slice

> **Superseded by the E1 amendment below** — seamless value-merge is now
> implemented. The text is kept for the historical record.

`display = group` renders the cloned fields inside a labelled, collapsible group.
`display = seamless` renders exactly the same fields **inline**, with no group
header or wrapper chrome, so they read as direct fields of the parent — but their
values are still stored prefixed, per Decision 1.

**Limitation (explicit):** seamless mode does **not** currently store cloned
values under their own top-level names, and `get_field('sub_name')` therefore does
not resolve a cloned subfield as a parent-level sibling. Read cloned values
through the clone field itself:

```php
$hero = get_field( 'hero' );   // clone field named "hero"
echo $hero['hero_title'];      // "Prefix Field Names" on  (default)
echo $hero['title'];           // "Prefix Field Names" off
```

The `Prefix Field Names` setting controls only the **template-facing key** of the
formatted value (`CloneConfig::outputName()`); storage stays prefixed either way.
`Prefix Field Labels` controls only the rendered label.

Why ship it this way: full seamless value-merging is a bigger change than one
slice can land safely, and a half-implemented version would risk *data loss* —
the one outcome the brief forbids. Rather than silently half-implementing it, this
slice ships group/prefixed mode fully working and tested, and seamless as an
honest display mode with the storage semantics documented here and in the README.

## Decision 3 — `resolve_clone_fields()` is the single source of truth

Targets are stored in the per-field option `arge_clone_targets_{field_key}`
(ADR 0003), written by the `arge_save_clone_targets` AJAX endpoint in
`src/Admin/Ajax.php` (`arge_clone_targets` nonce + `manage_options` + pure
`CloneConfig::sanitizeTargets()` which whitelists `group`/`field` types, validates
key shape, dedupes, and caps at 50). The option wins; `clone_targets` on the field
config is only a fallback, so a stale copy persisted into the field definition can
never shadow it.

`CloneField::resolve_clone_fields()` expands the targets into cloned subfield
configs and is called by **every** value-lifecycle method — `render_field`,
`load_value`, `update_value`, `format_value`. Bypassing the resolver in any one of
them is exactly the class of bug that previously caused fatals in the repeater.

Subfield values are sanitized on save through the `acf/update_value` **filter**
(never by calling a field object's `update_value()` method, which core field
classes such as text do not define → fatal) and loaded back through the
`acf/load_value` filter, so each cloned type normalizes its own value.

## Decision 4 — `repeater_ext` and `clone_ext` sources are skipped

Both keep their values across many meta keys derived from their *own* field name
(row counts, `{name}_{i}_{sub}`, prefixed clone keys). The clone field's single
prefixed meta key per subfield cannot express that, and running their loaders
against a cloned name would read and write the wrong meta. They are therefore
skipped at resolve time and hidden from the target picker — `clone_ext`
additionally guards against clone recursion. The clone field also never clones
itself, so a field group that *contains* the clone field is still a legal target.

## Consequences

- Cloned data is portable and predictable: one meta key per cloned subfield,
  namespaced by the clone field, plus ACF-style reference keys.
- Re-pointing a clone at a different group leaves the old values in place (they
  are simply no longer read) — no destructive rewrite, but also no automatic
  migration.
- A future slice can add true seamless storage (top-level unprefixed meta) as an
  opt-in, additive mode with a migration path; nothing here blocks that.
  *(Done — see the E1 amendment below.)*
- Naming: `Clone` is a PHP reserved word, so the pure class lives in
  `ARGE\Cloner\CloneConfig` (`src/Cloner/`).

## Amendment (Slice E1, 2026-07-19) — seamless value-merge implemented

Decision 2's deferral is closed. Seamless mode now merges values, ACF Pro-style.

### Storage rule (one combination changes; everything else is untouched)

| Display    | Prefix Field Names | Storage meta keys                              |
| ---------- | ------------------ | ---------------------------------------------- |
| Group      | on **or** off      | `{clone}_{sub}` + `_{clone}_{sub}` (unchanged) |
| Seamless   | on                 | `{clone}_{sub}` + `_{clone}_{sub}` (unchanged) |
| Seamless   | **off**            | **`{sub}` + `_{sub}`** — unprefixed, parent-level |

In seamless-unprefixed mode cloned values are stored as parent-level siblings on
the edited post (`{sub_name}` = value, `_{sub_name}` = the cloned subfield key),
so a plain `get_field( 'sub_name' )` resolves the cloned value exactly like ACF
Pro seamless, and the reference row keeps the ACF value/reference meta shape.
`get_field( 'clone_name' )` still returns the assembled array in every mode
(ACF Pro does this too), and `format_value` keeps honouring `prefix_name` for
the template-facing keys.

The rule is pure: `CloneConfig::storesUnprefixed( $mode, $prefix_name )` and
`CloneConfig::storageName( $clone, $sub, $mode, $prefix_name )` (zero WP calls,
unit-tested); `CloneField::load_value` / `update_value` route every meta key
through them, still via `resolve_clone_fields()`.

### Name collisions: last write wins, never fatal

Unprefixed storage shares the post's top-level meta namespace, so a cloned
subfield named like a real field on the same screen writes to the same row.
Behaviour (matching ACF Pro): whichever field `acf_save_post()` processes last
wins the row — no error, no fatal. This is the documented, accepted trade-off of
turning name-prefixing off; leaving `Prefix Field Names` on avoids it entirely.

### Migration-safe read (fallback), and old meta is never deleted

- **Read:** in seamless-unprefixed mode, if the unprefixed row does not exist
  (`metadata_exists()`), the load falls back to the historical prefixed key
  (`CloneConfig::legacyStorageName()`), so values written before E1 — or before
  a mode switch — stay readable. Once an unprefixed row exists it wins. The
  fallback is one-directional on purpose: prefixed storage never falls back to
  an unprefixed key, because that row may belong to a real sibling field.
- **Write:** a seamless-unprefixed save never deletes the old prefixed rows, and
  an un-posted subfield never triggers a delete in the shared namespace (a real
  field of the same name may own the row; prefixed mode keeps its existing
  clear-on-absent behaviour inside its own namespace).

### Note on `get_field( 'sub_name' )` resolution

The stored `_{sub_name}` reference is the cloned instance key
(`{clone_key}_{source_key}`), which ACF free cannot resolve to a registered
field object; ACF then falls back to its raw-meta read (and, when the source
field is registered locally under the same name, resolves it by name and
formats normally). Either way the value is returned — for text-like fields the
result is identical to ACF Pro's.
