<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Repeater;

use ARGE\Repeater\RowRules;
use PHPUnit\Framework\TestCase;

final class RowRulesTest extends TestCase {

	/**
	 * @return array<int, array<string, string>>
	 */
	private function rows(): array {
		return [
			['title' => 'A'],
			['title' => 'B'],
			['title' => 'C'],
		];
	}

	public function test_fr_rep_3_min_max_validation(): void {
		$this->assertNotNull( RowRules::validateCount( [], 1, 0 ) );
		$this->assertNotNull( RowRules::validateCount( [['title' => 'A'], ['title' => 'B'], ['title' => 'C']], 0, 2 ) );
		$this->assertNull( RowRules::validateCount( [['title' => 'A']], 1, 5 ) );
		$this->assertNull( RowRules::validateCount( [], 0, 5 ) );
	}

	public function test_fr_rep_4_reorder_is_deterministic(): void {
		$rows = $this->rows();

		$reordered = RowRules::reorder( $rows, [2, 0, 1] );

		$this->assertSame( [['title' => 'C'], ['title' => 'A'], ['title' => 'B']], $reordered );
	}

	public function test_reorder_rejects_out_of_range_indices(): void {
		$this->expectException( \InvalidArgumentException::class );
		RowRules::reorder( $this->rows(), [0, 1, 3] );
	}

	public function test_reorder_rejects_mismatched_length(): void {
		$this->expectException( \InvalidArgumentException::class );
		RowRules::reorder( $this->rows(), [0, 1] );
	}

	public function test_add_row_appends_empty_row(): void {
		$rows  = $this->rows();
		$added = RowRules::addRow( $rows, ['title' => ''] );

		$this->assertCount( 4, $added );
		$this->assertSame( ['title' => ''], $added[3] );
	}

	public function test_remove_row_deletes_index_and_reindexes(): void {
		$rows    = $this->rows();
		$removed = RowRules::removeRow( $rows, 1 );

		$this->assertSame( [['title' => 'A'], ['title' => 'C']], $removed );
	}

	public function test_fr_rep_5_duplicate_copies_row_and_shifts_later_rows(): void {
		$rows       = $this->rows();
		$duplicated = RowRules::duplicate( $rows, 0 );

		$this->assertSame(
			[
				['title' => 'A'],
				['title' => 'A'],
				['title' => 'B'],
				['title' => 'C'],
			],
			$duplicated
		);
	}

	public function test_fr_rep_5_duplicate_at_last_index_appends(): void {
		$rows       = $this->rows();
		$duplicated = RowRules::duplicate( $rows, 2 );

		$this->assertSame(
			[
				['title' => 'A'],
				['title' => 'B'],
				['title' => 'C'],
				['title' => 'C'],
			],
			$duplicated
		);
	}

	public function test_fr_rep_5_duplicate_is_a_deep_copy(): void {
		$rows = [
			[
				'title' => 'A',
				'tags'  => ['x', 'y'],
			],
		];

		$duplicated = RowRules::duplicate( $rows, 0 );

		// Mutating the nested array of the copy must not affect the original.
		$duplicated[1]['tags'][] = 'z';

		$this->assertSame( ['x', 'y'], $duplicated[0]['tags'] );
		$this->assertSame( ['x', 'y', 'z'], $duplicated[1]['tags'] );
	}

	public function test_duplicate_rejects_out_of_range_index(): void {
		$this->expectException( \InvalidArgumentException::class );
		RowRules::duplicate( $this->rows(), 5 );
	}

	public function test_fr_rep_6_collapsed_label_returns_subfield_value(): void {
		$label = RowRules::collapsedLabel( ['title' => 'Hello world'], 'title', 'Row 1' );

		$this->assertSame( 'Hello world', $label );
	}

	public function test_fr_rep_6_collapsed_label_falls_back_when_empty(): void {
		$this->assertSame( 'Row 2', RowRules::collapsedLabel( ['title' => ''], 'title', 'Row 2' ) );
		$this->assertSame( 'Row 2', RowRules::collapsedLabel( ['title' => '   '], 'title', 'Row 2' ) );
		$this->assertSame( 'Row 2', RowRules::collapsedLabel( [], 'title', 'Row 2' ) );
		$this->assertSame( 'Row 2', RowRules::collapsedLabel( ['title' => ['not', 'scalar']], 'title', 'Row 2' ) );
	}
}
