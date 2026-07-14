<?php

declare( strict_types = 1 );

namespace ARGE\Flexible;

/**
 * Pure class for converting Flexible Content rows to and from ACF-compatible
 * meta keys. Mirrors Repeater\RowStore, with one extra dimension: every row
 * carries a layout name, and each layout owns its own set of subfields.
 *
 * ACF Pro's flexible content storage (matched exactly here so have_rows() /
 * get_row_layout() / get_sub_field() work):
 *
 *  - `{field}`                        = ordered array of layout names, one per row
 *  - `_{field}`                       = field key (reference)
 *  - `{field}_{index}_{sub_name}`     = subfield value
 *  - `_{field}_{index}_{sub_name}`    = subfield key (reference)
 *
 * Rows handled by this class are name-keyed (`[ 'acf_fc_layout' => 'hero',
 * 'title' => '…' ]`); the field class converts to/from ACF's key-keyed raw rows.
 *
 * Zero WordPress calls — unit-testable in isolation.
 */
final class LayoutStore {

	/**
	 * The array key ACF stores a row's layout name under. `get_row_layout()`
	 * reads exactly this key off the raw row, so it must not be renamed.
	 */
	public const LAYOUT_KEY = 'acf_fc_layout';

	/**
	 * Convert rows into ACF-compatible meta keys and values.
	 *
	 * Rows whose layout is unknown are ignored (never written under a guessed
	 * layout); the remaining rows are re-indexed contiguously, so the layout-name
	 * array and the `{field}_{index}_…` keys can never drift apart.
	 *
	 * @param string                           $field_name Flexible field name.
	 * @param string                           $field_key  Flexible field key.
	 * @param array<int, array<string, mixed>> $rows       Ordered rows (name-keyed + acf_fc_layout).
	 * @param array<int, array<string, mixed>> $layouts    Layout definitions.
	 * @return array<string, mixed>
	 */
	public static function toMeta( string $field_name, string $field_key, array $rows, array $layouts ): array {
		$names = [];
		$cells = [];

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$layout = self::findLayout( $layouts, self::rowLayout( $row ) );
			if ( null === $layout ) {
				continue;
			}

			$index   = count( $names );
			$names[] = $layout['name'];

			foreach ( $layout['sub_fields'] as $sub_field ) {
				$sub_name = (string) $sub_field['name'];

				$cells[ "{$field_name}_{$index}_{$sub_name}" ]  = $row[ $sub_name ] ?? null;
				$cells[ "_{$field_name}_{$index}_{$sub_name}" ] = (string) ( $sub_field['key'] ?? '' );
			}
		}

		return array_merge(
			[
				$field_name      => $names,
				"_{$field_name}" => $field_key,
			],
			$cells
		);
	}

	/**
	 * Load ordered rows from ACF-compatible meta keys and values.
	 *
	 * The layout-name array under `{field}` drives both the row order and which
	 * subfields each row owns. A row whose layout no longer exists is skipped
	 * (its meta is left untouched, never guessed at).
	 *
	 * @param string                           $field_name Flexible field name.
	 * @param string                           $field_key  Flexible field key.
	 * @param array<string, mixed>             $meta       Stored meta values.
	 * @param array<int, array<string, mixed>> $layouts    Layout definitions.
	 * @return array<int, array<string, mixed>>
	 */
	public static function fromMeta( string $field_name, string $field_key, array $meta, array $layouts ): array {
		unset( $field_key );

		$names = $meta[ $field_name ] ?? [];
		if ( ! is_array( $names ) || empty( $names ) ) {
			return [];
		}

		$rows = [];
		foreach ( array_values( $names ) as $index => $name ) {
			$layout = self::findLayout( $layouts, is_scalar( $name ) ? (string) $name : '' );
			if ( null === $layout ) {
				continue;
			}

			$row = [ self::LAYOUT_KEY => $layout['name'] ];
			foreach ( $layout['sub_fields'] as $sub_field ) {
				$sub_name         = (string) $sub_field['name'];
				$row[ $sub_name ] = $meta[ "{$field_name}_{$index}_{$sub_name}" ] ?? null;
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * The layout name a row declares, or '' when it declares none.
	 *
	 * @param array<string, mixed> $row A single row.
	 * @return string
	 */
	public static function rowLayout( array $row ): string {
		$name = $row[ self::LAYOUT_KEY ] ?? '';

		return is_scalar( $name ) ? trim( (string) $name ) : '';
	}

	/**
	 * Find a layout definition by name.
	 *
	 * @param array<int, array<string, mixed>> $layouts Layout definitions.
	 * @param string                           $name    Layout name.
	 * @return array<string, mixed>|null
	 */
	public static function findLayout( array $layouts, string $name ): ?array {
		if ( '' === $name ) {
			return null;
		}

		foreach ( $layouts as $layout ) {
			if ( is_array( $layout ) && ( $layout['name'] ?? '' ) === $name ) {
				return $layout;
			}
		}

		return null;
	}

	/**
	 * Count how many rows use each layout.
	 *
	 * @param array<int, array<string, mixed>> $rows Ordered rows.
	 * @return array<string, int> Layout name => row count.
	 */
	public static function countsByLayout( array $rows ): array {
		$counts = [];

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = self::rowLayout( $row );
			if ( '' === $name ) {
				continue;
			}
			$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
		}

		return $counts;
	}

	/**
	 * Validate the per-layout min/max constraints. Returns the first violation,
	 * or null when every layout is within range. Overall (field-level) min/max is
	 * validated by Repeater\RowRules::validateCount().
	 *
	 * @param array<int, array<string, mixed>> $rows    Ordered rows.
	 * @param array<int, array<string, mixed>> $layouts Layout definitions.
	 * @return array{layout: string, label: string, error: string, limit: int}|null
	 */
	public static function validateLayoutCounts( array $rows, array $layouts ): ?array {
		$counts = self::countsByLayout( $rows );

		foreach ( $layouts as $layout ) {
			if ( ! is_array( $layout ) ) {
				continue;
			}

			$name  = (string) ( $layout['name'] ?? '' );
			$label = (string) ( $layout['label'] ?? $name );
			$min   = (int) ( $layout['min'] ?? 0 );
			$max   = (int) ( $layout['max'] ?? 0 );
			$count = $counts[ $name ] ?? 0;

			if ( $min > 0 && $count < $min ) {
				return [
					'layout' => $name,
					'label'  => $label,
					'error'  => 'below_min',
					'limit'  => $min,
				];
			}

			if ( $max > 0 && $count > $max ) {
				return [
					'layout' => $name,
					'label'  => $label,
					'error'  => 'above_max',
					'limit'  => $max,
				];
			}
		}

		return null;
	}

	/**
	 * Normalize arbitrary layout definitions (from the option or the field
	 * config) into the canonical shape every lifecycle method relies on:
	 *
	 *   [ 'name', 'label', 'display', 'min', 'max', 'sub_fields' => [ [ 'name',
	 *     'label', 'type', 'key' ], … ] ]
	 *
	 * Layouts without a name are dropped; duplicate layout names and duplicate
	 * subfield names within one layout are dropped (first wins). Missing subfield
	 * keys get a deterministic key derived from the field key, layout name, and
	 * subfield name, so the same definition always resolves to the same key.
	 *
	 * @param mixed  $raw       Raw layout definitions.
	 * @param string $field_key Parent flexible field key (for deterministic sub keys).
	 * @return array<int, array<string, mixed>>
	 */
	public static function normalizeLayouts( $raw, string $field_key = '' ): array {
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$layouts = [];
		$seen    = [];

		foreach ( $raw as $layout ) {
			if ( ! is_array( $layout ) ) {
				continue;
			}

			$name = isset( $layout['name'] ) && is_scalar( $layout['name'] )
				? trim( (string) $layout['name'] )
				: '';
			if ( '' === $name || isset( $seen[ $name ] ) ) {
				continue;
			}
			$seen[ $name ] = true;

			$label = isset( $layout['label'] ) && is_scalar( $layout['label'] ) && '' !== (string) $layout['label']
				? (string) $layout['label']
				: $name;

			$display = isset( $layout['display'] ) && in_array( $layout['display'], [ 'block', 'table', 'row' ], true )
				? (string) $layout['display']
				: 'block';

			$layouts[] = [
				'name'       => $name,
				'label'      => $label,
				'display'    => $display,
				'min'        => max( 0, (int) ( $layout['min'] ?? 0 ) ),
				'max'        => max( 0, (int) ( $layout['max'] ?? 0 ) ),
				'sub_fields' => self::normalizeSubFields( $layout['sub_fields'] ?? [], $field_key, $name ),
			];
		}

		return $layouts;
	}

	/**
	 * Normalize one layout's subfield definitions.
	 *
	 * @param mixed  $raw         Raw subfield definitions.
	 * @param string $field_key   Parent flexible field key.
	 * @param string $layout_name Owning layout name.
	 * @return array<int, array<string, mixed>>
	 */
	private static function normalizeSubFields( $raw, string $field_key, string $layout_name ): array {
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$sub_fields = [];
		$seen       = [];

		foreach ( $raw as $sub_field ) {
			if ( ! is_array( $sub_field ) ) {
				continue;
			}

			$name = isset( $sub_field['name'] ) && is_scalar( $sub_field['name'] )
				? trim( (string) $sub_field['name'] )
				: '';
			if ( '' === $name || isset( $seen[ $name ] ) ) {
				continue;
			}
			$seen[ $name ] = true;

			$label = isset( $sub_field['label'] ) && is_scalar( $sub_field['label'] ) && '' !== (string) $sub_field['label']
				? (string) $sub_field['label']
				: $name;

			$type = isset( $sub_field['type'] ) && is_scalar( $sub_field['type'] ) && '' !== (string) $sub_field['type']
				? (string) $sub_field['type']
				: 'text';

			$key = isset( $sub_field['key'] ) && is_scalar( $sub_field['key'] ) && '' !== (string) $sub_field['key']
				? (string) $sub_field['key']
				: self::subFieldKey( $field_key, $layout_name, $name );

			$sub_fields[] = [
				'name'  => $name,
				'label' => $label,
				'type'  => $type,
				'key'   => $key,
			];
		}

		return $sub_fields;
	}

	/**
	 * Deterministic fallback key for a layout subfield. Scoped by layout so two
	 * layouts that both define e.g. `title` never share a key.
	 *
	 * @param string $field_key   Parent flexible field key.
	 * @param string $layout_name Layout name.
	 * @param string $sub_name    Subfield name.
	 * @return string
	 */
	public static function subFieldKey( string $field_key, string $layout_name, string $sub_name ): string {
		return 'field_' . substr( md5( $field_key . '|' . $layout_name . '|' . $sub_name ), 0, 16 );
	}
}
