<?php

declare( strict_types = 1 );

namespace ARGE\Repeater;

/**
 * Pure class for repeater row validation and manipulation rules.
 */
final class RowRules {

    /**
     * Validate row count against min/max constraints.
     *
     * @param array<int, mixed> $rows Ordered rows.
     * @param int               $min  Minimum rows (0 = no minimum).
     * @param int               $max  Maximum rows (0 = no maximum).
     * @return string|null Error code, or null if valid.
     */
    public static function validateCount( array $rows, int $min, int $max ): ?string {
        $count = count( $rows );

        if ( $min > 0 && $count < $min ) {
            return 'below_min';
        }

        if ( $max > 0 && $count > $max ) {
            return 'above_max';
        }

        return null;
    }

    /**
     * Reorder rows according to a new index sequence.
     *
     * @param array<int, mixed> $rows     Ordered rows.
     * @param array<int, int>   $new_order Zero-based indices in the desired order.
     * @return array<int, mixed>
     * @throws \InvalidArgumentException When order is invalid.
     */
    public static function reorder( array $rows, array $new_order ): array {
        $count = count( $rows );

        if ( count( $new_order ) !== $count ) {
            throw new \InvalidArgumentException( 'New order length must match row count.' );
        }

        $seen = [];
        foreach ( $new_order as $index ) {
            if ( ! is_int( $index ) || $index < 0 || $index >= $count ) {
                throw new \InvalidArgumentException( 'Order index out of range.' );
            }
            if ( isset( $seen[ $index ] ) ) {
                throw new \InvalidArgumentException( 'Order contains duplicate index.' );
            }
            $seen[ $index ] = true;
        }

        $reordered = [];
        foreach ( $new_order as $index ) {
            $reordered[] = $rows[ $index ];
        }

        return $reordered;
    }

    /**
     * Append a new row.
     *
     * @param array<int, mixed> $rows    Existing rows.
     * @param mixed             $new_row Row to append.
     * @return array<int, mixed>
     */
    public static function addRow( array $rows, $new_row ): array {
        $rows[] = $new_row;
        return $rows;
    }

    /**
     * Remove a row by index and reindex the array.
     *
     * @param array<int, mixed> $rows  Existing rows.
     * @param int               $index Index to remove.
     * @return array<int, mixed>
     * @throws \InvalidArgumentException When index is invalid.
     */
    public static function removeRow( array $rows, int $index ): array {
        if ( $index < 0 || $index >= count( $rows ) ) {
            throw new \InvalidArgumentException( 'Row index out of range.' );
        }

        unset( $rows[ $index ] );
        return array_values( $rows );
    }

    /**
     * Duplicate the row at $index into a new adjacent row ($index + 1),
     * shifting all later rows down by one. The inserted row is a deep copy —
     * it shares no array references with the source, so later mutation of one
     * never leaks into the other.
     *
     * @param array<int, mixed> $rows  Existing rows.
     * @param int               $index Index of the row to duplicate.
     * @return array<int, mixed>
     * @throws \InvalidArgumentException When index is invalid.
     */
    public static function duplicate( array $rows, int $index ): array {
        if ( $index < 0 || $index >= count( $rows ) ) {
            throw new \InvalidArgumentException( 'Row index out of range.' );
        }

        $copy = self::deepCopy( $rows[ $index ] );
        array_splice( $rows, $index + 1, 0, [ $copy ] );

        return array_values( $rows );
    }

    /**
     * Resolve the label for a collapsed row: the value of the chosen subfield,
     * or the supplied fallback (e.g. "Row 3") when that value is empty or not a
     * usable scalar. Pure so it can be unit-tested without WordPress.
     *
     * @param array<string, mixed> $row      A single row of subfield values.
     * @param string               $subfield Key (or name) of the labelling subfield.
     * @param string               $fallback Fallback label when the value is empty.
     * @return string
     */
    public static function collapsedLabel( array $row, string $subfield, string $fallback ): string {
        $value = $row[ $subfield ] ?? '';

        if ( ! is_scalar( $value ) ) {
            return $fallback;
        }

        $value = trim( (string) $value );

        return '' === $value ? $fallback : $value;
    }

    /**
     * Recursively copy a value so no array references are shared with the
     * source. Scalars and null are returned as-is; arrays are rebuilt element
     * by element.
     *
     * @param mixed $value Value to copy.
     * @return mixed
     */
    private static function deepCopy( $value ) {
        if ( ! is_array( $value ) ) {
            return $value;
        }

        $out = [];
        foreach ( $value as $key => $item ) {
            $out[ $key ] = self::deepCopy( $item );
        }

        return $out;
    }
}
