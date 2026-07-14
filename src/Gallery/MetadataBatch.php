<?php

declare( strict_types = 1 );

namespace ARGE\Gallery;

/**
 * Pure bulk-operation logic for the Gallery field: build a per-image change
 * PLAN from a set of target attachment IDs + a metadata change set, build the
 * per-image success/failure REPORT shape from that plan and a map of outcomes,
 * and compute deterministic bulk SORT orders. Zero WordPress calls so it is
 * unit-testable under Brain Monkey. The thin AJAX glue in ARGE\Admin\Ajax
 * executes the WordPress writes and supplies the per-image outcomes.
 */
final class MetadataBatch {

	/**
	 * Metadata keys a bulk change set may carry. Anything else is ignored so a
	 * crafted payload can never reach an unexpected write.
	 */
	public const ALLOWED_FIELDS = [ 'title', 'caption', 'alt', 'description', 'link' ];

	/**
	 * Build the per-image plan: one entry per unique target attachment ID, each
	 * carrying the whitelisted change set to apply. Order and de-duplication
	 * mirror the stored ID list (first occurrence wins). Empty targets — or a
	 * change set with no recognised keys — yield an empty plan.
	 *
	 * @param array<int, int|string|null> $target_ids Target attachment IDs.
	 * @param array<string, mixed>        $changeset  Intended changes keyed by
	 *        field name (title/caption/alt/description/link).
	 * @return array<int, array{id: int, changes: array<string, string>}>
	 */
	public static function plan( array $target_ids, array $changeset ): array {
		$ids     = self::normalizeIds( $target_ids );
		$changes = self::normalizeChangeset( $changeset );

		if ( empty( $ids ) || empty( $changes ) ) {
			return [];
		}

		$plan = [];
		foreach ( $ids as $id ) {
			$plan[] = [
				'id'      => $id,
				'changes' => $changes,
			];
		}
		return $plan;
	}

	/**
	 * Build the per-image report from a plan and a map of executed outcomes.
	 * Every plan entry produces exactly one report row, so the report is a
	 * complete account of the bulk operation (never a half-report). A target
	 * absent from $outcomes defaults to a failure.
	 *
	 * @param array<int, array{id: int, changes: array<string, string>}> $plan Plan from plan().
	 * @param array<int, array{success?: bool, message?: string}>        $outcomes
	 *        Executed outcome keyed by attachment ID.
	 * @return array<int, array{id: int, success: bool, message: string}>
	 */
	public static function report( array $plan, array $outcomes = [] ): array {
		$report = [];
		foreach ( $plan as $entry ) {
			$id      = (int) $entry['id'];
			$outcome = $outcomes[ $id ] ?? [];
			$report[] = [
				'id'      => $id,
				'success' => ! empty( $outcome['success'] ),
				'message' => isset( $outcome['message'] ) ? (string) $outcome['message'] : '',
			];
		}
		return $report;
	}

	/**
	 * Summarise a report into total / applied / failed counts.
	 *
	 * @param array<int, array{id: int, success: bool, message: string}> $report Report from report().
	 * @return array{total: int, applied: int, failed: int}
	 */
	public static function summarize( array $report ): array {
		$applied = 0;
		foreach ( $report as $row ) {
			if ( ! empty( $row['success'] ) ) {
				++$applied;
			}
		}
		$total = count( $report );
		return [
			'total'   => $total,
			'applied' => $applied,
			'failed'  => $total - $applied,
		];
	}

	/**
	 * Compute a deterministic new attachment-ID order for a bulk sort.
	 *
	 * @param array<int, array{id: int|string, filename?: string, date?: string}> $items
	 *        Attachments to order.
	 * @param string $mode One of 'filename', 'date', 'reverse'. Any other value
	 *        returns the input order unchanged.
	 * @return array<int, int> Ordered attachment IDs.
	 */
	public static function sort( array $items, string $mode ): array {
		// Decorate with the original index so every comparison has a stable,
		// deterministic tie-break regardless of the runtime's sort stability.
		$decorated = [];
		$index     = 0;
		foreach ( $items as $item ) {
			$decorated[] = [
				'id'       => (int) $item['id'],
				'filename' => isset( $item['filename'] ) ? (string) $item['filename'] : '',
				'date'     => isset( $item['date'] ) ? (string) $item['date'] : '',
				'index'    => $index++,
			];
		}

		if ( 'reverse' === $mode ) {
			$decorated = array_reverse( $decorated );
		} elseif ( 'filename' === $mode ) {
			usort(
				$decorated,
				static function ( array $a, array $b ): int {
					$cmp = strnatcasecmp( $a['filename'], $b['filename'] );
					return 0 !== $cmp ? $cmp : ( $a['index'] <=> $b['index'] );
				}
			);
		} elseif ( 'date' === $mode ) {
			usort(
				$decorated,
				static function ( array $a, array $b ): int {
					$cmp = strcmp( $a['date'], $b['date'] );
					return 0 !== $cmp ? $cmp : ( $a['index'] <=> $b['index'] );
				}
			);
		}

		return array_map(
			static fn ( array $row ): int => $row['id'],
			$decorated
		);
	}

	/**
	 * Normalize a raw ID list to unique positive integers, preserving order of
	 * first appearance.
	 *
	 * @param array<int, int|string|null> $ids Raw IDs.
	 * @return array<int, int>
	 */
	private static function normalizeIds( array $ids ): array {
		$out  = [];
		$seen = [];
		foreach ( $ids as $id ) {
			if ( null === $id || '' === $id ) {
				continue;
			}
			$int = (int) $id;
			if ( $int <= 0 || isset( $seen[ $int ] ) ) {
				continue;
			}
			$seen[ $int ] = true;
			$out[]        = $int;
		}
		return $out;
	}

	/**
	 * Keep only whitelisted change keys with non-null values, cast to string.
	 * An empty string is a legitimate change (e.g. clearing alt text), so it is
	 * preserved; a key that is absent or null is dropped.
	 *
	 * @param array<string, mixed> $changeset Raw change set.
	 * @return array<string, string>
	 */
	private static function normalizeChangeset( array $changeset ): array {
		$out = [];
		foreach ( self::ALLOWED_FIELDS as $field ) {
			if ( array_key_exists( $field, $changeset ) && null !== $changeset[ $field ] ) {
				$out[ $field ] = (string) $changeset[ $field ];
			}
		}
		return $out;
	}
}
