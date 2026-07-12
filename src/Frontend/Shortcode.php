<?php

declare( strict_types = 1 );

namespace ARGE\Frontend;

use ARGE\Gallery\GalleryRenderer;

/**
 * [arge_gallery] shortcode.
 *
 * Usage: [arge_gallery field="photo_gallery" post_id="" columns="3" lightbox="true"]
 */
final class Shortcode {

	public function register(): void {
		add_shortcode( 'arge_gallery', [ $this, 'render' ] );
	}

	/**
	 * @param array<string, mixed>|string $atts Raw shortcode attributes.
	 * @return string
	 */
	public function render( $atts ): string {
		$defaults = [
			'field'     => '',
			'post_id'   => '',
			'columns'   => 3,
			'lightbox'  => 'false',
			'size'      => 'large',
			'link_size' => 'full',
		];

		$atts = shortcode_atts( $defaults, is_array( $atts ) ? $atts : [], 'arge_gallery' );

		$field = sanitize_text_field( (string) $atts['field'] );
		if ( '' === $field ) {
			return '';
		}

		$post_id = '' !== (string) $atts['post_id'] ? (int) $atts['post_id'] : (int) get_the_ID();
		if ( $post_id <= 0 ) {
			return '';
		}

		// Fetch raw attachment IDs regardless of return_format.
		$ids = get_field( $field, $post_id, false );
		if ( ! is_array( $ids ) ) {
			return '';
		}

		return GalleryRenderer::render( $ids, self::normalize_args( $atts ) );
	}

	/**
	 * Coerce shortcode attributes to renderer args. Pure — no WP calls.
	 *
	 * @param array<string, mixed> $atts
	 * @return array<string, mixed>
	 */
	public static function normalize_args( array $atts ): array {
		return [
			'columns'   => max( 1, (int) ( $atts['columns'] ?? 3 ) ),
			'lightbox'  => filter_var( $atts['lightbox'] ?? false, FILTER_VALIDATE_BOOLEAN ),
			'size'      => isset( $atts['size'] ) && '' !== (string) $atts['size'] ? (string) $atts['size'] : 'large',
			'link_size' => isset( $atts['link_size'] ) && '' !== (string) $atts['link_size'] ? (string) $atts['link_size'] : 'full',
		];
	}
}
