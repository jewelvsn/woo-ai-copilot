<?php
/**
 * Zero-result search repository.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Search;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Installer;
use WooAICopilot\Core\PrivacyScrubber;

final class ZeroSearchRepository {
	/**
	 * Record a scrubbed zero-result search.
	 */
	public function record( string $term ): void {
		$term = PrivacyScrubber::scrubSearch( $term );
		if ( '' === $term ) {
			return;
		}

		$normalized = $this->normalize( $term );
		$length     = function_exists( 'mb_strlen' ) ? mb_strlen( $normalized ) : strlen( $normalized );

		if ( $length < 2 ) {
			return;
		}

		global $wpdb;

		$table = Installer::table( 'zero_searches' );
		$now   = gmdate( 'Y-m-d H:i:s' );

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (query_term, normalized_term, hit_count, last_searched_at, resolved_status, suggestion_json) VALUES (%s, %s, 1, %s, 'unresolved', NULL) ON DUPLICATE KEY UPDATE hit_count = hit_count + 1, last_searched_at = VALUES(last_searched_at), query_term = VALUES(query_term)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				PrivacyScrubber::limit( $term, 255 ),
				PrivacyScrubber::limit( $normalized, 191 ),
				$now
			)
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function top( int $limit = 20, bool $only_unresolved = true ): array {
		global $wpdb;

		$table = Installer::table( 'zero_searches' );
		$limit = max( 1, min( 100, $limit ) );

		$sql = $only_unresolved
			? $wpdb->prepare( "SELECT * FROM {$table} WHERE resolved_status IN ('unresolved', 'suggested') ORDER BY hit_count DESC, last_searched_at DESC LIMIT %d", $limit ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			: $wpdb->prepare( "SELECT * FROM {$table} ORDER BY hit_count DESC, last_searched_at DESC LIMIT %d", $limit ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$rows = $wpdb->get_results( $sql, ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();

		foreach ( $rows as &$row ) {
			$decoded             = json_decode( (string) ( $row['suggestion_json'] ?? '' ), true );
			$row['suggestion']   = is_array( $decoded ) ? $decoded : null;
			$row['hit_count']    = (int) $row['hit_count'];
			$row['id']           = (int) $row['id'];
		}
		unset( $row );

		return $rows;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		$table = Installer::table( 'zero_searches' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		$decoded           = json_decode( (string) ( $row['suggestion_json'] ?? '' ), true );
		$row['suggestion'] = is_array( $decoded ) ? $decoded : null;
		$row['hit_count']  = (int) $row['hit_count'];
		$row['id']         = (int) $row['id'];

		return $row;
	}

	/**
	 * @param array<string, mixed> $suggestion Suggestion payload.
	 */
	public function updateSuggestion( int $id, array $suggestion ): void {
		global $wpdb;

		$wpdb->update(
			Installer::table( 'zero_searches' ),
			array(
				'suggestion_json' => (string) wp_json_encode( $suggestion ),
				'resolved_status' => 'suggested',
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	public function markStatus( int $id, string $status ): bool {
		$allowed = array( 'unresolved', 'suggested', 'applied', 'ignored' );

		if ( ! in_array( $status, $allowed, true ) ) {
			return false;
		}

		global $wpdb;

		$updated = $wpdb->update(
			Installer::table( 'zero_searches' ),
			array( 'resolved_status' => $status ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);

		return false !== $updated && $updated > 0;
	}

	public function countUnresolved(): int {
		global $wpdb;

		$table = Installer::table( 'zero_searches' );
		return (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE resolved_status = %s", 'unresolved' ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Delete low-value or resolved searches past retention.
	 */
	public function prune( int $days, int $min_hits ): int {
		global $wpdb;

		$table  = Installer::table( 'zero_searches' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( max( 7, $days ) * DAY_IN_SECONDS ) );

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE last_searched_at < %s AND (resolved_status IN ('applied', 'ignored') OR hit_count < %d) LIMIT 1000", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				max( 1, $min_hits )
			)
		);

		return (int) $deleted;
	}

	private function normalize( string $term ): string {
		$term = function_exists( 'mb_strtolower' ) ? mb_strtolower( $term ) : strtolower( $term );
		$term = (string) preg_replace( '/\s+/u', ' ', $term );

		return trim( $term );
	}
}
