<?php
/**
 * Recurring Action Scheduler jobs for Auto-Pilot.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AutoPilot;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Async;
use WooAICopilot\Core\JobRepository;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\IntegrationManager;

final class AutoPilotScheduler {
	private Settings $settings;

	private Guardrails $guardrails;

	private JobRepository $jobs;

	private IntegrationManager $integration;

	public function __construct( Settings $settings, Guardrails $guardrails, JobRepository $jobs, IntegrationManager $integration ) {
		$this->settings    = $settings;
		$this->guardrails  = $guardrails;
		$this->jobs        = $jobs;
		$this->integration = $integration;
	}

	public function sync(): void {
		if ( ! Async::isAvailable() ) {
			return;
		}

		$autopilot = $this->settings->getAutopilot();
		$enabled   = ! empty( $autopilot['enabled'] );
		$paused    = ! empty( $autopilot['paused'] );

		$recurring = array(
			'wac_autopilot_backfill' => array(
				'enabled'  => $enabled && ! $paused && $this->guardrails->taskEnabled( 'catalog_backfill' ),
				'interval' => 'hourly' === ( $autopilot['frequency'] ?? 'daily' ) ? HOUR_IN_SECONDS : DAY_IN_SECONDS,
				'start'    => time() + HOUR_IN_SECONDS,
			),
			'wac_autopilot_briefing' => array(
				'enabled'  => $enabled && ! $paused && $this->guardrails->taskEnabled( 'daily_briefing' ),
				'interval' => DAY_IN_SECONDS,
				'start'    => $this->nextDaily( 7, 0 ),
			),
			'wac_autopilot_zero_search_digest' => array(
				'enabled'  => $enabled && ! $paused && $this->guardrails->taskEnabled( 'zero_search_digest' ),
				'interval' => DAY_IN_SECONDS,
				'start'    => $this->nextDaily( 6, 30 ),
			),
			'wac_weekly_audit' => array(
				'enabled'  => $enabled && ! $paused,
				'interval' => WEEK_IN_SECONDS,
				'start'    => $this->nextWeekday( 1, 3, 0 ),
			),
			'wac_prune_jobs' => array(
				'enabled'  => true,
				'interval' => DAY_IN_SECONDS,
				'start'    => $this->nextDaily( 2, 30 ),
			),
			'wac_prune_retention' => array(
				'enabled'  => true,
				'interval' => DAY_IN_SECONDS,
				'start'    => $this->nextDaily( 3, 0 ),
			),
		);

		foreach ( $recurring as $hook => $config ) {
			if ( $config['enabled'] ) {
				if ( ! Async::hasScheduled( $hook ) ) {
					Async::scheduleRecurring( $hook, $config['start'], $config['interval'] );
				}
			} elseif ( Async::hasScheduled( $hook ) ) {
				Async::unschedule( $hook );
			}
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$autopilot = $this->settings->getAutopilot();
		$jobs      = $this->jobs->paginate( array( 'per_page' => 5, 'page' => 1 ) );

		$next = array();
		foreach ( array( 'wac_autopilot_backfill', 'wac_autopilot_briefing', 'wac_autopilot_zero_search_digest', 'wac_weekly_audit', 'wac_prune_jobs', 'wac_prune_retention' ) as $hook ) {
			$timestamp = Async::nextScheduled( $hook );
			$next[ $hook ] = null !== $timestamp ? gmdate( 'c', $timestamp ) : null;
		}

		$warnings = array();

		if ( ! Async::isAvailable() ) {
			$warnings[] = array( 'code' => 'wac_action_scheduler_missing', 'message' => __( 'Action Scheduler is unavailable.', 'woo-ai-copilot' ) );
		}

		if ( ! $this->settings->providerConfigured() && ! $this->integration->isEnabled() ) {
			$warnings[] = array( 'code' => 'wac_ai_not_configured', 'message' => __( 'No AI provider is configured.', 'woo-ai-copilot' ) );
		}

		if ( (bool) $this->settings->get( 'use_aivmcp_key', false ) && ! $this->integration->isEnabled() ) {
			$warnings[] = array( 'code' => 'wac_aivmcp_incompatible', 'message' => __( 'AI MCP shared routing is enabled but not compatible.', 'woo-ai-copilot' ) );
		}

		return array(
			'enabled'      => ! empty( $autopilot['enabled'] ),
			'paused'       => ! empty( $autopilot['paused'] ),
			'pause_reason' => (string) ( $autopilot['pause_reason'] ?? '' ),
			'frequency'    => (string) ( $autopilot['frequency'] ?? 'daily' ),
			'tasks'        => is_array( $autopilot['tasks'] ?? null ) ? $autopilot['tasks'] : array(),
			'next_runs'    => $next,
			'last_runs'    => $this->guardrails->lastRuns(),
			'provider_mode'=> $this->integration->isEnabled() ? 'ai_mcp' : 'local',
			'warnings'     => $warnings,
			'recent_jobs'  => $jobs['items'],
		);
	}

	public function pause(): void {
		$this->guardrails->pause( __( 'Paused manually.', 'woo-ai-copilot' ) );
		$this->jobs->pauseByType( 'catalog_optimize' );
		$this->jobs->pauseByType( 'catalog_scan' );
		$this->sync();
	}

	public function resume(): void {
		$this->guardrails->resume();
		$this->sync();
	}

	private function nextDaily( int $hour, int $minute ): int {
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$now      = new \DateTimeImmutable( 'now', $timezone );
		$next     = $now->setTime( $hour, $minute, 0 );

		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}

		return $next->getTimestamp();
	}

	private function nextWeekday( int $weekday, int $hour, int $minute ): int {
		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$now      = new \DateTimeImmutable( 'now', $timezone );
		$next     = $now->setTime( $hour, $minute, 0 );

		$current_weekday = (int) $next->format( 'N' );
		$diff            = ( $weekday - $current_weekday + 7 ) % 7;

		if ( 0 === $diff && $next <= $now ) {
			$diff = 7;
		}

		return $next->modify( '+' . $diff . ' days' )->getTimestamp();
	}
}
