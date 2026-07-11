<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

class RepeaterLifecycleTest extends \WP_UnitTestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function field_config(): array {
		return [
			'key'        => 'field_rep_test',
			'name'       => 'rep_test',
			'type'       => 'repeater_ext',
			'min'        => 1,
			'max'        => 3,
			'sub_fields' => [
				[
					'key'   => 'field_sub_title',
					'name'  => 'title',
					'type'  => 'text',
					'label' => 'Title',
				],
			],
		];
	}

	public function test_fr_rep_1_and_2_save_and_load_rows(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field_config();

		$rows = [
			['title' => 'First'],
			['title' => 'Second'],
		];

		acf_update_value( $rows, $post_id, $field );

		$loaded = acf_get_value( $post_id, $field );

		$this->assertSame( $rows, $loaded );
	}

	public function test_fr_rep_2_meta_keys_are_acf_compatible(): void {
		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();

		acf_update_value( [['title' => 'One']], $post_id, $field );

		$this->assertSame( '1', get_post_meta( $post_id, 'rep_test', true ) );
		$this->assertSame( 'One', get_post_meta( $post_id, 'rep_test_0_title', true ) );
		$this->assertSame( 'field_rep_test', get_post_meta( $post_id, '_rep_test', true ) );
	}

	public function test_fr_rep_3_validation_rejects_below_min(): void {
		$field = $this->field_config();
		$field['value'] = [];

		$result = acf_validate_value( [], $field, 'acf[field_rep_test]' );

		$this->assertIsString( $result );
		$this->assertStringContainsString( 'Minimum', $result );
	}

	public function test_fr_rep_3_validation_rejects_above_max(): void {
		$field = $this->field_config();
		$field['value'] = [
			['title' => 'A'],
			['title' => 'B'],
			['title' => 'C'],
			['title' => 'D'],
		];

		$result = acf_validate_value( $field['value'], $field, 'acf[field_rep_test]' );

		$this->assertIsString( $result );
		$this->assertStringContainsString( 'Maximum', $result );
	}

	public function test_fr_rep_4_reorder_persists(): void {
		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();

		$rows = [
			['title' => 'Alpha'],
			['title' => 'Beta'],
			['title' => 'Gamma'],
		];

		acf_update_value( $rows, $post_id, $field );

		$reordered = [
			['title' => 'Gamma'],
			['title' => 'Alpha'],
			['title' => 'Beta'],
		];

		acf_update_value( $reordered, $post_id, $field );

		$loaded = acf_get_value( $post_id, $field );

		$this->assertSame( $reordered, $loaded );
	}
}
