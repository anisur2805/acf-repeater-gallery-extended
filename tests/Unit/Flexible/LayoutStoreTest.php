<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Unit\Flexible;

use ARGE\Flexible\LayoutStore;
use PHPUnit\Framework\TestCase;

final class LayoutStoreTest extends TestCase {

	/**
	 * Two layouts that deliberately share a subfield NAME (`title`) with
	 * different keys — the exact case that breaks a naive flat lookup.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function layouts(): array {
		return [
			[
				'name'       => 'hero',
				'label'      => 'Hero',
				'display'    => 'block',
				'min'        => 0,
				'max'        => 0,
				'sub_fields' => [
					[
						'name'  => 'title',
						'label' => 'Title',
						'type'  => 'text',
						'key'   => 'field_hero_title',
					],
					[
						'name'  => 'image',
						'label' => 'Image',
						'type'  => 'image',
						'key'   => 'field_hero_image',
					],
				],
			],
			[
				'name'       => 'quote',
				'label'      => 'Quote',
				'display'    => 'block',
				'min'        => 0,
				'max'        => 0,
				'sub_fields' => [
					[
						'name'  => 'title',
						'label' => 'Attribution',
						'type'  => 'text',
						'key'   => 'field_quote_title',
					],
					[
						'name'  => 'body',
						'label' => 'Body',
						'type'  => 'textarea',
						'key'   => 'field_quote_body',
					],
				],
			],
		];
	}

	/**
	 * Three rows of mixed layouts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		return [
			[
				LayoutStore::LAYOUT_KEY => 'hero',
				'title'                 => 'Big Hero',
				'image'                 => 12,
			],
			[
				LayoutStore::LAYOUT_KEY => 'quote',
				'title'                 => 'Ada Lovelace',
				'body'                  => 'The Analytical Engine…',
			],
			[
				LayoutStore::LAYOUT_KEY => 'hero',
				'title'                 => 'Second Hero',
				'image'                 => null,
			],
		];
	}

	public function test_to_meta_writes_layout_names_and_indexed_sub_field_meta(): void {
		$meta = LayoutStore::toMeta( 'flex', 'field_flex001', $this->rows(), $this->layouts() );

		// The field's own meta value is the ordered array of layout names.
		$this->assertSame( [ 'hero', 'quote', 'hero' ], $meta['flex'] );
		$this->assertSame( 'field_flex001', $meta['_flex'] );

		$this->assertSame(
			[
				'flex'              => [ 'hero', 'quote', 'hero' ],
				'_flex'             => 'field_flex001',
				'flex_0_title'      => 'Big Hero',
				'_flex_0_title'     => 'field_hero_title',
				'flex_0_image'      => 12,
				'_flex_0_image'     => 'field_hero_image',
				'flex_1_title'      => 'Ada Lovelace',
				'_flex_1_title'     => 'field_quote_title',
				'flex_1_body'       => 'The Analytical Engine…',
				'_flex_1_body'      => 'field_quote_body',
				'flex_2_title'      => 'Second Hero',
				'_flex_2_title'     => 'field_hero_title',
				'flex_2_image'      => null,
				'_flex_2_image'     => 'field_hero_image',
			],
			$meta
		);
	}

	public function test_round_trip_preserves_rows_and_layout_order(): void {
		$rows = $this->rows();

		$meta   = LayoutStore::toMeta( 'flex', 'field_flex001', $rows, $this->layouts() );
		$loaded = LayoutStore::fromMeta( 'flex', 'field_flex001', $meta, $this->layouts() );

		$this->assertSame( $rows, $loaded );
		$this->assertSame(
			[ 'hero', 'quote', 'hero' ],
			array_column( $loaded, LayoutStore::LAYOUT_KEY )
		);
	}

	public function test_from_meta_reads_the_right_layouts_sub_fields_per_row(): void {
		$meta = LayoutStore::toMeta( 'flex', 'field_flex001', $this->rows(), $this->layouts() );

		$loaded = LayoutStore::fromMeta( 'flex', 'field_flex001', $meta, $this->layouts() );

		// Row 1 is a quote: it owns `body`, never the hero's `image`.
		$this->assertArrayHasKey( 'body', $loaded[1] );
		$this->assertArrayNotHasKey( 'image', $loaded[1] );
		// Row 0 is a hero: it owns `image`, never the quote's `body`.
		$this->assertArrayHasKey( 'image', $loaded[0] );
		$this->assertArrayNotHasKey( 'body', $loaded[0] );
	}

	public function test_empty_rows_produce_empty_layout_names(): void {
		$meta = LayoutStore::toMeta( 'flex', 'field_flex001', [], $this->layouts() );

		$this->assertSame( [], $meta['flex'] );
		$this->assertSame( 'field_flex001', $meta['_flex'] );
		$this->assertCount( 2, $meta );
	}

	public function test_empty_meta_loads_empty_rows(): void {
		$this->assertSame( [], LayoutStore::fromMeta( 'flex', 'field_flex001', [], $this->layouts() ) );
	}

	public function test_unknown_layout_rows_are_ignored_on_save(): void {
		$rows = [
			[
				LayoutStore::LAYOUT_KEY => 'hero',
				'title'                 => 'Kept',
			],
			[
				LayoutStore::LAYOUT_KEY => 'ghost',
				'title'                 => 'Dropped',
			],
			[
				'title' => 'No layout at all',
			],
			[
				LayoutStore::LAYOUT_KEY => 'quote',
				'title'                 => 'Also kept',
			],
		];

		$meta = LayoutStore::toMeta( 'flex', 'field_flex001', $rows, $this->layouts() );

		// Surviving rows are re-indexed contiguously — the layout-name array and
		// the {field}_{i}_{sub} keys can never drift apart.
		$this->assertSame( [ 'hero', 'quote' ], $meta['flex'] );
		$this->assertSame( 'Kept', $meta['flex_0_title'] );
		$this->assertSame( 'Also kept', $meta['flex_1_title'] );
		$this->assertArrayNotHasKey( 'flex_2_title', $meta );
	}

	public function test_unknown_layout_is_ignored_on_load(): void {
		$meta = [
			'flex'         => [ 'hero', 'ghost', 'quote' ],
			'_flex'        => 'field_flex001',
			'flex_0_title' => 'Hero row',
			'flex_1_title' => 'Ghost row',
			'flex_2_title' => 'Quote row',
			'flex_2_body'  => 'Body',
		];

		$rows = LayoutStore::fromMeta( 'flex', 'field_flex001', $meta, $this->layouts() );

		$this->assertCount( 2, $rows );
		$this->assertSame( 'hero', $rows[0][ LayoutStore::LAYOUT_KEY ] );
		$this->assertSame( 'Hero row', $rows[0]['title'] );
		$this->assertSame( 'quote', $rows[1][ LayoutStore::LAYOUT_KEY ] );
		$this->assertSame( 'Quote row', $rows[1]['title'] );
	}

	public function test_row_layout_and_find_layout(): void {
		$this->assertSame( 'hero', LayoutStore::rowLayout( [ LayoutStore::LAYOUT_KEY => 'hero' ] ) );
		$this->assertSame( '', LayoutStore::rowLayout( [ 'title' => 'x' ] ) );
		$this->assertSame( '', LayoutStore::rowLayout( [ LayoutStore::LAYOUT_KEY => [ 'not', 'scalar' ] ] ) );

		$this->assertSame( 'Quote', LayoutStore::findLayout( $this->layouts(), 'quote' )['label'] );
		$this->assertNull( LayoutStore::findLayout( $this->layouts(), 'ghost' ) );
		$this->assertNull( LayoutStore::findLayout( $this->layouts(), '' ) );
	}

	public function test_counts_by_layout(): void {
		$this->assertSame(
			[
				'hero'  => 2,
				'quote' => 1,
			],
			LayoutStore::countsByLayout( $this->rows() )
		);
		$this->assertSame( [], LayoutStore::countsByLayout( [] ) );
	}

	public function test_validate_layout_counts_reports_min_and_max_violations(): void {
		$layouts = $this->layouts();

		// Within range when no per-layout limits are set.
		$this->assertNull( LayoutStore::validateLayoutCounts( $this->rows(), $layouts ) );

		$layouts[0]['max'] = 1; // hero max 1, but two hero rows exist.
		$error             = LayoutStore::validateLayoutCounts( $this->rows(), $layouts );
		$this->assertSame( 'above_max', $error['error'] );
		$this->assertSame( 'hero', $error['layout'] );
		$this->assertSame( 1, $error['limit'] );

		$layouts             = $this->layouts();
		$layouts[1]['min']   = 2; // quote min 2, but only one quote row exists.
		$error               = LayoutStore::validateLayoutCounts( $this->rows(), $layouts );
		$this->assertSame( 'below_min', $error['error'] );
		$this->assertSame( 'quote', $error['layout'] );
		$this->assertSame( 'Quote', $error['label'] );
		$this->assertSame( 2, $error['limit'] );
	}

	public function test_normalize_layouts_fills_defaults_and_drops_duplicates(): void {
		$normalized = LayoutStore::normalizeLayouts(
			[
				[
					'name'       => 'hero',
					'sub_fields' => [
						[ 'name' => 'title' ],
						[ 'name' => 'title' ], // Duplicate subfield name — dropped.
						[ 'name' => '' ],      // Nameless — dropped.
					],
				],
				[ 'name' => 'hero' ],  // Duplicate layout name — dropped.
				[ 'label' => 'No name' ], // Nameless layout — dropped.
				'not-an-array',
			],
			'field_flex001'
		);

		$this->assertCount( 1, $normalized );
		$this->assertSame( 'hero', $normalized[0]['name'] );
		$this->assertSame( 'hero', $normalized[0]['label'] );
		$this->assertSame( 'block', $normalized[0]['display'] );
		$this->assertSame( 0, $normalized[0]['min'] );
		$this->assertSame( 0, $normalized[0]['max'] );
		$this->assertCount( 1, $normalized[0]['sub_fields'] );
		$this->assertSame( 'text', $normalized[0]['sub_fields'][0]['type'] );
		$this->assertSame(
			LayoutStore::subFieldKey( 'field_flex001', 'hero', 'title' ),
			$normalized[0]['sub_fields'][0]['key']
		);
		$this->assertSame( [], LayoutStore::normalizeLayouts( 'nope' ) );
	}

	public function test_sub_field_keys_are_layout_scoped_and_deterministic(): void {
		$a = LayoutStore::subFieldKey( 'field_flex001', 'hero', 'title' );
		$b = LayoutStore::subFieldKey( 'field_flex001', 'quote', 'title' );

		$this->assertNotSame( $a, $b );
		$this->assertSame( $a, LayoutStore::subFieldKey( 'field_flex001', 'hero', 'title' ) );
		$this->assertMatchesRegularExpression( '/^field_[a-f0-9]{16}$/', $a );
	}
}
