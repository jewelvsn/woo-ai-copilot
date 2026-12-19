<?php
/**
 * Approval queue REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Settings;
use WooAICopilot\Queue\QueueManager;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class QueueController extends BaseController {
	private const STATUSES = array( 'pending', 'processing', 'applied', 'rejected', 'failed', 'rolled_back', 'conflict', 'orphaned' );

	private QueueManager $queue;

	public function __construct( Settings $settings, QueueManager $queue ) {
		parent::__construct( $settings );
		$this->queue = $queue;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/queue',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'listItems' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'status'      => array(
						'type'              => 'string',
						'default'           => 'pending',
						'sanitize_callback' => 'sanitize_key',
					),
					'module'      => array(
						'type'              => 'string',
						'default'           => '',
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
			'/queue/approve',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'approve' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
						'validate_callback' => static fn ( $value ): bool => is_numeric( $value ) && (int) $value > 0,
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/queue/reject',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reject' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id'     => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'reason' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/queue/bulk-approve',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'bulkApprove' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'ids' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function listItems( WP_REST_Request $request ): array {
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		$page   = $this->pagination( $request );

		$result = $this->queue->paginate(
			array(
				'status'      => in_array( $status, self::STATUSES, true ) ? $status : '',
				'module'      => (string) $request->get_param( 'module' ),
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
	public function approve( WP_REST_Request $request ): array|WP_Error {
		$result = $this->queue->approve( (int) $request->get_param( 'id' ), get_current_user_id() );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'queue_id'    => $result['queue_id'],
			'applied'     => $result['applied'],
			'snapshot_id' => $result['snapshot_id'],
			'counts'      => $this->queue->counts(),
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function reject( WP_REST_Request $request ): array|WP_Error {
		$result = $this->queue->reject(
			(int) $request->get_param( 'id' ),
			get_current_user_id(),
			(string) $request->get_param( 'reason' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'item'   => $this->decorate( $result ),
			'counts' => $this->queue->counts(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function bulkApprove( WP_REST_Request $request ): array {
		$ids = $this->intList( $request->get_param( 'ids' ), 50 );

		if ( array() === $ids ) {
			return array(
				'applied' => array(),
				'errors'  => array(
					array(
						'id'      => 0,
						'code'    => 'wac_no_ids',
						'message' => __( 'Select at least one item to approve.', 'woo-ai-copilot' ),
					),
				),
				'counts'  => $this->queue->counts(),
			);
		}

		$result           = $this->queue->bulkApprove( $ids, get_current_user_id() );
		$result['counts'] = $this->queue->counts();

		return $result;
	}

	/**
	 * @param array<string, mixed> $row Queue row.
	 * @return array<string, mixed>
	 */
	private function decorate( array $row ): array {
		$row['id']           = (int) $row['id'];
		$row['object_id']    = (int) $row['object_id'];
		$row['before']       = $this->decodeJson( $row['before_json'] ?? null );
		$row['after']        = $this->decodeJson( $row['after_json'] ?? null );
		$row['object_label'] = $this->objectLabel( (string) $row['object_type'], (int) $row['object_id'] );
		$row['edit_url']     = 'product' === (string) $row['object_type']
			? admin_url( 'post.php?post=' . (int) $row['object_id'] . '&action=edit' )
			: '';

		unset( $row['before_json'], $row['after_json'] );

		return $row;
	}
}
