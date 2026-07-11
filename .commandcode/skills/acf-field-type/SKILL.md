# Skill: ACF Field Type

Register custom field types in ACF free using only the public ACF field-type API.

## When to use

Any time you add or modify a custom field type in this plugin.

## Rules

- **Clean-room.** Use only `acf_register_field_type`, the `acf_field` base class, and documented ACF hooks/filters. Never copy or adapt ACF Pro source.
- **Namespace type names.** Use `repeater_ext` and `gallery_ext` to avoid collision with ACF Pro.
- **Extend `acf_field`.** Override only what you need:
  - `initialize()` — set `name`, `label`, `category`, `defaults`.
  - `render_field_settings()` — add field options in the ACF field editor.
  - `render_field()` — output the admin input HTML.
  - `load_value()` — transform stored meta to PHP value.
  - `update_value()` — transform PHP value to stored meta.
  - `format_value()` — transform value for frontend output.
  - `validate_value()` — return error string or `true`.
  - `input_admin_enqueue_scripts()` — enqueue JS/CSS for the field input.

## Minimal scaffold

```php
<?php

namespace ARGE\Fields;

class RepeaterField extends \acf_field {

    public function initialize(): void {
        $this->name     = 'repeater_ext';
        $this->label    = __( 'Repeater (Extended)', 'acf-repeater-gallery-extended' );
        $this->category = 'layout';
        $this->defaults = [
            'min'          => 0,
            'max'          => 0,
            'layout'       => 'table',
            'button_label' => __( 'Add Row', 'acf-repeater-gallery-extended' ),
            'sub_fields'   => [],
        ];
    }

    public function render_field( array $field ): void {
        // Admin input HTML.
    }

    public function render_field_settings( array $field ): void {
        // Field option inputs.
    }

    public function load_value( $value, $post_id, array $field ): mixed {
        return $value;
    }

    public function update_value( $value, $post_id, array $field ): mixed {
        return $value;
    }

    public function validate_value( $valid, $value, $field, $input ): mixed {
        return $valid;
    }
}
```

## Registration

Register during `acf/include_field_types`:

```php
add_action( 'acf/include_field_types', function (): void {
    acf_register_field_type( \ARGE\Fields\RepeaterField::class );
    acf_register_field_type( \ARGE\Fields\GalleryField::class );
} );
```

## Testing checklist

- [ ] Field type appears in `acf_get_field_types()`.
- [ ] `name`, `label`, `category`, `defaults` are set.
- [ ] Save/load round-trips through ACF APIs.
- [ ] Validation returns ACF errors, not silent fixes.
