<?php
/**
 * Auto-Pilot guardrails: kill switch, pause, exclusions, task policy.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AutoPilot;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\CostGuard;
use WooAICopilot\Core\Async;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;
use WP_Error;

final class Guardrails {
	private Settings $settings;

	private IntegrationManager $integration;

	private CostGuard $cost_guard;

	public function __construct( Settings $settings, IntegrationManager $integration, CostGuard $cost_guard ) {
		$this->settings    = $settings;
		$this->integration = $integration;
		$this->cost_guard  = $cost_guard;
	}

	public function isEnabled(): bool {
		$autopilot = $this->settings->getAutopilot();

		return ! empty( $autopilot['enabled'] )
			&& empty( $autopilot['paused'] )
			&& ! (bool) apply_filters( 'wac_autopilot_kill_switch', false );
	}

	public function isPaused(): bool {
		$autopilot = $this->settings->getAutopilot();
		return ! empty( $autopilot['paused'] );
	}

	public function pauseReason(): string {
		$autopilot = $this->settings->getAutopilot();
		return (string) ( $autopilot['pause_reason'] ?? '' );
	}

	/**
	 * @return true|WP_Error
	 */
	public function canRun(): true|WP_Error {
		if ( ! $this->isEnabled() ) {
			return new WP_Error( 'wac_autopilot_disabled', __( 'Auto-Pilot is disabled or paused.', 'woo-ai-copilot' ), array( 'status' => 409 ) );
		}

		if ( ! Async::isAvailable() ) {
			return new WP_Error( 'wac_action_scheduler_missing', __( 'Action Scheduler is unavailable, so Auto-Pilot cannot run.', 'woo-ai-copilot' ), array( 'status' => 503 ) );
		}

		if ( $this->cost_guard->isPaused() ) {
			return new WP_Error( 'wac_ai_paused', __( 'AI requests are paused by a site administrator.', 'woo-ai-copilot' ), array( 'status' => 503 ) );
		}

		if ( $this->integration->isAvailable() && (bool) $this->settings->get( 'use_aivmcp_key', false ) && ! $this->integration->isEnabled() ) {
			return new WP_Error(
				'wac_aivmcp_incompatible',
				__( 'AI MCP shared routing is enabled but AI MCP is not compatible. Auto-Pilot is paused to avoid switching providers mid-run.', 'woo-ai-copilot' ),
				array( 'status' => 503 )
			);
		}

		if ( ! $this->settings->providerConfigured() && ! $this->integration->isEnabled() ) {
			return new WP_Error( 'wac_ai_not_configured', __( 'No AI provider is configured.', 'woo-ai-copilot' ), array( 'status' => 400 ) );
		}

		return true;
	}

	public function isProductExcluded( int $product_id ): bool {
		$autopilot = $this->settings->getAutopilot();

		$excluded_products = array_map( 'absint', (array) ( $autopilot['excluded_products'] ?? array() ) );
		if ( in_array( $product_id, $excluded_products, true ) ) {
			return true;
		}

		$categories = array_map( 'absint', (array) ( $autopilot['excluded_categories'] ?? array() ) );
		if ( array() !== $categories && has_term( $categories, 'product_cat', $product_id ) ) {
			return true;
		}

		$tags = array_map( 'absint', (array) ( $autopilot['excluded_tags'] ?? array() ) );
		if ( array() !== $tags && has_term( $tags, 'product_tag', $product_id ) ) {
			return true;
		}

		return false;
	}

	public function taskEnabled( string $task ): bool {
		$autopilot = $this->settings->getAutopilot();
		$tasks     = is_array( $autopilot['tasks'] ?? null ) ? $autopilot['tasks'] : array();

		return ! empty( $tasks[ $task ]['enabled'] );
	}

	public function modeFor( string $task ): string {
		$autopilot = $this->settings->getAutopilot();
		$tasks     = is_array( $autopilot['tasks'] ?? null ) ? $autopilot['tasks'] : array();
		$mode      = (string) ( $tasks[ $task ]['mode'] ?? 'safe_queue' );

		if ( in_array( $task, array( 'reviews', 'zero_search_digest', 'daily_briefing' ), true ) ) {
			return 'safe_queue';
		}

		return 'auto_apply' === $mode ? 'auto_apply' : 'safe_queue';
	}

	public function pause( string $reason ): void {
		$this->settings->updateAutopilot(
			array(
				'paused'       => true,
				'pause_reason' => $reason,
			)
		);
	}

	public function resume(): void {
		$this->settings->updateAutopilot(
			array(
				'paused'       => false,
				'pause_reason' => '',
			)
		);
	}

	/**
	 * @param array<string, mixed> $result Task result summary.
	 */
	public function recordRun( string $task, array $result ): void {
		$runs         = $this->lastRuns();
		$runs[ $task ] = array(
			'at'     => gmdate( 'c' ),
			'result' => $result,
		);

		update_option( 'wac_autopilot_last_run', $runs, false );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function lastRuns(): array {
		$stored = get_option( 'wac_autopilot_last_run', array() );
		return is_array( $stored ) ? $stored : array();
	}
}
