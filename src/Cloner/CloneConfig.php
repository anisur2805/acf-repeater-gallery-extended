<?php

declare( strict_types = 1 );

namespace ARGE\Cloner;

/**
 * Pure config helpers for the Clone (Extended) field type.
 *
 * No WordPress calls — unit-testable in isolation (mirrors Repeater\RowRules,
 * Gallery\GalleryValue and OEmbed\OEmbedValue). Handles clone-target
 * normalization/sanitization, display-mode resolution, and the prefixed name /
 * label / key derivations that the storage layer depends on.
 *
 * Namespace note: `Clone` is a PHP reserved word, so the namespace segment is
 * `Cloner`.
 */
final class CloneConfig {

	/** Display mode: cloned fields inside a labelled, collapsible group. */
	public const MODE_GROUP = 'group';

	/** Display mode: cloned fields rendered inline, as if direct parent fields. */
	public const MODE_SEAMLESS = 'seamless';

	/** Maximum number of clone targets accepted from a single field. */
	public const MAX_TARGETS = 50;

	/** Target types accepted by sanitizeTargets(). */
	public const TARGET_TYPES = [ 'group', 'field' ];

	/**
	 * Normalize an arbitrary clone-target config into a clean, deduplicated,
	 * capped list of `[ 'type' => 'group'|'field', 'id' => string ]` entries.
	 *
	 * Accepts either the array form (`[ 'type' => 'group', 'id' => 'group_1' ]`)
	 * or the compact string form used by the settings UI (`'group:group_1'`).
	 * Anything unrecognized is dropped — never guessed at.
	 *
	 * @param mixed $raw Raw target config (array of entries).
	 * @param int   $max Maximum number of targets to keep.
	 * @return array<int, array{type: string, id: string}>
	 */
	public static function sanitizeTargets( $raw, int $max = self::MAX_TARGETS ): array {
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$out  = [];
		$seen = [];

		foreach ( $raw as $entry ) {
			$target = self::parseTarget( $entry );
			if ( null === $target ) {
				continue;
			}

			$dedupe_key = $target['type'] . ':' . $target['id'];
			if ( isset( $seen[ $dedupe_key ] ) ) {
				continue;
			}
			$seen[ $dedupe_key ] = true;

			$out[] = $target;

			if ( count( $out ) >= $max ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Parse a single clone target entry into its canonical shape, or null when
	 * it is not a usable target.
	 *
	 * @param mixed $entry Raw entry (array or `type:id` string).
	 * @return array{type: string, id: string}|null
	 */
	public static function parseTarget( $entry ): ?array {
		$type = '';
		$id   = '';

		if ( is_string( $entry ) ) {
			$parts = explode( ':', $entry, 2 );
			if ( 2 !== count( $parts ) ) {
				return null;
			}
			$type = strtolower( trim( $parts[0] ) );
			$id   = trim( $parts[1] );
		} elseif ( is_array( $entry ) ) {
			$type = isset( $entry['type'] ) && is_string( $entry['type'] )
				? strtolower( trim( $entry['type'] ) )
				: '';
			$id   = isset( $entry['id'] ) && is_scalar( $entry['id'] )
				? trim( (string) $entry['id'] )
				: '';
		} else {
			return null;
		}

		if ( '' === $id || ! in_array( $type, self::TARGET_TYPES, true ) ) {
			return null;
		}

		// Keys look like `group_abc123` / `field_abc123`; post IDs are numeric.
		if ( ! preg_match( '/^[A-Za-z0-9_\-]+$/', $id ) ) {
			return null;
		}

		return [
			'type' => $type,
			'id'   => $id,
		];
	}

	/**
	 * Resolve the display mode from a field config. Anything other than an
	 * explicit `seamless` resolves to `group` (the safe, self-contained default).
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return string
	 */
	public static function resolveMode( array $field ): string {
		$mode = isset( $field['display'] ) && is_string( $field['display'] )
			? strtolower( trim( $field['display'] ) )
			: '';

		return self::MODE_SEAMLESS === $mode ? self::MODE_SEAMLESS : self::MODE_GROUP;
	}

	/**
	 * Whether cloned field NAMES are prefixed with the clone field's name in the
	 * formatted (template-facing) value. In Seamless display mode, turning this
	 * off also switches STORAGE to unprefixed parent-level meta — see
	 * storesUnprefixed() and decisions/0010 (amended by Slice E1).
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return bool
	 */
	public static function prefixName( array $field ): bool {
		return self::truthy( $field['prefix_name'] ?? 1 );
	}

	/**
	 * Whether cloned field LABELS are prefixed with the clone field's label.
	 *
	 * @param array<string, mixed> $field Field config.
	 * @return bool
	 */
	public static function prefixLabel( array $field ): bool {
		return self::truthy( $field['prefix_label'] ?? 0 );
	}

	/**
	 * Prefixed storage/output name for a cloned subfield: `{clone}_{sub}`.
	 * A blank clone name leaves the subfield name untouched.
	 *
	 * @param string $clone_name Clone field name.
	 * @param string $sub_name   Cloned subfield name.
	 * @return string
	 */
	public static function prefixedName( string $clone_name, string $sub_name ): string {
		$clone_name = trim( $clone_name );
		$sub_name   = trim( $sub_name );

		if ( '' === $clone_name || '' === $sub_name ) {
			return $sub_name;
		}

		return $clone_name . '_' . $sub_name;
	}

	/**
	 * The key a cloned subfield's formatted value is exposed under: the prefixed
	 * name when name-prefixing is on, the plain subfield name otherwise.
	 *
	 * @param string $clone_name Clone field name.
	 * @param string $sub_name   Cloned subfield name.
	 * @param bool   $prefix     Whether to prefix.
	 * @return string
	 */
	public static function outputName( string $clone_name, string $sub_name, bool $prefix ): string {
		return $prefix ? self::prefixedName( $clone_name, $sub_name ) : trim( $sub_name );
	}

	/**
	 * Whether cloned values are stored UNPREFIXED as parent-level siblings of
	 * the clone field (ACF Pro seamless parity). Only Seamless display with
	 * "Prefix Field Names" OFF stores unprefixed; every other combination keeps
	 * the self-contained prefixed storage (decisions/0010, amended by E1).
	 *
	 * @param string $mode        Display mode (MODE_GROUP / MODE_SEAMLESS).
	 * @param bool   $prefix_name The "Prefix Field Names" flag.
	 * @return bool
	 */
	public static function storesUnprefixed( string $mode, bool $prefix_name ): bool {
		return self::MODE_SEAMLESS === $mode && ! $prefix_name;
	}

	/**
	 * The meta key a cloned subfield's value is stored under for a given display
	 * mode + prefix flag: the plain subfield name for seamless-unprefixed
	 * storage, `{clone}_{sub}` otherwise. The reference row is always the same
	 * key with a leading underscore.
	 *
	 * @param string $clone_name  Clone field name.
	 * @param string $sub_name    Cloned subfield name.
	 * @param string $mode        Display mode (MODE_GROUP / MODE_SEAMLESS).
	 * @param bool   $prefix_name The "Prefix Field Names" flag.
	 * @return string
	 */
	public static function storageName( string $clone_name, string $sub_name, string $mode, bool $prefix_name ): string {
		return self::storesUnprefixed( $mode, $prefix_name )
			? trim( $sub_name )
			: self::prefixedName( $clone_name, $sub_name );
	}

	/**
	 * Legacy meta key to consult when the primary storage key has no row — the
	 * migration-safe read after a switch to seamless-unprefixed mode (values
	 * saved under the historical always-prefixed key stay readable; old meta is
	 * never deleted). Null when there is nothing to fall back to: prefixed
	 * storage never falls back (reading an unprefixed key there could pick up a
	 * REAL sibling field's value), and a blank clone name makes both keys equal.
	 *
	 * @param string $clone_name  Clone field name.
	 * @param string $sub_name    Cloned subfield name.
	 * @param string $mode        Display mode (MODE_GROUP / MODE_SEAMLESS).
	 * @param bool   $prefix_name The "Prefix Field Names" flag.
	 * @return string|null
	 */
	public static function legacyStorageName( string $clone_name, string $sub_name, string $mode, bool $prefix_name ): ?string {
		if ( ! self::storesUnprefixed( $mode, $prefix_name ) ) {
			return null;
		}

		$legacy = self::prefixedName( $clone_name, $sub_name );

		return $legacy === trim( $sub_name ) ? null : $legacy;
	}

	/**
	 * Prefixed label for a cloned subfield: `{Clone Label} {Sub Label}`.
	 *
	 * @param string $clone_label Clone field label.
	 * @param string $sub_label   Cloned subfield label.
	 * @return string
	 */
	public static function prefixedLabel( string $clone_label, string $sub_label ): string {
		$clone_label = trim( $clone_label );
		$sub_label   = trim( $sub_label );

		if ( '' === $clone_label ) {
			return $sub_label;
		}

		return trim( $clone_label . ' ' . $sub_label );
	}

	/**
	 * Derive the key of a cloned subfield INSTANCE from the clone field's key and
	 * the source field's key. Cloning the same source into two clone fields must
	 * produce two distinct keys, otherwise their inputs and DOM ids collide.
	 *
	 * @param string $clone_key  Clone field key.
	 * @param string $source_key Source (cloned) field key.
	 * @return string
	 */
	public static function cloneKey( string $clone_key, string $source_key ): string {
		$clone_key  = trim( $clone_key );
		$source_key = trim( $source_key );

		if ( '' === $clone_key ) {
			return $source_key;
		}

		return $clone_key . '_' . $source_key;
	}

	/**
	 * Loose truthiness for ACF's true_false settings (1/'1'/true/'true'/'yes').
	 *
	 * @param mixed $value Raw setting value.
	 * @return bool
	 */
	private static function truthy( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return (int) $value > 0;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), [ '1', 'true', 'yes', 'on' ], true );
		}

		return false;
	}
}
