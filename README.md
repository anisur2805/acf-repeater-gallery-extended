# ACF Repeater & Gallery Extended

A WordPress plugin that adds **Repeater** and **Gallery** custom field types to **ACF free** — features normally locked behind ACF Pro — plus power-user enhancements. Built test-first.

## Requirements

- PHP 8.1+
- WordPress 6.0+
- Advanced Custom Fields (free) 6.0+

The plugin self-deactivates with an admin notice if ACF is missing or incompatible. It never fatals.

## What ships in v0.1

- Plugin bootstrap with ACF ≥ 6.0 guard and lifecycle hooks.
- `Repeater (Extended)` field type registered in ACF free.
- `Gallery (Extended)` field type registered in ACF free with multi-select, min/max, return formats (array/URL/ID), and drag-to-reorder.
- ACF-compatible storage for repeater rows (`{field}` count, `{field}_{index}_{subfield}` values, reference keys).
- Server-side min/max row validation with ACF validation errors.
- Deterministic row reordering.
- Admin repeater UI with add/remove, move up/down, and drag-and-drop reorder.
- Repeater row power controls: duplicate row (deep copy), collapsed rows with a chosen sub field as the row label, collapse/expand-all, and a client-side row filter.
- Repeater grid editing (table layout): keyboard cell navigation (arrows/Tab/Enter), fill-down (Ctrl/Cmd+D), and multi-cell spreadsheet paste that maps a tab/newline block across rows and columns up to the row Max.
- Repeater editor pagination: a "Rows Per Page" setting paginates large repeaters in the admin only — the saved value and frontend reads always stay complete.
- Gallery inline per-image metadata: edit title, caption, alt text, description, and a link for each selected image. Native fields save to the attachment post (capability-checked per attachment); the field-scoped link is stored per post+field.
- Gallery library filters: restrict selection by allowed file types, min/max file size, and min/max dimensions — applied in the media picker and re-validated server-side on save (a violating image fails validation instead of being dropped).
- Gallery insert position (prepend/append) and return-format shaping (array/URL/ID) via the pure, unit-tested `Gallery\GalleryValue`.
- Gallery bulk operations: select images (or all) and apply a caption, alt text, and/or link across them in one action via a nonce + capability guarded endpoint that checks `edit_post` per attachment and returns a per-image success/failure report; deterministic bulk sort (filename/date/reverse) backed by the pure `Gallery\MetadataBatch`.
- Dynamic `arge/gallery` Gutenberg block: a server-rendered block renders a Gallery (Extended) field of the current post through the same `arge_render_gallery()` → `GalleryRenderer` code path as the template function and shortcode (identical output, no duplicate markup). Block attributes (field name, columns, lightbox, image size) are edited in an Inspector panel with a live server-side preview; the block renders empty when the field is empty.
- `oEmbed (Extended)` field type: embeds a URL's rich media via WordPress's native oEmbed. It stores the raw provider URL (so `get_field()` returns the URL and the formatted value returns the provider embed HTML via `wp_oembed_get()`), with configurable embed width/height, malformed-URL validation, and a live admin preview refreshed on blur through a nonce + capability guarded endpoint.
- `Clone (Extended)` field type: reuse existing field groups and/or individual fields inside another field group. Targets are picked in the field settings and saved instantly to a per-field option via a nonce + capability guarded endpoint. `Group` display renders the cloned fields in a labelled, collapsible group; `Seamless` renders them inline — and with "Prefix Field Names" off, also **stores** them unprefixed as parent-level siblings, so a plain `get_field( 'sub_name' )` works (ACF Pro seamless parity). Every other combination stores self-contained under `{clone_field_name}_{cloned_sub_name}` (plus ACF-style reference keys), so a clone can never overwrite a real field's value — see the note below.
- `Flexible Content (Extended)` field type: a repeater whose rows can each use a different named **layout**, each layout owning its own sub fields, display mode, and min/max. Add Row picks a layout from a menu; rows reorder (drag or keyboard), collapse/expand, duplicate, and remove. Storage matches ACF Pro, so `have_rows()`, `get_row_layout()`, and `get_sub_field()` work unchanged in templates — see below.
- **Options Pages:** register extra admin pages with `arge_add_options_page()` / `arge_add_options_sub_page()` whose field values are stored globally in `wp_options` and read with `get_field( 'x', 'option' )` — see below.
- **ACF Blocks:** register a Gutenberg block from a PHP config plus a render template with `arge_register_block_type()`, bind an ACF field group to it with the **Block** location rule, and read the block instance's own values with `get_field()` inside the template. No React required — see below (including the honest list of gaps vs ACF Pro).
- Unit tests for pure logic (`RowStore`, `RowRules`, `PasteMapper`, `GalleryValue`, `MetadataBatch`, `OEmbedValue`, `CloneConfig`, `LayoutStore`, `OptionsPageRegistry`, `BlockRegistry`).
- Integration tests for field registration and repeater save/load/validation.
- PHPCS, PHPStan, PHPUnit, and GitHub Actions CI scaffolding.

### Reading a Clone (Extended) value

The clone field always returns the assembled array:

```php
$hero = get_field( 'hero' );   // clone field named "hero"
echo $hero['hero_title'];      // "Prefix Field Names" on  (default)
echo $hero['title'];           // "Prefix Field Names" off
```

Storage follows the display mode and the "Prefix Field Names" setting
(`decisions/0010-clone-modes-and-storage.md`, amended by Slice E1):

- **Group display, or "Prefix Field Names" on:** values are stored
  self-contained under `{clone_name}_{sub_name}` (plus the ACF-style `_`-prefixed
  reference key), so the clone can never overwrite a real field's value.
- **Seamless display with "Prefix Field Names" off:** values are stored
  **unprefixed** as parent-level siblings (`{sub_name}` + `_{sub_name}`), so a
  plain `get_field( 'title' )` resolves the cloned value exactly like ACF Pro
  seamless. Two caveats, both matching ACF Pro: if a real field on the same
  screen shares a cloned subfield's name, the two write to the same meta row and
  the last save wins; keep "Prefix Field Names" on to avoid it. Values saved
  under the old prefixed keys (before switching modes) remain readable — reads
  fall back to the prefixed key, and old meta is never deleted.

Repeater (Extended) and Clone (Extended) fields cannot be cloned.

### Reading a Flexible Content (Extended) value

Rows are stored exactly as ACF Pro stores them — `{field}` holds the ordered array
of layout names, and each row's sub field values live under
`{field}_{index}_{sub_name}` — so the standard loop API works with no shims:

```php
if ( have_rows( 'sections' ) ) :
    while ( have_rows( 'sections' ) ) : the_row();
        if ( get_row_layout() === 'hero' ) :
            echo esc_html( get_sub_field( 'title' ) );
        elseif ( get_row_layout() === 'quote' ) :
            echo esc_html( get_sub_field( 'body' ) );
        endif;
    endwhile;
endif;
```

Two layouts may safely share a sub field name (both a `hero` and a `quote` can
have a `title`) — `get_sub_field()` resolves against the layout of the row you are
currently on. Min/max, overall and per layout, is enforced server-side as a
validation error; rows are never silently dropped.

**Limitation:** a layout cannot contain another Repeater (Extended) or Flexible
Content (Extended) field. See `decisions/0011-flexible-content-layout-storage.md`.

### Options Pages

Register a page from your theme's `functions.php`:

```php
add_action( 'acf/init', function () {
    if ( ! function_exists( 'arge_add_options_page' ) ) {
        return;
    }

    arge_add_options_page( [
        'page_title' => 'Site Settings',
        'menu_title' => 'Site Settings',
        'menu_slug'  => 'site-settings',
        'capability' => 'manage_options', // default: edit_posts
        'icon_url'   => 'dashicons-admin-generic',
        'position'   => 58,
        'redirect'   => false,            // true = redirect to the first sub page
    ] );

    // Nests under the first registered options page unless you pass parent_slug.
    arge_add_options_sub_page( [
        'page_title' => 'Header',
        'menu_title' => 'Header',
        'menu_slug'  => 'site-settings-header',
        'capability' => 'manage_options',
    ] );
} );
```

Then edit a field group and set its location rule to **Forms → Options Page → is
equal to → Site Settings**. The fields appear on the page, and the values are
stored globally in `wp_options` (as `options_{field_name}`, exactly like ACF Pro),
so you read them anywhere with the `option` post ID:

```php
echo esc_html( get_field( 'company_phone', 'option' ) );
the_field( 'company_phone', 'option' );
```

Saving is guarded by the page's capability **and** a nonce, and runs through ACF's
own validation before any value is written. Uninstalling the plugin removes its
own configuration options only — **never** the field values an options page saved.
See `decisions/0012-options-pages.md`.

### ACF Blocks

Register a block from your theme's `functions.php`:

```php
add_action( 'init', function () {
    if ( ! function_exists( 'arge_register_block_type' ) ) {
        return;
    }

    arge_register_block_type( [
        'name'            => 'testimonial',        // becomes arge/testimonial
        'title'           => 'Testimonial',
        'description'     => 'A customer testimonial.',
        'category'        => 'widgets',
        'icon'            => 'format-quote',
        'keywords'        => [ 'quote', 'review' ],
        'post_types'      => [ 'post', 'page' ],   // optional: inserter restriction
        'mode'            => 'preview',            // auto | preview | edit
        'render_template' => 'blocks/testimonial.php', // relative to the theme
        // …or 'render_callback' => 'my_render_testimonial',
        'enqueue_style'   => get_stylesheet_directory_uri() . '/blocks/testimonial.css',
        'example'         => [ 'attributes' => [ 'data' => [ 'quote' => 'Great!' ] ] ],
    ] );
}, 5 );
```

Then edit a field group and set its location rule to **Forms → Block → is equal to
→ Testimonial**. The field group's fields now belong to each *block instance*.

**The `render_template` contract.** The template is plain theme PHP — it runs as-is,
exactly like ACF Pro's, so **escaping its own output is the template's
responsibility**. It receives four variables:

| Variable | What it is |
| --- | --- |
| `$block` | `id`, `name`, `title`, `data`, `mode`, `align`, `className`, `anchor`, `is_preview`, `supports` |
| `$content` | InnerBlocks content — always empty (see the gaps below) |
| `$is_preview` | `true` when rendering the editor preview |
| `$post_id` | The block instance's synthetic ACF post ID (`block_…`) |

Inside it, ACF's whole template API resolves against **this block instance**:

```php
<?php // blocks/testimonial.php ?>
<blockquote id="<?php echo esc_attr( $block['anchor'] ); ?>"
            class="testimonial <?php echo esc_attr( $block['className'] ); ?>">
    <p><?php echo esc_html( (string) get_field( 'quote' ) ); ?></p>
    <cite><?php the_field( 'author' ); ?></cite>

    <?php if ( have_rows( 'ratings' ) ) : ?>
        <ul>
        <?php while ( have_rows( 'ratings' ) ) : the_row(); ?>
            <li><?php echo esc_html( (string) get_sub_field( 'stars' ) ); ?></li>
        <?php endwhile; ?>
        </ul>
    <?php endif; ?>
</blockquote>
```

**Where the values live.** In the block's attributes (i.e. in `post_content`), never
in post meta — the same `data` map ACF Pro writes:

```html
<!-- wp:arge/testimonial {"data":{"quote":"Great!","_quote":"field_abc123"}} /-->
```

On render, the plugin mints a synthetic ACF post ID (`block_…`) and hands that map
to ACF's in-memory meta store (`acf_setup_meta()`), which is what makes a bare
`get_field( 'quote' )` resolve to the block rather than the surrounding post. Because
ACF registers no meta location for the `block` post-ID type, **a block render is
incapable of reading from or writing to the database.** See
`decisions/0013-acf-blocks-framework.md` for the full mechanism.

**Editing.** In the editor, the block shows ACF's real, server-rendered field form
(so repeater, gallery, flexible content, clone and oEmbed fields all work inside a
block), and a toolbar button toggles to a server-side render preview. Both the form
render and the value save go through nonce + `edit_posts` guarded endpoints.

**Gaps vs ACF Pro — what is *not* built:**

- No live preview-on-type: the preview refreshes after the (debounced) value save, not on every keystroke.
- No InnerBlocks. `$content` is always empty.
- The editor shows the field form **or** the preview, not both at once.
- No `align_text` / `align_content` / `full_height` / colour / spacing supports, and no `parent`/`ancestor` args.
- `post_types` restricts the block **inserter**; a block already present in a disallowed post type still renders.
- The editor UI was not exercised in a browser in this release (no Docker available); the server render, the location rule, and the value resolution are covered by integration tests.

## Installation

1. Clone or unzip into `wp-content/plugins/acf-repeater-gallery-extended`.
2. Run `composer install`.
3. Activate the plugin in wp-admin.

## Development

```bash
# PHP unit tests + static gates
composer install
composer run test:unit
composer run lint:php
composer run static:php

# JS/CSS build and lint (requires npm)
npm install
npm run build
npm run lint:js
npm run lint:css

# Integration tests (requires Docker + wp-env)
npx wp-env start
npm run test:integration
npx wp-env stop
```

## Architecture

- `src/Plugin.php` wires ACF field-type registration.
- `src/Fields/RepeaterField.php` implements the repeater field type.
- `src/Fields/GalleryField.php` implements the gallery field type.
- `src/Fields/OEmbedField.php` implements the oEmbed field type (raw-URL value, `wp_oembed_get()` formatted embed).
- `src/Fields/CloneField.php` implements the clone field type (option-backed targets, `resolve_clone_fields()` as the single source of truth for every value-lifecycle method).
- `src/Blocks/Blocks.php` + `src/Blocks/BlockLocation.php` + pure `src/Blocks/BlockRegistry.php` implement the ACF Blocks framework (`arge_register_block_type()`, the `block` ACF location rule, and the `acf_setup_meta()`-based value resolution that makes `get_field()` inside a block template read the block's attributes).
- `src/Admin/Ajax.php` holds the nonce + capability guarded admin-ajax endpoints (repeater subfield save, gallery bulk metadata apply, oEmbed preview, clone target save, flexible layout save, block form render + block value save).
- `src/Frontend/Shortcode.php` (`[arge_gallery]`) and `src/Frontend/Block.php` + `src/Frontend/block.json` (dynamic `arge/gallery` block) are the frontend consumers; both render through the shared `Gallery\GalleryRenderer` / `arge_render_gallery()` path.
- `src/Repeater/RowStore.php`, `src/Repeater/RowRules.php`, `src/Repeater/PasteMapper.php`, `src/Gallery/GalleryValue.php`, `src/Gallery/MetadataBatch.php`, `src/OEmbed/OEmbedValue.php`, `src/Cloner/CloneConfig.php`, `src/Flexible/LayoutStore.php`, `src/Options/OptionsPageRegistry.php`, and `src/Blocks/BlockRegistry.php` are pure, unit-tested classes (`Clone` is a PHP reserved word, hence the `Cloner` namespace).
- `assets/src/admin/repeater/` and `assets/src/admin/gallery/` contain the admin JS/CSS source.
- `build/` contains the built admin assets.

## License

GPL-2.0-or-later
