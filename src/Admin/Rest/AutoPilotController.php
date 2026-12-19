<?php
/**
 * Auto-Pilot REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AutoPilot\AutoPilotRunner;
use WooAICopilot\AutoPilot\AutoPilotScheduler;
use WooAICopilot\Core\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class AutoPilotController extends BaseController {
	private AutoPilotScheduler $scheduler;

	private AutoPilotRunner $runner;

	public function __construct( Settings $settings, AutoPilotScheduler $scheduler, AutoPilotRunner $runner ) {
		parent::__construct( $settings );
		$this->scheduler = $scheduler;
		$this->runner    = $runner;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/autopilot/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'status' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/autopilot/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getSettings' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'updateSettings' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/autopilot/pause',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'pause' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/autopilot/resume',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resume' ),
				'permission_callback' => array( $this, 'permission' ),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/autopilot/run-now',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'runNow' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'task'       => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'product_id' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'limit'      => array(
						'type'              => 'integer',
						'default'           => 5,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function status(): array {
		return $this->scheduler->status();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getSettings(): array {
		return array(
			'autopilot' => $this->settings->getAutopilot(),
			'status'    => $this->scheduler->status(),
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function updateSettings( WP_REST_Request $request ): array|WP_Error {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$autopilot = isset( $params['autopilot'] ) && is_array( $params['autopilot'] ) ? $params['autopilot'] : $params;
		$result    = $this->settings->updateAutopilot( $autopilot );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->scheduler->sync();

		return array(
			'autopilot' => $this->settings->getAutopilot(),
			'status'    => $this->scheduler->status(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function pause(): array {
		$this->scheduler->pause();
		return $this->scheduler->status();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function resume(): array {
		$this->scheduler->resume();
		return $this->scheduler->status();
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function runNow( WP_REST_Request $request ): array|WP_Error {
		$task       = (string) $request->get_param( 'task' );
		$product_id = (int) $request->get_param( 'product_id' );
		$limit      = max( 1, min( 10, (int) $request->get_param( 'limit' ) ) );

		$result = match ( $task ) {
			'catalog_backfill'     => $this->runner->runBackfill( $limit ),
			'daily_briefing'       => $this->runner->runBriefing(),
			'zero_search_digest'   => $this->runner->runZeroSearchDigest(),
			'reviews'              => $this->runner->runReviews( $limit ),
			'weekly_audit'         => $this->runner->runWeeklyAudit(),
			'new_products',
			'process_product'      => $product_id > 0
				? $this->runner->processProduct( $product_id, 'new_products' )
				: new WP_Error( 'wac_missing_product', __( 'A product_id is required to run that task.', 'woo-ai-copilot' ), array( 'status' => 400 ) ),
			default                => new WP_Error( 'wac_unknown_task', __( 'That Auto-Pilot task is not recognized.', 'woo-ai-copilot' ), array( 'status' => 400 ) ),
		};

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'task'   => $task,
			'result' => $result,
			'status' => $this->scheduler->status(),
		);
	}
}
