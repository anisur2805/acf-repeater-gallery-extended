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
