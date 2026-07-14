# 0012 — Options Pages: location rule, value storage, and uninstall safety

Status: accepted
Slice: D1 (Options Pages)
Date: 2026-07-13

## Context

Slice D1 adds ACF Pro's Options Pages: extra admin pages whose ACF field values
are stored **globally** in `wp_options` (not post meta) and read with
`get_field( 'x', 'option' )`. It is the first non-field-type subsystem, and it
raises three decisions that are not obvious.

**1. ACF free ships no "Options Page" location rule.** A field group cannot be
assigned to an options page out of the box, so we have to add the rule ourselves.
Reading ACF 6's `includes/locations.php` there are two extension points:

- the legacy filter trio `acf/location/rule_types`, `acf/location/rule_values/type=…`,
  `acf/location/rule_match/type=…` (the ACF 5.0-era API, still supported via
  `ACF_Legacy_Location`); and
- `acf_register_location_type( $class_name )` (since 5.9), taking a class that
  extends `ACF_Location` and implements `match()` / `get_values()`.

**2. Where values live.** ACF's own value API already understands a `post_id` of
`option` / `options`: `acf_get_valid_post_id()` normalizes `option` → `options`,
and `acf_update_value()` / `acf_get_value()` then write and read
`options_{field_name}` (value) and `_options_{field_name}` (field-key reference)
rows in `wp_options`. Hand-writing those rows would be both redundant and fragile.

**3. The uninstall/data-loss tension.** PRD §7 says uninstall removes plugin
**options** only and never field values — but options-page field values *are*
option rows. `arge_uninstall()` deletes with `LIKE` patterns, and in SQL `LIKE`
the `_` character is a single-character **wildcard**, so `'arge_%'`-shaped
patterns are wider than they look. Getting this wrong silently destroys user data.

## Decision

**Location rule: `acf_register_location_type()` with an `ACF_Location` subclass.**
`ARGE\Options\OptionsPageLocation` (name `options_page`, category `forms`) is
registered on `acf/init` — late enough that `ACF_Location` exists before the
subclass autoloads. `acf_register_location_type()` only needs a class-string, so
the class stays namespaced and PSR-4 autoloaded. We do **not** use the legacy
filter trio: it is three coupled hooks reimplementing what one class expresses,
and the class API is what ACF 6's own rules use. Registration is skipped when a
location type named `options_page` already exists (ACF Pro ships one; registering
a duplicate name triggers `_doing_it_wrong()`).

With the type registered, `acf_get_field_groups( [ 'options_page' => $slug ] )`
returns exactly the groups assigned to that page, because ACF turns that filter
into the screen args passed to `OptionsPageLocation::match()`. `match()` returns
false whenever the screen carries no `options_page` key, so an options-page group
can never leak onto a post edit screen.

**Values: routed through ACF's API with post_id `options`.** The save handler
calls `acf_validate_save_post()` then `acf_save_post( 'options' )`; the render
calls `acf_render_fields( $fields, 'options' )`. No option row is written by
hand. Consequence: `get_field( 'x', 'option' )` and `the_field( 'x', 'option' )`
work with no extra code, and the data is byte-compatible with ACF Pro's.

**Form rendering: `acf_get_field_groups()` + `acf_render_fields()`, not
`acf_form()`.** `acf_form()` / `acf_form_head()` are ACF's *front-end* form API;
they add their own submit/redirect/`acf_save_post()` handling that we would have
to talk out of doing the wrong thing inside wp-admin. Instead the page renders
its own `<form>` with `acf_form_data( [ 'screen' => 'options', 'post_id' =>
'options', 'validation' => true ] )` (which gives us ACF's client-side validation
and tells its JS which post_id it edits) and one postbox per field group. ACF's
admin JS/CSS come from `acf_enqueue_scripts()` on the page's `load-{$hook}` hook,
the same call ACF's own user/front-end forms make — which also fires
`acf/input/admin_enqueue_scripts`, so this plugin's own field assets load and
repeater/gallery/flexible fields work on an options page.

**Security.** The declared `capability` gates the page three times: WordPress gates
the menu entry, `render()` re-checks it, and `save()` re-checks it *after*
verifying the nonce (a valid nonce is not authority). The save verifies a
per-page nonce (`arge_save_options_{slug}` / `arge_options_nonce`) with
`check_admin_referer()` before anything is written. A successful save
post/redirect/gets back to the page with `arge-options-saved=1`; a validation
failure writes nothing and renders ACF's errors as notices.

**Uninstall: config prefixes only, with `esc_like()`-escaped underscores.**
`arge_uninstall()` deletes `arge_version` plus rows matching
`arge_repeater_subfields_%`, `arge_clone_targets_%`, `arge_flexible_layouts_%`.
Checked against options-page field values, which ACF names `options_{field_name}`
and `_options_{field_name}`:

- Every deletion prefix begins with the literal `arge_`. An ACF option-value row
  begins with `options_` or `_options_`. `arge` ≠ `opti` / `_opt` at any of the
  first four characters, so **no ACF option-value row can match any pattern**,
  even for a field named e.g. `arge_repeater_subfields_x` (its row would be
  `options_arge_repeater_subfields_x`, which does not start with `arge`).
- Even so, the `_` wildcard is now escaped with `$wpdb->esc_like()` and the query
  goes through `$wpdb->prepare()`. `arge_repeater_subfields_%` previously also
  matched e.g. `argeXrepeaterYsubfieldsZ…`; it now matches only literal
  underscores. Strictly narrower, so no intended row stops being cleaned up.

The registry itself is code-only (a theme calls `arge_add_options_page()` from
`functions.php`); no options page is ever persisted to the database, so the slice
adds no new option row for uninstall to clean up.

## Consequences

- Field groups can be located to an options page from the field-group editor
  ("Forms → Options Page"), with every registered page in the value dropdown plus
  "All".
- `get_field( 'x', 'option' )` / `the_field( 'x', 'option' )` work, and the stored
  rows are the same ones ACF Pro would write — migrating to Pro later needs no
  data migration.
- Sub-pages with no explicit `parent_slug` inherit the first registered top-level
  options page. If none exists, the page stays **top-level** rather than being
  attached to a guessed parent (a wrong parent hides the page entirely).
- A parent page with `redirect => true` (the default) and at least one sub-page
  redirects to its first sub-page, matching ACF; set `redirect => false` to give
  the parent its own fields.
- We own the `options_page` location name. If ACF Pro is later activated
  alongside this plugin, our registration steps aside and Pro's rule takes over —
  the *values* stay readable either way, because both write the same option rows.
- Not implemented (deliberately, out of slice scope): the `post_id` arg (every
  page saves to `options`), `update_button` / `updated_message` strings, and an
  autoload toggle. Adding them later is additive.
