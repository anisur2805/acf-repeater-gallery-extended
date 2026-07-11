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
            add_action( 'acf/save_post', [ $this, 'save_repeater_subfields' ] );
        }
    }

    /**
     * Persist repeater subfield definitions to a dedicated option when a
     * field group is saved. ACF's own data pipeline does not reliably
     * carry arbitrary custom settings through to the database, so the
     * subfield editor writes them to $_POST under our textarea name and
     * this hook reads them back out.
     *
     * @param int|string $post_id Post ID (unused — field groups save to options).
     * @return void
     */
    // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
    public function save_repeater_subfields( $post_id = 0 ): void {
        // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
        if ( ! function_exists( 'acf_verify_nonce' ) || ! acf_verify_nonce( 'input' ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
        if ( empty( $_POST['acf_fields'] ) || ! is_array( $_POST['acf_fields'] ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended
        foreach ( $_POST['acf_fields'] as $field_key => $field_data ) {
            if ( ! is_array( $field_data ) || ! isset( $field_data['editor_subfields'] ) ) {
                continue;
            }

            $field_key = sanitize_text_field( $field_key );
            $raw       = wp_unslash( $field_data['editor_subfields'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $defs      = json_decode( $raw, true );

            if ( ! is_array( $defs ) ) {
                $defs = [];
            }

            update_option( 'arge_repeater_subfields_' . $field_key, $defs );
        }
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
