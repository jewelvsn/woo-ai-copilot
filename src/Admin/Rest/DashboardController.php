<?php
/**
 * Dashboard REST endpoint.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\CostGuard;
use WooAICopilot\Analytics\DailyBriefing;
use WooAICopilot\AutoPilot\AutoPilotScheduler;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WooAICopilot\Queue\QueueManager;
use WP_REST_Request;
use WP_REST_Server;

final class DashboardController extends BaseController {
	private DailyBriefing $briefing;

	private QueueManager $queue;

	private CostGuard $cost_guard;

	private IntegrationManager $integration;

	private AutoPilotScheduler $scheduler;

	public function __construct(
		Settings $settings,
		DailyBriefing $briefing,
		QueueManager $queue,
		CostGuard $cost_guard,
		IntegrationManager $integration,
		AutoPilotScheduler $scheduler
	) {
		parent::__construct( $settings );
		$this->briefing    = $briefing;
		$this->queue       = $queue;
		$this->cost_guard  = $cost_guard;
		$this->integration = $integration;
		$this->scheduler   = $scheduler;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/dashboard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'getDashboard' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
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
	public function getDashboard( WP_REST_Request $request ): array {
		$force = (bool) $request->get_param( 'force' );

		return array(
			'briefing'    => $this->briefing->get( $force ),
			'queue'       => $this->queue->counts(),
			'usage'       => $this->cost_guard->status(),
			'integration' => $this->integration->getCompatibilityStatus(),
			'autopilot'   => $this->scheduler->status(),
		);
	}
}
