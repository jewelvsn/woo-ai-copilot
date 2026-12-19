<?php
/**
 * Daily briefing with local metrics and optional AI narrative.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Analytics;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\AIService;
use WooAICopilot\AI\PromptTemplates;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;

final class DailyBriefing {
	private const TRANSIENT = 'wac_daily_briefing';

	private MetricsCollector $metrics;

	private AIService $ai;

	private PromptTemplates $templates;

	private Settings $settings;

	private RedactingLogger $logger;

	public function __construct(
		MetricsCollector $metrics,
		AIService $ai,
		PromptTemplates $templates,
		Settings $settings,
		RedactingLogger $logger
	) {
		$this->metrics   = $metrics;
		$this->ai        = $ai;
		$this->templates = $templates;
		$this->settings  = $settings;
		$this->logger    = $logger;
	}

	/**
	 * Always returns local metrics; AI narrative is optional.
	 *
	 * @return array<string, mixed>
	 */
	public function get( bool $force = false ): array {
		$today = gmdate( 'Y-m-d' );

		if ( ! $force ) {
			$cached = get_transient( self::TRANSIENT );
			if ( is_array( $cached ) && ( $cached['date'] ?? '' ) === $today ) {
				return $cached;
			}
		}

		$metrics = $this->metrics->collect();

		/**
		 * Filter the aggregate metrics sent to the briefing prompt.
		 *
		 * @param array<string, mixed> $metrics Metrics.
		 */
		$metrics = (array) apply_filters( 'wac_daily_briefing_metrics', $metrics );

		$result = array(
			'date'         => $today,
			'generated_at' => gmdate( 'c' ),
			'metrics'      => $metrics,
			'ai'           => null,
			'ai_error'     => null,
			'usage'        => null,
			'provider'     => null,
			'model'        => null,
		);

		if ( ! $this->settings->providerConfigured() && ! $this->settings->get( 'use_aivmcp_key', false ) ) {
			$result['ai_error'] = array(
				'code'    => 'wac_ai_not_configured',
				'message' => __( 'Add an AI provider key in Settings to generate the AI briefing. Local metrics are shown below.', 'woo-ai-copilot' ),
			);
		} else {
			$response = $this->ai->complete(
				$this->templates->dailyBriefing( $metrics, $this->settings->brandVoiceText() ),
				'daily_briefing'
			);

			if ( is_wp_error( $response ) ) {
				$result['ai_error'] = array(
					'code'    => $response->get_error_code(),
					'message' => $response->get_error_message(),
				);
				$this->logger->warning( 'Daily briefing AI generation failed.', array( 'code' => $response->get_error_code() ) );
			} else {
				$result['ai']       = $response['data'];
				$result['usage']    = $response['usage'];
				$result['provider'] = $response['provider'];
				$result['model']    = $response['model'];
			}
		}

		do_action( 'wac_daily_briefing_generated', $result, $metrics );

		$hours = max( 1, min( 24, (int) $this->settings->get( 'briefing_cache_hours', 6 ) ) );
		$ttl   = null === $result['ai'] ? 5 * MINUTE_IN_SECONDS : $hours * HOUR_IN_SECONDS;

		set_transient( self::TRANSIENT, $result, $ttl );

		return $result;
	}

	public function invalidate(): void {
		delete_transient( self::TRANSIENT );
	}
}
