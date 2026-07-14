<?php

declare( strict_types = 1 );

namespace ARGE\Fields;

use ARGE\OEmbed\OEmbedValue;

/**
 * oEmbed (Extended) field type for ACF free.
 *
 * Stores the raw provider URL (mirrors ACF Pro's oEmbed): get_field() returns
 * the URL, and the formatted value returns the provider embed HTML resolved via
 * WordPress's native oEmbed (wp_oembed_get). The admin renders a URL input plus
 * a live preview refreshed on blur through the nonce + capability guarded
 * `arge_oembed_preview` AJAX endpoint (see decisions/0009).
 */
final class OEmbedField extends \acf_field {

	private const DEFAULT_WIDTH  = 640;
	private const DEFAULT_HEIGHT = 360;

	public function initialize(): void {
		$this->name     = 'oembed_ext';
		$this->label    = __( 'oEmbed (Extended)', 'acf-repeater-gallery-extended' );
		$this->category = 'content';
		$this->defaults = [
			'width'  => self::DEFAULT_WIDTH,
			'height' => self::DEFAULT_HEIGHT,
		];
	}

	public function render_field_settings( array $field ): void {
		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Embed Width (px)', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Preferred maximum width requested from the provider.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'width',
				'min'          => 0,
				'step'         => 1,
				'placeholder'  => (string) self::DEFAULT_WIDTH,
			]
		);

		acf_render_field_setting(
			$field,
			[
				'label'        => __( 'Embed Height (px)', 'acf-repeater-gallery-extended' ),
				'instructions' => __( 'Preferred maximum height requested from the provider.', 'acf-repeater-gallery-extended' ),
				'type'         => 'number',
				'name'         => 'height',
				'min'          => 0,
				'step'         => 1,
				'placeholder'  => (string) self::DEFAULT_HEIGHT,
			]
		);
	}

	public function render_field( array $field ): void {
		$url        = is_string( $field['value'] ?? '' ) ? (string) $field['value'] : '';
		$input_name = $field['prefix'] . '[' . $field['key'] . ']';
		$dims       = OEmbedValue::dimensions( $field, self::DEFAULT_WIDTH, self::DEFAULT_HEIGHT );

		printf(
			'<div class="arge-oembed" data-key="%s" data-post-id="%d" data-width="%d" data-height="%d">',
			esc_attr( (string) $field['key'] ),
			intval( $this->current_post_id() ),
			intval( $dims['width'] ),
			intval( $dims['height'] )
		);

		printf(
			'<input type="url" class="arge-oembed__url" name="%s" value="%s" placeholder="%s" inputmode="url" autocomplete="off">',
			esc_attr( $input_name ),
			esc_url( $url ),
			esc_attr__( 'Enter a URL to embed (YouTube, Vimeo, Twitter, …)', 'acf-repeater-gallery-extended' )
		);

		echo '<div class="arge-oembed__preview" aria-live="polite">';
		$this->render_preview( $url, $dims );
		echo '</div>';

		echo '</div>';
	}

	/**
	 * Render the server-side embed preview (or an empty-state hint). The embed
	 * markup comes from WordPress's own oEmbed handler — trusted provider HTML
	 * held in a contained wrapper.
	 *
	 * @param string                     $url  Stored URL.
	 * @param array{width: int, height: int} $dims Embed dimensions.
	 * @return void
	 */
	private function render_preview( string $url, array $dims ): void {
		if ( '' === $url ) {
			printf(
				'<p class="arge-oembed__empty">%s</p>',
				esc_html__( 'No embed yet. Paste a URL above to preview it.', 'acf-repeater-gallery-extended' )
			);
			return;
		}

		$html = wp_oembed_get(
            $url,
            [
				'width' => $dims['width'],
				'height' => $dims['height'],
			] 
            );

		if ( ! is_string( $html ) || '' === $html ) {
			printf(
				'<p class="arge-oembed__empty">%s</p>',
				esc_html__( 'This URL could not be embedded.', 'acf-repeater-gallery-extended' )
			);
			return;
		}

		// Trusted provider HTML from WordPress's native oEmbed handler.
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	public function load_value( $value, $post_id, array $field ): mixed {
		return is_string( $value ) ? $value : '';
	}

	public function update_value( $value, $post_id, array $field ): mixed {
		$url = OEmbedValue::normalizeUrl( $value );
		return '' === $url ? '' : esc_url_raw( $url );
	}

	public function format_value( $value, $post_id, array $field ): mixed {
		$url = OEmbedValue::normalizeUrl( $value );
		if ( '' === $url ) {
			return '';
		}

		$dims = OEmbedValue::dimensions( $field, self::DEFAULT_WIDTH, self::DEFAULT_HEIGHT );
		$html = wp_oembed_get(
            $url,
            [
				'width' => $dims['width'],
				'height' => $dims['height'],
			] 
            );

		return is_string( $html ) ? $html : '';
	}

	public function validate_value( $valid, $value, $field, $input ): mixed {
		if ( true !== $valid ) {
			return $valid;
		}

		$url = OEmbedValue::normalizeUrl( $value );
		if ( '' === $url ) {
			return $valid;
		}

		if ( ! OEmbedValue::looksLikeUrl( $url ) ) {
			return __( 'Please enter a valid URL.', 'acf-repeater-gallery-extended' );
		}

		return $valid;
	}

	/**
	 * Current post ID from ACF form data (0 when not in a post context).
	 *
	 * @return int
	 */
	private function current_post_id(): int {
		$post_id = acf_get_form_data( 'post_id' );
		return is_numeric( $post_id ) ? (int) $post_id : 0;
	}

	public function input_admin_enqueue_scripts(): void {
		// Assets are enqueued centrally by ARGE\Admin\Assets.
	}
}
