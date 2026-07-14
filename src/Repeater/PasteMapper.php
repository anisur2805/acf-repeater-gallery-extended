<?php

declare( strict_types = 1 );

namespace ARGE\Repeater;

/**
 * Pure class for mapping a spreadsheet paste block (tab/newline delimited)
 * onto a rows x columns grid. WordPress-free so it can be unit-tested under
 * Brain Monkey; the admin JS mirrors this algorithm for the live paste.
 */
final class PasteMapper {

    /**
     * Map a tab/newline delimited block onto rows x columns.
     *
     * - Rows are split on CRLF/CR/LF; cells on tab.
     * - Ragged rows: short rows are padded with '' to $columns, long rows are
     *   truncated to $columns.
     * - The row count is capped at $max_rows (overflow ignored); 0 = no cap.
     * - Empty / whitespace-only input yields [].
     *
     * @param string $block    Raw pasted text.
     * @param int    $columns  Target column count (0 = do not pad/truncate).
     * @param int    $max_rows Maximum rows to emit (0 = no cap).
     * @return array<int, array<int, string>> Rows of string cells.
     */
    public static function map( string $block, int $columns, int $max_rows = 0 ): array {
        if ( '' === trim( $block ) ) {
            return [];
        }

        $lines = preg_split( "/\r\n|\r|\n/", $block );
        if ( false === $lines ) {
            return [];
        }

        // Drop trailing empty lines (a trailing newline is a common paste artifact).
        while ( ! empty( $lines ) && '' === end( $lines ) ) {
            array_pop( $lines );
        }

        $rows = [];
        foreach ( $lines as $line ) {
            $cells = explode( "\t", $line );

            if ( $columns > 0 ) {
                $cells = array_slice( $cells, 0, $columns );
                $cells = array_pad( $cells, $columns, '' );
            }

            $rows[] = array_values( $cells );

            if ( $max_rows > 0 && count( $rows ) >= $max_rows ) {
                break;
            }
        }

        return $rows;
    }
}
