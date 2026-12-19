<?php
/**
 * Atomic budget reservation and settlement around AI calls.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Installer;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;
use WP_Error;

final class CostGuard {
	private Settings $settings;

	private ModelPricing $pricing;

	private RedactingLogger $logger;

	private bool $locked = false;

	public function __construct( Settings $settings, ModelPricing $pricing, RedactingLogger $logger ) {
		$this->settings = $settings;
		$this->pricing  = $pricing;
		$this->logger   = $logger;
	}

	/**
	 * Pause every AI request globally (maintenance/kill switch).
	 */
	public function isPaused(): bool {
		return (bool) apply_filters( 'wac_ai_paused', false );
	}

	/**
	 * Reserve estimated budget before a provider call.
	 *
	 * Router calls without configured pricing are allowed with an estimated
	 * cost of zero and priced=false; settlement records cost_source "unknown".
	 *
	 * @return array{id: int, request_id: string, estimated_cost: float, provider: string, model: string, priced: bool}|WP_Error
	 */
	public function reserve(
		string $provider,
		string $model,
		int $prompt_tokens,
		int $max_output_tokens,
		string $action_type,
		bool $shared_key = false
	): array|WP_Error {
		if ( $this->isPaused() ) {
			return new WP_Error(
				'wac_ai_paused',
				__( 'AI requests are currently paused by a site administrator.', 'woo-ai-copilot' ),
				array( 'status' => 503 )
			);
		}

		$estimate = $this->pricing->estimateCost( $provider, $model, $prompt_tokens, $max_output_tokens );
		$priced   = true;

		if ( is_wp_error( $estimate ) ) {
			if ( 'router' === $provider && 'wac_unknown_model_pricing' === $estimate->get_error_code() ) {
				$estimate = 0.0;
				$priced   = false;
			} else {
				return $estimate;
			}
		}

		$estimate   = round( (float) $estimate, 6 );
		$request_id = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : bin2hex( random_bytes( 16 ) );

		if ( ! $this->acquireLock() ) {
			return new WP_Error(
				'wac_cost_busy',
				__( 'Another AI request is currently updating the usage budget. Please try again.', 'woo-ai-copilot' ),
				array( 'status' => 503 )
			);
		}

		try {
			$usage = $this->usageForWindows();

			$daily_calls   = max( 0, (int) $this->settings->get( 'daily_call_cap', 100 ) );
			$monthly_calls = max( 0, (int) $this->settings->get( 'monthly_call_cap', 2000 ) );
			$daily_budget  = max( 0.0, (float) $this->settings->get( 'daily_budget_usd', 5.0 ) );
			$monthly_budget = max( 0.0, (float) $this->settings->get( 'monthly_budget_usd', 50.0 ) );

			if ( ! $priced && ( $daily_budget <= 0.0 || $monthly_budget <= 0.0 ) ) {
				return new WP_Error(
					'wac_unpriced_router_budget',
					__( 'Router pricing is not configured and the AI budget is set to zero. Add router pricing or set non-zero daily and monthly budgets.', 'woo-ai-copilot' ),
					array( 'status' => 429 )
				);
			}

			if ( $usage['day_calls'] + 1 > $daily_calls ) {
				return new WP_Error(
					'wac_daily_call_cap',
					__( 'The daily AI call cap has been reached. Raise the cap in Settings or wait until tomorrow (UTC).', 'woo-ai-copilot' ),
					array( 'status' => 429 )
				);
			}

			if ( $usage['month_calls'] + 1 > $monthly_calls ) {
				return new WP_Error(
					'wac_monthly_call_cap',
					__( 'The monthly AI call cap has been reached. Raise the cap in Settings or wait until next month (UTC).', 'woo-ai-copilot' ),
					array( 'status' => 429 )
				);
			}

			if ( $usage['day_cost'] + $estimate > $daily_budget ) {
				return new WP_Error(
					'wac_daily_budget_cap',
					__( 'This request would exceed the daily AI budget. Raise the budget in Settings or wait until tomorrow (UTC).', 'woo-ai-copilot' ),
					array( 'status' => 429 )
				);
			}

			if ( $usage['month_cost'] + $estimate > $monthly_budget ) {
				return new WP_Error(
					'wac_monthly_budget_cap',
					__( 'This request would exceed the monthly AI budget. Raise the budget in Settings or wait until next month (UTC).', 'woo-ai-copilot' ),
					array( 'status' => 429 )
				);
			}

			global $wpdb;
			$table = Installer::table( 'usage_logs' );

			$inserted = $wpdb->insert(
				$table,
				array(
					'user_id'             => function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0,
					'provider'            => $provider,
					'model'               => $model,
					'prompt_tokens'       => max( 0, $prompt_tokens ),
					'completion_tokens'   => 0,
					'estimated_cost_usd'  => $estimate,
					'cost_source'         => $priced ? 'estimated' : 'unknown',
					'action_type'         => sanitize_key( $action_type ),
					'outcome'             => 'reserved',
					'shared_key'          => $shared_key ? 1 : 0,
					'request_id'          => $request_id,
					'created_at'          => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%d', '%s', '%s', '%d', '%d', '%f', '%s', '%s', '%s', '%d', '%s', '%s' )
			);

			if ( false === $inserted || empty( $wpdb->insert_id ) ) {
				$this->logger->error( 'Could not reserve AI usage budget.' );
				return new WP_Error(
					'wac_usage_log_failed',
					__( 'The AI usage budget could not be reserved. Please try again.', 'woo-ai-copilot' ),
					array( 'status' => 500 )
				);
			}

			return array(
				'id'             => (int) $wpdb->insert_id,
				'request_id'     => $request_id,
				'estimated_cost' => $estimate,
				'provider'       => $provider,
				'model'          => $model,
				'priced'         => $priced,
			);
		} finally {
			$this->releaseLock();
		}
	}

	/**
	 * Settle a reservation with actual token usage and cost.
	 *
	 * @param array{id: int, request_id: string, estimated_cost: float, provider: string, model: string, priced: bool} $reservation Reservation.
	 * @return array{cost: float, cost_source: string}|WP_Error
	 */
	public function settle(
		array $reservation,
		int $prompt_tokens,
		int $completion_tokens,
		?float $reported_cost = null,
		string $cost_source = 'estimated'
	): array|WP_Error {
		$provider = (string) ( $reservation['provider'] ?? $this->settings->provider() );
		$model    = (string) ( $reservation['model'] ?? $this->settings->model() );
		$priced   = (bool) ( $reservation['priced'] ?? true );

		if ( null !== $reported_cost && $reported_cost >= 0.0 ) {
			$actual      = round( $reported_cost, 6 );
			$cost_source = 'provider_reported' === $cost_source ? 'provider_reported' : 'estimated_from_mcp';
		} elseif ( $priced ) {
			$computed = $this->pricing->actualCost( $provider, $model, $prompt_tokens, $completion_tokens );
			if ( is_wp_error( $computed ) ) {
				$actual = (float) ( $reservation['estimated_cost'] ?? 0.0 );
			} else {
				$actual = round( (float) $computed, 6 );
			}
			$cost_source = 'estimated';
		} else {
			$actual      = 0.0;
			$cost_source = 'unknown';
		}

		global $wpdb;
		$wpdb->update(
			Installer::table( 'usage_logs' ),
			array(
				'prompt_tokens'      => max( 0, $prompt_tokens ),
				'completion_tokens'  => max( 0, $completion_tokens ),
				'estimated_cost_usd' => $actual,
				'cost_source'        => sanitize_key( $cost_source ),
				'outcome'            => 'success',
			),
			array( 'id' => (int) $reservation['id'] ),
			array( '%d', '%d', '%f', '%s', '%s' ),
			array( '%d' )
		);

		return array(
			'cost'        => $actual,
			'cost_source' => $cost_source,
		);
	}

	/**
	 * Release a reservation when the provider call fails.
	 *
	 * @param array{id: int, request_id: string, estimated_cost: float, provider: string, model: string} $reservation Reservation.
	 */
	public function release( array $reservation, string $outcome = 'failed' ): void {
		$outcome = in_array( $outcome, array( 'failed', 'released', 'cancelled' ), true ) ? $outcome : 'failed';

		global $wpdb;
		$wpdb->update(
			Installer::table( 'usage_logs' ),
			array(
				'estimated_cost_usd' => 0.0,
				'outcome'            => $outcome,
			),
			array( 'id' => (int) $reservation['id'] ),
			array( '%f', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * @return array{day_calls: int, month_calls: int, day_cost: float, month_cost: float}
	 */
	public function usageForWindows(): array {
		global $wpdb;

		$table       = Installer::table( 'usage_logs' );
		$day_start   = gmdate( 'Y-m-d 00:00:00' );
		$month_start = gmdate( 'Y-m-01 00:00:00' );

		$day = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS calls, COALESCE(SUM(estimated_cost_usd), 0) AS cost FROM {$table} WHERE created_at >= %s AND outcome IN ('success', 'reserved')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$day_start
			),
			ARRAY_A
		);

		$month = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS calls, COALESCE(SUM(estimated_cost_usd), 0) AS cost FROM {$table} WHERE created_at >= %s AND outcome IN ('success', 'reserved')", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$month_start
			),
			ARRAY_A
		);

		return array(
			'day_calls'   => (int) ( $day['calls'] ?? 0 ),
			'month_calls' => (int) ( $month['calls'] ?? 0 ),
			'day_cost'    => round( (float) ( $day['cost'] ?? 0.0 ), 6 ),
			'month_cost'  => round( (float) ( $month['cost'] ?? 0.0 ), 6 ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function status(): array {
		$usage = $this->usageForWindows();

		return array(
			'paused'                  => $this->isPaused(),
			'today_calls'             => $usage['day_calls'],
			'month_calls'             => $usage['month_calls'],
			'today_cost_usd'          => $usage['day_cost'],
			'month_cost_usd'          => $usage['month_cost'],
			'daily_call_cap'          => (int) $this->settings->get( 'daily_call_cap', 100 ),
			'monthly_call_cap'        => (int) $this->settings->get( 'monthly_call_cap', 2000 ),
			'daily_budget_usd'        => (float) $this->settings->get( 'daily_budget_usd', 5.0 ),
			'monthly_budget_usd'      => (float) $this->settings->get( 'monthly_budget_usd', 50.0 ),
			'daily_calls_remaining'   => max( 0, (int) $this->settings->get( 'daily_call_cap', 100 ) - $usage['day_calls'] ),
			'monthly_calls_remaining' => max( 0, (int) $this->settings->get( 'monthly_call_cap', 2000 ) - $usage['month_calls'] ),
			'daily_budget_remaining_usd'   => round( max( 0.0, (float) $this->settings->get( 'daily_budget_usd', 5.0 ) - $usage['day_cost'] ), 6 ),
			'monthly_budget_remaining_usd' => round( max( 0.0, (float) $this->settings->get( 'monthly_budget_usd', 50.0 ) - $usage['month_cost'] ), 6 ),
		);
	}

	private function acquireLock(): bool {
		global $wpdb;

		if ( $this->locked ) {
			return true;
		}

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			$this->locked = true;
			return true;
		}

		$result = $wpdb->get_var(
			$wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', 'wac_cost_guard_lock', 5 )
		);

		$this->locked = '1' === (string) $result;

		if ( ! $this->locked ) {
			return false;
		}

		return true;
	}

	private function releaseLock(): void {
		if ( ! $this->locked ) {
			return;
		}

		global $wpdb;
		$this->locked = false;

		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) ) {
			$wpdb->get_var(
				$wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'wac_cost_guard_lock' )
			);
		}
	}
}
