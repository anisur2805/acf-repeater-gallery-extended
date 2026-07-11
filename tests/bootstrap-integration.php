<?php

declare( strict_types = 1 );

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
    $_tests_dir = '/tmp/wordpress-tests-lib';
}

require_once $_tests_dir . '/includes/functions.php';

tests_add_filter(
    'muplugins_loaded',
    function (): void {
        require dirname( __DIR__ ) . '/acf-repeater-gallery-extended.php';
    }
);

require $_tests_dir . '/includes/bootstrap.php';
