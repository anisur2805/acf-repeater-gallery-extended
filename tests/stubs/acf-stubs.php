<?php

declare( strict_types = 1 );

// Minimal stubs for PHPStan analysis of ACF public APIs.

if ( ! class_exists( 'acf_field' ) ) {
    /**
     * @phpstan-type FieldConfig array<string, mixed>
     */
    class acf_field {

        public string $name = '';
        public string $label = '';
        public string $category = '';
        public array $defaults = [];
        public bool $have_rows = false;

        // NOTE: value lifecycle methods (load_value/update_value/
        // format_value/validate_value) are deliberately NOT declared here.
        // Real ACF hooks them via method_exists() and core field classes
        // often omit them — declaring them on the stub hides fatal
        // "call to undefined method" bugs from PHPStan.
        public function initialize(): void {}
        public function render_field_settings( array $field ): void {}
        public function render_field( array $field ): void {}
        public function input_admin_enqueue_scripts(): void {}
    }
}

if ( ! function_exists( 'acf_register_field_type' ) ) {
    /**
     * @param class-string<acf_field> $class_name
     * @return bool
     */
    function acf_register_field_type( string $class_name ): bool {
        return true;
    }
}

if ( ! function_exists( 'acf_render_field_wrap' ) ) {
    /**
     * @param array<string, mixed> $field
     * @param string               $el
     * @return void
     */
    function acf_render_field_wrap( array $field, string $el = 'div' ): void {}
}

if ( ! function_exists( 'acf_validate_field' ) ) {
    /**
     * @param array<string, mixed> $field
     * @return array<string, mixed>
     */
    function acf_validate_field( array $field = [] ): array {
        return $field;
    }
}

if ( ! function_exists( 'acf_render_field_setting' ) ) {
    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $setting
     * @param bool                 $global
     * @return void
     */
    function acf_render_field_setting( array $field, array $setting, bool $global = false ): void {}
}

if ( ! function_exists( 'acf_get_field_types' ) ) {
    /**
     * @return array<string, array<string, mixed>>
     */
    function acf_get_field_types(): array {
        return [];
    }
}

if ( ! function_exists( 'acf_validate_value' ) ) {
    /**
     * @param mixed      $value
     * @param array<string, mixed> $field
     * @param string     $input
     * @return true|string
     */
    function acf_validate_value( $value, array $field, string $input ) {}
}

if ( ! function_exists( 'acf_get_field_type' ) ) {
    /**
     * @param string $name
     * @return acf_field|null
     */
    function acf_get_field_type( string $name ): ?acf_field {
        return null;
    }
}

if ( ! function_exists( 'acf_format_value' ) ) {
    /**
     * @param mixed                $value
     * @param int|string           $post_id
     * @param array<string, mixed> $field
     * @return mixed
     */
    function acf_format_value( $value, $post_id, array $field ): mixed {
        return $value;
    }
}

if ( ! function_exists( 'get_field' ) ) {
    /**
     * @param string               $selector
     * @param int|string           $post_id
     * @param bool                 $format_value
     * @return mixed
     */
    function get_field( string $selector, $post_id = false, bool $format_value = true ): mixed {
        return null;
    }
}

if ( ! function_exists( 'acf_get_form_data' ) ) {
    /**
     * @param string $name
     * @return mixed
     */
    function acf_get_form_data( string $name ) {
        return null;
    }
}

if ( ! function_exists( 'acf_get_field_groups' ) ) {
    /**
     * @param array<string, mixed> $filter
     * @return array<int, array<string, mixed>>
     */
    function acf_get_field_groups( array $filter = [] ): array {
        return [];
    }
}

if ( ! function_exists( 'acf_get_fields' ) ) {
    /**
     * @param array<string, mixed>|string|int $parent
     * @return array<int, array<string, mixed>>
     */
    function acf_get_fields( $parent ): array {
        return [];
    }
}

if ( ! function_exists( 'acf_get_field' ) ) {
    /**
     * @param string|int $id
     * @return array<string, mixed>|false
     */
    function acf_get_field( $id = 0 ) {
        return false;
    }
}

if ( ! function_exists( 'acf_get_loop' ) ) {
    /**
     * @param string      $i
     * @param string|null $key
     * @return array<string, mixed>|false|mixed
     */
    function acf_get_loop( string $i = 'active', ?string $key = null ) {
        return false;
    }
}

if ( ! class_exists( 'ACF_Location' ) ) {
    /**
     * ACF 6 location type base class (includes/locations/abstract-acf-location.php).
     * Subclassed by ARGE\Options\OptionsPageLocation and registered with
     * acf_register_location_type().
     */
    abstract class ACF_Location {

        public string $name = '';
        public string $label = '';
        public string $category = 'post';
        public bool $public = true;
        public string $object_type = '';
        public string $object_subtype = '';

        public function initialize() {}

        /**
         * @param array<string, mixed> $rule
         * @param array<string, mixed> $screen
         * @param array<string, mixed> $field_group
         * @return bool
         */
        public function match( $rule, $screen, $field_group ) {
            return false;
        }

        /**
         * @param array<string, mixed> $rule
         * @return array<string, string>
         */
        public function get_values( $rule ) {
            return [];
        }

        /**
         * @param mixed                $value
         * @param array<string, mixed> $rule
         * @return bool
         */
        public function compare_to_rule( $value, $rule ) {
            return false;
        }
    }
}

if ( ! function_exists( 'acf_register_location_type' ) ) {
    /**
     * @param class-string<ACF_Location> $class_name
     * @return ACF_Location|false
     */
    function acf_register_location_type( string $class_name ) {
        return false;
    }
}

if ( ! function_exists( 'acf_get_location_type' ) ) {
    /**
     * @param string $name
     * @return ACF_Location|null
     */
    function acf_get_location_type( string $name ): ?ACF_Location {
        return null;
    }
}

if ( ! function_exists( 'acf_form_data' ) ) {
    /**
     * @param array<string, mixed> $data
     * @return void
     */
    function acf_form_data( array $data = [] ): void {}
}

if ( ! function_exists( 'acf_render_fields' ) ) {
    /**
     * @param array<int, array<string, mixed>> $fields
     * @param int|string                       $post_id
     * @param string                           $el
     * @param string                           $instruction
     * @return void
     */
    function acf_render_fields( array $fields, $post_id = 0, string $el = 'div', string $instruction = 'label' ): void {}
}

if ( ! function_exists( 'acf_save_post' ) ) {
    /**
     * @param int|string                $post_id
     * @param array<string, mixed>|null $values
     * @return bool
     */
    function acf_save_post( $post_id = 0, ?array $values = null ): bool {
        return true;
    }
}

if ( ! function_exists( 'acf_validate_save_post' ) ) {
    /**
     * @param bool $show_errors
     * @return bool
     */
    function acf_validate_save_post( bool $show_errors = false ): bool {
        return true;
    }
}

if ( ! function_exists( 'acf_get_validation_errors' ) ) {
    /**
     * @return array<int, array<string, mixed>>|false
     */
    function acf_get_validation_errors() {
        return false;
    }
}

if ( ! function_exists( 'acf_setup_meta' ) ) {
    /**
     * Seed ACF's in-memory meta store for a post_id (includes/local-meta.php).
     * Returns the flattened meta map — captured via a simulated save when $meta
     * is field-key-keyed (a raw form POST), or $meta verbatim when it is already
     * name-keyed. Used by ARGE\Blocks to resolve get_field() inside a block.
     *
     * @param array<string, mixed> $meta
     * @param int|string           $post_id
     * @param bool                 $is_main
     * @return array<string, mixed>
     */
    function acf_setup_meta( array $meta = [], $post_id = 0, bool $is_main = false ): array {
        return $meta;
    }
}

if ( ! function_exists( 'acf_reset_meta' ) ) {
    /**
     * Remove a post_id from ACF's in-memory meta store.
     *
     * @param int|string $post_id
     * @return void
     */
    function acf_reset_meta( $post_id = 0 ): void {}
}

if ( ! function_exists( 'acf_enqueue_scripts' ) ) {
    /**
     * @param array<string, mixed> $args
     * @return void
     */
    function acf_enqueue_scripts( array $args = [] ): void {}
}

if ( ! defined( 'ACF_VERSION' ) ) {
    define( 'ACF_VERSION', '6.0' );
}
