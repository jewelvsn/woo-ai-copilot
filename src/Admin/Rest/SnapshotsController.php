<?php
/**
 * Undo snapshots REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Settings;
use WooAICopilot\Queue\SnapshotManager;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class SnapshotsController extends BaseController {
	private const STATUSES = array( 'active', 'expired', 'rolled_back', 'abandoned' );

	private SnapshotManager $snapshots;

	public function __construct( Settings $settings, SnapshotManager $snapshots ) {
		parent::__construct( $settings );
		$this->snapshots = $snapshots;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/snapshots',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'listSnapshots' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'status'      => array(
						'type'              => 'string',
						'default'           => 'active',
						'sanitize_callback' => 'sanitize_key',
					),
					'object_type' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'object_id'   => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'per_page'    => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'page'        => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/snapshots/rollback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rollback' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id'    => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'force' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function listSnapshots( WP_REST_Request $request ): array {
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		$page   = $this->pagination( $request );

		$result = $this->snapshots->paginate(
			array(
				'status'      => in_array( $status, self::STATUSES, true ) ? $status : '',
				'object_type' => (string) $request->get_param( 'object_type' ),
				'object_id'   => (int) $request->get_param( 'object_id' ),
				'per_page'    => $page['per_page'],
				'page'        => $page['page'],
			)
		);

		$result['items'] = array_map( array( $this, 'decorate' ), $result['items'] );

		return $result;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function rollback( WP_REST_Request $request ): array|WP_Error {
		$result = $this->snapshots->rollback(
			(int) $request->get_param( 'id' ),
			get_current_user_id(),
			(bool) $request->get_param( 'force' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'snapshot_id' => $result['snapshot_id'],
			'restored'    => $result['restored'],
		);
	}

	/**
	 * @param array<string, mixed> $row Snapshot row.
	 * @return array<string, mixed>
	 */
	private function decorate( array $row ): array {
		$row['id']            = (int) $row['id'];
		$row['queue_id']      = (int) $row['queue_id'];
		$row['object_id']     = (int) $row['object_id'];
		$row['before']        = $this->decodeJson( $row['snapshot_json'] ?? null );
		$row['applied']       = $this->decodeJson( $row['applied_json'] ?? null );
		$row['object_label']  = $this->objectLabel( (string) $row['object_type'], (int) $row['object_id'] );
		$row['expires_at']    = (string) ( $row['expires_at'] ?? '' );
		$row['created_at']    = (string) ( $row['created_at'] ?? '' );
		$row['days_remaining'] = null;

		if ( '' !== $row['expires_at'] ) {
			$expires = strtotime( $row['expires_at'] );
			if ( false !== $expires ) {
				$row['days_remaining'] = max( 0, (int) ceil( ( $expires - time() ) / DAY_IN_SECONDS ) );
			}
		}

		unset( $row['snapshot_json'], $row['applied_json'] );

		return $row;
	}
}
