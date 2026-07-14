<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

/**
 * FR-GAL-1..5 — the gallery's value lifecycle, asserted against the contract
 * this plugin commits to (decisions/0006):
 *
 *  - the raw value (`acf_get_value()` → `load_value`) is the ordered list of
 *    attachment IDs; the formatted value (what `get_field()` returns) shapes to
 *    the configured return format;
 *  - min/max raises an ACF validation error — never a silent truncation;
 *  - the library filter is re-validated on save and the error names the offender;
 *  - inline per-image metadata writes to the shared attachment post, gated per
 *    attachment by `edit_post`, while the field-scoped link lives in
 *    `_arge_gallery_links_{field_name}` post meta on the edited post.
 */
class GalleryLifecycleTest extends \WP_UnitTestCase {

	private const FIELD_KEY = 'field_gal_test';
	private const INPUT     = 'acf[field_gal_test]';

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
			'key'           => self::FIELD_KEY,
			'name'          => 'gal_test',
			'type'          => 'gallery_ext',
			'min'           => 1,
			'max'           => 3,
			'return_format' => 'array',
		];
	}

	/**
	 * Upload a real 640x480 JPEG and return its attachment ID.
	 *
	 * The fixture has to be an actual image: `wp_upload_bits()` refuses a .php
	 * file outright (no allowed MIME type), and the library filter reads the real
	 * width/height/filesize that `wp_generate_attachment_metadata()` records here.
	 */
	private function create_image(): int {
		$id = $this->factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->assertIsInt( $id, 'Image fixture upload failed.' );

		return $id;
	}

	public function test_fr_gal_1_and_2_save_and_load_ids(): void {
		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();

		$attachment_ids = [ $this->create_image(), $this->create_image() ];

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
		$post_id                = $this->factory()->post->create();
		$field                  = $this->field_config();
		$field['return_format'] = 'url';

		$attachment_id = $this->create_image();

		acf_update_value( [ $attachment_id ], $post_id, $field );

		$loaded    = acf_get_value( $post_id, $field );
		$formatted = acf_format_value( $loaded, $post_id, $field );

		// The 'url' format is the ordered list of attachment URLs.
		$this->assertSame( [ wp_get_attachment_url( $attachment_id ) ], $formatted );
	}

	public function test_fr_gal_1_empty_value_formats_to_empty_array(): void {
		$post_id = $this->factory()->post->create();

		$formatted = acf_format_value(
			acf_get_value( $post_id, $this->field_config() ),
			$post_id,
			$this->field_config()
		);

		$this->assertSame( [], $formatted );
	}

	public function test_fr_gal_3_validation_rejects_below_min(): void {
		// acf_validate_value() is ACF's real entry point (acf_validate_values() calls
		// it for every posted field) and reads label/required/_name, so the field has
		// to be a validated field — not a hand-built array.
		$field = acf_validate_field( $this->field_config() );

		// It returns false and RECORDS the message; the value is never trimmed to fit.
		$this->assertFalse( acf_validate_value( [], $field, self::INPUT ) );

		$errors = acf_get_validation_errors();
		$this->assertCount( 1, $errors );
		$this->assertSame( self::INPUT, $errors[0]['input'] );
		$this->assertStringContainsString( 'Minimum', $errors[0]['message'] );
	}

	public function test_fr_gal_3_validation_rejects_above_max(): void {
		$field = acf_validate_field( $this->field_config() );

		// 4 images selected, max is 3.
		$this->assertFalse( acf_validate_value( [ 1, 2, 3, 4 ], $field, self::INPUT ) );

		$errors = acf_get_validation_errors();
		$this->assertCount( 1, $errors );
		$this->assertSame( self::INPUT, $errors[0]['input'] );
		$this->assertStringContainsString( 'Maximum', $errors[0]['message'] );
	}

	public function test_fr_gal_3_validation_accepts_a_count_in_range(): void {
		$field = acf_validate_field( $this->field_config() );

		$this->assertTrue( acf_validate_value( [ $this->create_image() ], $field, self::INPUT ) );
		$this->assertEmpty( acf_get_validation_errors() );
	}

	public function test_fr_gal_4_validation_rejects_filter_violating_attachment(): void {
		$config              = $this->field_config();
		$config['min']       = 0;
		$config['max']       = 0;
		$config['min_width'] = 100000; // No real test image is this wide.
		$field               = acf_validate_field( $config );

		$attachment_id = $this->create_image(); // 640x480 — far below min_width.

		$this->assertFalse( acf_validate_value( [ $attachment_id ], $field, self::INPUT ) );

		$errors = acf_get_validation_errors();
		$this->assertCount( 1, $errors );
		$this->assertSame( self::INPUT, $errors[0]['input'] );
		$this->assertStringContainsString( 'library filter', $errors[0]['message'] );
		// The error names the offending image.
		$this->assertStringContainsString( get_the_title( $attachment_id ), $errors[0]['message'] );
	}

	public function test_fr_gal_5_inline_metadata_writes_to_attachment_and_stores_link(): void {
		// The per-attachment edit capability guards native metadata writes.
		$admin_id = $this->factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$post_id       = $this->factory()->post->create();
		$field         = $this->field_config();
		$attachment_id = $this->create_image();

		// Simulate the inline metadata inputs posted alongside the field value.
		$_POST['arge_gallery_meta'] = [
			$field['key'] => [
				$attachment_id => [
					'title'       => 'Edited Title',
					'caption'     => 'Edited Caption',
					'alt'         => 'Edited Alt',
					'description' => 'Edited Description',
					'link'        => 'https://example.test/target',
				],
			],
		];

		acf_update_value( [ $attachment_id ], $post_id, $field );

		unset( $_POST['arge_gallery_meta'] );

		// Native metadata persisted to the shared attachment post.
		$this->assertSame( 'Edited Title', get_the_title( $attachment_id ) );
		$this->assertSame( 'Edited Caption', wp_get_attachment_caption( $attachment_id ) );
		$this->assertSame( 'Edited Alt', get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'Edited Description', get_post( $attachment_id )->post_content );

		// Field-scoped link stored in namespaced meta on the edited post and
		// surfaced by the array return format.
		$this->assertSame(
			[ $attachment_id => 'https://example.test/target' ],
			get_post_meta( $post_id, '_arge_gallery_links_' . $field['name'], true )
		);

		$formatted = acf_format_value( acf_get_value( $post_id, $field ), $post_id, $field );
		$this->assertSame( 'https://example.test/target', $formatted[0]['link'] );
	}

	public function test_fr_gal_5_metadata_write_skipped_without_edit_capability(): void {
		// The attachment belongs to an administrator; the subscriber editing the
		// post cannot edit it, so native metadata must not change — but the
		// field-scoped link still saves, because it lives on the edited post.
		$admin_id = $this->factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$attachment_id = $this->create_image();
		$original      = get_the_title( $attachment_id );

		$subscriber_id = $this->factory()->user->create( [ 'role' => 'subscriber' ] );
		wp_set_current_user( $subscriber_id );

		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();

		$_POST['arge_gallery_meta'] = [
			$field['key'] => [
				$attachment_id => [
					'title' => 'Hacked Title',
					'alt'   => 'Hacked Alt',
					'link'  => 'https://example.test/ok',
				],
			],
		];

		acf_update_value( [ $attachment_id ], $post_id, $field );

		unset( $_POST['arge_gallery_meta'] );

		$this->assertFalse( current_user_can( 'edit_post', $attachment_id ) );
		$this->assertSame( $original, get_the_title( $attachment_id ) );
		$this->assertSame( '', get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		$this->assertSame(
			[ $attachment_id => 'https://example.test/ok' ],
			get_post_meta( $post_id, '_arge_gallery_links_' . $field['name'], true )
		);
	}
}
