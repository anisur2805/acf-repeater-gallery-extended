<?php
/**
 * Plugin Name: ACF Repeater & Gallery Extended
 * Plugin URI:  https://github.com/anisurrahman/acf-repeater-gallery-extended
 * Description: Adds Repeater and Gallery field types to ACF free with power-user enhancements.
 * Version:     0.1.2
 * Author:      Anisur Rahman
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: acf-repeater-gallery-extended
 * Domain Path: /languages
 * Requires PHP: 8.1
 * Requires at least: 6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ARGE_VERSION', '0.1.2' );
define( 'ARGE_MIN_ACF_VERSION', '6.0' );
define( 'ARGE_PLUGIN_FILE', __FILE__ );
define( 'ARGE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ARGE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Load plugin textdomain.
 *
 * @return void
 */
function arge_load_textdomain(): void {
    load_plugin_textdomain(
        'acf-repeater-gallery-extended',
        false,
        dirname( plugin_basename( ARGE_PLUGIN_FILE ) ) . '/languages'
    );
}
add_action( 'plugins_loaded', 'arge_load_textdomain' );

/**
 * Autoloader.
 */
if ( file_exists( ARGE_PLUGIN_DIR . 'vendor/autoload.php' ) ) {
    require_once ARGE_PLUGIN_DIR . 'vendor/autoload.php';
}

/**
 * Template tag: render a gallery field to escaped HTML.
 *
 * @param string               $field_name Gallery field name.
 * @param array<string, mixed> $args       columns, lightbox, size, link_size, post_id.
 * @return string HTML, or '' when empty/missing.
 */
function arge_render_gallery( string $field_name, array $args = [] ): string {
    $post_id = isset( $args['post_id'] ) && '' !== (string) $args['post_id']
        ? (int) $args['post_id']
        : (int) get_the_ID();

    if ( $post_id <= 0 || ! function_exists( 'get_field' ) ) {
        return '';
    }

    $ids = get_field( $field_name, $post_id, false );
    if ( ! is_array( $ids ) ) {
        return '';
    }

    return \ARGE\Gallery\GalleryRenderer::render( $ids, $args );
}

/**
 * Check whether ACF (free) >= 6.0 is active.
 *
 * @return bool
 */
function arge_is_acf_active(): bool {
    if ( ! class_exists( 'ACF' ) ) {
        return false;
    }

    if ( ! defined( 'ACF_VERSION' ) ) {
        return false;
    }

    return version_compare( ACF_VERSION, ARGE_MIN_ACF_VERSION, '>=' );
}

/**
 * Admin notice when ACF is missing or incompatible.
 *
 * @return void
 */
function arge_acf_missing_notice(): void {
    $message = sprintf(
        /* translators: %s: Minimum required ACF version. */
        esc_html__( 'ACF Repeater & Gallery Extended requires Advanced Custom Fields (free) version %s or higher. Please install or activate ACF.', 'acf-repeater-gallery-extended' ),
        esc_html( ARGE_MIN_ACF_VERSION )
    );

    printf(
        '<div class="notice notice-error"><p>%s</p></div>',
        $message // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    );
}

/**
 * Initialize the plugin if ACF is present.
 *
 * @return void
 */
function arge_init(): void {
    if ( ! arge_is_acf_active() ) {
        add_action( 'admin_notices', 'arge_acf_missing_notice' );
        return;
    }

    if ( class_exists( 'ARGE\Plugin' ) ) {
        \ARGE\Plugin::instance()->init();
    }
}
add_action( 'plugins_loaded', 'arge_init', 20 );

/**
 * Activation hook.
 *
 * @return void
 */
function arge_activate(): void {
    // Idempotent: record the installed version as the only plugin option.
    // This is what uninstall removes (FR-CORE-4); no user data is touched.
    update_option( 'arge_version', ARGE_VERSION );
    do_action( 'arge_activated' );
}
register_activation_hook( ARGE_PLUGIN_FILE, 'arge_activate' );

/**
 * Deactivation hook.
 *
 * @return void
 */
function arge_deactivate(): void {
    // Deactivation must not remove user data.
    do_action( 'arge_deactivated' );
}
register_deactivation_hook( ARGE_PLUGIN_FILE, 'arge_deactivate' );

/**
 * Uninstall hook.
 *
 * @return void
 */
function arge_uninstall(): void {
    global $wpdb;
    // Remove plugin options only; never delete post meta field values.
    delete_option( 'arge_version' );
    // Clean up all per-field subfield definition options.
    $wpdb->query(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'arge_repeater_subfields_%'"
    );
}
register_uninstall_hook( ARGE_PLUGIN_FILE, 'arge_uninstall' );
