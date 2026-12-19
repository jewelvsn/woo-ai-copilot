<?php
/**
 * Durable state for cursor-based background jobs.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class JobRepository {
	public function create( string $jobType, array $args = array(), int $userId = 0, int $total = 0 ): array|WP_Error {
		global $wpdb;

		$batch_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : bin2hex( random_bytes( 16 ) );
		$now      = gmdate( 'Y-m-d H:i:s' );

		$inserted = $wpdb->insert(
			Installer::table( 'job_state' ),
			array(
				'job_type'        => sanitize_key( $jobType ),
				'batch_id'        => $batch_id,
				'status'          => 'queued',
				'cursor_value'    => 0,
				'total_items'     => max( 0, $total ),
				'processed_items' => 0,
				'failed_items'    => 0,
				'args_json'       => (string) wp_json_encode( $args ),
				'locked_until'    => null,
				'last_error'      => null,
				'attempts'        => 0,
				'created_by'      => $userId,
				'created_at'      => $now,
				'updated_at'      => $now,
				'completed_at'    => null,
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);

		if ( false === $inserted || empty( $wpdb->insert_id ) ) {
			return new WP_Error( 'wac_job_create_failed', __( 'The background job could not be created.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		$job = $this->find( (int) $wpdb->insert_id );
		if ( null === $job ) {
			return new WP_Error( 'wac_job_create_failed', __( 'The background job could not be loaded.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		return $job;
	}

	/**
	 * @return array<string, mixed>|null Decoded job row with args array.
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		$table = Installer::table( 'job_state' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		$decoded      = json_decode( (string) $row['args_json'], true );
		$row['args']  = is_array( $decoded ) ? $decoded : array();

		return $row;
	}

	/**
	 * Atomically claim a job batch with a five minute lock.
	 *
	 * @return array<string, mixed>|null Fresh job row when claimed.
	 */
	public function claim( int $id ): ?array {
		global $wpdb;

		$table = Installer::table( 'job_state' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$until = gmdate( 'Y-m-d H:i:s', time() + 300 );

		$claimed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'running', locked_until = %s, attempts = attempts + 1, updated_at = %s WHERE id = %d AND status IN ('queued', 'running') AND (locked_until IS NULL OR locked_until < %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$until,
				$now,
				$id,
				$now
			)
		);

		if ( ! $claimed ) {
			return null;
		}

		return $this->find( $id );
	}

	/**
	 * @param array<string, mixed> $data Column updates.
	 */
	public function update( int $id, array $data ): void {
		global $wpdb;

		$allowed = array( 'status', 'cursor_value', 'total_items', 'processed_items', 'failed_items', 'args_json', 'locked_until', 'last_error', 'completed_at', 'updated_at' );
		$fields  = array();
		$values  = array();
		$formats = array();

		foreach ( $data as $key => $value ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				continue;
			}

			$fields[] = $key . ' = %' . $this->format( $key );

			if ( in_array( $key, array( 'cursor_value', 'total_items', 'processed_items', 'failed_items' ), true ) ) {
				$values[] = (int) $value;
			} elseif ( 'args_json' === $key && is_array( $value ) ) {
				$values[] = (string) wp_json_encode( $value );
			} else {
				$values[] = $value;
			}

			$formats[] = $this->format( $key );
		}

		if ( array() === $fields ) {
			return;
		}

		$fields[] = 'updated_at = %s';
		$values[] = gmdate( 'Y-m-d H:i:s' );
		$formats[] = 's';
		$values[] = $id;
		$formats[] = 'd';

		$sql = 'UPDATE ' . Installer::table( 'job_state' ) . ' SET ' . implode( ', ', $fields ) . ' WHERE id = %d';

		$wpdb->query( $wpdb->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Release the lock without completing the job so the next batch can be claimed.
	 *
	 * @param array<string, mixed> $progress Column updates.
	 */
	public function releaseForNextBatch( int $id, array $progress = array() ): void {
		$progress['status']       = 'running';
		$progress['locked_until'] = null;
		$this->update( $id, $progress );
	}

	public function complete( int $id, array $progress = array() ): void {
		$progress['status']        = 'completed';
		$progress['locked_until']  = null;
		$progress['completed_at']  = gmdate( 'Y-m-d H:i:s' );
		$progress['last_error']    = null;
		$this->update( $id, $progress );
	}

	public function fail( int $id, string $error ): void {
		$this->update(
			$id,
			array(
				'status'       => 'failed',
				'locked_until' => null,
				'last_error'   => PrivacyScrubber::limit( $error, 500 ),
			)
		);
	}

	public function pause( int $id ): void {
		$this->update(
			$id,
			array(
				'status'       => 'paused',
				'locked_until' => null,
			)
		);
	}

	public function resume( int $id ): void {
		$this->update( $id, array( 'status' => 'queued' ) );
	}

	/**
	 * @param array<string, mixed> $args Filters: job_type, status, per_page, page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function paginate( array $args = array() ): array {
		global $wpdb;

		$table    = Installer::table( 'job_state' );
		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );

		if ( ! empty( $args['job_type'] ) ) {
			$where[]  = 'job_type = %s';
			$params[] = sanitize_key( (string) $args['job_type'] );
		}

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$list_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$total = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) );

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = ( $page - 1 ) * $per_page;

		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();

		foreach ( $rows as &$row ) {
			$decoded     = json_decode( (string) $row['args_json'], true );
			$row['args'] = is_array( $decoded ) ? $decoded : array();
		}
		unset( $row );

		return array(
			'items' => $rows,
			'total' => $total,
		);
	}

	/**
	 * Pause running/queued jobs for a job type (used by Auto-Pilot pause).
	 */
	public function pauseByType( string $jobType ): int {
		global $wpdb;

		$table = Installer::table( 'job_state' );
		$count = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'paused', locked_until = NULL WHERE job_type = %s AND status IN ('queued', 'running')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				sanitize_key( $jobType )
			)
		);

		return $count;
	}

	/**
	 * Prune completed/failed/cancelled jobs past retention.
	 */
	public function pruneOld( int $days = 30 ): int {
		global $wpdb;

		$table  = Installer::table( 'job_state' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( max( 7, $days ) * DAY_IN_SECONDS ) );

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status IN ('completed', 'failed', 'cancelled') AND updated_at < %s LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);

		return (int) $deleted;
	}

	private function format( string $key ): string {
		return match ( $key ) {
			'cursor_value', 'total_items', 'processed_items', 'failed_items' => 'd',
			default => 's',
		};
	}
}
