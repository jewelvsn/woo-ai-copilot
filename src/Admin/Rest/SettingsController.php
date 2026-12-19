<?php
/**
 * Settings and AI test-connection REST endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Admin\Rest;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\AIService;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

final class SettingsController extends BaseController {
	private AIService $ai;

	private IntegrationManager $integration;

	public function __construct( Settings $settings, AIService $ai, IntegrationManager $integration ) {
		parent::__construct( $settings );
		$this->ai          = $ai;
		$this->integration = $integration;
	}

	public function register(): void {
		register_rest_route(
			'wac-admin/v1',
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update' ),
					'permission_callback' => array( $this, 'permission' ),
				),
			)
		);

		register_rest_route(
			'wac-admin/v1',
			'/ai/test-connection',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'testConnection' ),
				'permission_callback' => array( $this, 'permission' ),
				'args'                => array(
					'provider' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get(): array {
		return array(
			'settings'    => $this->settings->publicSettings(),
			'integration' => $this->integration->getCompatibilityStatus(),
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function update( WP_REST_Request $request ): array|WP_Error {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_params();
		}

		$result = $this->settings->update( $params );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'settings'    => $result,
			'integration' => $this->integration->refreshCompatibility(),
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function testConnection( WP_REST_Request $request ): array|WP_Error {
		$provider = (string) $request->get_param( 'provider' );
		$probe    = '' !== $provider ? $provider : null;

		$result = $this->ai->testConnection( $probe );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'ok'       => true,
			'provider' => $provider ?: $this->settings->provider(),
		);
	}
}
