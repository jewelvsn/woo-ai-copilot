<?php
/**
 * Model pricing catalog. Unknown models are rejected by CostGuard, except
 * unpriced router calls which are explicitly permitted with unknown cost.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\Settings;
use WP_Error;

final class ModelPricing {
	private ?Settings $settings;

	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings;
	}

	/**
	 * USD per 1M tokens. Filterable for merchant-specific contracts.
	 *
	 * @return array<string, array<string, array{input: float, output: float}>>
	 */
	public function getCatalog(): array {
		$catalog = array(
			'openai'    => array(
				'gpt-4.1-mini' => array( 'input' => 0.40, 'output' => 1.60 ),
				'gpt-4.1'      => array( 'input' => 2.00, 'output' => 8.00 ),
				'gpt-4o-mini'  => array( 'input' => 0.15, 'output' => 0.60 ),
				'o4-mini'      => array( 'input' => 1.10, 'output' => 4.40 ),
			),
			'gemini'    => array(
				'gemini-2.5-flash' => array( 'input' => 0.30, 'output' => 2.50 ),
				'gemini-2.5-pro'   => array( 'input' => 1.25, 'output' => 10.00 ),
			),
			'anthropic' => array(
				'claude-sonnet-4-5' => array( 'input' => 3.00, 'output' => 15.00 ),
				'claude-haiku-4-5'  => array( 'input' => 1.00, 'output' => 5.00 ),
				'claude-opus-4-1'   => array( 'input' => 15.00, 'output' => 75.00 ),
			),
		);

		return apply_filters( 'wac_model_pricing', $catalog );
	}

	/**
	 * @return array{input: float, output: float}|WP_Error
	 */
	public function getPricing( string $provider, string $model ): array|WP_Error {
		$catalog = $this->getCatalog();
		$price   = $catalog[ $provider ][ $model ] ?? null;

		if ( ! is_array( $price ) && 'router' === $provider ) {
			$price = $this->routerPricing();
		}

		if ( ! is_array( $price ) ) {
			return new WP_Error(
				'wac_unknown_model_pricing',
				sprintf(
					/* translators: 1: provider, 2: model */
					__( 'No pricing is configured for %1$s / %2$s. Add it with the wac_model_pricing filter before using this model.', 'woo-ai-copilot' ),
					$provider,
					$model
				)
			);
		}

		return array(
			'input'  => (float) $price['input'],
			'output' => (float) $price['output'],
		);
	}

	public function estimateCost( string $provider, string $model, int $prompt_tokens, int $max_output_tokens ): float|WP_Error {
		$pricing = $this->getPricing( $provider, $model );
		if ( is_wp_error( $pricing ) ) {
			return $pricing;
		}

		return ( $prompt_tokens / 1_000_000 ) * $pricing['input']
			+ ( $max_output_tokens / 1_000_000 ) * $pricing['output'];
	}

	public function actualCost( string $provider, string $model, int $prompt_tokens, int $completion_tokens ): float|WP_Error {
		$pricing = $this->getPricing( $provider, $model );
		if ( is_wp_error( $pricing ) ) {
			return $pricing;
		}

		return ( $prompt_tokens / 1_000_000 ) * $pricing['input']
			+ ( $completion_tokens / 1_000_000 ) * $pricing['output'];
	}

	/**
	 * Optional user-entered router pricing. Zero/zero means "unknown".
	 *
	 * @return array{input: float, output: float}|null
	 */
	private function routerPricing(): ?array {
		if ( null === $this->settings ) {
			return null;
		}

		$pricing = (array) $this->settings->get( 'router.pricing', array() );
		$input   = max( 0.0, (float) ( $pricing['input'] ?? 0.0 ) );
		$output  = max( 0.0, (float) ( $pricing['output'] ?? 0.0 ) );

		if ( $input <= 0.0 && $output <= 0.0 ) {
			return null;
		}

		return array(
			'input'  => $input,
			'output' => $output,
		);
	}
}
