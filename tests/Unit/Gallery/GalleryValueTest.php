<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Gallery;

use ARGE\Gallery\GalleryValue;
use PHPUnit\Framework\TestCase;

final class GalleryValueTest extends TestCase {

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function lookup(): array {
		return [
			10 => [
				'url' => 'https://example.test/a.jpg',
				'alt' => 'A',
			],
			20 => [
				'url' => 'https://example.test/b.jpg',
				'alt' => 'B',
			],
		];
	}

	public function test_fr_gal_1_shape_empty_input_yields_empty_array(): void {
		$this->assertSame( [], GalleryValue::shape( [], 'array' ) );
		$this->assertSame( [], GalleryValue::shape( [], 'id' ) );
		$this->assertSame( [], GalleryValue::shape( [], 'url' ) );
	}

	public function test_fr_gal_1_shape_id_returns_int_ids(): void {
		$this->assertSame( [ 10, 20 ], GalleryValue::shape( [ '10', 20 ], 'id' ) );
	}

	public function test_fr_gal_1_shape_url_returns_urls_and_skips_missing(): void {
		$out = GalleryValue::shape( [ 10, 20, 30 ], 'url', $this->lookup() );

		$this->assertSame(
			[ 'https://example.test/a.jpg', 'https://example.test/b.jpg' ],
			$out
		);
	}

	public function test_fr_gal_1_shape_array_returns_data_with_id_and_skips_unknown(): void {
		$out = GalleryValue::shape( [ 10, 30, 20 ], 'array', $this->lookup() );

		$this->assertCount( 2, $out );
		$this->assertSame( 10, $out[0]['id'] );
		$this->assertSame( 'A', $out[0]['alt'] );
		$this->assertSame( 20, $out[1]['id'] );
	}

	public function test_normalize_ids_drops_empty_and_non_positive(): void {
		$this->assertSame( [ 5, 7 ], GalleryValue::normalizeIds( [ '', null, '5', 0, -3, 7 ] ) );
	}

	public function test_fr_gal_4_filter_accepts_when_no_constraints(): void {
		$this->assertTrue( GalleryValue::passesFilter( [ 'mime' => 'image/png' ], [] ) );
	}

	public function test_fr_gal_4_filter_by_mime(): void {
		$png = [ 'mime' => 'image/png' ];

		$this->assertTrue( GalleryValue::passesFilter( $png, [ 'allowed_mimes' => [ 'png' ] ] ) );
		$this->assertTrue( GalleryValue::passesFilter( $png, [ 'allowed_mimes' => [ 'image/png' ] ] ) );
		$this->assertFalse( GalleryValue::passesFilter( $png, [ 'allowed_mimes' => [ 'jpg' ] ] ) );
	}

	public function test_fr_gal_4_filter_mime_jpg_jpeg_alias(): void {
		$jpeg = [ 'mime' => 'image/jpeg' ];

		$this->assertTrue( GalleryValue::passesFilter( $jpeg, [ 'allowed_mimes' => [ 'jpg' ] ] ) );
		$this->assertTrue( GalleryValue::passesFilter( $jpeg, [ 'allowed_mimes' => [ 'jpeg' ] ] ) );
	}

	public function test_fr_gal_4_filter_by_size_boundaries(): void {
		$att = [
			'mime' => 'image/png',
			'filesize' => 1000,
		];

		// Inclusive boundaries: exactly at min/max passes.
		$this->assertTrue( GalleryValue::passesFilter( $att, [ 'min_size' => 1000 ] ) );
		$this->assertTrue( GalleryValue::passesFilter( $att, [ 'max_size' => 1000 ] ) );
		// Just over/under fails.
		$this->assertFalse( GalleryValue::passesFilter( $att, [ 'min_size' => 1001 ] ) );
		$this->assertFalse( GalleryValue::passesFilter( $att, [ 'max_size' => 999 ] ) );
	}

	public function test_fr_gal_4_filter_by_dimensions_boundaries(): void {
		$att = [
			'mime' => 'image/png',
			'width' => 800,
			'height' => 600,
		];

		$this->assertTrue(
            GalleryValue::passesFilter(
            $att,
            [
				'min_width' => 800,
				'min_height' => 600,
			] 
            ) 
            );
		$this->assertTrue(
            GalleryValue::passesFilter(
            $att,
            [
				'max_width' => 800,
				'max_height' => 600,
			] 
            ) 
            );
		$this->assertFalse( GalleryValue::passesFilter( $att, [ 'min_width' => 801 ] ) );
		$this->assertFalse( GalleryValue::passesFilter( $att, [ 'max_width' => 799 ] ) );
		$this->assertFalse( GalleryValue::passesFilter( $att, [ 'min_height' => 601 ] ) );
		$this->assertFalse( GalleryValue::passesFilter( $att, [ 'max_height' => 599 ] ) );
	}

	public function test_fr_gal_4_filter_unknown_facts_do_not_trigger_min_rejection(): void {
		// A zero/unknown filesize or dimension must not fail a min constraint.
		$att = [
			'mime' => 'image/png',
			'filesize' => 0,
			'width' => 0,
			'height' => 0,
		];

		$this->assertTrue(
			GalleryValue::passesFilter(
				$att,
				[
					'min_size' => 500,
					'min_width' => 100,
					'min_height' => 100,
				]
			)
		);
	}

	public function test_fr_gal_4_filter_combined_all_pass(): void {
		$att = [
			'mime' => 'image/jpeg',
			'filesize' => 2048,
			'width' => 1200,
			'height' => 800,
		];

		$this->assertTrue(
			GalleryValue::passesFilter(
				$att,
				[
					'allowed_mimes' => [ 'jpg', 'png' ],
					'min_size'      => 1024,
					'max_size'      => 4096,
					'min_width'     => 640,
					'max_width'     => 1920,
					'min_height'    => 480,
					'max_height'    => 1080,
				]
			)
		);
	}
}
