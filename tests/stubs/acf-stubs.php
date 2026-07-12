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

if ( ! defined( 'ACF_VERSION' ) ) {
    define( 'ACF_VERSION', '6.0' );
}
