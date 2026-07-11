<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

class GalleryLifecycleTest extends \WP_UnitTestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function field_config(): array {
		return [
			'key'           => 'field_gal_test',
			'name'          => 'gal_test',
			'type'          => 'gallery_ext',
			'min'           => 1,
			'max'           => 3,
			'return_format' => 'array',
		];
	}

	public function test_fr_gal_1_and_2_save_and_load_ids(): void {
		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();

		$attachment_ids = [
			$this->factory()->attachment->create_upload_object( __FILE__ ),
			$this->factory()->attachment->create_upload_object( __FILE__ ),
		];

		acf_update_value( $attachment_ids, $post_id, $field );

		// Raw load is the ordered list of attachment IDs (FR-GAL-2).
		$loaded = acf_get_value( $post_id, $field );
		$this->assertSame( $attachment_ids, $loaded );

		// Formatted value shapes to the configured return format (FR-GAL-1).
		$formatted = acf_format_value( $loaded, $post_id, $field );
		$this->assertIsArray( $formatted );
		$this->assertCount( 2, $formatted );
		$this->assertSame( $attachment_ids[0], $formatted[0]['id'] );
		$this->assertSame( $attachment_ids[1], $formatted[1]['id'] );
	}

	public function test_fr_gal_1_return_format_url(): void {
		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();
		$field['return_format'] = 'url';

		$attachment_id = $this->factory()->attachment->create_upload_object( __FILE__ );

		acf_update_value( [ $attachment_id ], $post_id, $field );

		$loaded    = acf_get_value( $post_id, $field );
		$formatted = acf_format_value( $loaded, $post_id, $field );

		$this->assertIsArray( $formatted );
		$this->assertCount( 1, $formatted );
		$this->assertStringContainsString( 'http', $formatted[0] );
	}

	public function test_fr_gal_3_validation_rejects_below_min(): void {
		$field = $this->field_config();
		$field['value'] = [];

		$result = acf_validate_value( [], $field, 'acf[field_gal_test]' );

		$this->assertIsString( $result );
		$this->assertStringContainsString( 'Minimum', $result );
	}

	public function test_fr_gal_3_validation_rejects_above_max(): void {
		$field = $this->field_config();
		$field['value'] = [ 1, 2, 3, 4 ];

		$result = acf_validate_value( $field['value'], $field, 'acf[field_gal_test]' );

		$this->assertIsString( $result );
		$this->assertStringContainsString( 'Maximum', $result );
	}
}
