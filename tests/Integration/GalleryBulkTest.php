<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

use ARGE\Admin\Ajax;

/**
 * Integration coverage for the bulk metadata endpoint (FR-GAL-6 / FR-SEC-2)
 * and the migrated subfields endpoint (unchanged security contract).
 *
 * Uses the core AJAX test harness so wp_send_json_* / check_ajax_referer die
 * paths are captured as $this->_last_response instead of terminating PHPUnit.
 */
class GalleryBulkTest extends \WP_Ajax_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		( new Ajax() )->register();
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
			// wp_send_json_* path (empty die message).
			unset( $e );
		} catch ( \WPAjaxDieStopException $e ) {
			// check_ajax_referer / -1 die path (non-empty die message).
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

	public function test_fr_gal_6_bulk_apply_updates_alt_and_caption_and_reports(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$post_id = self::factory()->post->create( [ 'post_author' => $admin_id ] );
		$a1      = self::factory()->attachment->create_upload_object( __FILE__ );
		$a2      = self::factory()->attachment->create_upload_object( __FILE__ );

		$_POST = [
			'nonce'      => wp_create_nonce( 'arge_gallery_bulk' ),
			'post_id'    => $post_id,
			'field_name' => 'gal_test',
			'ids'        => [ $a1, $a2 ],
			'changes'    => [
				'caption' => 'Bulk Caption',
				'alt'     => 'Bulk Alt',
				'link'    => 'https://example.test/bulk',
			],
		];

		$result = $this->dispatch( 'arge_gallery_bulk' );

		$this->assertNotNull( $result['json'] );
		$this->assertTrue( $result['json']['success'] );
		$this->assertCount( 2, $result['json']['data']['report'] );
		$this->assertSame( 2, $result['json']['data']['summary']['applied'] );
		$this->assertSame( 0, $result['json']['data']['summary']['failed'] );

		$this->assertSame( 'Bulk Caption', wp_get_attachment_caption( $a1 ) );
		$this->assertSame( 'Bulk Alt', get_post_meta( $a1, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'Bulk Caption', wp_get_attachment_caption( $a2 ) );

		// Field-scoped link lands in the same namespaced meta as inline edits.
		$this->assertSame(
			[
				$a1 => 'https://example.test/bulk',
				$a2 => 'https://example.test/bulk',
			],
			get_post_meta( $post_id, '_arge_gallery_links_gal_test', true )
		);

		$_POST = [];
	}

	public function test_fr_sec_2_bulk_apply_rejects_bad_nonce(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$post_id = self::factory()->post->create( [ 'post_author' => $admin_id ] );

		$_POST = [
			'nonce'      => 'not-a-valid-nonce',
			'post_id'    => $post_id,
			'field_name' => 'gal_test',
			'ids'        => [ 1 ],
			'changes'    => [ 'caption' => 'X' ],
		];

		$result = $this->dispatch( 'arge_gallery_bulk' );

		// check_ajax_referer( ..., $die = true ) terminates with the WP -1 signal.
		$this->assertTrue( $result['stopped'] );
		$this->assertNull( $result['json'] );

		$_POST = [];
	}

	public function test_fr_sec_2_bulk_apply_rejects_user_without_edit_post(): void {
		$subscriber_id = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		wp_set_current_user( $subscriber_id );

		// Post owned by someone else: a subscriber cannot edit_post it.
		$post_id = self::factory()->post->create( [ 'post_author' => 1 ] );

		$_POST = [
			'nonce'      => wp_create_nonce( 'arge_gallery_bulk' ),
			'post_id'    => $post_id,
			'field_name' => 'gal_test',
			'ids'        => [ 1 ],
			'changes'    => [ 'caption' => 'X' ],
		];

		$result = $this->dispatch( 'arge_gallery_bulk' );

		$this->assertNotNull( $result['json'] );
		$this->assertFalse( $result['json']['success'] );

		$_POST = [];
	}

	public function test_fr_gal_6_bulk_skips_attachment_user_cannot_edit(): void {
		// An author edits their own post but cannot edit another author's
		// attachment: the native metadata must not change, and that image is
		// reported as a failure (not silently applied).
		$author_a = self::factory()->user->create( [ 'role' => 'author' ] );
		$author_b = self::factory()->user->create( [ 'role' => 'author' ] );

		$post_id   = self::factory()->post->create( [ 'post_author' => $author_a ] );
		$their_att = self::factory()->attachment->create_upload_object( __FILE__ );
		wp_update_post(
			[
				'ID'          => $their_att,
				'post_author' => $author_b,
			]
		);
		$original = get_the_title( $their_att );

		wp_set_current_user( $author_a );

		$_POST = [
			'nonce'      => wp_create_nonce( 'arge_gallery_bulk' ),
			'post_id'    => $post_id,
			'field_name' => 'gal_test',
			'ids'        => [ $their_att ],
			'changes'    => [ 'title' => 'Hijacked' ],
		];

		$result = $this->dispatch( 'arge_gallery_bulk' );

		$this->assertNotNull( $result['json'] );
		$this->assertTrue( $result['json']['success'] );
		$this->assertSame( 0, $result['json']['data']['summary']['applied'] );
		$this->assertSame( 1, $result['json']['data']['summary']['failed'] );
		$this->assertSame( $original, get_the_title( $their_att ) );

		$_POST = [];
	}

	public function test_migrated_subfields_endpoint_still_saves(): void {
		$admin_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin_id );

		$_POST = [
			'nonce'     => wp_create_nonce( 'arge_subfields' ),
			'field_key' => 'field_abc123',
			'defs'      => wp_json_encode(
				[
					[
						'name'  => 'first',
						'label' => 'First',
						'type'  => 'text',
						'key'   => 'field_first01',
					],
				]
			),
		];

		$result = $this->dispatch( 'arge_save_subfields' );

		$this->assertNotNull( $result['json'] );
		$this->assertTrue( $result['json']['success'] );

		$stored = get_option( 'arge_repeater_subfields_field_abc123' );
		$this->assertIsArray( $stored );
		$this->assertSame( 'first', $stored[0]['name'] );
		$this->assertSame( 'text', $stored[0]['type'] );

		delete_option( 'arge_repeater_subfields_field_abc123' );
		$_POST = [];
	}
}
