<?php
/**
 * Snapshot lifecycle and rollback.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Installer;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WP_Error;

final class SnapshotManager {
	private FieldApplierRegistry $registry;

	private Settings $settings;

	private RedactingLogger $logger;

	public function __construct( FieldApplierRegistry $registry, Settings $settings, RedactingLogger $logger ) {
		$this->registry = $registry;
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * Capture the live value before a write.
	 *
	 * @param array<string, mixed> $item Queue row.
	 * @return array{id: int, before: mixed}|WP_Error
	 */
	public function createForItem( array $item ): array|WP_Error {
		$applier = $this->registry->get( (string) $item['object_type'], (string) $item['field_name'] );
		if ( null === $applier ) {
			return new WP_Error( 'wac_no_applier', __( 'No field applier is registered for this queue item.', 'woo-ai-copilot' ) );
		}

		$before = $applier->read( (int) $item['object_id'], (string) $item['field_name'] );
		if ( is_wp_error( $before ) ) {
			return $before;
		}

		$retention = $this->settings->getRetention();
		$days      = max( 1, (int) ( $retention['snapshots_days'] ?? 30 ) );

		global $wpdb;
		$inserted = $wpdb->insert(
			Installer::table( 'snapshots' ),
			array(
				'queue_id'      => (int) $item['id'],
				'object_type'   => (string) $item['object_type'],
				'object_id'     => (int) $item['object_id'],
				'field_name'    => (string) $item['field_name'],
				'snapshot_json' => (string) wp_json_encode( array( 'value' => $before ) ),
				'applied_json'  => null,
				'checksum'      => ValueHash::make( $before ),
				'status'        => 'active',
				'expires_at'    => gmdate( 'Y-m-d H:i:s', time() + ( $days * DAY_IN_SECONDS ) ),
				'created_at'    => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted || empty( $wpdb->insert_id ) ) {
			return new WP_Error( 'wac_snapshot_failed', __( 'The rollback snapshot could not be created, so the change was not applied.', 'woo-ai-copilot' ) );
		}

		$id = (int) $wpdb->insert_id;

		do_action( 'wac_snapshot_created', $id, $item, $before );

		return array(
			'id'     => $id,
			'before' => $before,
		);
	}

	/**
	 * Attach the applied value to a snapshot.
	 */
	public function attachResult( int $snapshot_id, mixed $applied ): void {
		global $wpdb;

		$wpdb->update(
			Installer::table( 'snapshots' ),
			array(
				'applied_json' => (string) wp_json_encode( array( 'value' => $applied ) ),
			),
			array( 'id' => $snapshot_id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark a snapshot abandoned (used when the object is deleted or a write fails).
	 */
	public function abandon( int $snapshot_id ): void {
		$this->markStatus( $snapshot_id, 'abandoned' );
	}

	/**
	 * Roll a snapshot back.
	 *
	 * @return array{snapshot_id: int, restored: mixed}|WP_Error
	 */
	public function rollback( int $snapshot_id, int $user_id, bool $force = false ): array|WP_Error {
		global $wpdb;

		$table    = Installer::table( 'snapshots' );
		$snapshot = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $snapshot_id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		if ( ! is_array( $snapshot ) ) {
			return new WP_Error( 'wac_snapshot_missing', __( 'That undo snapshot no longer exists.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		if ( 'active' !== $snapshot['status'] ) {
			return new WP_Error( 'wac_snapshot_inactive', __( 'That undo snapshot is no longer active.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		if ( strtotime( (string) $snapshot['expires_at'] ) < time() ) {
			$this->markStatus( $snapshot_id, 'expired' );
			return new WP_Error( 'wac_snapshot_expired', __( 'The undo window for this change has expired.', 'woo-ai-copilot' ), array( 'status' => 410 ) );
		}

		$applier = $this->registry->get( (string) $snapshot['object_type'], (string) $snapshot['field_name'] );
		if ( null === $applier ) {
			return new WP_Error( 'wac_no_applier', __( 'No field applier is registered for this snapshot.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		$object_id = (int) $snapshot['object_id'];
		if ( ! $applier->exists( $object_id ) ) {
			$this->markStatus( $snapshot_id, 'abandoned' );
			return new WP_Error( 'wac_object_missing', __( 'The product or review for this snapshot no longer exists, so it cannot be restored.', 'woo-ai-copilot' ), array( 'status' => 410 ) );
		}

		$stored_before = json_decode( (string) $snapshot['snapshot_json'], true );
		$stored_after  = json_decode( (string) ( $snapshot['applied_json'] ?? '' ), true );

		$before_value = is_array( $stored_before ) ? ( $stored_before['value'] ?? null ) : null;
		$applied_value = is_array( $stored_after ) ? ( $stored_after['value'] ?? null ) : null;

		if ( ! $force && null !== $applied_value ) {
			$current = $applier->read( $object_id, (string) $snapshot['field_name'] );
			if ( is_wp_error( $current ) ) {
				return $current;
			}

			if ( ValueHash::make( $current ) !== ValueHash::make( $applied_value ) ) {
				return new WP_Error(
					'wac_rollback_conflict',
					__( 'This field has changed since the AI edit was applied. Review the current value, then force the undo if you still want to restore the earlier value.', 'woo-ai-copilot' ),
					array(
						'status'  => 409,
						'current' => $current,
					)
				);
			}
		}

		$restored = $applier->rollback( $object_id, (string) $snapshot['field_name'], array( 'value' => $before_value ) );
		if ( is_wp_error( $restored ) ) {
			return $restored;
		}

		$this->markStatus( $snapshot_id, 'rolled_back', $user_id );

		$queue_table = Installer::table( 'approval_queue' );
		$wpdb->update(
			$queue_table,
			array( 'status' => 'rolled_back' ),
			array( 'id' => (int) $snapshot['queue_id'] ),
			array( '%s' ),
			array( '%d' )
		);

		do_action( 'wac_after_queue_rollback', (int) $snapshot['queue_id'], $snapshot, $user_id );

		return array(
			'snapshot_id' => $snapshot_id,
			'restored'    => $before_value,
		);
	}

	/**
	 * @param array<string, mixed> $args Filters: status, object_type, object_id, per_page, page.
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function paginate( array $args = array() ): array {
		global $wpdb;

		$table    = Installer::table( 'snapshots' );
		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		if ( ! empty( $args['object_type'] ) ) {
			$where[]  = 'object_type = %s';
			$params[] = sanitize_key( (string) $args['object_type'] );
		}

		if ( ! empty( $args['object_id'] ) ) {
			$where[]  = 'object_id = %d';
			$params[] = (int) $args['object_id'];
		}

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$list_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$total = (int) ( $params
			? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) )
			: $wpdb->get_var( $count_sql ) );

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = $offset;

		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A );

		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Delete snapshots past retention. Active snapshots first become expired.
	 */
	public function pruneExpired(): int {
		global $wpdb;

		$table = Installer::table( 'snapshots' );
		$now   = gmdate( 'Y-m-d H:i:s' );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'expired' WHERE status = 'active' AND expires_at < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$now
			)
		);

		$retention = $this->settings->getRetention();
		$days      = max( 1, (int) ( $retention['snapshots_days'] ?? 30 ) );
		$cutoff    = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status IN ('expired', 'rolled_back', 'abandoned') AND created_at < %s LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);

		return (int) $deleted;
	}

	private function markStatus( int $snapshot_id, string $status, int $user_id = 0 ): void {
		global $wpdb;

		$data   = array( 'status' => $status );
		$format = array( '%s' );

		if ( 'rolled_back' === $status ) {
			$data['rolled_back_by'] = $user_id;
			$data['rolled_back_at'] = gmdate( 'Y-m-d H:i:s' );
			$format[]               = '%d';
			$format[]               = '%s';
		}

		$wpdb->update(
			Installer::table( 'snapshots' ),
			$data,
			array( 'id' => $snapshot_id ),
			$format,
			array( '%d' )
		);
	}
}
