<?php
/**
 * Approval queue lifecycle: propose, claim, apply, reject, prune.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Queue;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Throwable;
use WooAICopilot\Core\Installer;
use WooAICopilot\Core\PrivacyScrubber;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WP_Error;

final class QueueManager {
	private FieldApplierRegistry $registry;

	private SnapshotManager $snapshots;

	private Settings $settings;

	private RedactingLogger $logger;

	private static bool $applying = false;

	public function __construct(
		FieldApplierRegistry $registry,
		SnapshotManager $snapshots,
		Settings $settings,
		RedactingLogger $logger
	) {
		$this->registry  = $registry;
		$this->snapshots = $snapshots;
		$this->settings  = $settings;
		$this->logger    = $logger;
	}

	/**
	 * True while an approved change is being written. Auto-Pilot hooks use this
	 * to avoid reacting to edits made by this plugin.
	 */
	public static function isApplying(): bool {
		return self::$applying;
	}

	/**
	 * Propose a change. Returns the queue row (new or deduped pending row).
	 *
	 * @param array<string, mixed> $args origin, mode, batch_id, created_by, dedupe.
	 * @return array<string, mixed>|WP_Error
	 */
	public function propose(
		string $module,
		string $object_type,
		int $object_id,
		string $field_name,
		mixed $after,
		array $args = array()
	): array|WP_Error {
		$applier = $this->registry->get( $object_type, $field_name );
		if ( null === $applier ) {
			return new WP_Error(
				'wac_field_not_allowed',
				sprintf(
					/* translators: 1: object type, 2: field name */
					__( 'The field %2$s on %1$s is not allowlisted for AI edits.', 'woo-ai-copilot' ),
					$object_type,
					$field_name
				),
				array( 'status' => 400 )
			);
		}

		if ( ! $applier->exists( $object_id ) ) {
			return new WP_Error( 'wac_object_missing', __( 'The target product or review does not exist.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$valid = $applier->validate( $object_id, $field_name, $after );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$before = $applier->read( $object_id, $field_name );
		if ( is_wp_error( $before ) ) {
			return $before;
		}

		$after_value = $this->normalizeForStorage( $applier, $object_id, $field_name, $after );
		if ( is_wp_error( $after_value ) ) {
			return $after_value;
		}

		$before_hash = ValueHash::make( $before );
		$after_hash  = ValueHash::make( $after_value );

		if ( $before_hash === $after_hash ) {
			return new WP_Error( 'wac_no_change', __( 'The AI proposal matches the current value, so nothing was queued.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$dedupe_enabled = ! isset( $args['dedupe'] ) || (bool) $args['dedupe'];
		$dedupe_key     = $dedupe_enabled
			? hash( 'sha256', implode( '|', array( $module, $object_type, (string) $object_id, $field_name, $after_hash ) ) )
			: '';

		global $wpdb;
		$table = Installer::table( 'approval_queue' );

		if ( '' !== $dedupe_key ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE dedupe_key = %s AND status IN ('pending', 'processing') ORDER BY id ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$dedupe_key
				)
			);

			if ( $existing ) {
				$row = $this->getItem( (int) $existing );
				if ( null !== $row ) {
					return $row;
				}
			}
		}

		$user_id   = (int) ( $args['created_by'] ?? ( function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0 ) );
		$origin    = sanitize_key( (string) ( $args['origin'] ?? 'manual' ) );
		$mode_raw  = (string) ( $args['mode'] ?? 'queue' );
		$mode      = in_array( $mode_raw, array( 'queue', 'auto_apply' ), true ) ? $mode_raw : 'queue';
		$batch_id  = isset( $args['batch_id'] ) ? sanitize_text_field( (string) $args['batch_id'] ) : null;

		$inserted = $wpdb->insert(
			$table,
			array(
				'module'      => sanitize_key( $module ),
				'object_type' => sanitize_key( $object_type ),
				'object_id'   => $object_id,
				'field_name'  => sanitize_key( $field_name ),
				'before_json' => (string) wp_json_encode( $before ),
				'after_json'  => (string) wp_json_encode( $after_value ),
				'before_hash' => $before_hash,
				'base_hash'   => $before_hash,
				'dedupe_key'  => $dedupe_key,
				'batch_id'    => $batch_id,
				'origin'      => $origin,
				'mode'        => $mode,
				'status'      => 'pending',
				'error_info'  => null,
				'created_by'  => $user_id,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $inserted || empty( $wpdb->insert_id ) ) {
			$this->logger->error( 'Could not insert approval queue item.' );
			return new WP_Error( 'wac_queue_insert_failed', __( 'The proposal could not be queued.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		$id  = (int) $wpdb->insert_id;
		$row = $this->getItem( $id );

		if ( null === $row ) {
			return new WP_Error( 'wac_queue_missing', __( 'The queued proposal could not be loaded.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		do_action( 'wac_queue_item_created', $id, $row );

		return $row;
	}

	/**
	 * @param array<string, mixed> $data Keys: module, object_type, object_id, field_name, after, plus optional args.
	 * @return array<string, mixed>|WP_Error
	 */
	public function createItem( array $data ): array|WP_Error {
		$args = array();

		foreach ( array( 'origin', 'mode', 'batch_id', 'created_by', 'dedupe' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$args[ $key ] = $data[ $key ];
			}
		}

		return $this->propose(
			(string) ( $data['module'] ?? 'copilot' ),
			(string) ( $data['object_type'] ?? 'product' ),
			(int) ( $data['object_id'] ?? 0 ),
			(string) ( $data['field_name'] ?? '' ),
			$data['after'] ?? null,
			$args
		);
	}

	/**
	 * Atomically claim a pending item, verify nothing changed, snapshot, and apply.
	 *
	 * @return array{queue_id: int, applied: mixed, snapshot_id: int}|WP_Error
	 */
	public function approve( int $id, int $user_id ): array|WP_Error {
		global $wpdb;

		$table = Installer::table( 'approval_queue' );
		$now   = gmdate( 'Y-m-d H:i:s' );

		$claimed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'processing', reviewed_by = %d, reviewed_at = %s WHERE id = %d AND status = 'pending'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				$now,
				$id
			)
		);

		if ( ! $claimed ) {
			$row = $this->getItem( $id );
			if ( null === $row ) {
				return new WP_Error( 'wac_item_missing', __( 'That approval item does not exist.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
			}

			return new WP_Error(
				'wac_item_not_pending',
				__( 'That item is no longer waiting for approval.', 'woo-ai-copilot' ),
				array(
					'status'         => 409,
					'current_status' => $row['status'],
				)
			);
		}

		$item = $this->getItem( $id );
		if ( null === $item ) {
			return new WP_Error( 'wac_item_missing', __( 'That approval item does not exist.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		$object_type = (string) $item['object_type'];
		$object_id   = (int) $item['object_id'];
		$field_name  = (string) $item['field_name'];
		$applier     = $this->registry->get( $object_type, $field_name );

		if ( null === $applier ) {
			$this->markFailed( $id, __( 'No field applier is registered for this item.', 'woo-ai-copilot' ) );
			return new WP_Error( 'wac_no_applier', __( 'No field applier is registered for this item.', 'woo-ai-copilot' ), array( 'status' => 500 ) );
		}

		if ( ! $applier->exists( $object_id ) ) {
			$this->orphan( $id, $object_type, $object_id );
			return new WP_Error( 'wac_object_missing', __( 'The target product or review no longer exists.', 'woo-ai-copilot' ), array( 'status' => 410 ) );
		}

		$live = $applier->read( $object_id, $field_name );
		if ( is_wp_error( $live ) ) {
			$this->markFailed( $id, $live->get_error_message() );
			return $live;
		}

		if ( ValueHash::make( $live ) !== (string) $item['base_hash'] ) {
			$wpdb->update(
				$table,
				array(
					'status'     => 'conflict',
					'error_info' => __( 'The live value changed after this proposal was created. Regenerate the proposal to continue.', 'woo-ai-copilot' ),
				),
				array( 'id' => $id ),
				array( '%s', '%s' ),
				array( '%d' )
			);

			do_action( 'wac_queue_item_conflict', $id, $item );

			return new WP_Error(
				'wac_stale_item',
				__( 'The live value changed after this proposal was created. Regenerate the proposal and review it again.', 'woo-ai-copilot' ),
				array( 'status' => 409 )
			);
		}

		$after = json_decode( (string) $item['after_json'], true );
		$valid = $applier->validate( $object_id, $field_name, $after );
		if ( is_wp_error( $valid ) ) {
			$this->markFailed( $id, $valid->get_error_message() );
			return $valid;
		}

		$snapshot = $this->snapshots->createForItem( $item );
		if ( is_wp_error( $snapshot ) ) {
			$this->markFailed( $id, $snapshot->get_error_message() );
			return $snapshot;
		}

		do_action( 'wac_before_queue_apply', $item, (int) $snapshot['id'] );

		$applied = null;
		self::$applying = true;

		try {
			$applied = $applier->write( $object_id, $field_name, $after );
		} catch ( Throwable $exception ) {
			$applied = new WP_Error( 'wac_apply_exception', PrivacyScrubber::limit( $exception->getMessage(), 300 ) );
		} finally {
			self::$applying = false;
		}

		if ( is_wp_error( $applied ) ) {
			$this->snapshots->abandon( (int) $snapshot['id'] );
			$this->markFailed( $id, $applied->get_error_message() );
			return $applied;
		}

		$this->snapshots->attachResult( (int) $snapshot['id'], $applied );

		$wpdb->update(
			$table,
			array(
				'status'     => 'applied',
				'applied_at' => gmdate( 'Y-m-d H:i:s' ),
				'error_info' => null,
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);

		do_action( 'wac_after_queue_apply', $item, $applied, (int) $snapshot['id'] );

		return array(
			'queue_id'    => $id,
			'applied'     => $applied,
			'snapshot_id' => (int) $snapshot['id'],
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function reject( int $id, int $user_id, string $reason = '' ): array|WP_Error {
		global $wpdb;

		$table = Installer::table( 'approval_queue' );

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'rejected', reviewed_by = %d, reviewed_at = %s, error_info = %s WHERE id = %d AND status = 'pending'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				gmdate( 'Y-m-d H:i:s' ),
				'' !== $reason ? PrivacyScrubber::limit( sanitize_text_field( $reason ), 500 ) : null,
				$id
			)
		);

		if ( ! $updated ) {
			$row = $this->getItem( $id );
			if ( null === $row ) {
				return new WP_Error( 'wac_item_missing', __( 'That approval item does not exist.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
			}
			return new WP_Error( 'wac_item_not_pending', __( 'That item is no longer waiting for approval.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		$row = $this->getItem( $id );
		if ( null !== $row ) {
			do_action( 'wac_queue_item_rejected', $id, $row, $user_id );
		}

		return $row ?? array();
	}

	/**
	 * @param array<int, int> $ids Queue ids.
	 * @return array{applied: array<int, array<string, mixed>>, errors: array<int, array<string, mixed>>}
	 */
	public function bulkApprove( array $ids, int $user_id ): array {
		$results = array(
			'applied' => array(),
			'errors'  => array(),
		);

		foreach ( array_values( array_unique( array_map( 'absint', $ids ) ) ) as $id ) {
			if ( $id <= 0 ) {
				continue;
			}

			$result = $this->approve( $id, $user_id );

			if ( is_wp_error( $result ) ) {
				$results['errors'][] = array(
					'id'      => $id,
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				);
				continue;
			}

			$results['applied'][] = $result;
		}

		return $results;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function getItem( int $id ): ?array {
		global $wpdb;

		$table = Installer::table( 'approval_queue' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * @param array<string, mixed> $args status, module, object_type, object_id, batch_id, per_page, page.
	 * @return array{items: array<int, array<string, mixed>>, total: int, pages: int}
	 */
	public function paginate( array $args = array() ): array {
		global $wpdb;

		$table    = Installer::table( 'approval_queue' );
		$where    = array( '1=1' );
		$params   = array();
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = sanitize_key( (string) $args['status'] );
		}

		if ( ! empty( $args['module'] ) ) {
			$where[]  = 'module = %s';
			$params[] = sanitize_key( (string) $args['module'] );
		}

		if ( ! empty( $args['object_type'] ) ) {
			$where[]  = 'object_type = %s';
			$params[] = sanitize_key( (string) $args['object_type'] );
		}

		if ( ! empty( $args['object_id'] ) ) {
			$where[]  = 'object_id = %d';
			$params[] = (int) $args['object_id'];
		}

		if ( ! empty( $args['batch_id'] ) ) {
			$where[]  = 'batch_id = %s';
			$params[] = sanitize_text_field( (string) $args['batch_id'] );
		}

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$list_sql  = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$total = (int) ( $params
			? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) )
			: $wpdb->get_var( $count_sql ) );

		$list_params   = $params;
		$list_params[] = $per_page;
		$list_params[] = ( $page - 1 ) * $per_page;

		$rows = $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A );

		return array(
			'items' => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'pages' => (int) ceil( $total / $per_page ),
		);
	}

	/**
	 * Count rows per status for the dashboard.
	 *
	 * @return array<string, int>
	 */
	public function counts(): array {
		global $wpdb;

		$table = Installer::table( 'approval_queue' );
		$rows  = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$counts = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$counts[ (string) $row['status'] ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * Mark pending items orphaned and active snapshots abandoned when an object is deleted.
	 */
	public function orphanForObject( string $object_type, int $object_id ): int {
		global $wpdb;

		$queue = Installer::table( 'approval_queue' );
		$snaps = Installer::table( 'snapshots' );

		$affected = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$queue} SET status = 'orphaned', error_info = %s WHERE object_type = %s AND object_id = %d AND status IN ('pending', 'processing')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				__( 'The target object was deleted.', 'woo-ai-copilot' ),
				$object_type,
				$object_id
			)
		);

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$snaps} SET status = 'abandoned' WHERE object_type = %s AND object_id = %d AND status = 'active'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$object_type,
				$object_id
			)
		);

		if ( $affected > 0 ) {
			do_action( 'wac_queue_item_orphaned', $object_type, $object_id, $affected );
		}

		return $affected;
	}

	/**
	 * Delete terminal queue rows past the configured retention.
	 */
	public function pruneTerminal(): int {
		global $wpdb;

		$retention = $this->settings->getRetention();
		$days      = max( 7, (int) ( $retention['queue_days'] ?? 90 ) );
		$cutoff    = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$table     = Installer::table( 'approval_queue' );

		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status IN ('applied', 'rejected', 'failed', 'rolled_back', 'orphaned', 'conflict') AND COALESCE(applied_at, reviewed_at, created_at) < %s LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);

		return (int) $deleted;
	}

	public function markFailed( int $id, string $error ): void {
		global $wpdb;

		$wpdb->update(
			Installer::table( 'approval_queue' ),
			array(
				'status'     => 'failed',
				'error_info' => PrivacyScrubber::limit( sanitize_text_field( $error ), 500 ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	private function orphan( int $id, string $object_type, int $object_id ): void {
		global $wpdb;

		$wpdb->update(
			Installer::table( 'approval_queue' ),
			array(
				'status'     => 'orphaned',
				'error_info' => __( 'The target object no longer exists.', 'woo-ai-copilot' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		do_action( 'wac_queue_item_orphaned', $object_type, $object_id, 1 );
	}

	/**
	 * Ask the applier to normalize/validate the value before hashing and storage.
	 *
	 * @return mixed|WP_Error
	 */
	private function normalizeForStorage( object $applier, int $object_id, string $field_name, mixed $value ): mixed {
		$probe = method_exists( $applier, 'normalize' ) ? $applier->normalize( $object_id, $field_name, $value ) : $value;

		return $probe;
	}
}
