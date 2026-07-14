<?php

declare( strict_types = 1 );

namespace ARGE\OEmbed;

/**
 * Pure value helpers for the oEmbed (Extended) field type.
 *
 * No WordPress calls — unit-testable in isolation (mirrors Repeater\RowRules
 * and Gallery\GalleryValue). Handles URL normalization, URL-shape validation,
 * and resolving the width/height oEmbed request dimensions.
 */
final class OEmbedValue {

	/**
	 * Normalize a raw stored/posted URL: coerce to string and trim surrounding
	 * whitespace. Sanitization for storage/output is done with WP's esc_url*
	 * by the caller; this only handles the pure trimming.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalizeUrl( $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Whether the string looks like a well-formed http(s) URL. Used by
	 * validate_value to reject malformed input without a network round-trip.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function looksLikeUrl( string $url ): bool {
		$url = trim( $url );
		if ( '' === $url ) {
			return false;
		}
		if ( false === filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Pure helper: kept free of WordPress so it is unit-testable without WP loaded (mirrors Gallery\GalleryValue).
		$scheme = parse_url( $url, PHP_URL_SCHEME );
		$scheme = is_string( $scheme ) ? strtolower( $scheme ) : '';
		return 'http' === $scheme || 'https' === $scheme;
	}

	/**
	 * Resolve the oEmbed request dimensions from the field config, clamping to
	 * non-negative integers and falling back to the provided defaults when a
	 * setting is blank or non-positive.
	 *
	 * @param array<string, mixed> $field          Field config.
	 * @param int                  $default_width  Fallback width.
	 * @param int                  $default_height Fallback height.
	 * @return array{width: int, height: int}
	 */
	public static function dimensions( array $field, int $default_width, int $default_height ): array {
		$width  = isset( $field['width'] ) && is_numeric( $field['width'] ) ? (int) $field['width'] : 0;
		$height = isset( $field['height'] ) && is_numeric( $field['height'] ) ? (int) $field['height'] : 0;

		return [
			'width'  => $width > 0 ? $width : $default_width,
			'height' => $height > 0 ? $height : $default_height,
		];
	}
}
