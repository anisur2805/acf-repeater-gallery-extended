<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Gallery;

use ARGE\Gallery\MetadataBatch;
use PHPUnit\Framework\TestCase;

final class MetadataBatchTest extends TestCase {

	public function test_fr_gal_6_plan_built_from_targets_and_changeset(): void {
		$plan = MetadataBatch::plan(
			[ 10, 20 ],
			[
				'caption' => 'Hello',
				'alt'     => 'Alt text',
			]
		);

		$this->assertCount( 2, $plan );
		$this->assertSame( 10, $plan[0]['id'] );
		$this->assertSame(
			[
				'caption' => 'Hello',
				'alt'     => 'Alt text',
			],
			$plan[0]['changes']
		);
		$this->assertSame( 20, $plan[1]['id'] );
	}

	public function test_fr_gal_6_plan_empty_targets_yields_empty_plan(): void {
		$this->assertSame( [], MetadataBatch::plan( [], [ 'caption' => 'X' ] ) );
	}

	public function test_fr_gal_6_plan_empty_changeset_yields_empty_plan(): void {
		$this->assertSame( [], MetadataBatch::plan( [ 10, 20 ], [] ) );
		// A change set with only unrecognised keys is empty too.
		$this->assertSame( [], MetadataBatch::plan( [ 10 ], [ 'bogus' => 'x' ] ) );
	}

	public function test_fr_gal_6_plan_whitelists_keys_and_keeps_empty_string(): void {
		$plan = MetadataBatch::plan(
			[ 10 ],
			[
				'caption'  => 'Cap',
				'alt'      => '',        // Clearing alt is a legitimate change.
				'bogus'    => 'ignored', // Not whitelisted.
			]
		);

		$this->assertSame(
			[
				'caption' => 'Cap',
				'alt'     => '',
			],
			$plan[0]['changes']
		);
	}

	public function test_fr_gal_6_plan_normalizes_and_dedupes_ids(): void {
		$plan = MetadataBatch::plan( [ '10', 10, 0, -3, null, '', 20 ], [ 'caption' => 'X' ] );

		$ids = array_map( static fn ( array $e ): int => $e['id'], $plan );
		$this->assertSame( [ 10, 20 ], $ids );
	}

	public function test_fr_gal_6_report_shape_has_per_image_success_failure(): void {
		$plan = MetadataBatch::plan(
			[ 10, 20, 30 ],
			[ 'caption' => 'X' ]
		);

		$report = MetadataBatch::report(
			$plan,
			[
				10 => [
					'success' => true,
					'message' => '',
				],
				20 => [
					'success' => false,
					'message' => 'Not allowed',
				],
				// 30 intentionally absent -> defaults to failure.
			]
		);

		$this->assertCount( 3, $report );

		$this->assertSame( 10, $report[0]['id'] );
		$this->assertTrue( $report[0]['success'] );
		$this->assertSame( '', $report[0]['message'] );

		$this->assertSame( 20, $report[1]['id'] );
		$this->assertFalse( $report[1]['success'] );
		$this->assertSame( 'Not allowed', $report[1]['message'] );

		$this->assertSame( 30, $report[2]['id'] );
		$this->assertFalse( $report[2]['success'] );
		$this->assertSame( '', $report[2]['message'] );
	}

	public function test_fr_gal_6_summarize_counts(): void {
		$report  = MetadataBatch::report(
			MetadataBatch::plan( [ 10, 20, 30 ], [ 'caption' => 'X' ] ),
			[
				10 => [ 'success' => true ],
				20 => [ 'success' => true ],
				30 => [ 'success' => false ],
			]
		);
		$summary = MetadataBatch::summarize( $report );

		$this->assertSame(
			[
				'total'   => 3,
				'applied' => 2,
				'failed'  => 1,
			],
			$summary
		);
	}

	public function test_fr_gal_7_sort_by_filename_is_deterministic_and_natural(): void {
		$items = [
			[
				'id'       => 3,
				'filename' => 'img10.jpg',
				'date'     => '2024-01-01 00:00:00',
			],
			[
				'id'       => 1,
				'filename' => 'img2.jpg',
				'date'     => '2024-01-03 00:00:00',
			],
			[
				'id'       => 2,
				'filename' => 'IMG1.jpg',
				'date'     => '2024-01-02 00:00:00',
			],
		];

		// Natural, case-insensitive: IMG1 < img2 < img10.
		$this->assertSame( [ 2, 1, 3 ], MetadataBatch::sort( $items, 'filename' ) );
	}

	public function test_fr_gal_7_sort_by_date_ascending(): void {
		$items = [
			[
				'id'       => 3,
				'filename' => 'a.jpg',
				'date'     => '2024-03-01 09:00:00',
			],
			[
				'id'       => 1,
				'filename' => 'b.jpg',
				'date'     => '2024-01-01 09:00:00',
			],
			[
				'id'       => 2,
				'filename' => 'c.jpg',
				'date'     => '2024-02-01 09:00:00',
			],
		];

		$this->assertSame( [ 1, 2, 3 ], MetadataBatch::sort( $items, 'date' ) );
	}

	public function test_fr_gal_7_sort_reverse_reverses_input_order(): void {
		$items = [
			[ 'id' => 10 ],
			[ 'id' => 20 ],
			[ 'id' => 30 ],
		];

		$this->assertSame( [ 30, 20, 10 ], MetadataBatch::sort( $items, 'reverse' ) );
	}

	public function test_fr_gal_7_sort_is_stable_on_ties(): void {
		// Equal filenames keep their original relative order (stable tie-break).
		$items = [
			[
				'id'       => 5,
				'filename' => 'same.jpg',
			],
			[
				'id'       => 6,
				'filename' => 'same.jpg',
			],
			[
				'id'       => 7,
				'filename' => 'same.jpg',
			],
		];

		$this->assertSame( [ 5, 6, 7 ], MetadataBatch::sort( $items, 'filename' ) );
	}

	public function test_fr_gal_7_sort_unknown_mode_preserves_order(): void {
		$items = [
			[ 'id' => 9 ],
			[ 'id' => 8 ],
		];

		$this->assertSame( [ 9, 8 ], MetadataBatch::sort( $items, 'nope' ) );
	}
}
