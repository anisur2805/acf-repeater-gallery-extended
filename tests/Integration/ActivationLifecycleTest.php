<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

class ActivationLifecycleTest extends \WP_UnitTestCase {

	public function test_fr_core_4_uninstall_removes_only_plugin_options(): void {
		update_option( 'arge_version', '0.1.0' );

		$GLOBALS['wp_filesystem'] = new \WP_Filesystem_Direct( true );
		arge_uninstall();

		$this->assertFalse( get_option( 'arge_version' ) );
	}

	public function test_fr_core_4_deactivation_does_not_remove_post_meta(): void {
		$post_id = $this->factory()->post->create();
		update_post_meta( $post_id, 'rep_test', 2 );

		arge_deactivate();

		$this->assertSame( '2', get_post_meta( $post_id, 'rep_test', true ) );
	}
}
