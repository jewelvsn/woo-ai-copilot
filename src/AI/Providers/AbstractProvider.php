<?php
/**
 * Shared HTTP provider base.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI\Providers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\Contracts\ProviderInterface;
use WooAICopilot\Core\PrivacyScrubber;
use WooAICopilot\Core\Settings;
use WP_Error;

abstract class AbstractProvider implements ProviderInterface {
	protected Settings $settings;

	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	protected function apiKey(): string {
		return $this->settings->getApiKey( $this->getId() );
	}

	/**
	 * Whether this provider requires an API key before making HTTP requests.
	 * Local OpenAI-compatible endpoints (for example Ollama) may not need one.
	 */
	protected function requiresApiKey(): bool {
		return true;
	}

	/**
	 * @param array<string, mixed> $body
	 * @param array<string, string> $headers
	 * @return array<string, mixed>|WP_Error
	 */
	protected function postJson( string $url, array $body, array $headers, int $timeout = 45 ): array|WP_Error {
		$key = $this->apiKey();
		if ( $this->requiresApiKey() && '' === $key ) {
			return new WP_Error(
				'wac_missing_api_key',
				sprintf(
					/* translators: %s: provider label */
					__( 'No API key is configured for %s.', 'woo-ai-copilot' ),
					$this->getLabel()
				),
				array( 'status' => 400 )
			);
		}

		$args = array(
			'timeout'     => max( 5, min( 120, $timeout ) ),
			'redirection' => 0,
			'headers'     => array_merge(
				array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
					'User-Agent'   => 'WooCommerce-AI-Store-Copilot/' . ( defined( 'WAC_VERSION' ) ? WAC_VERSION : '1.0.0' ),
				),
				$headers
			),
			'body'        => wp_json_encode( $body ),
			'data_format' => 'body',
		);

		$response = wp_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'wac_http_error',
				sprintf(
					/* translators: %s: transport error message */
					__( 'The AI provider could not be reached: %s', 'woo-ai-copilot' ),
					PrivacyScrubber::limit( $response->get_error_message(), 200 )
				),
				array( 'status' => 502 )
			);
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = (string) wp_remote_retrieve_body( $response );
		$decoded  = json_decode( $raw_body, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = $this->extractErrorMessage( is_array( $decoded ) ? $decoded : array() );
			if ( '' === $message ) {
				$message = sprintf(
					/* translators: %d: HTTP status code */
					__( 'The AI provider returned HTTP %d.', 'woo-ai-copilot' ),
					$code
				);
			}

			return new WP_Error(
				'wac_provider_error',
				PrivacyScrubber::limit( $message, 300 ),
				array( 'status' => $code >= 500 || 429 === $code ? 503 : 400 )
			);
		}

		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'wac_invalid_provider_response',
				__( 'The AI provider returned a malformed response.', 'woo-ai-copilot' ),
				array( 'status' => 502 )
			);
		}

		return $decoded;
	}

	/**
	 * @param array<string, mixed> $decoded
	 */
	protected function extractErrorMessage( array $decoded ): string {
		if ( isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
			return $decoded['error']['message'];
		}

		if ( isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
			return $decoded['error'];
		}

		if ( isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
			return $decoded['message'];
		}

		return '';
	}

	/**
	 * @return array<string, string>
	 */
	public function getModels(): array {
		$models = array();
		foreach ( $this->modelIds() as $model ) {
			$models[ $model ] = $model;
		}
		return $models;
	}

	/**
	 * @return array<int, string>
	 */
	abstract protected function modelIds(): array;

	protected function clampMaxTokens( int $value ): int {
		return max( 32, min( 4096, $value ) );
	}

	protected function clampTemperature( float $value ): float {
		return max( 0.0, min( 1.0, $value ) );
	}
}
