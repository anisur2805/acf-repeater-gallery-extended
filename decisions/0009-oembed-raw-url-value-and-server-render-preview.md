# 0009 — oEmbed field: raw-URL value semantics and server-render + AJAX preview

Status: accepted
Slice: C1 (FR-OEMBED)

## Context

Slice C1 adds `oembed_ext`, the first brand-new field type (Repeater and Gallery
were ACF-Pro-parity migrations). It embeds a URL's rich media using WordPress's
native oEmbed. Two non-obvious calls shaped the implementation.

## Decision 1 — Store the raw URL, resolve embed HTML in `format_value`

The stored value is the raw provider URL, not the embed markup. `get_field()`
(unformatted load) returns the URL unchanged; `format_value()` resolves it to the
provider embed HTML via WordPress's native `wp_oembed_get()`.

Why: this mirrors ACF Pro's own oEmbed field exactly, so themes written against
ACF Pro keep working. It also keeps the source of truth a small, portable value
(the URL) rather than a large chunk of provider HTML that can go stale, and it
lets every read decide whether it wants the URL or the rendered embed. An empty
or non-embeddable URL formats to an empty string — never a PHP notice.

Escaping follows the value split: the URL is sanitized with `esc_url_raw` on save
and escaped with `esc_url` in the admin input; the embed HTML is WordPress's own
trusted oEmbed provider markup, rendered inside a contained `.arge-oembed__preview`
wrapper (the same trust boundary ACF Pro relies on). Validation rejects malformed
or non-http(s) URLs up front with the pure `OEmbed\OEmbedValue::looksLikeUrl()`,
so a bad URL fails fast without a network round-trip.

## Decision 2 — Server-render the preview on load, refresh on blur via AJAX

The preview is rendered server-side by `render_field()` (calling `wp_oembed_get()`)
on every page load — that is the single source of truth. The admin JS
(`assets/src/admin/oembed/OEmbedApp.js`) only refreshes the preview on blur/change
of the URL input, by POSTing to the nonce + capability guarded `arge_oembed_preview`
endpoint in `src/Admin/Ajax.php` and swapping in the returned HTML.

Why: rendering on load means the field is correct with JavaScript disabled and the
client never has to reimplement provider resolution — the AJAX endpoint returns the
same `wp_oembed_get()` markup the server render produces. The endpoint verifies the
`arge_oembed_preview` nonce and `current_user_can( 'edit_post', $post_id )` for the
edited post (falling back to `edit_posts` in the field-group editor, where no post
exists), matching the plugin's other admin-ajax writes (decisions/0007). The JS
ignores stale responses (a newer edit supersedes an in-flight request) so the
preview never flickers to an outdated embed.

## Consequence for later field-type slices

Registering a new field type is deliberately mechanical, and C1 confirms the
recipe the Clone and Flexible Content slices will follow:

- one line in `Plugin::register_field_types()` — `acf_register_field_type(...)`;
  nothing else is auto-discovered.
- admin assets need exactly two edits: a webpack entry in `webpack.config.js` and
  an `enqueue_script_set()` call in `src/Admin/Assets.php` (the field type's own
  `input_admin_enqueue_scripts()` stays empty by design).
- pure logic goes in a WP-free `src/<Type>/` class with unit tests (mirroring
  `Repeater\RowRules` / `Gallery\GalleryValue`); thin glue is covered by
  integration tests.
- new **WordPress core** functions (like `wp_oembed_get`) need no stub — they are
  covered by `php-stubs/wordpress-stubs`; only ACF/plugin globals must be
  hand-stubbed for PHPStan.
