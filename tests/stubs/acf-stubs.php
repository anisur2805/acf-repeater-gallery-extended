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

        public function initialize(): void {}
        public function render_field_settings( array $field ): void {}
        public function render_field( array $field ): void {}
        public function load_value( $value, $post_id, array $field ): mixed { return $value; }
        public function update_value( $value, $post_id, array $field ): mixed { return $value; }
        public function format_value( $value, $post_id, array $field ): mixed { return $value; }
        public function validate_value( $valid, $value, $field, $input ): mixed { return $valid; }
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

if ( ! defined( 'ACF_VERSION' ) ) {
    define( 'ACF_VERSION', '6.0' );
}
