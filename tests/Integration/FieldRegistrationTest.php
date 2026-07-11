<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

class FieldRegistrationTest extends \WP_UnitTestCase {

	public function test_fr_core_2_both_field_types_registered(): void {
		$types = acf_get_field_types();

		$this->assertArrayHasKey( 'repeater_ext', $types );
		$this->assertArrayHasKey( 'gallery_ext', $types );
	}

	public function test_fr_core_3_field_type_metadata(): void {
		$repeater = acf_get_field_type( 'repeater_ext' );
		$gallery  = acf_get_field_type( 'gallery_ext' );

		$this->assertSame( 'repeater_ext', $repeater->name );
		$this->assertSame( 'Repeater (Extended)', $repeater->label );
		$this->assertSame( 'layout', $repeater->category );

		$this->assertSame( 'gallery_ext', $gallery->name );
		$this->assertSame( 'Gallery (Extended)', $gallery->label );
		$this->assertSame( 'content', $gallery->category );
	}
}
