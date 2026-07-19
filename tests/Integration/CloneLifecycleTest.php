<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

use ARGE\Admin\Ajax;
use ARGE\Fields\CloneField;

/**
 * Integration coverage for the Clone (Extended) field type (Slice C2).
 *
 * Uses the core AJAX harness so wp_send_json_* / check_ajax_referer die paths are
 * captured instead of terminating PHPUnit — the clone-target endpoint is asserted
 * in the same class as the value lifecycle because both hang off the same option.
 */
class CloneLifecycleTest extends \WP_Ajax_UnitTestCase {

	private const SOURCE_GROUP_KEY = 'group_arge_clone_source';
	private const CLONE_FIELD_KEY  = 'field_arge_clone_test';

	public function set_up(): void {
		parent::set_up();

		( new Ajax() )->register();

		// A real source field group for the clone field to target.
		acf_add_local_field_group(
			[
				'key'      => self::SOURCE_GROUP_KEY,
				'title'    => 'Clone Source',
				'fields'   => [
					[
						'key'   => 'field_arge_src_title',
						'label' => 'Title',
						'name'  => 'title',
						'type'  => 'text',
					],
					[
						'key'   => 'field_arge_src_body',
						'label' => 'Body',
						'name'  => 'body',
						'type'  => 'textarea',
					],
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

	public function tear_down(): void {
		delete_option( CloneField::TARGETS_OPTION_PREFIX . self::CLONE_FIELD_KEY );
		parent::tear_down();
	}

	/**
	 * Clone field config. The targets themselves live in the per-field option
	 * (ADR 0003), which is the source of truth for every lifecycle method.
	 *
	 * @param array<string, mixed> $overrides Setting overrides.
	 * @return array<string, mixed>
	 */
	private function clone_field( array $overrides = [] ): array {
		return array_merge(
			[
				'key'          => self::CLONE_FIELD_KEY,
				'name'         => 'clone_test',
				'label'        => 'Hero',
				'type'         => 'clone_ext',
				'prefix'       => 'acf',
				'display'      => 'group',
				'prefix_label' => 0,
				'prefix_name'  => 1,
			],
			$overrides
		);
	}

	/**
	 * Select the source group as this clone field's only target.
	 *
	 * @return void
	 */
	private function select_source_group(): void {
		update_option(
			CloneField::TARGETS_OPTION_PREFIX . self::CLONE_FIELD_KEY,
			[
				[
					'type' => 'group',
					'id'   => self::SOURCE_GROUP_KEY,
				],
			]
		);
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
		$this->assertArrayHasKey( 'clone_ext', $types );

		$field = acf_get_field_type( 'clone_ext' );
		$this->assertSame( 'clone_ext', $field->name );
		$this->assertSame( 'Clone (Extended)', $field->label );
		$this->assertSame( 'layout', $field->category );
	}

	public function test_selected_target_group_renders_its_fields(): void {
		$this->select_source_group();

		$field = $this->clone_field();
		$field['value'] = [];

		ob_start();
		acf_get_field_type( 'clone_ext' )->render_field( $field );
		$html = (string) ob_get_clean();

		// Cloned inputs post under acf[{clone_key}][{cloned_sub_key}], where the
		// cloned sub key is {clone_key}_{source_key} (unique per clone field).
		$this->assertStringContainsString( 'acf[' . self::CLONE_FIELD_KEY . '][' . self::CLONE_FIELD_KEY . '_field_arge_src_title]', $html );
		$this->assertStringContainsString( 'acf[' . self::CLONE_FIELD_KEY . '][' . self::CLONE_FIELD_KEY . '_field_arge_src_body]', $html );

		// Group display mode wraps the cloned fields in a labelled group.
		$this->assertStringContainsString( 'arge-clone--group', $html );
		$this->assertStringContainsString( 'Hero', $html );
	}

	public function test_seamless_mode_renders_fields_without_group_header(): void {
		$this->select_source_group();

		$field = $this->clone_field( [ 'display' => 'seamless' ] );
		$field['value'] = [];

		ob_start();
		acf_get_field_type( 'clone_ext' )->render_field( $field );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'arge-clone--seamless', $html );
		$this->assertStringNotContainsString( 'arge-clone__toggle', $html );
		$this->assertStringContainsString( 'acf[' . self::CLONE_FIELD_KEY . '][' . self::CLONE_FIELD_KEY . '_field_arge_src_title]', $html );
	}

	public function test_no_targets_renders_empty_state_and_no_values(): void {
		$field          = $this->clone_field();
		$field['value'] = [];

		ob_start();
		acf_get_field_type( 'clone_ext' )->render_field( $field );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'arge-clone__empty', $html );

		$post_id = self::factory()->post->create();
		$this->assertSame( [], acf_get_value( $post_id, $this->clone_field() ) );
	}

	public function test_cloned_values_round_trip_through_save_and_load(): void {
		$this->select_source_group();

		$post_id  = self::factory()->post->create();
		$field    = $this->clone_field();
		$title_id = self::CLONE_FIELD_KEY . '_field_arge_src_title';
		$body_id  = self::CLONE_FIELD_KEY . '_field_arge_src_body';

		// Admin POST shape: values keyed by cloned subfield key.
		acf_update_value(
			[
				$title_id => 'Cloned Title',
				$body_id  => 'Cloned Body',
			],
			$post_id,
			$field
		);

		// Storage is self-contained and prefixed with the clone field's name
		// (decisions/0010), in both display modes.
		$this->assertSame( 'Cloned Title', get_post_meta( $post_id, 'clone_test_title', true ) );
		$this->assertSame( 'Cloned Body', get_post_meta( $post_id, 'clone_test_body', true ) );
		$this->assertSame( $title_id, get_post_meta( $post_id, '_clone_test_title', true ) );

		// Raw load returns values keyed by cloned subfield key.
		$loaded = acf_get_value( $post_id, $field );
		$this->assertSame( 'Cloned Title', $loaded[ $title_id ] );
		$this->assertSame( 'Cloned Body', $loaded[ $body_id ] );

		// Formatted value is name-keyed, prefixed with the clone field's name.
		$formatted = acf_format_value( $loaded, $post_id, $field );
		$this->assertSame( 'Cloned Title', $formatted['clone_test_title'] );
		$this->assertArrayHasKey( 'clone_test_body', $formatted );
	}

	public function test_prefix_name_off_exposes_plain_names_in_formatted_value(): void {
		$this->select_source_group();

		$post_id = self::factory()->post->create();
		$field   = $this->clone_field( [ 'prefix_name' => 0 ] );

		acf_update_value(
			[ self::CLONE_FIELD_KEY . '_field_arge_src_title' => 'Plain Name' ],
			$post_id,
			$field
		);

		$formatted = acf_format_value( acf_get_value( $post_id, $field ), $post_id, $field );

		// Storage stays prefixed; only the template-facing key changes.
		$this->assertSame( 'Plain Name', get_post_meta( $post_id, 'clone_test_title', true ) );
		$this->assertSame( 'Plain Name', $formatted['title'] );
		$this->assertArrayNotHasKey( 'clone_test_title', $formatted );
	}

	public function test_seamless_unprefixed_values_stored_as_parent_level_siblings(): void {
		$this->select_source_group();

		$post_id  = self::factory()->post->create();
		$field    = $this->clone_field(
			[
				'display'     => 'seamless',
				'prefix_name' => 0,
			]
		);
		$title_id = self::CLONE_FIELD_KEY . '_field_arge_src_title';
		$body_id  = self::CLONE_FIELD_KEY . '_field_arge_src_body';

		acf_update_value(
			[
				$title_id => 'Seamless Title',
				$body_id  => 'Seamless Body',
			],
			$post_id,
			$field
		);

		// Values live UNPREFIXED at the top level of the post, with ACF-style
		// reference keys — exactly like real sibling fields (E1, decisions/0010).
		$this->assertSame( 'Seamless Title', get_post_meta( $post_id, 'title', true ) );
		$this->assertSame( 'Seamless Body', get_post_meta( $post_id, 'body', true ) );
		$this->assertSame( $title_id, get_post_meta( $post_id, '_title', true ) );

		// No prefixed rows are written in this mode.
		$this->assertSame( '', get_post_meta( $post_id, 'clone_test_title', true ) );

		// A plain get_field() resolves the cloned value like a real sibling.
		$this->assertSame( 'Seamless Title', get_field( 'title', $post_id ) );

		// The clone field itself still assembles the full array (ACF Pro parity).
		$loaded = acf_get_value( $post_id, $field );
		$this->assertSame( 'Seamless Title', $loaded[ $title_id ] );
		$this->assertSame( 'Seamless Body', $loaded[ $body_id ] );

		$formatted = acf_format_value( $loaded, $post_id, $field );
		$this->assertSame( 'Seamless Title', $formatted['title'] );
		$this->assertSame( 'Seamless Body', $formatted['body'] );
	}

	public function test_seamless_unprefixed_read_falls_back_to_prefixed_meta(): void {
		$this->select_source_group();

		$post_id  = self::factory()->post->create();
		$title_id = self::CLONE_FIELD_KEY . '_field_arge_src_title';

		// Values saved by the pre-E1 always-prefixed storage (or before a mode
		// switch) must stay readable in seamless-unprefixed mode.
		update_post_meta( $post_id, 'clone_test_title', 'Old Prefixed Title' );
		update_post_meta( $post_id, '_clone_test_title', $title_id );

		$field = $this->clone_field(
			[
				'display'     => 'seamless',
				'prefix_name' => 0,
			]
		);

		$loaded = acf_get_value( $post_id, $field );
		$this->assertSame( 'Old Prefixed Title', $loaded[ $title_id ] );

		// Once an unprefixed row exists it wins — and the old prefixed row is
		// never deleted (migration-safe, decisions/0010 E1 amendment).
		acf_update_value( [ $title_id => 'New Seamless Title' ], $post_id, $field );

		$loaded = acf_get_value( $post_id, $field );
		$this->assertSame( 'New Seamless Title', $loaded[ $title_id ] );
		$this->assertSame( 'Old Prefixed Title', get_post_meta( $post_id, 'clone_test_title', true ) );
	}

	public function test_seamless_unprefixed_collision_last_write_wins_and_unposted_meta_kept(): void {
		$this->select_source_group();

		$post_id  = self::factory()->post->create();
		$title_id = self::CLONE_FIELD_KEY . '_field_arge_src_title';

		// A real field on the same screen already owns the `title` row: the
		// clone's save overwrites it — last write wins, like ACF Pro (documented
		// in decisions/0010) — and never fatals.
		update_post_meta( $post_id, 'title', 'Real Field Value' );
		// The `body` subfield is NOT posted below: its shared-namespace row must
		// survive the save untouched (never delete in unprefixed mode).
		update_post_meta( $post_id, 'body', 'Untouched Body' );

		$field = $this->clone_field(
			[
				'display'     => 'seamless',
				'prefix_name' => 0,
			]
		);

		acf_update_value( [ $title_id => 'Clone Wins' ], $post_id, $field );

		$this->assertSame( 'Clone Wins', get_post_meta( $post_id, 'title', true ) );
		$this->assertSame( 'Untouched Body', get_post_meta( $post_id, 'body', true ) );
	}

	public function test_seamless_with_prefix_on_keeps_prefixed_storage(): void {
		$this->select_source_group();

		$post_id  = self::factory()->post->create();
		$title_id = self::CLONE_FIELD_KEY . '_field_arge_src_title';

		// Seamless display with "Prefix Field Names" ON is unchanged: storage
		// stays self-contained and prefixed (only seamless + prefix OFF merges).
		$field = $this->clone_field(
			[
				'display'     => 'seamless',
				'prefix_name' => 1,
			]
		);

		acf_update_value( [ $title_id => 'Still Prefixed' ], $post_id, $field );

		$this->assertSame( 'Still Prefixed', get_post_meta( $post_id, 'clone_test_title', true ) );
		$this->assertSame( '', get_post_meta( $post_id, 'title', true ) );
	}

	public function test_ajax_save_clone_targets_persists_sanitized_option(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$_POST = [
			'nonce'     => wp_create_nonce( 'arge_clone_targets' ),
			'field_key' => self::CLONE_FIELD_KEY,
			'targets'   => wp_json_encode(
				[ 'group:' . self::SOURCE_GROUP_KEY, 'bogus:nope', 'group:' . self::SOURCE_GROUP_KEY ]
			),
		];

		$result = $this->dispatch( 'arge_save_clone_targets' );

		$this->assertNotNull( $result['json'] );
		$this->assertTrue( $result['json']['success'] );

		$stored = get_option( CloneField::TARGETS_OPTION_PREFIX . self::CLONE_FIELD_KEY );
		$this->assertSame(
			[
				[
					'type' => 'group',
					'id'   => self::SOURCE_GROUP_KEY,
				],
			],
			$stored
		);
	}

	public function test_ajax_save_clone_targets_rejects_bad_nonce(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		$_POST = [
			'nonce'     => 'not-a-valid-nonce',
			'field_key' => self::CLONE_FIELD_KEY,
			'targets'   => wp_json_encode( [ 'group:' . self::SOURCE_GROUP_KEY ] ),
		];

		$result = $this->dispatch( 'arge_save_clone_targets' );

		$this->assertTrue( $result['stopped'] );
		$this->assertFalse( get_option( CloneField::TARGETS_OPTION_PREFIX . self::CLONE_FIELD_KEY, false ) );
	}

	public function test_ajax_save_clone_targets_rejects_missing_capability(): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'subscriber' ] ) );

		$_POST = [
			'nonce'     => wp_create_nonce( 'arge_clone_targets' ),
			'field_key' => self::CLONE_FIELD_KEY,
			'targets'   => wp_json_encode( [ 'group:' . self::SOURCE_GROUP_KEY ] ),
		];

		$result = $this->dispatch( 'arge_save_clone_targets' );

		$this->assertNotNull( $result['json'] );
		$this->assertFalse( $result['json']['success'] );
		$this->assertFalse( get_option( CloneField::TARGETS_OPTION_PREFIX . self::CLONE_FIELD_KEY, false ) );
	}
}
