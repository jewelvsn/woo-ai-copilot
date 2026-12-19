<?php
/**
 * AI MCP shared gateway, exposed as a local provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Integration\AiMcp;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\Contracts\ProviderInterface;
use WooAICopilot\Core\Settings;
use WooAICopilot\Integration\AiMcp\Contracts\ClientInterface;
use WP_Error;

final class AiMcpGateway implements ProviderInterface {
	private ClientInterface $client;

	private UsageNormalizer $normalizer;

	private Settings $settings;

	public function __construct( ClientInterface $client, UsageNormalizer $normalizer, Settings $settings ) {
		$this->client     = $client;
		$this->normalizer = $normalizer;
		$this->settings   = $settings;
	}

	public function getId(): string {
		return 'aivmcp';
	}

	public function getLabel(): string {
		return 'AI MCP (shared gateway)';
	}

	/**
	 * @return array<string, string>
	 */
	public function getModels(): array {
		$model = $this->settings->model();
		return array( $model => $model );
	}

	public function getDefaultModel(): string {
		return $this->settings->model();
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array{content: string, prompt_tokens: int, completion_tokens: int, model: string, provider: string, cost_usd: float|null, cost_source: string, raw: array<string, mixed>}|WP_Error
	 */
	public function complete( array $request ): array|WP_Error {
		if ( ! $this->client->isConfigured() ) {
			return new WP_Error(
				'wac_aivmcp_unconfigured',
				__( 'AI MCP is active but has no AI provider configured. Configure it in AI MCP settings or switch to standalone BYOK.', 'woo-ai-copilot' ),
				array( 'status' => 400 )
			);
		}

		$client_request = array(
			'system'      => (string) ( $request['system'] ?? '' ),
			'prompt'      => (string) ( $request['prompt'] ?? '' ),
			'model'       => (string) ( $request['model'] ?? $this->getDefaultModel() ),
			'max_tokens'  => (int) ( $request['max_tokens'] ?? 1200 ),
			'temperature' => (float) ( $request['temperature'] ?? 0.2 ),
			'json'        => isset( $request['schema'] ) && is_array( $request['schema'] ),
			'action_type' => (string) ( $request['action_type'] ?? 'general' ),
		);

		$raw = $this->client->complete( $client_request );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		$normalized = $this->normalizer->normalize( $raw, $client_request['model'] );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}

		return array(
			'content'           => $normalized['content'],
			'prompt_tokens'     => $normalized['prompt_tokens'],
			'completion_tokens' => $normalized['completion_tokens'],
			'model'             => $normalized['model'],
			'provider'          => $normalized['provider'],
			'cost_usd'          => $normalized['cost_usd'],
			'cost_source'       => $normalized['cost_source'],
			'raw'               => $raw,
		);
	}

	public function testConnection(): true|WP_Error {
		if ( ! $this->client->isConfigured() ) {
			return new WP_Error(
				'wac_aivmcp_unconfigured',
				__( 'AI MCP is active but has no AI provider configured.', 'woo-ai-copilot' ),
				array( 'status' => 400 )
			);
		}

		$result = $this->complete(
			array(
				'model'       => $this->getDefaultModel(),
				'system'      => 'Return only valid JSON.',
				'prompt'      => 'Return {"ok":true}.',
				'schema'      => array(
					'type'                 => 'object',
					'required'             => array( 'ok' ),
					'additionalProperties' => false,
					'properties'           => array( 'ok' => array( 'type' => 'boolean' ) ),
				),
				'max_tokens'  => 32,
				'temperature' => 0.0,
				'action_type' => 'connection_test',
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$decoded = json_decode( trim( preg_replace( '/^```(?:json)?|```$/mi', '', $result['content'] ) ), true );
		if ( ! is_array( $decoded ) || true !== ( $decoded['ok'] ?? null ) ) {
			return new WP_Error( 'wac_connection_test_failed', __( 'AI MCP responded, but the test response was not valid.', 'woo-ai-copilot' ) );
		}

		return true;
	}
}
