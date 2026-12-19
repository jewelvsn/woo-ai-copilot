<?php
/**
 * System health REST endpoint (R26).
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\HealthCheck;
use WooAICopilot\Core\JobRepository;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WP_REST_Request;
use WP_REST_Server;

final class HealthController extends BaseController {
	private HealthCheck $health;

	private JobRepository $jobs;

	private IntegrationManager $integration;

	public function __construct(
		Settings $settings,
		HealthCheck $health,
		JobRepository $jobs,
		IntegrationManager $integration
	) {
		parent::__construct( $settings );
		$this->health      = $health;
		$this->jobs        = $jobs;
		$this->integration = $integration;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/health',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function status( WP_REST_Request $request ): array {
		$status = $this->health->getStatus();

		$failed = $this->jobs->paginate( array( 'status' => 'failed', 'per_page' => 5, 'page' => 1 ) );
		$failed_items = array();
		foreach ( $failed['items'] as $row ) {
			$failed_items[] = array(
				'id'         => (int) $row['id'],
				'job_type'   => (string) $row['job_type'],
				'status'     => (string) $row['status'],
				'last_error' => (string) ( $row['last_error'] ?? '' ),
				'updated_at' => (string) ( $row['updated_at'] ?? '' ),
			);
		}

		$status['failed_jobs']   = $failed_items;
		$status['integration']   = $this->integration->getCompatibilityStatus();

		return $status;
	}
}
