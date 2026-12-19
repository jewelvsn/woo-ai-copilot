<?php
/**
 * Anthropic Claude provider adapter.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI\Providers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class AnthropicProvider extends AbstractProvider {
	private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	public function getId(): string {
		return 'anthropic';
	}

	public function getLabel(): string {
		return 'Anthropic Claude';
	}

	protected function modelIds(): array {
		return array( 'claude-sonnet-4-5', 'claude-haiku-4-5', 'claude-opus-4-1' );
	}

	public function getDefaultModel(): string {
		return 'claude-sonnet-4-5';
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array{content: string, prompt_tokens: int, completion_tokens: int, model: string, provider: string, cost_usd: null, cost_source: string, raw: array<string, mixed>}|WP_Error
	 */
	public function complete( array $request ): array|WP_Error {
		$model  = (string) ( $request['model'] ?? $this->getDefaultModel() );
		$schema = isset( $request['schema'] ) && is_array( $request['schema'] );

		$system = (string) ( $request['system'] ?? '' );
		if ( $schema ) {
			$system .= "\nRespond with a single valid JSON object only.";
		}

		$payload = array(
			'model'       => $model,
			'max_tokens'  => $this->clampMaxTokens( (int) ( $request['max_tokens'] ?? 1200 ) ),
			'temperature' => $this->clampTemperature( (float) ( $request['temperature'] ?? 0.2 ) ),
			'system'      => $system,
			'messages'    => array(
				array(
					'role'    => 'user',
					'content' => (string) ( $request['prompt'] ?? '' ),
				),
			),
		);

		$decoded = $this->postJson(
			self::ENDPOINT,
			$payload,
			array(
				'x-api-key'         => $this->apiKey(),
				'anthropic-version' => '2023-06-01',
			),
			(int) ( $request['timeout'] ?? 45 )
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$content = '';
		$blocks  = $decoded['content'] ?? array();
		if ( is_array( $blocks ) ) {
			foreach ( $blocks as $block ) {
				if ( is_array( $block ) && 'text' === ( $block['type'] ?? '' ) && isset( $block['text'] ) && is_string( $block['text'] ) ) {
					$content .= $block['text'];
				}
			}
		}

		if ( '' === trim( $content ) ) {
			return new WP_Error( 'wac_empty_ai_response', __( 'Claude returned an empty response.', 'woo-ai-copilot' ), array( 'status' => 502 ) );
		}

		return array(
			'content'           => $content,
			'prompt_tokens'     => max( 0, (int) ( $decoded['usage']['input_tokens'] ?? 0 ) ),
			'completion_tokens' => max( 0, (int) ( $decoded['usage']['output_tokens'] ?? 0 ) ),
			'model'             => (string) ( $decoded['model'] ?? $model ),
			'provider'          => $this->getId(),
			'cost_usd'          => null,
			'cost_source'       => 'estimated',
			'raw'               => $decoded,
		);
	}

	public function testConnection(): true|WP_Error {
		$result = $this->complete(
			array(
				'model'      => $this->settings->model( $this->getId() ) ?: $this->getDefaultModel(),
				'system'     => 'Return only valid JSON.',
				'prompt'     => 'Return {"ok":true}.',
				'schema'     => array(
					'type'                 => 'object',
					'required'             => array( 'ok' ),
					'additionalProperties' => false,
					'properties'           => array( 'ok' => array( 'type' => 'boolean' ) ),
				),
				'max_tokens' => 32,
				'timeout'    => 20,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$decoded = json_decode( trim( preg_replace( '/^```(?:json)?|```$/mi', '', $result['content'] ) ), true );
		if ( ! is_array( $decoded ) || true !== ( $decoded['ok'] ?? null ) ) {
			return new WP_Error( 'wac_connection_test_failed', __( 'Claude responded, but the test response was not valid.', 'woo-ai-copilot' ) );
		}

		return true;
	}
}
