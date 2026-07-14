<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

class OEmbedLifecycleTest extends \WP_UnitTestCase {

	private const INPUT = 'acf[field_oembed_test]';

	public function set_up(): void {
		parent::set_up();

		// ACF collects validation errors in a request-scoped store; start clean so
		// no other test's error can be mistaken for this field's.
		acf_reset_validation_errors();
	}

	/**
	 * @return array<string, mixed>
	 */
	private function field_config(): array {
		return [
			'key'    => 'field_oembed_test',
			'name'   => 'oembed_test',
			'type'   => 'oembed_ext',
			'width'  => 640,
			'height' => 360,
		];
	}

	public function test_field_type_registered(): void {
		$types = acf_get_field_types();
		$this->assertArrayHasKey( 'oembed_ext', $types );

		$field = acf_get_field_type( 'oembed_ext' );
		$this->assertSame( 'oembed_ext', $field->name );
		$this->assertSame( 'oEmbed (Extended)', $field->label );
		$this->assertSame( 'content', $field->category );
	}

	public function test_store_raw_url_and_format_returns_embed_html(): void {
		// Short-circuit WP's oEmbed HTTP fetch with canned provider markup so the
		// test never hits the network.
		$canned = '<iframe src="https://example.test/embed/abc"></iframe>';
		$filter = static function () use ( $canned ) {
			return $canned;
		};
		add_filter( 'pre_oembed_result', $filter, 10, 3 );

		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();
		$url     = 'https://example.test/watch?v=abc';

		acf_update_value( $url, $post_id, $field );

		// Raw load returns the stored URL unchanged (mirrors ACF Pro oEmbed).
		$loaded = acf_get_value( $post_id, $field );
		$this->assertSame( $url, $loaded );

		// Formatted value returns the provider embed HTML.
		$formatted = acf_format_value( $loaded, $post_id, $field );
		$this->assertSame( $canned, $formatted );

		remove_filter( 'pre_oembed_result', $filter, 10 );
	}

	public function test_empty_url_formats_to_empty_string(): void {
		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();

		acf_update_value( '', $post_id, $field );

		$loaded    = acf_get_value( $post_id, $field );
		$formatted = acf_format_value( $loaded, $post_id, $field );

		$this->assertSame( '', $formatted );
	}

	public function test_validation_rejects_malformed_url(): void {
		// acf_validate_value() is ACF's real entry point and reads label/required/
		// _name, so the field has to be a validated field — not a hand-built array.
		$field = acf_validate_field( $this->field_config() );

		// It returns false and RECORDS the message rather than returning it.
		$this->assertFalse( acf_validate_value( 'not a url', $field, self::INPUT ) );

		$errors = acf_get_validation_errors();
		$this->assertCount( 1, $errors );
		$this->assertSame( self::INPUT, $errors[0]['input'] );
		$this->assertStringContainsString( 'valid URL', $errors[0]['message'] );
	}

	public function test_validation_accepts_a_well_formed_url(): void {
		$field = acf_validate_field( $this->field_config() );

		$this->assertTrue( acf_validate_value( 'https://example.test/watch?v=abc', $field, self::INPUT ) );
		$this->assertEmpty( acf_get_validation_errors() );
	}
}
