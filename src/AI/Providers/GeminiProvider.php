<?php
/**
 * Google Gemini provider adapter.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI\Providers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

final class GeminiProvider extends AbstractProvider {
	private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';

	public function getId(): string {
		return 'gemini';
	}

	public function getLabel(): string {
		return 'Google Gemini';
	}

	protected function modelIds(): array {
		return array( 'gemini-2.5-flash', 'gemini-2.5-pro' );
	}

	public function getDefaultModel(): string {
		return 'gemini-2.5-flash';
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array{content: string, prompt_tokens: int, completion_tokens: int, model: string, provider: string, cost_usd: null, cost_source: string, raw: array<string, mixed>}|WP_Error
	 */
	public function complete( array $request ): array|WP_Error {
		$model  = (string) ( $request['model'] ?? $this->getDefaultModel() );
		$schema = isset( $request['schema'] ) && is_array( $request['schema'] );

		$generation_config = array(
			'temperature'     => $this->clampTemperature( (float) ( $request['temperature'] ?? 0.2 ) ),
			'maxOutputTokens' => $this->clampMaxTokens( (int) ( $request['max_tokens'] ?? 1200 ) ),
		);

		if ( $schema ) {
			$generation_config['responseMimeType'] = 'application/json';
		}

		$payload = array(
			'contents'          => array(
				array(
					'role'  => 'user',
					'parts' => array(
						array( 'text' => (string) ( $request['prompt'] ?? '' ) ),
					),
				),
			),
			'systemInstruction' => array(
				'parts' => array(
					array( 'text' => (string) ( $request['system'] ?? '' ) ),
				),
			),
			'generationConfig'  => $generation_config,
		);

		$decoded = $this->postJson(
			self::ENDPOINT . rawurlencode( $model ) . ':generateContent',
			$payload,
			array( 'x-goog-api-key' => $this->apiKey() ),
			(int) ( $request['timeout'] ?? 45 )
		);

		if ( is_wp_error( $decoded ) ) {
			return $decoded;
		}

		$parts   = $decoded['candidates'][0]['content']['parts'] ?? array();
		$content = '';
		if ( is_array( $parts ) ) {
			foreach ( $parts as $part ) {
				if ( is_array( $part ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
					$content .= $part['text'];
				}
			}
		}

		if ( '' === trim( $content ) ) {
			return new WP_Error( 'wac_empty_ai_response', __( 'Gemini returned an empty response.', 'woo-ai-copilot' ), array( 'status' => 502 ) );
		}

		return array(
			'content'           => $content,
			'prompt_tokens'     => max( 0, (int) ( $decoded['usageMetadata']['promptTokenCount'] ?? 0 ) ),
			'completion_tokens' => max( 0, (int) ( $decoded['usageMetadata']['candidatesTokenCount'] ?? 0 ) ),
			'model'             => (string) ( $decoded['modelVersion'] ?? $model ),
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
			return new WP_Error( 'wac_connection_test_failed', __( 'Gemini responded, but the test response was not valid.', 'woo-ai-copilot' ) );
		}

		return true;
	}
}
