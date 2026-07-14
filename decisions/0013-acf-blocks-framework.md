# 0013 — ACF Blocks: registration, value resolution, editor UI, and the gaps vs ACF Pro

Status: accepted
Slice: D2 (ACF Blocks framework)
Date: 2026-07-13

## Context

Slice D2 adds ACF Pro's headline feature: register a Gutenberg block from a PHP
config plus a render callback, bind an ACF field group to it, and have
`get_field( 'x' )` **inside the block's template** return *that block instance's*
values — with no React written by the theme developer.

The hard part is not registration. It is that a block instance's values do **not**
live in post meta. They live in the block's attributes, i.e. in the block comment
delimiter inside `post_content`:

```html
<!-- wp:arge/testimonial {"data":{"quote":"Great!","_quote":"field_abc123"}} /-->
```

ACF's entire value API (`get_field` → `acf_maybe_get_field` → `acf_get_value` →
`acf_get_metadata_by_field`) is written against a `$post_id`. So the question is:
how do we make ACF resolve a *name* like `quote` to a *field* and then to a
*value*, when neither is in the database?

Three decisions follow, plus an honest statement of what is not built.

## Decision 1 — Value resolution: a synthetic `block_*` post_id + `acf_setup_meta()`

Reading ACF free's `includes/local-meta.php`, `includes/acf-meta-functions.php`,
`includes/acf-value-functions.php` and `includes/acf-wp-functions.php` shows the
mechanism is already there, unadvertised:

1. **`acf_decode_post_id()` already understands `block_%s`.** It maps a post_id of
   the form `block_{anything}` to the meta *type* `block`. (`acf-wp-functions.php`,
   the `case 'block_%s'` branch.)

2. **ACF free registers no meta location for `block`.** `acf_get_meta_instance()`
   reads the `acf-meta-locations` store, which `ACF\Meta\{Post,Term,User,Comment,Option}`
   populate — nothing registers `block`. So every database path for a `block_*`
   post_id short-circuits to `null`/`false`. **A block can neither read from nor
   write to the database.** That is a safety property, not a limitation: the
   in-memory map is the only source of truth, and a block render can never
   accidentally persist a value onto the post it happens to be rendered on.

3. **`ACF_Local_Meta` (seeded by `acf_setup_meta()`) hooks the three filters that
   run *before* those database paths**:
   - `acf/pre_load_post_id` → makes `acf_get_valid_post_id( false )` return our
     `block_{hash}` when no post_id is passed. **This is what makes a bare
     `get_field( 'quote' )` inside the template resolve against the block** rather
     than against the surrounding post. (Requires `is_main = true`.)
   - `acf/pre_load_metadata` with `$hidden = true` → `acf_get_reference()` returns
     `_quote` ⇒ `field_abc123`, so `acf_maybe_get_field()` can turn the field
     *name* into the real field array with no DB lookup.
   - `acf/pre_load_metadata` with `$hidden = false` → `acf_get_value()` reads
     `quote` from the same in-memory map.

So the render path is:

```php
$post_id = BlockRegistry::instance()->nextPostId( $name );  // block_9f1c0e0b2a3d4c5e
acf_setup_meta( $block['data'], $post_id, true );           // is_main = true
    … include the render_template / call the render_callback …
acf_reset_meta( $post_id );                                 // always, via finally
```

`acf/pre_load_value` was considered and **rejected**: short-circuiting
`acf_get_value()` would resolve values but would *not* solve name→field resolution
(`acf_maybe_get_field()` never reaches `acf_get_value()`), and would bypass the
`acf/load_value` filters our own field types rely on. `acf_setup_meta()` sits one
layer lower and everything above it — `the_field()`, `get_sub_field()`,
`have_rows()`, `format_value`, and this plugin's repeater / gallery / flexible /
clone / oEmbed types — keeps working unchanged.

**Storage format.** The `data` attribute is a flat ACF meta map — the value rows
plus the `_`-prefixed field-key reference rows:

```php
[ 'quote' => 'Great!', '_quote' => 'field_abc123' ]
```

This is byte-for-byte the shape ACF Pro serializes into the block delimiter, so a
site that later moves to ACF Pro needs no data migration. Repeater/flexible values
flatten into the same map (`items`, `items_0_title`, `_items_0_title`, …) because
that is exactly what ACF would have written to post meta.

**Producing that map from the editor form** is the same call in capture mode:
`acf_setup_meta()` detects a field-*key*-keyed map (a raw `acf[field_xxx]` POST via
`ACF_Local_Meta::is_request()`) and *simulates* a save — running every value
through the normal `acf/update_value` pipeline, so each field type sanitizes its
own value, while intercepting the meta writes with `acf/pre_update_metadata`. It
returns exactly the flat map above. That is all `Ajax::block_save()` does.

**Per-instance post_id uniqueness is load-bearing.** `acf_get_value()` caches into
ACF's `values` store keyed by `"{post_id}:{field_name}"`. Two instances of one
block on a page sharing a post_id would make the second render the first's values.
`BlockRegistry::nextPostId()` mints a fresh id per render; there is an integration
test for exactly this.

## Decision 2 — Registration: `register_block_type( $name, $args )` from PHP

`arge_register_block_type( $args )` normalizes through the pure `BlockRegistry`
(name sanitization + `arge/` namespacing, defaults, `mode` validation, render-target
resolution) and stores the block. `Blocks::register_blocks()` on `init` (priority 20,
so a theme's `functions.php` has run) registers each one with WP as a **dynamic**
block: a `render_callback`, `supports.html` forced to `false`, and three attributes
— `data` (object), `mode`, `align`. No HTML is ever serialized into post content.

Unusable args (no name, no title, no render target, a non-callable
`render_callback`/`enqueue_assets`) raise `InvalidArgumentException` from the pure
normalizer; the public function catches it, calls `_doing_it_wrong()`, and returns
`false`. A dynamic block with nothing to render would be a silent front-end no-op,
which is worse than a loud failure.

**No `block.json`.** The B3 gallery block uses one because it is a fixed, shipped
block. These blocks are declared at runtime by a theme, so their metadata cannot be
a static file. The client-side definitions are localized to the editor script
instead (see Decision 4).

**`render_template` is an LFI boundary, and it is enforced.** The path comes only
from the PHP registration args — **never** from block attributes / post content.
`Blocks::resolve_template()` requires a `.php` extension, resolves a relative path
against the child then the parent theme (as ACF Pro does), and requires the result
to be an existing, *readable* file. Anything else resolves to `''`: the front end
renders nothing and the editor shows an escaped notice. Nothing is ever `include`d
from an unvalidated path.

**Escaping.** A `render_template` / `render_callback` is theme-author PHP and runs
as-is — identical to ACF Pro, and the template owns its own escaping (this is
documented in the README). Everything *this plugin* emits around it is escaped: the
editor notice (`esc_html`), the enqueued asset URLs (`esc_url_raw`), and the block
handle (`sanitize_key`).

## Decision 3 — Field-group binding: the `block` location type

`ARGE\Blocks\BlockLocation` extends `ACF_Location` (name `block`, category `forms`)
and is registered with **`acf_register_location_type()`** on `acf/init` — the same
ACF 6 class API that Slice D1 proved for Options Pages (decisions/0012), not the
legacy `acf/location/rule_types` filter trio. `get_values()` lists every registered
block; `match()` returns `false` unless the screen args carry a `block` key, so a
group bound to a block can never leak onto a post edit screen. Registration steps
aside when a `block` location type already exists (ACF Pro ships one).

Field groups for a block are then fetched with
`acf_get_field_groups( [ 'block' => 'arge/testimonial' ] )`.

## Decision 4 — Editor UI: ACF's own server-rendered form + `ServerSideRender`

The `@wordpress/*` npm packages are not installed (ADR 0008), so
`assets/src/block/blocks-editor.js` is hand-written against the `window.wp.*`
globals and registers each block client-side from configs localized by PHP.

The field-editing UI is **ACF's real form**, not a hand-rolled set of inputs:

1. On mount, the block edit view POSTs to `arge_block_form` (nonce + `edit_posts`),
   which seeds `acf_setup_meta()` with the instance's current `data` and returns
   `acf_render_fields()` HTML — the same markup a post edit screen renders.
2. The HTML is injected and initialized with `acf.doAction( 'append', $node )`, so
   **every** field type works inside a block, including this plugin's repeater,
   gallery, flexible content, clone, and oEmbed fields. `acf_enqueue_scripts()` is
   called on `enqueue_block_editor_assets` so ACF's input JS/CSS are present.
3. On change (debounced 500 ms), the form is serialized and POSTed to
   `arge_block_save`, which returns the flat meta map; that becomes the `data`
   attribute. A failed save leaves the previous attribute value untouched — a
   network error must never blank out stored block data.
4. A toolbar button toggles to a `<ServerSideRender>` preview, which is the real
   `render_template` output. `mode` (`preview` / `edit` / `auto`) sets the initial
   state.

Rejected: reimplementing ACF's field UI in React (would not support our own field
types, and would be a second source of truth for values); rendering the form only
in `InspectorControls` (a repeater or gallery is unusable in a 280 px sidebar).

## Consequences

- A theme registers a block in `functions.php` and writes one PHP template. No
  React, no build step, no `block.json`.
- Block values are ACF Pro-compatible: the same `data` map, the same field types,
  the same `get_field()` semantics. Moving to ACF Pro needs no data migration.
- A block render is **incapable** of touching the database, by construction.
- No new plugin option is introduced (blocks are code-registered, like options
  pages), so `arge_uninstall()` needs no new prefix. Its existing `esc_like()` /
  `prepare()` hardening from D1 is untouched.

## Gaps vs ACF Pro (deliberate, and stated in the README)

- **No live preview-on-type.** The preview is `ServerSideRender`, refreshed when
  the `data` attribute changes (i.e. after the debounced save), not on every
  keystroke. ACF Pro re-renders through its own `acf/ajax/fetch-block` pipeline.
- **No InnerBlocks / `<InnerBlocks />` support.** `$content` is passed to templates
  for signature compatibility but is always empty.
- **No block preview *and* form side by side.** The editor shows one or the other,
  toggled from the block toolbar.
- **No `align_text` / `align_content` / `full_height` / `color` / `spacing`
  supports**, no `acf_block_version` 2/3 behaviours, and no block-level
  `parent`/`ancestor` args.
- **`post_types` is enforced through `allowed_block_types_all`**, so it applies to
  the block *inserter*; a block already in the content of a disallowed post type
  still renders.
- **The editor UI has not been exercised in a browser** in this slice: Docker /
  wp-env was unavailable, so the integration tests are written but not run and the
  JS is unverified end-to-end. The server-side render path — registration, the
  location rule, and the `get_field()` value resolution — is what the integration
  tests pin down, and it is the part that owns the data.
