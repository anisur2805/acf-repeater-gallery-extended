<?php

declare( strict_types = 1 );

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
    $_tests_dir = '/tmp/wordpress-tests-lib';
}

// The WP core test bootstrap requires the Yoast PHPUnit Polyfills; point it at
// our Composer-installed copy before that bootstrap runs.
if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
    define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
    'muplugins_loaded',
    function (): void {
        // ACF (free) must load first: the plugin's guard refuses to register its
        // field types unless ACF >= 6.0 is present, so without this every
        // integration test would exercise the "ACF missing" path instead.
        $acf = dirname( __DIR__, 2 ) . '/advanced-custom-fields/acf.php';
        if ( file_exists( $acf ) ) {
            require_once $acf;
        }

        require dirname( __DIR__ ) . '/acf-repeater-gallery-extended.php';
    }
);

require $_tests_dir . '/includes/bootstrap.php';

/**
 * Force ACF's local-meta singleton into existence before the first test runs.
 *
 * ACF only ever instantiates ACF_Local_Meta lazily, from inside acf_setup_meta()
 * (includes/local-meta.php), and its *constructor* is what registers the
 * `acf/pre_load_post_id` / `acf/pre_load_meta` / `acf/pre_load_metadata` filters
 * that make get_field() resolve a block's in-memory values.
 *
 * WP_UnitTestCase snapshots $wp_filter in the first test's set_up() and, in
 * tear_down(), replaces $wp_filter wholesale with that snapshot. So the first
 * test that renders a block adds those three filters, and its tear_down deletes
 * them again — permanently, because the singleton now exists and its constructor
 * never runs a second time. Every later block render would then store its meta
 * with nothing left to read it back, and get_field() would resolve to nothing.
 *
 * Instantiating it here, after WP is loaded but before any test has run, puts the
 * filters inside the snapshot, where _restore_hooks() preserves them. This is a
 * test-harness concern only: a real request never rolls $wp_filter back.
 */
if ( function_exists( 'acf_get_instance' ) ) {
    acf_get_instance( 'ACF_Local_Meta' );
}
