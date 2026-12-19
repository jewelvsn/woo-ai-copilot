<?php
/**
 * Shared OpenAI-compatible chat completions provider.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI\Providers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

abstract class OpenAICompatibleProvider extends AbstractProvider {
	/**
	 * Full chat completions endpoint.
	 *
	 * @return string|WP_Error
	 */
	abstract protected function endpoint(): string|WP_Error;

	/**
	 * Headers sent with the request. Authorization is added by the concrete provider.
	 *
	 * @return array<string, string>
	 */
	protected function requestHeaders(): array {
		return array( 'Authorization' => 'Bearer ' . $this->apiKey() );
	}

	/**
	 * Whether the endpoint supports OpenAI's response_format=json_object.
	 */
	protected function supportsJsonResponseFormat(): bool {
		return true;
	}

	/**
	 * Whether temperature is safe to send for this model.
	 */
	protected function supportsTemperature( string $model ): bool {
		return true;
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array{content: string, prompt_tokens: int, completion_tokens: int, model: string, provider: string, cost_usd: null, cost_source: string, raw: array<string, mixed>}|WP_Error
	 */
	public function complete( array $request ): array|WP_Error {
		$model = (string) ( $request['model'] ?? $this->getDefaultModel() );
		if ( '' === $model ) {
			return new WP_Error(
				'wac_no_model',
				__( 'No AI model is configured. Set one in AI Copilot → Settings.', 'woo-ai-copilot' ),
				array( 'status' => 400 )
			);
		}

		$endpoint = $this->endpoint();
		if ( is_wp_error( $endpoint ) ) {
			return $endpoint;
		}

		$schema = isset( $request['schema'] ) && is_array( $request['schema'] );
		$system = (string) ( $request['system'] ?? '' );

		if ( $schema && ! $this->supportsJsonResponseFormat() ) {
			$system .= "\nRespond with a single valid JSON object only.";
		}

		$payload = array(
			'model'      => $model,
			'messages'   => array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => (string) ( $request['prompt'] ?? '' ),
				),
			),
			'max_tokens' => $this->clampMaxTokens( (int) ( $request['max_tokens'] ?? 1200 ) ),
		);

		if ( $this->supportsTemperature( $model ) ) {
			$payload['temperature'] = $this->clampTemperature( (float) ( $request['temperature'] ?? 0.2 ) );
		}

		if ( $schema && $this->supportsJsonResponseFormat() ) {
			$payload['response_format'] = array( 'type' => 'json_object' );
		}

		$decoded = $this->postJson(
			$endpoint,
			$payload,
			$this->requestHeaders(),
			(int) ( $request['timeout'] ?? 45 )
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$content = $decoded['choices'][0]['message']['content'] ?? null;
		if ( is_array( $content ) ) {
			$text = '';
			foreach ( $content as $part ) {
				if ( is_array( $part ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
					$text .= $part['text'];
				}
			}
			$content = $text;
		}

		if ( ! is_string( $content ) || '' === trim( $content ) ) {
			return new WP_Error(
				'wac_empty_ai_response',
				sprintf(
					/* translators: %s: provider label */
					__( '%s returned an empty response.', 'woo-ai-copilot' ),
					$this->getLabel()
				),
				array( 'status' => 502 )
			);
		}

		$usage = isset( $decoded['usage'] ) && is_array( $decoded['usage'] ) ? $decoded['usage'] : array();

		return array(
			'content'           => $content,
			'prompt_tokens'     => max( 0, (int) ( $usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0 ) ),
			'completion_tokens' => max( 0, (int) ( $usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0 ) ),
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

		$decoded = json_decode( trim( (string) preg_replace( '/^```(?:json)?|```$/mi', '', $result['content'] ) ), true );
		if ( ! is_array( $decoded ) || true !== ( $decoded['ok'] ?? null ) ) {
			return new WP_Error(
				'wac_connection_test_failed',
				sprintf(
					/* translators: %s: provider label */
					__( '%s responded, but the test response was not valid.', 'woo-ai-copilot' ),
					$this->getLabel()
				)
			);
		}

		return true;
	}
}
