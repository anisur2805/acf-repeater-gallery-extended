<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

use ARGE\Repeater\RowRules;

/**
 * FR-REP-5: a duplicated row round-trips through ACF save/load unchanged.
 */
class RepeaterDuplicateTest extends \WP_UnitTestCase {

	private const SUB_KEY = 'field_sub_title';

	/**
	 * @return array<string, mixed>
	 */
	private function field_config(): array {
		return [
			'key'        => 'field_rep_dup',
			'name'       => 'rep_dup',
			'type'       => 'repeater_ext',
			'min'        => 0,
			'max'        => 0,
			'sub_fields' => [
				[
					'key'   => self::SUB_KEY,
					'name'  => 'title',
					'type'  => 'text',
					'label' => 'Title',
				],
			],
		];
	}

	public function test_fr_rep_5_duplicate_round_trips_through_save_load(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field_config();

		$rows = [
			[ 'title' => 'First' ],
			[ 'title' => 'Second' ],
		];

		acf_update_value( $rows, $post_id, $field );

		// Duplicate row 0 → new row 1, shifting "Second" to index 2. The loaded rows
		// are key-keyed (ACF loop convention); RowRules::duplicate copies a row
		// verbatim, and update_value accepts key-keyed rows straight back.
		$loaded     = acf_get_value( $post_id, $field );
		$duplicated = RowRules::duplicate( $loaded, 0 );

		acf_update_value( $duplicated, $post_id, $field );

		$expected = [
			[ self::SUB_KEY => 'First' ],
			[ self::SUB_KEY => 'First' ],
			[ self::SUB_KEY => 'Second' ],
		];

		$raw = acf_get_value( $post_id, $field );
		$this->assertSame( $expected, $raw );
		$this->assertSame( '3', get_post_meta( $post_id, 'rep_dup', true ) );
		$this->assertSame( 'First', get_post_meta( $post_id, 'rep_dup_1_title', true ) );
		$this->assertSame( 'Second', get_post_meta( $post_id, 'rep_dup_2_title', true ) );
		$this->assertSame( self::SUB_KEY, get_post_meta( $post_id, '_rep_dup_1_title', true ) );

		// And the copy is a distinct row on the template side, not a repeat of row 0.
		$this->assertSame(
			[
				[ 'title' => 'First' ],
				[ 'title' => 'First' ],
				[ 'title' => 'Second' ],
			],
			acf_format_value( $raw, $post_id, $field )
		);
	}
}
