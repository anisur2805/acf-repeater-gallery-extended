<?php

declare( strict_types = 1 );

namespace ARGE;

use ARGE\Admin\Assets;
use ARGE\Fields\GalleryField;
use ARGE\Fields\RepeaterField;
use ARGE\Frontend\Shortcode;

/**
 * Main plugin class.
 */
final class Plugin {

    private static ?Plugin $instance = null;

    public static function instance(): Plugin {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    private function __construct() {}

    public function init(): void {
        add_action( 'acf/include_field_types', [ $this, 'register_field_types' ] );

        ( new Shortcode() )->register();

        if ( is_admin() ) {
            ( new Assets() )->init();
            add_action( 'wp_ajax_arge_save_subfields', [ $this, 'ajax_save_subfields' ] );
        }
    }

    /**
     * AJAX endpoint: save repeater subfield definitions to an option.
     * Called directly by the field settings JS on every add/remove,
     * completely bypassing ACF's field save pipeline.
     *
     * @return void
     */
    public function ajax_save_subfields(): void {
        check_ajax_referer( 'arge_subfields', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }

        $field_key = isset( $_POST['field_key'] )
            ? sanitize_text_field( wp_unslash( $_POST['field_key'] ) )
            : '';
        $raw_json  = isset( $_POST['defs'] )
            ? wp_unslash( $_POST['defs'] )  // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            : '[]';
        $defs      = json_decode( $raw_json, true );

        if ( '' === $field_key || ! is_array( $defs ) ) {
            wp_send_json_error();
        }

        // Sanitize and whitelist each subfield definition.
        $allowed_types = [
            'text',
            'textarea',
            'number',
            'email',
            'url',
            'select',
            'checkbox',
            'radio',
            'true_false',
            'date_picker',
            'color_picker',
            'wysiwyg',
            'image',
            'file',
        ];
        $sanitized = array_slice( $defs, 0, 50 ); // Cap at 50 subfields.
        $cleaned   = [];

        foreach ( $sanitized as $def ) {
            if ( ! is_array( $def ) ) {
                continue;
            }
            $name  = isset( $def['name'] ) ? sanitize_key( $def['name'] ) : '';
            $label = isset( $def['label'] ) ? sanitize_text_field( $def['label'] ) : $name;
            $type  = isset( $def['type'] ) && in_array( $def['type'], $allowed_types, true )
                ? $def['type']
                : 'text';
            $key   = isset( $def['key'] ) && preg_match( '/^field_[a-z0-9]+$/', $def['key'] )
                ? $def['key']
                : 'field_' . substr( md5( $field_key . $name ), 0, 16 );

            if ( '' === $name ) {
                continue;
            }

            $cleaned[] = compact( 'name', 'label', 'type', 'key' );
        }

        update_option( 'arge_repeater_subfields_' . $field_key, $cleaned );
        wp_send_json_success();
    }

    /**
     * Register custom ACF field types.
     *
     * @return void
     */
    public function register_field_types(): void {
        acf_register_field_type( RepeaterField::class );
        acf_register_field_type( GalleryField::class );
    }
}
