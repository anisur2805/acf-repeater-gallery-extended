<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Repeater;

use ARGE\Repeater\PasteMapper;
use PHPUnit\Framework\TestCase;

final class PasteMapperTest extends TestCase {

	public function test_fr_rep_7_maps_block_to_rows_and_columns(): void {
		$this->assertSame(
			[
				['a', 'b'],
				['c', 'd'],
			],
			PasteMapper::map( "a\tb\nc\td", 2 )
		);
	}

	public function test_fr_rep_7_caps_rows_at_max_and_ignores_overflow(): void {
		$block = "1\n2\n3\n4\n5";

		$this->assertSame(
			[
				['1'],
				['2'],
				['3'],
			],
			PasteMapper::map( $block, 1, 3 )
		);
	}

	public function test_fr_rep_7_pads_short_rows_to_column_count(): void {
		$this->assertSame(
			[
				['a', ''],
				['b', 'c'],
			],
			PasteMapper::map( "a\nb\tc", 2 )
		);
	}

	public function test_fr_rep_7_truncates_long_rows_to_column_count(): void {
		$this->assertSame(
			[
				['a', 'b'],
			],
			PasteMapper::map( "a\tb\tc\td", 2 )
		);
	}

	public function test_fr_rep_7_empty_input_returns_empty_array(): void {
		$this->assertSame( [], PasteMapper::map( '', 2 ) );
		$this->assertSame( [], PasteMapper::map( "   \n \t ", 2 ) );
	}

	public function test_fr_rep_7_drops_trailing_newline_artifact(): void {
		$this->assertSame(
			[
				['a', 'b'],
			],
			PasteMapper::map( "a\tb\n", 2 )
		);
	}

	public function test_fr_rep_7_without_column_count_preserves_ragged_shape(): void {
		$this->assertSame(
			[
				['a'],
				['b', 'c', 'd'],
			],
			PasteMapper::map( "a\nb\tc\td", 0 )
		);
	}

	public function test_fr_rep_7_no_max_emits_all_rows(): void {
		$this->assertCount( 4, PasteMapper::map( "1\n2\n3\n4", 1, 0 ) );
	}
}
