<?php

declare( strict_types = 1 );

namespace ARGE\Gallery;

/**
 * Pure gallery value logic: return-format shaping and the library-filter
 * predicate. Zero WordPress calls so it is unit-testable under Brain Monkey.
 */
final class GalleryValue {

	/**
	 * Shape a list of attachment IDs into the configured return format.
	 *
	 * The class is WordPress-free, so all attachment data is supplied by the
	 * caller in $lookup (id => data array). Empty input yields an empty array.
	 *
	 * @param array<int, int|string> $ids    Ordered attachment IDs.
	 * @param string                 $format One of 'id', 'url', 'array'.
	 * @param array<int, mixed> $lookup Per-ID attachment data arrays (must
	 *                          contain 'url' for the 'url' and 'array' formats).
	 * @return array<int, mixed>
	 */
	public static function shape( array $ids, string $format, array $lookup = [] ): array {
		$ids = self::normalizeIds( $ids );
		if ( empty( $ids ) ) {
			return [];
		}

		if ( 'id' === $format ) {
			return $ids;
		}

		if ( 'url' === $format ) {
			$out = [];
			foreach ( $ids as $id ) {
				$url = isset( $lookup[ $id ]['url'] ) ? (string) $lookup[ $id ]['url'] : '';
				if ( '' === $url ) {
					continue;
				}
				$out[] = $url;
			}
			return $out;
		}

		// Default: 'array' — one attachment-data array per resolvable ID.
		$out = [];
		foreach ( $ids as $id ) {
			if ( ! isset( $lookup[ $id ] ) || ! is_array( $lookup[ $id ] ) ) {
				continue;
			}
			$data       = $lookup[ $id ];
			$data['id'] = $id;
			$out[]      = $data;
		}
		return $out;
	}

	/**
	 * Normalize a raw ID list to a list of positive integers, dropping empty
	 * or null entries while preserving order.
	 *
	 * @param array<int, int|string|null> $ids Raw IDs.
	 * @return array<int, int>
	 */
	public static function normalizeIds( array $ids ): array {
		$out = [];
		foreach ( $ids as $id ) {
			if ( null === $id || '' === $id ) {
				continue;
			}
			$int = (int) $id;
			if ( $int <= 0 ) {
				continue;
			}
			$out[] = $int;
		}
		return $out;
	}

	/**
	 * Decide whether an attachment satisfies the library filter.
	 *
	 * @param array<string, mixed> $attachment Attachment facts (mime, filesize,
	 *        width, height). Missing/zero values are treated as "unknown" and
	 *        never trigger a rejection.
	 * @param array<string, mixed> $filter Filter config (allowed_mimes, min/max
	 *        size, min/max width, min/max height). A 0/empty constraint means
	 *        "no constraint".
	 * @return bool True when the attachment is accepted.
	 */
	public static function passesFilter( array $attachment, array $filter ): bool {
		$mime     = isset( $attachment['mime'] ) ? strtolower( (string) $attachment['mime'] ) : '';
		$filesize = isset( $attachment['filesize'] ) ? (int) $attachment['filesize'] : 0;
		$width    = isset( $attachment['width'] ) ? (int) $attachment['width'] : 0;
		$height   = isset( $attachment['height'] ) ? (int) $attachment['height'] : 0;

		$allowed = ( isset( $filter['allowed_mimes'] ) && is_array( $filter['allowed_mimes'] ) )
			? $filter['allowed_mimes']
			: [];
		if ( ! empty( $allowed ) && ! self::mimeAllowed( $mime, $allowed ) ) {
			return false;
		}

		$min_size = isset( $filter['min_size'] ) ? (int) $filter['min_size'] : 0;
		$max_size = isset( $filter['max_size'] ) ? (int) $filter['max_size'] : 0;
		if ( $min_size > 0 && $filesize > 0 && $filesize < $min_size ) {
			return false;
		}
		if ( $max_size > 0 && $filesize > $max_size ) {
			return false;
		}

		$min_w = isset( $filter['min_width'] ) ? (int) $filter['min_width'] : 0;
		$max_w = isset( $filter['max_width'] ) ? (int) $filter['max_width'] : 0;
		$min_h = isset( $filter['min_height'] ) ? (int) $filter['min_height'] : 0;
		$max_h = isset( $filter['max_height'] ) ? (int) $filter['max_height'] : 0;

		if ( $min_w > 0 && $width > 0 && $width < $min_w ) {
			return false;
		}
		if ( $max_w > 0 && $width > $max_w ) {
			return false;
		}
		if ( $min_h > 0 && $height > 0 && $height < $min_h ) {
			return false;
		}
		if ( $max_h > 0 && $height > $max_h ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether a MIME type matches an allowed list. Entries may be full MIME
	 * types ('image/png'), bare subtypes/extensions ('png'), with jpg/jpeg
	 * treated as equivalent.
	 *
	 * @param string            $mime    Lowercase attachment MIME type.
	 * @param array<int, string> $allowed Allowed MIME types / extensions.
	 * @return bool
	 */
	private static function mimeAllowed( string $mime, array $allowed ): bool {
		if ( '' === $mime ) {
			return false;
		}

		$slash   = strpos( $mime, '/' );
		$subtype = false !== $slash ? substr( $mime, $slash + 1 ) : $mime;

		foreach ( $allowed as $entry ) {
			$entry = strtolower( trim( (string) $entry ) );
			if ( '' === $entry ) {
				continue;
			}
			if ( $entry === $mime || $entry === $subtype ) {
				return true;
			}
			$jpeg_entry   = ( 'jpg' === $entry || 'jpeg' === $entry );
			$jpeg_subtype = ( 'jpg' === $subtype || 'jpeg' === $subtype );
			if ( $jpeg_entry && $jpeg_subtype ) {
				return true;
			}
		}

		return false;
	}
}
