<?php

declare( strict_types = 1 );

namespace ARGE\Tests\Integration;

/**
 * Slice B3: the dynamic `arge/gallery` block must render through the same
 * GalleryRenderer code path as the template function (FR-FRONT-3).
 */
class GalleryBlockTest extends \WP_UnitTestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function field_config(): array {
		return [
			'key'           => 'field_gal_block',
			'name'          => 'gal_block',
			'type'          => 'gallery_ext',
			'min'           => 0,
			'max'           => 0,
			'return_format' => 'array',
		];
	}

	/**
	 * Strip once-only <style>/<script> asset blobs so two renderer calls in the
	 * same request (only the first emits assets) compare on gallery markup.
	 */
	private function strip_assets( string $html ): string {
		$html = (string) preg_replace( '#<style>.*?</style>#s', '', $html );
		$html = (string) preg_replace( '#<script>.*?</script>#s', '', $html );
		return $html;
	}

	private function set_current_post( int $post_id ): void {
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );
	}

	/**
	 * Upload a real 640x480 JPEG and return its attachment ID. The renderer calls
	 * wp_get_attachment_image(), so the fixture needs real image metadata —
	 * wp_upload_bits() refuses a .php file outright.
	 */
	private function create_image(): int {
		$id = $this->factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->assertIsInt( $id, 'Image fixture upload failed.' );

		return $id;
	}

	public function test_block_is_registered(): void {
		$this->assertTrue(
			\WP_Block_Type_Registry::get_instance()->is_registered( 'arge/gallery' )
		);

		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'arge/gallery' );
		$this->assertNotNull( $type->render_callback );
	}

	public function test_block_output_equals_template_function_output(): void {
		$post_id = $this->factory()->post->create();
		$field   = $this->field_config();

		$attachment_ids = [ $this->create_image(), $this->create_image() ];

		acf_update_value( $attachment_ids, $post_id, $field );
		$this->set_current_post( $post_id );

		$attributes = [
			'field'    => 'gal_block',
			'columns'  => 2,
			'lightbox' => true,
			'size'     => 'large',
		];

		// Render via the registered block's callback (proves the wired path).
		$type        = \WP_Block_Type_Registry::get_instance()->get_registered( 'arge/gallery' );
		$block_html  = (string) call_user_func( $type->render_callback, $attributes );

		// Render via the template function with the equivalent args.
		$template_html = arge_render_gallery(
			'gal_block',
			[
				'columns'  => 2,
				'lightbox' => true,
				'size'     => 'large',
			]
		);

		$this->assertNotSame( '', $this->strip_assets( $block_html ) );
		$this->assertSame(
			$this->strip_assets( $template_html ),
			$this->strip_assets( $block_html ),
			'Block markup must be byte-identical to the template function (single render path).'
		);
	}

	public function test_empty_field_renders_empty_string(): void {
		$post_id = $this->factory()->post->create();
		$this->set_current_post( $post_id );

		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'arge/gallery' );

		// Missing/empty field name.
		$this->assertSame( '', call_user_func( $type->render_callback, [ 'field' => '' ] ) );

		// Field with no saved value.
		$this->assertSame( '', call_user_func( $type->render_callback, [ 'field' => 'gal_block' ] ) );
	}
}
