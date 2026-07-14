<?php

declare( strict_types = 1 );

namespace ARGE;

use ARGE\Admin\Ajax;
use ARGE\Admin\Assets;
use ARGE\Blocks\Blocks;
use ARGE\Fields\CloneField;
use ARGE\Fields\FlexibleContentField;
use ARGE\Fields\GalleryField;
use ARGE\Fields\OEmbedField;
use ARGE\Fields\RepeaterField;
use ARGE\Frontend\Block;
use ARGE\Frontend\Shortcode;
use ARGE\Options\OptionsPage;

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
        ( new Block() )->register();
        ( new Blocks() )->register();
        ( new OptionsPage() )->register();

        if ( is_admin() ) {
            ( new Assets() )->init();
            ( new Ajax() )->register();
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
        acf_register_field_type( OEmbedField::class );
        acf_register_field_type( CloneField::class );
        acf_register_field_type( FlexibleContentField::class );
    }
}
