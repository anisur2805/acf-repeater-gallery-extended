<?php

declare( strict_types = 1 );

namespace ARGE\Repeater;

/**
 * Pure class for converting repeater rows to and from ACF-compatible meta keys.
 */
final class RowStore {

    /**
     * Convert rows into ACF-compatible meta keys and values.
     *
     * @param string               $field_name Repeater field name.
     * @param string               $field_key  Repeater field key.
     * @param array<int, array<string, mixed>> $rows       Ordered rows of subfield values.
     * @param array<int, array<string, string>> $sub_fields Subfield definitions (name, key).
     * @return array<string, mixed>
     */
    public static function toMeta( string $field_name, string $field_key, array $rows, array $sub_fields ): array {
        $meta = [
            $field_name  => count( $rows ),
            "_{$field_name}" => $field_key,
        ];

        foreach ( $rows as $index => $row ) {
            foreach ( $sub_fields as $sub_field ) {
                $key             = "{$field_name}_{$index}_{$sub_field['name']}";
                $ref_key         = "_{$field_name}_{$index}_{$sub_field['name']}";
                $meta[ $key ]    = $row[ $sub_field['name'] ] ?? null;
                $meta[ $ref_key ] = $sub_field['key'];
            }
        }

        return $meta;
    }

    /**
     * Load ordered rows from ACF-compatible meta keys and values.
     *
     * @param string               $field_name Repeater field name.
     * @param string               $field_key  Repeater field key.
     * @param array<string, mixed> $meta       Stored meta values.
     * @param array<int, array<string, string>> $sub_fields Subfield definitions (name, key).
     * @return array<int, array<string, mixed>>
     */
    public static function fromMeta( string $field_name, string $field_key, array $meta, array $sub_fields ): array {
        $count = isset( $meta[ $field_name ] ) ? (int) $meta[ $field_name ] : 0;
        if ( $count <= 0 ) {
            return [];
        }

        $rows = [];
        for ( $i = 0; $i < $count; $i++ ) {
            $row = [];
            foreach ( $sub_fields as $sub_field ) {
                $key                = "{$field_name}_{$i}_{$sub_field['name']}";
                $row[ $sub_field['name'] ] = $meta[ $key ] ?? null;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
