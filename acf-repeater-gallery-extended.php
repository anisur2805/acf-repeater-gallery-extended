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
 * Register an ACF options page (Slice D1).
 *
 * Mirrors acf_add_options_page(). Call it from a theme's functions.php:
 *
 *     arge_add_options_page( [
 *         'page_title' => 'Site Settings',
 *         'menu_slug'  => 'site-settings',
 *         'capability' => 'manage_options',
 *     ] );
 *
 * Then assign a field group to it (location rule "Options Page") and read the
 * values anywhere with get_field( 'field_name', 'option' ).
 *
 * @param array<string, mixed> $args page_title, menu_title, menu_slug, capability,
 *                                   position, icon_url, parent_slug, redirect.
 * @return array<string, mixed> The normalized page.
 */
function arge_add_options_page( array $args = [] ): array {
    return \ARGE\Options\OptionsPageRegistry::instance()->add( $args );
}

/**
 * Register an ACF options sub-page (Slice D1).
 *
 * Mirrors acf_add_options_sub_page(). With no `parent_slug`, the page is nested
 * under the first registered top-level options page.
 *
 * @param array<string, mixed> $args Same args as arge_add_options_page().
 * @return array<string, mixed> The normalized page.
 */
function arge_add_options_sub_page( array $args = [] ): array {
    return \ARGE\Options\OptionsPageRegistry::instance()->add( $args, true );
}

/**
 * Every registered options page, keyed by menu slug.
 *
 * @return array<string, array<string, mixed>>
 */
function arge_get_options_pages(): array {
    return \ARGE\Options\OptionsPageRegistry::instance()->all();
}

/**
 * Register an ACF block (Slice D2).
 *
 * Mirrors acf_register_block_type(). Call it from a theme's functions.php:
 *
 *     add_action( 'init', function () {
 *         arge_register_block_type( [
 *             'name'            => 'testimonial',       // becomes arge/testimonial
 *             'title'           => 'Testimonial',
 *             'description'     => 'A customer testimonial.',
 *             'category'        => 'widgets',
 *             'icon'            => 'format-quote',
 *             'keywords'        => [ 'quote', 'review' ],
 *             'mode'            => 'preview',           // auto | preview | edit
 *             'render_template' => 'blocks/testimonial.php', // relative to the theme
 *         ] );
 *     }, 5 );
 *
 * Then create a field group whose location rule is `Block` = `arge/testimonial`.
 * Inside the template, the field group's fields belong to THAT block instance:
 *
 *     // blocks/testimonial.php
 *     <blockquote class="<?php echo esc_attr( $block['className'] ); ?>">
 *         <p><?php the_field( 'quote' ); ?></p>
 *         <cite><?php echo esc_html( (string) get_field( 'author' ) ); ?></cite>
 *     </blockquote>
 *
 * The template receives `$block` (id, name, data, mode, align, className, anchor,
 * is_preview), `$content`, `$is_preview` and `$post_id`. It is theme-author PHP
 * and runs as-is — escaping its own output is the template's responsibility, as
 * in ACF Pro.
 *
 * Values live in the block's attributes (post content), never in post meta.
 * See decisions/0013 for the get_field() resolution mechanism.
 *
 * @param array<string, mixed> $args name, title, description, category, icon,
 *                                   keywords, post_types, mode, align, supports,
 *                                   render_template | render_callback,
 *                                   enqueue_style, enqueue_script, enqueue_assets,
 *                                   example.
 * @return array<string, mixed>|false The normalized block, or false when the args
 *                                    are unusable (a _doing_it_wrong() is raised).
 */
function arge_register_block_type( array $args = [] ) {
    try {
        return \ARGE\Blocks\BlockRegistry::instance()->add( $args );
    } catch ( InvalidArgumentException $e ) {
        _doing_it_wrong( __FUNCTION__, esc_html( $e->getMessage() ), '0.11.0' );
        return false;
    }
}

/**
 * Every registered block, keyed by qualified block name.
 *
 * @return array<string, array<string, mixed>>
 */
function arge_get_blocks(): array {
    return \ARGE\Blocks\BlockRegistry::instance()->all();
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

    // Remove plugin CONFIG options only. Never post meta field values, and never
    // options-page field values (Slice D1): ACF names those `options_{field_name}`
    // and `_options_{field_name}`, which cannot match any prefix below — every
    // prefix here starts with the literal `arge_`. The underscores are escaped
    // with esc_like() so the SQL LIKE `_` wildcard cannot widen the match
    // (`arge_` would otherwise also match e.g. `argeX…`). See decisions/0012.
    delete_option( 'arge_version' );

    $config_prefixes = [
        'arge_repeater_subfields_', // Per-field repeater subfield definitions.
        'arge_clone_targets_',      // Per-field clone target selections.
        'arge_flexible_layouts_',   // Per-field flexible content layout definitions.
    ];

    foreach ( $config_prefixes as $prefix ) {
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb.
                $wpdb->esc_like( $prefix ) . '%'
            )
        );
    }
}
register_uninstall_hook( ARGE_PLUGIN_FILE, 'arge_uninstall' );
