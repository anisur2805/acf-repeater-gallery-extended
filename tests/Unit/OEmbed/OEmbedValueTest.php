<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\OEmbed;

use ARGE\OEmbed\OEmbedValue;
use PHPUnit\Framework\TestCase;

final class OEmbedValueTest extends TestCase {

	public function test_normalize_url_trims_and_coerces(): void {
		$this->assertSame( 'https://example.test', OEmbedValue::normalizeUrl( '  https://example.test  ' ) );
		$this->assertSame( '', OEmbedValue::normalizeUrl( '' ) );
		$this->assertSame( '', OEmbedValue::normalizeUrl( null ) );
		$this->assertSame( '', OEmbedValue::normalizeUrl( [ 'x' ] ) );
	}

	public function test_looks_like_url_accepts_http_and_https(): void {
		$this->assertTrue( OEmbedValue::looksLikeUrl( 'https://youtube.com/watch?v=abc' ) );
		$this->assertTrue( OEmbedValue::looksLikeUrl( 'http://vimeo.com/123' ) );
	}

	public function test_looks_like_url_rejects_malformed_and_non_http(): void {
		$this->assertFalse( OEmbedValue::looksLikeUrl( '' ) );
		$this->assertFalse( OEmbedValue::looksLikeUrl( 'not a url' ) );
		$this->assertFalse( OEmbedValue::looksLikeUrl( 'ftp://example.test/file' ) );
		$this->assertFalse( OEmbedValue::looksLikeUrl( 'javascript:alert(1)' ) );
	}

	public function test_dimensions_uses_defaults_when_blank_or_non_positive(): void {
		$this->assertSame(
			[
				'width' => 640,
				'height' => 360,
			],
			OEmbedValue::dimensions( [], 640, 360 )
		);
		$this->assertSame(
			[
				'width' => 640,
				'height' => 360,
			],
			OEmbedValue::dimensions(
                [
					'width' => 0,
					'height' => '',
				],
				640,
				360 
                )
		);
	}

	public function test_dimensions_uses_configured_values(): void {
		$this->assertSame(
			[
				'width' => 800,
				'height' => 450,
			],
			OEmbedValue::dimensions(
                [
					'width' => '800',
					'height' => 450,
				],
				640,
				360 
                )
		);
	}
}
