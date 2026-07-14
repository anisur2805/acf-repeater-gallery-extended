<?php

declare( strict_types = 1 );

namespace ARGE\Frontend;

/**
 * Dynamic (server-rendered) `arge/gallery` Gutenberg block.
 *
 * The render callback delegates to the `arge_render_gallery()` template tag,
 * which itself calls the shared GalleryRenderer — so block output is identical
 * to the template function and shortcode for the same field (FR-FRONT-3). No
 * HTML is saved into post content.
 */
final class Block {

	private const EDITOR_HANDLE = 'arge-gallery-editor';

	public function register(): void {
		add_action( 'init', [ $this, 'register_block' ] );
	}

	/**
	 * Register the editor script and the dynamic block type on `init`.
	 *
	 * @return void
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$this->register_editor_script();

		register_block_type(
			__DIR__ . '/block.json',
			[ 'render_callback' => [ $this, 'render' ] ]
		);
	}

	/**
	 * Register the hand-written editor script (built into build/gallery-block.js).
	 *
	 * The WordPress block-editor JS packages are not installed as npm deps, so
	 * the source uses the `window.wp.*` globals and we declare those script
	 * handles as explicit dependencies here (see decisions/0008).
	 *
	 * @return void
	 */
	private function register_editor_script(): void {
		$deps    = [ 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ];
		$version = ARGE_VERSION;

		$asset_file = ARGE_PLUGIN_DIR . 'build/gallery-block.asset.php';
		if ( file_exists( $asset_file ) ) {
			$asset   = require $asset_file;
			$deps    = array_merge( $deps, $asset['dependencies'] ?? [] );
			$version = $asset['version'] ?? ARGE_VERSION;
		}

		wp_register_script(
			self::EDITOR_HANDLE,
			ARGE_PLUGIN_URL . 'build/gallery-block.js',
			array_values( array_unique( $deps ) ),
			$version,
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( self::EDITOR_HANDLE, 'acf-repeater-gallery-extended' );
		}
	}

	/**
	 * Render callback: map block attributes to renderer args and render the
	 * chosen gallery field of the current post through the shared code path.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string Escaped HTML, or '' when the field is empty/missing.
	 */
	public function render( array $attributes ): string {
		$field = sanitize_text_field( (string) ( $attributes['field'] ?? '' ) );
		if ( '' === $field ) {
			return '';
		}

		return arge_render_gallery( $field, self::attributes_to_args( $attributes ) );
	}

	/**
	 * Coerce block attributes to GalleryRenderer args. Pure — no WP calls.
	 *
	 * @param array<string, mixed> $attributes
	 * @return array<string, mixed>
	 */
	public static function attributes_to_args( array $attributes ): array {
		return [
			'columns'  => max( 1, (int) ( $attributes['columns'] ?? 3 ) ),
			'lightbox' => ! empty( $attributes['lightbox'] ),
			'size'     => isset( $attributes['size'] ) && '' !== (string) $attributes['size'] ? (string) $attributes['size'] : 'large',
		];
	}
}
