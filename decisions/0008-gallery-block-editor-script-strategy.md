# 0008 — Gallery block: editor-script strategy, block.json location, render via template tag

Status: accepted
Slice: B3 (FR-FRONT-3)

## Context

Slice B3 adds a dynamic Gutenberg block `arge/gallery` that must render an ACF
Gallery (Extended) field of the current post through the **single existing
render code path** (`GalleryRenderer` / `arge_render_gallery()`), so block
output equals the template-function and shortcode output for the same field.

Three non-obvious calls had to be made.

## Decision 1 — Render via the `arge_render_gallery()` template tag

The block `render_callback` calls `arge_render_gallery( $field, $args )` rather
than calling `GalleryRenderer::render()` directly.

Why: the template tag already resolves the current post (`get_the_ID()`),
fetches raw attachment IDs (`get_field( …, …, false )`), and guards
empty/missing fields — exactly the "current post's field" semantics the block
needs. Reusing it guarantees the block, shortcode, and template tag share one
path with zero duplicated fetch/guard logic. The block only maps its attributes
(`columns`, `lightbox`, `size`) to renderer args via a small pure
`Block::attributes_to_args()`.

## Decision 2 — Hand-written editor script against `window.wp.*` globals

The `@wordpress/*` block-editor npm packages (`@wordpress/blocks`,
`block-editor`, `components`, `server-side-render`, `element`) are **not**
installed in this repo (only `@wordpress/i18n` is). Rather than add several heavy
npm dependencies just for a four-control editor, `assets/src/block/editor.js` is
hand-written using the `window.wp.*` runtime globals (no ES `import` of
`@wordpress/*`). It is built by a new `gallery-block` webpack entry.

Consequence: because the source has no `@wordpress/*` imports, the
dependency-extraction plugin emits `build/gallery-block.asset.php` with an
**empty** `dependencies` array. So `Block.php` registers the script with the
required handles declared **explicitly** —
`wp-blocks`, `wp-block-editor`, `wp-components`, `wp-element`, `wp-i18n`,
`wp-server-side-render` — and still merges any future asset-file deps. i18n is
wired with `wp_set_script_translations()`. The script degrades gracefully if a
global is missing.

Trade-off: no JSX and no compile-time type/deps guarantees for the editor UI,
but the build stays green with no new dependencies and the server render is the
source of truth, so the editor is intentionally thin.

## Decision 3 — Field picker is a text input, not a discovered select

The editor collects the gallery field **name** via a `TextControl`. A true
"pick from the current post's `gallery_ext` fields" dropdown would require a REST
endpoint (or localized field list) enumerating the post's ACF fields by type —
infrastructure beyond this slice. A text input is the honest minimal
implementation that actually works; the server render + `ServerSideRender`
preview immediately shows whether the entered name resolves. A discovery
endpoint can be added later without changing the block contract.

## block.json location

`block.json` lives next to `Block.php` in `src/Frontend/`, and the block is
registered with `register_block_type( __DIR__ . '/block.json', [ 'render_callback' => … ] )`.
Keeping metadata beside the PHP that owns it (rather than under `build/`) matches
the plugin's "source of truth in `src/`" layout; the built editor script is
referenced by its registered handle (`arge-gallery-editor`).
