<?php
/**
 * Normalizes AI MCP usage into the local response shape.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Integration\AiMcp;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class UsageNormalizer {
	/**
	 * @param array<string, mixed> $raw Raw AI MCP response.
	 * @return array{content: string, provider: string, model: string, prompt_tokens: int, completion_tokens: int, cost_usd: float|null, cost_source: string}|WP_Error
	 */
	public function normalize( array $raw, string $fallback_model = '' ): array|WP_Error {
		$content = $raw['content'] ?? $raw['text'] ?? $raw['message'] ?? null;

		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			return new WP_Error(
				'wac_aivmcp_empty_content',
				__( 'AI MCP returned an empty completion.', 'woo-ai-copilot' )
			);
		}

		$usage = isset( $raw['usage'] ) && is_array( $raw['usage'] ) ? $raw['usage'] : array();

		$prompt_tokens = (int) ( $usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0 );
		$completion_tokens = (int) ( $usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0 );

		$cost = $usage['cost_usd'] ?? $usage['cost'] ?? $raw['cost_usd'] ?? null;
		$cost_usd = is_numeric( $cost ) ? (float) $cost : null;

		$provider = isset( $raw['provider'] ) && is_string( $raw['provider'] ) ? sanitize_key( $raw['provider'] ) : 'aivmcp';
		$model    = isset( $raw['model'] ) && is_string( $raw['model'] ) && '' !== $raw['model'] ? $raw['model'] : $fallback_model;

		return array(
			'content'           => $content,
			'provider'          => $provider,
			'model'             => $model,
			'prompt_tokens'     => max( 0, $prompt_tokens ),
			'completion_tokens' => max( 0, $completion_tokens ),
			'cost_usd'          => $cost_usd,
			'cost_source'       => null !== $cost_usd ? 'provider_reported' : 'estimated_from_mcp',
		);
	}
}
