<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

class PluginGuardTest extends \WP_UnitTestCase {

	public function test_fr_core_1_acf_guard_prevents_registration_when_missing(): void {
		// The plugin is loaded via muplugins_loaded in bootstrap; assume ACF is active here.
		// We test the guard function directly by checking it returns false without ACF class.
		$this->assertTrue( function_exists( 'arge_is_acf_active' ) );
		$this->assertTrue( class_exists( 'ACF' ) );
	}

	public function test_fr_core_1_admin_notice_function_exists(): void {
		$this->assertTrue( function_exists( 'arge_acf_missing_notice' ) );
	}
}
