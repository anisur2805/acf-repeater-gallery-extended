<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Repeater;

use ARGE\Repeater\RowStore;
use PHPUnit\Framework\TestCase;

final class RowStoreTest extends TestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function sub_fields(): array {
		return [
			[
				'name' => 'title',
				'key'  => 'field_abc123',
			],
			[
				'name' => 'url',
				'key'  => 'field_def456',
			],
		];
	}

	public function test_fr_rep_2_save_meta_keys(): void {
		$rows = [
			[
				'title' => 'First',
				'url'   => 'https://example.com/1',
			],
			[
				'title' => 'Second',
				'url'   => 'https://example.com/2',
			],
		];

		$meta = RowStore::toMeta( 'my_repeater', 'field_rep001', $rows, $this->sub_fields() );

		$this->assertSame( 2, $meta['my_repeater'] );
		$this->assertSame( 'field_rep001', $meta['_my_repeater'] );
		$this->assertSame( 'First', $meta['my_repeater_0_title'] );
		$this->assertSame( 'https://example.com/1', $meta['my_repeater_0_url'] );
		$this->assertSame( 'field_abc123', $meta['_my_repeater_0_title'] );
		$this->assertSame( 'Second', $meta['my_repeater_1_title'] );
		$this->assertSame( 'https://example.com/2', $meta['my_repeater_1_url'] );
		$this->assertSame( 'field_def456', $meta['_my_repeater_1_url'] );
	}

	public function test_fr_rep_1_load_returns_ordered_rows(): void {
		$meta = [
			'my_repeater'          => 2,
			'_my_repeater'         => 'field_rep001',
			'my_repeater_0_title'  => 'Alpha',
			'my_repeater_0_url'    => 'https://a.test',
			'_my_repeater_0_title' => 'field_abc123',
			'_my_repeater_0_url'   => 'field_def456',
			'my_repeater_1_title'  => 'Beta',
			'my_repeater_1_url'    => 'https://b.test',
			'_my_repeater_1_title' => 'field_abc123',
			'_my_repeater_1_url'   => 'field_def456',
		];

		$rows = RowStore::fromMeta( 'my_repeater', 'field_rep001', $meta, $this->sub_fields() );

		$this->assertSame(
			[
				[
					'title' => 'Alpha',
					'url'   => 'https://a.test',
				],
				[
					'title' => 'Beta',
					'url'   => 'https://b.test',
				],
			],
			$rows
		);
	}

	public function test_round_trip(): void {
		$rows = [
			[
				'title' => 'One',
				'url'   => 'https://one.test',
			],
			[
				'title' => 'Two',
				'url'   => 'https://two.test',
			],
			[
				'title' => 'Three',
				'url'   => null,
			],
		];

		$meta   = RowStore::toMeta( 'my_repeater', 'field_rep001', $rows, $this->sub_fields() );
		$loaded = RowStore::fromMeta( 'my_repeater', 'field_rep001', $meta, $this->sub_fields() );

		$this->assertSame( $rows, $loaded );
	}

	public function test_empty_rows_produce_count_zero(): void {
		$meta = RowStore::toMeta( 'my_repeater', 'field_rep001', [], $this->sub_fields() );

		$this->assertSame( 0, $meta['my_repeater'] );
		$this->assertSame( 'field_rep001', $meta['_my_repeater'] );
	}

	public function test_empty_meta_loads_empty_array(): void {
		$rows = RowStore::fromMeta( 'my_repeater', 'field_rep001', [], $this->sub_fields() );

		$this->assertSame( [], $rows );
	}
}
