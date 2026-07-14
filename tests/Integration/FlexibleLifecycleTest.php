<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

use ARGE\Admin\Ajax;
use ARGE\Fields\FlexibleContentField;
use ARGE\Flexible\LayoutStore;

/**
 * Integration coverage for the Flexible Content (Extended) field type (Slice C3).
 *
 * Uses the core AJAX harness so wp_send_json_* / check_ajax_referer die paths are
 * captured instead of terminating PHPUnit — the layouts-save endpoint is asserted
 * in the same class as the value lifecycle because both hang off the same option.
 */
class FlexibleLifecycleTest extends \WP_Ajax_UnitTestCase {

	private const FIELD_KEY   = 'field_arge_flex_test';
	private const FIELD_NAME  = 'flex_test';
	private const HERO_TITLE  = 'field_arge_flex_hero_title';
	private const QUOTE_TITLE = 'field_arge_flex_quote_title';
	private const QUOTE_BODY  = 'field_arge_flex_quote_body';

	public function set_up(): void {
		parent::set_up();

		( new Ajax() )->register();
		$this->save_layouts();
	}

	public function tear_down(): void {
		delete_option( FlexibleContentField::LAYOUTS_OPTION_PREFIX . self::FIELD_KEY );
		parent::tear_down();
	}

	/**
	 * Two layouts that deliberately share the subfield NAME `title` — the case
	 * that proves get_sub_field() resolves within the current row's layout.
	 *
	 * @param array<string, int> $limits Optional per-layout min/max overrides.
	 * @return void
	 */
	private function save_layouts( array $limits = [] ): void {
		update_option(
			FlexibleContentField::LAYOUTS_OPTION_PREFIX . self::FIELD_KEY,
			[
				[
					'name'       => 'hero',
					'label'      => 'Hero',
					'display'    => 'block',
					'min'        => $limits['hero_min'] ?? 0,
					'max'        => $limits['hero_max'] ?? 0,
					'sub_fields' => [
						[
							'name'  => 'title',
							'label' => 'Title',
							'type'  => 'text',
							'key'   => self::HERO_TITLE,
						],
					],
				],
				[
					'name'       => 'quote',
					'label'      => 'Quote',
					'display'    => 'block',
					'min'        => $limits['quote_min'] ?? 0,
					'max'        => $limits['quote_max'] ?? 0,
					'sub_fields' => [
						[
							'name'  => 'title',
							'label' => 'Attribution',
							'type'  => 'text',
							'key'   => self::QUOTE_TITLE,
						],
						[
							'name'  => 'body',
							'label' => 'Body',
							'type'  => 'textarea',
							'key'   => self::QUOTE_BODY,
						],
					],
				],
			]
		);
	}

	/**
	 * Register the flexible field in a real field group so the template API
	 * (have_rows / get_row_layout / get_sub_field) can resolve it by name.
	 *
	 * @param array<string, mixed> $overrides Field setting overrides.
	 * @return void
	 */
	private function register_field_group( array $overrides = [] ): void {
		acf_add_local_field_group(
			[
				'key'      => 'group_arge_flex',
				'title'    => 'Flexible Test',
				'fields'   => [
					array_merge(
						[
							'key'          => self::FIELD_KEY,
							'label'        => 'Sections',
							'name'         => self::FIELD_NAME,
							'type'         => 'flexible_ext',
							'min'          => 0,
							'max'          => 0,
							'button_label' => 'Add Row',
						],
						$overrides
					),
				],
				'location' => [
					[
						[
							'param'    => 'post_type',
							'operator' => '==',
							'value'    => 'post',
						],
					],
				],
			]
		);
	}

	/**
	 * Field config as the lifecycle methods receive it.
	 *
	 * @param array<string, mixed> $overrides Setting overrides.
	 * @return array<string, mixed>
	 */
	private function field( array $overrides = [] ): array {
		return array_merge(
			[
				'key'          => self::FIELD_KEY,
				'label'        => 'Sections',
				'name'         => self::FIELD_NAME,
				'type'         => 'flexible_ext',
				'prefix'       => 'acf',
				'min'          => 0,
				'max'          => 0,
				'button_label' => 'Add Row',
			],
			$overrides
		);
	}

	/**
	 * Three rows of mixed layouts, in the admin POST shape (subfield KEY keyed,
	 * each row declaring its layout).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function posted_rows(): array {
		return [
			[
				LayoutStore::LAYOUT_KEY => 'hero',
				self::HERO_TITLE        => 'First Hero',
			],
			[
				LayoutStore::LAYOUT_KEY => 'quote',
				self::QUOTE_TITLE       => 'Ada Lovelace',
				self::QUOTE_BODY        => 'The Analytical Engine.',
			],
			[
				LayoutStore::LAYOUT_KEY => 'hero',
				self::HERO_TITLE        => 'Second Hero',
			],
		];
	}

	/**
	 * Dispatch a registered AJAX action and capture the outcome.
	 *
	 * @param string $action Action slug (without the wp_ajax_ prefix).
	 * @return array{stopped: bool, body: string, json: array<string, mixed>|null}
	 */
	private function dispatch( string $action ): array {
		$stopped = false;
		try {
			$this->_handleAjax( $action );
		} catch ( \WPAjaxDieContinueException $e ) {
			unset( $e );
		} catch ( \WPAjaxDieStopException $e ) {
			$stopped = true;
			unset( $e );
		}

		$decoded = json_decode( $this->_last_response, true );

		return [
			'stopped' => $stopped,
			'body'    => $this->_last_response,
			'json'    => is_array( $decoded ) ? $decoded : null,
		];
	}

	public function test_field_type_registered(): void {
		$types = acf_get_field_types();
		$this->assertArrayHasKey( 'flexible_ext', $types );

		$field = acf_get_field_type( 'flexible_ext' );
		$this->assertSame( 'flexible_ext', $field->name );
		$this->assertSame( 'Flexible Content (Extended)', $field->label );
		$this->assertSame( 'layout', $field->category );
	}

	public function test_render_field_outputs_a_template_and_menu_item_per_layout(): void {
		$field          = $this->field();
		$field['value'] = [];

		ob_start();
		acf_get_field_type( 'flexible_ext' )->render_field( $field );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'arge-flexible-template-' . self::FIELD_KEY . '-hero', $html );
		$this->assertStringContainsString( 'arge-flexible-template-' . self::FIELD_KEY . '-quote', $html );
		$this->assertStringContainsString( 'data-layout="hero"', $html );
		$this->assertStringContainsString( 'data-layout="quote"', $html );

		// Every row posts its layout name alongside its subfield inputs.
		$this->assertStringContainsString(
			'name="acf[' . self::FIELD_KEY . '][__INDEX__][' . LayoutStore::LAYOUT_KEY . ']"',
			$html
		);
		$this->assertStringContainsString(
			'acf[' . self::FIELD_KEY . '][__INDEX__][' . self::HERO_TITLE . ']',
			$html
		);
	}

	public function test_mixed_layout_rows_round_trip_through_save_and_load(): void {
		$post_id = self::factory()->post->create();
		$field   = $this->field();

		acf_update_value( $this->posted_rows(), $post_id, $field );

		// Storage matches ACF Pro: {field} = ordered layout names, subfield values
		// under {field}_{i}_{sub_name} with _-prefixed reference keys.
		$this->assertSame(
			[ 'hero', 'quote', 'hero' ],
			get_post_meta( $post_id, self::FIELD_NAME, true )
		);
		$this->assertSame( 'First Hero', get_post_meta( $post_id, 'flex_test_0_title', true ) );
		$this->assertSame( self::HERO_TITLE, get_post_meta( $post_id, '_flex_test_0_title', true ) );
		$this->assertSame( 'Ada Lovelace', get_post_meta( $post_id, 'flex_test_1_title', true ) );
		$this->assertSame( 'The Analytical Engine.', get_post_meta( $post_id, 'flex_test_1_body', true ) );
		$this->assertSame( self::QUOTE_BODY, get_post_meta( $post_id, '_flex_test_1_body', true ) );
		$this->assertSame( 'Second Hero', get_post_meta( $post_id, 'flex_test_2_title', true ) );

		// Raw load: rows keyed by subfield KEY (ACF loop convention) + acf_fc_layout.
		$raw = acf_get_value( $post_id, $field );
		$this->assertCount( 3, $raw );
		$this->assertSame( 'hero', $raw[0][ LayoutStore::LAYOUT_KEY ] );
		$this->assertSame( 'First Hero', $raw[0][ self::HERO_TITLE ] );
		$this->assertSame( 'quote', $raw[1][ LayoutStore::LAYOUT_KEY ] );
		$this->assertSame( 'The Analytical Engine.', $raw[1][ self::QUOTE_BODY ] );

		// Formatted rows are name-keyed and still carry their layout name.
		$formatted = acf_format_value( $raw, $post_id, $field );
		$this->assertSame( 'hero', $formatted[0][ LayoutStore::LAYOUT_KEY ] );
		$this->assertSame( 'First Hero', $formatted[0]['title'] );
		$this->assertSame( 'Ada Lovelace', $formatted[1]['title'] );
		$this->assertArrayNotHasKey( 'body', $formatted[0] );
	}

	public function test_have_rows_get_row_layout_and_get_sub_field_read_rows_in_order(): void {
		$this->register_field_group();

		$post_id = self::factory()->post->create();
		acf_update_value( $this->posted_rows(), $post_id, $this->field() );

		$seen = [];
		while ( have_rows( self::FIELD_NAME, $post_id ) ) {
			the_row();
			$seen[] = [
				'layout' => get_row_layout(),
				'title'  => get_sub_field( 'title' ),
				'body'   => get_sub_field( 'body' ),
			];
		}

		$this->assertCount( 3, $seen );
		$this->assertSame( [ 'hero', 'quote', 'hero' ], array_column( $seen, 'layout' ) );
		// `title` exists in BOTH layouts with different keys — each row must
		// resolve its OWN layout's sub field.
		$this->assertSame( 'First Hero', $seen[0]['title'] );
		$this->assertSame( 'Ada Lovelace', $seen[1]['title'] );
		$this->assertSame( 'Second Hero', $seen[2]['title'] );
		$this->assertSame( 'The Analytical Engine.', $seen[1]['body'] );
		// `body` only exists in the quote layout.
		$this->assertFalse( $seen[0]['body'] );
	}

	public function test_overall_max_returns_a_validation_error(): void {
		$field = $this->field( [ 'max' => 2 ] );

		$valid = acf_get_field_type( 'flexible_ext' )->validate_value( true, $this->posted_rows(), $field, 'acf[' . self::FIELD_KEY . ']' );

		$this->assertIsString( $valid );
		$this->assertStringContainsString( '2', $valid );
	}

	public function test_overall_min_returns_a_validation_error(): void {
		$field = $this->field( [ 'min' => 5 ] );

		$valid = acf_get_field_type( 'flexible_ext' )->validate_value( true, $this->posted_rows(), $field, 'acf[' . self::FIELD_KEY . ']' );

		$this->assertIsString( $valid );
		$this->assertStringContainsString( '5', $valid );
	}

	public function test_per_layout_max_returns_a_validation_error(): void {
		$this->save_layouts( [ 'hero_max' => 1 ] );

		$valid = acf_get_field_type( 'flexible_ext' )->validate_value( true, $this->posted_rows(), $this->field(), 'acf[' . self::FIELD_KEY . ']' );

		$this->assertIsString( $valid );
		$this->assertStringContainsString( 'Hero', $valid );
	}

	public function test_valid_row_count_passes_validation(): void {
		$valid = acf_get_field_type( 'flexible_ext' )->validate_value( true, $this->posted_rows(), $this->field( [ 'max' => 3 ] ), 'acf[' . self::FIELD_KEY . ']' );

		$this->assertTrue( $valid );
	}

	public function test_ajax_save_flexible_layouts_persists_sanitized_option(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$_POST = [
			'nonce'     => wp_create_nonce( 'arge_flexible_layouts' ),
			'field_key' => self::FIELD_KEY,
			'layouts'   => wp_json_encode(
				[
					[
						'name'       => 'Hero Banner!',
						'label'      => '<b>Hero</b>',
						'display'    => 'bogus',
						'min'        => '-3',
						'max'        => '2',
						'sub_fields' => [
							[
								'name'  => 'Title!!',
								'label' => 'Title',
								'type'  => 'not_a_type',
							],
						],
					],
					[ 'label' => 'Nameless layout — dropped' ],
				]
			),
		];

		$result = $this->dispatch( 'arge_save_flexible_layouts' );

		$this->assertNotNull( $result['json'] );
		$this->assertTrue( $result['json']['success'] );

		$stored = get_option( FlexibleContentField::LAYOUTS_OPTION_PREFIX . self::FIELD_KEY );
		$this->assertCount( 1, $stored );
		// sanitize_key (ADR 0011): lowercased, and every character outside
		// [a-z0-9_-] is STRIPPED, not substituted — so the space and the "!" both
		// disappear. (The layouts editor slugifies to `hero_banner` before it
		// posts; this endpoint is the server-side backstop for anything else.)
		$this->assertSame( 'herobanner', $stored[0]['name'] );
		$this->assertSame( 'Hero', $stored[0]['label'] );    // sanitize_text_field.
		$this->assertSame( 'block', $stored[0]['display'] ); // allowlist fallback.
		// absint (ADR 0011) returns the ABSOLUTE value, so a hand-crafted negative
		// comes back as its magnitude. What it guarantees is that a negative min can
		// never reach the option — and the layouts editor clamps with Math.max(0, …)
		// client-side, so nothing legitimate ever posts -3.
		$this->assertSame( 3, $stored[0]['min'] );
		$this->assertSame( 2, $stored[0]['max'] );
		$this->assertSame( 'title', $stored[0]['sub_fields'][0]['name'] );
		$this->assertSame( 'text', $stored[0]['sub_fields'][0]['type'] ); // type allowlist.
	}

	public function test_ajax_save_flexible_layouts_rejects_bad_nonce(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		delete_option( FlexibleContentField::LAYOUTS_OPTION_PREFIX . self::FIELD_KEY );

		$_POST = [
			'nonce'     => 'not-a-valid-nonce',
			'field_key' => self::FIELD_KEY,
			'layouts'   => wp_json_encode( [ [ 'name' => 'hero' ] ] ),
		];

		$result = $this->dispatch( 'arge_save_flexible_layouts' );

		$this->assertTrue( $result['stopped'] );
		$this->assertFalse( get_option( FlexibleContentField::LAYOUTS_OPTION_PREFIX . self::FIELD_KEY, false ) );
	}

	public function test_ajax_save_flexible_layouts_rejects_missing_capability(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );
		delete_option( FlexibleContentField::LAYOUTS_OPTION_PREFIX . self::FIELD_KEY );

		$_POST = [
			'nonce'     => wp_create_nonce( 'arge_flexible_layouts' ),
			'field_key' => self::FIELD_KEY,
			'layouts'   => wp_json_encode( [ [ 'name' => 'hero' ] ] ),
		];

		$result = $this->dispatch( 'arge_save_flexible_layouts' );

		$this->assertNotNull( $result['json'] );
		$this->assertFalse( $result['json']['success'] );
		$this->assertFalse( get_option( FlexibleContentField::LAYOUTS_OPTION_PREFIX . self::FIELD_KEY, false ) );
	}
}
