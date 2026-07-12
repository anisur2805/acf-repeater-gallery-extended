<?php

declare( strict_types = 1 );

namespace ARGE\Fields;

/**
 * Extended Gallery field type for ACF free.
 */
final class GalleryField extends \acf_field {

	public function initialize(): void {
		$this->name     = 'gallery_ext';
		$this->label    = __( 'Gallery (Extended)', 'acf-repeater-gallery-extended' );
		$this->category = 'content';
		$this->defaults = [
			'min'           => 0,
			'max'           => 0,
			'mime_types'    => '',
			'insert'        => 'append',
			'return_format' => 'array',
		];
	}

	public function render_field_settings( array $field ): void {
		acf_render_field_wrap(
			[
				'label'        => __( 'Minimum Selection', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'number',
				'name'         => 'min',
				'value'        => $field['min'] ?? 0,
				'min'          => 0,
				'step'         => 1,
			],
			'tr'
		);

		acf_render_field_wrap(
			[
				'label'        => __( 'Maximum Selection', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Leave 0 for no limit.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'max',
				'value'        => $field['max'] ?? 0,
				'min'          => 0,
				'step'         => 1,
			],
			'tr'
		);

		acf_render_field_wrap(
			[
				'label'        => __( 'Return Format', 'acf-repeater-gallery-extended' ),
				'instructions' => '',
				'type'         => 'radio',
				'name'         => 'return_format',
				'value'        => $field['return_format'] ?? 'array',
				'choices'      => [
					'array' => __( 'Image Array', 'acf-repeater-gallery-extended' ),
					'url'   => __( 'Image URL', 'acf-repeater-gallery-extended' ),
					'id'    => __( 'Image ID', 'acf-repeater-gallery-extended' ),
				],
				'layout'       => 'horizontal',
			],
			'tr'
		);
	}

	public function render_field( array $field ): void {
		$ids   = is_array( $field['value'] ) ? array_map( 'intval', $field['value'] ) : [];
		$input = $field['prefix'] . '[' . $field['key'] . ']';

		printf(
			'<div class="arge-gallery" data-key="%s" data-min="%d" data-max="%d" data-input="%s">',
			esc_attr( $field['key'] ),
			intval( $field['min'] ),
			intval( $field['max'] ),
			esc_attr( $input )
		);

		printf(
			'<input type="hidden" name="%s" value="%s" class="arge-gallery__ids">',
			esc_attr( $input ),
			esc_attr( implode( ',', $ids ) )
		);

		echo '<div class="arge-gallery__preview" role="list" aria-label="' . esc_attr__( 'Selected images', 'acf-repeater-gallery-extended' ) . '">';
		foreach ( $ids as $id ) {
			$this->render_preview_item( $id );
		}
		echo '</div>';

		echo '<div class="arge-gallery__toolbar">';
		printf(
			'<button type="button" class="button arge-gallery__add">%s</button>',
			esc_html__( 'Add to Gallery', 'acf-repeater-gallery-extended' )
		);
		printf(
			'<button type="button" class="button arge-gallery__clear">%s</button>',
			esc_html__( 'Clear Gallery', 'acf-repeater-gallery-extended' )
		);
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Render a single gallery preview item.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	private function render_preview_item( int $id ): void {
		$image = wp_get_attachment_image( $id, 'thumbnail', false, [ 'class' => 'arge-gallery__thumb' ] );

		// Show a placeholder for missing attachments so the user can
		// see and remove the broken entry from the gallery.
		if ( ! $image ) {
			printf(
				'<div class="arge-gallery__item arge-gallery__item--missing" data-id="%d" role="listitem" draggable="true"><span class="arge-gallery__thumb arge-gallery__placeholder" aria-hidden="true"></span><button type="button" class="arge-gallery__remove" aria-label="%s">&times;</button></div>',
				intval( $id ),
				esc_attr__( 'Remove image', 'acf-repeater-gallery-extended' )
			);
			return;
		}

		printf(
			'<div class="arge-gallery__item" data-id="%d" role="listitem" draggable="true">%s<button type="button" class="arge-gallery__remove" aria-label="%s">&times;</button></div>',
			intval( $id ),
			$image, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_attr__( 'Remove image', 'acf-repeater-gallery-extended' )
		);
	}

	public function load_value( $value, $post_id, array $field ): mixed {
		// Always return the raw, ordered list of attachment IDs. The
		// return-format shaping happens in format_value so the admin
		// render_field (which needs IDs) and get_field (which needs the
		// configured format) share one stored representation.
		if ( is_string( $value ) ) {
			$value = '' === $value ? [] : explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return [];
		}

		return array_values(
			array_map(
				'intval',
				array_filter(
					$value,
					static function ( $id ) {
						return '' !== $id && null !== $id;
					}
				)
			)
		);
	}

	public function format_value( $value, $post_id, array $field ): mixed {
		$ids = is_array( $value ) ? array_map( 'intval', $value ) : [];
		if ( empty( $ids ) ) {
			return [];
		}

		$return_format = $field['return_format'] ?? 'array';

		if ( 'id' === $return_format ) {
			return $ids;
		}

		if ( 'url' === $return_format ) {
			return array_map( 'wp_get_attachment_url', $ids );
		}

		$images = [];
		foreach ( $ids as $id ) {
			// Skip only IDs whose attachment no longer exists; fall back to
			// the plain URL when a full-size image src is unavailable.
			if ( ! get_post( $id ) ) {
				continue;
			}
			$src = wp_get_attachment_image_src( $id, 'full' );
			$images[] = [
				'id'      => $id,
				'url'     => $src ? $src[0] : wp_get_attachment_url( $id ),
				'alt'     => get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'title'   => get_the_title( $id ),
				'caption' => wp_get_attachment_caption( $id ),
			];
		}

		return $images;
	}

	public function update_value( $value, $post_id, array $field ): mixed {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		$ids = is_array( $value ) ? array_map( 'intval', array_filter( $value ) ) : [];
		return $ids;
	}

	public function validate_value( $valid, $value, $field, $input ): mixed {
		if ( true !== $valid ) {
			return $valid;
		}

		$ids = is_array( $value ) ? $value : [];
		if ( is_string( $value ) ) {
			$ids = array_filter( explode( ',', $value ) );
		}

		$count = count( $ids );
		$min   = isset( $field['min'] ) ? (int) $field['min'] : 0;
		$max   = isset( $field['max'] ) ? (int) $field['max'] : 0;

		if ( $min > 0 && $count < $min ) {
			return sprintf(
				/* translators: %d: Minimum image count. */
				_n( 'Minimum %d image required.', 'Minimum %d images required.', $min, 'acf-repeater-gallery-extended' ),
				$min
			);
		}

		if ( $max > 0 && $count > $max ) {
			return sprintf(
				/* translators: %d: Maximum image count. */
				_n( 'Maximum %d image allowed.', 'Maximum %d images allowed.', $max, 'acf-repeater-gallery-extended' ),
				$max
			);
		}

		return $valid;
	}

	public function input_admin_enqueue_scripts(): void {
		// Assets are enqueued centrally by ARGE\Admin\Assets.
	}
}
