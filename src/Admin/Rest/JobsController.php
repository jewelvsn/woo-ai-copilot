<?php
/**
 * Background job progress REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\JobRepository;
use WooAICopilot\Core\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class JobsController extends BaseController {
	private JobRepository $jobs;

	public function __construct( Settings $settings, JobRepository $jobs ) {
		parent::__construct( $settings );
		$this->jobs = $jobs;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/jobs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'listJobs' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'status'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'job_type' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/jobs/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'getJob' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * @return array{items: array<int, array<string, mixed>>, total: int}
	 */
	public function listJobs( WP_REST_Request $request ): array {
		$page   = $this->pagination( $request );
		$result = $this->jobs->paginate(
			array(
				'status'   => (string) $request->get_param( 'status' ),
				'job_type' => (string) $request->get_param( 'job_type' ),
				'per_page' => $page['per_page'],
				'page'     => $page['page'],
			)
		);

		$result['items'] = array_map( array( $this, 'format' ), $result['items'] );

		return $result;
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function getJob( WP_REST_Request $request ): array|WP_Error {
		$job = $this->jobs->find( (int) $request->get_param( 'id' ) );

		if ( null === $job ) {
			return new WP_Error( 'wac_job_missing', __( 'That background job no longer exists.', 'woo-ai-copilot' ), array( 'status' => 404 ) );
		}

		return $this->format( $job );
	}

	/**
	 * @param array<string, mixed> $row Job row.
	 * @return array<string, mixed>
	 */
	private function format( array $row ): array {
		foreach ( array( 'id', 'cursor_value', 'total_items', 'processed_items', 'failed_items', 'attempts', 'created_by' ) as $key ) {
			if ( isset( $row[ $key ] ) ) {
				$row[ $key ] = (int) $row[ $key ];
			}
		}

		return $row;
	}
}
