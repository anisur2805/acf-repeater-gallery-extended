<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

/**
 * FR-REP-8: a `page_size` setting is an admin-editing concern only. It must not
 * truncate the stored value, and the frontend read must still return every row.
 */
class RepeaterPaginationTest extends \WP_UnitTestCase {

	private const SUB_KEY = 'field_sub_title';

	/**
	 * @param int $page_size Rows-per-page setting under test.
	 * @return array<string, mixed>
	 */
	private function field_config( int $page_size ): array {
		return [
			'key'        => 'field_rep_page',
			'name'       => 'rep_page',
			'type'       => 'repeater_ext',
			'min'        => 0,
			'max'        => 0,
			'page_size'  => $page_size,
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

	public function test_fr_rep_8_page_size_does_not_truncate_saved_value(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field_config( 2 );

		$rows = [];
		$raw  = [];
		for ( $i = 1; $i <= 7; $i++ ) {
			$rows[] = [ 'title' => 'Row ' . $i ];
			$raw[]  = [ self::SUB_KEY => 'Row ' . $i ];
		}

		acf_update_value( $rows, $post_id, $field );

		// All seven rows persist even though the editor paginates two per page.
		$this->assertSame( '7', get_post_meta( $post_id, 'rep_page', true ) );
		$this->assertSame( 'Row 7', get_post_meta( $post_id, 'rep_page_6_title', true ) );
		// Raw rows are key-keyed (ACF loop convention) — and every one is still there.
		$this->assertSame( $raw, acf_get_value( $post_id, $field ) );
	}

	public function test_fr_rep_8_frontend_read_returns_all_rows(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field_config( 3 );

		$rows = [];
		for ( $i = 1; $i <= 8; $i++ ) {
			$rows[] = [ 'title' => 'Item ' . $i ];
		}

		acf_update_value( $rows, $post_id, $field );

		// Frontend formatted read (have_rows/get_sub_field path) sees every row.
		$formatted = acf_format_value( acf_get_value( $post_id, $field ), $post_id, $field );

		$this->assertCount( 8, $formatted );
		$this->assertSame( 'Item 1', $formatted[0]['title'] );
		$this->assertSame( 'Item 8', $formatted[7]['title'] );
	}
}
