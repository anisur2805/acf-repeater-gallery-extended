<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

/**
 * FR-REP-1..4 — the repeater's value lifecycle, asserted against the ACF Pro
 * contract this plugin commits to (CLAUDE.md, decisions/0004):
 *
 *  - raw rows (`acf_get_value()` → `load_value`) are keyed by subfield KEY, because
 *    that is what ACF's own loop API reads back (`get_sub_field()` →
 *    `get_row_sub_value( $sub_field['key'] )`);
 *  - formatted rows (`acf_format_value()` → what `get_field()` returns) are keyed by
 *    subfield NAME, each value run through its own field type;
 *  - meta is ACF Pro compatible: `{field}` count, `_{field}` field key,
 *    `{field}_{i}_{sub}` value, `_{field}_{i}_{sub}` subfield key reference;
 *  - min/max raises an ACF validation error — never a silent truncation.
 */
class RepeaterLifecycleTest extends \WP_UnitTestCase {

	private const FIELD_KEY = 'field_rep_test';
	private const SUB_KEY   = 'field_sub_title';
	private const INPUT     = 'acf[field_rep_test]';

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
			'key'        => self::FIELD_KEY,
			'name'       => 'rep_test',
			'type'       => 'repeater_ext',
			'min'        => 1,
			'max'        => 3,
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

	/**
	 * The same rows in both shapes of the contract: `raw` is key-keyed (what
	 * load_value returns), `named` is name-keyed (what format_value returns, and
	 * what a programmatic update_field() posts).
	 *
	 * @param array<int, string> $titles Ordered `title` values.
	 * @return array{raw: array<int, array<string, string>>, named: array<int, array<string, string>>}
	 */
	private function rows( array $titles ): array {
		$raw   = [];
		$named = [];

		foreach ( $titles as $title ) {
			$raw[]   = [ self::SUB_KEY => $title ];
			$named[] = [ 'title' => $title ];
		}

		return [
			'raw'   => $raw,
			'named' => $named,
		];
	}

	public function test_fr_rep_1_and_2_save_and_load_rows(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field_config();
		$rows    = $this->rows( [ 'First', 'Second' ] );

		acf_update_value( $rows['named'], $post_id, $field );

		// Raw read: rows keyed by subfield KEY, as ACF's loop API expects.
		$raw = acf_get_value( $post_id, $field );
		$this->assertSame( $rows['raw'], $raw );

		// Formatted read (the get_field() path): rows keyed by subfield NAME.
		$this->assertSame( $rows['named'], acf_format_value( $raw, $post_id, $field ) );
	}

	public function test_fr_rep_2_meta_keys_are_acf_compatible(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field_config();

		acf_update_value( [ [ 'title' => 'One' ] ], $post_id, $field );

		$this->assertSame( '1', get_post_meta( $post_id, 'rep_test', true ) );
		$this->assertSame( 'One', get_post_meta( $post_id, 'rep_test_0_title', true ) );
		$this->assertSame( 'field_rep_test', get_post_meta( $post_id, '_rep_test', true ) );
		// The per-cell subfield key reference ACF Pro writes alongside every value.
		$this->assertSame( self::SUB_KEY, get_post_meta( $post_id, '_rep_test_0_title', true ) );
	}

	public function test_fr_rep_3_validation_rejects_below_min(): void {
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

	public function test_fr_rep_3_validation_rejects_above_max(): void {
		$field = acf_validate_field( $this->field_config() );
		$rows  = $this->rows( [ 'A', 'B', 'C', 'D' ] )['named']; // 4 rows, max is 3.

		$this->assertFalse( acf_validate_value( $rows, $field, self::INPUT ) );

		$errors = acf_get_validation_errors();
		$this->assertCount( 1, $errors );
		$this->assertSame( self::INPUT, $errors[0]['input'] );
		$this->assertStringContainsString( 'Maximum', $errors[0]['message'] );
	}

	public function test_fr_rep_3_validation_accepts_a_row_count_in_range(): void {
		$field = acf_validate_field( $this->field_config() );
		$rows  = $this->rows( [ 'A', 'B' ] )['named'];

		$this->assertTrue( acf_validate_value( $rows, $field, self::INPUT ) );
		$this->assertEmpty( acf_get_validation_errors() );
	}

	public function test_fr_rep_4_reorder_persists(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field_config();

		acf_update_value( $this->rows( [ 'Alpha', 'Beta', 'Gamma' ] )['named'], $post_id, $field );

		$reordered = $this->rows( [ 'Gamma', 'Alpha', 'Beta' ] );
		acf_update_value( $reordered['named'], $post_id, $field );

		$this->assertSame( $reordered['raw'], acf_get_value( $post_id, $field ) );

		// The cells themselves are rewritten in the new order — not just the value
		// that happens to be loaded.
		$this->assertSame( '3', get_post_meta( $post_id, 'rep_test', true ) );
		$this->assertSame( 'Gamma', get_post_meta( $post_id, 'rep_test_0_title', true ) );
		$this->assertSame( 'Alpha', get_post_meta( $post_id, 'rep_test_1_title', true ) );
		$this->assertSame( 'Beta', get_post_meta( $post_id, 'rep_test_2_title', true ) );
	}
}
