<?php
/**
 * OpenAI-compatible router provider (OpenRouter, Together, Groq, Ollama, custom).
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI\Providers;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\RouterPresets;
use WP_Error;

final class RouterProvider extends OpenAICompatibleProvider {
	public function getId(): string {
		return 'router';
	}

	public function getLabel(): string {
		return __( 'OpenAI-compatible router', 'woo-ai-copilot' );
	}

	/**
	 * @return array<int, string>
	 */
	protected function modelIds(): array {
		$model = $this->settings->model( $this->getId() );

		return '' !== $model ? array( $model ) : array();
	}

	public function getDefaultModel(): string {
		return $this->settings->model( $this->getId() );
	}

	protected function endpoint(): string|WP_Error {
		$base_url = $this->settings->routerBaseUrl();

		if ( '' === $base_url ) {
			return new WP_Error(
				'wac_router_base_url_missing',
				__( 'Configure a valid HTTP(S) base URL for the OpenAI-compatible router in AI Copilot → Settings.', 'woo-ai-copilot' ),
				array( 'status' => 400 )
			);
		}

		return $base_url . '/chat/completions';
	}

	protected function requiresApiKey(): bool {
		$preset = RouterPresets::get( (string) $this->settings->get( 'router.preset', RouterPresets::CUSTOM ) );

		return ! empty( $preset['key_required'] );
	}

	/**
	 * Local and custom routers may not use an API key.
	 *
	 * @return array<string, string>
	 */
	protected function requestHeaders(): array {
		$headers = array();
		$key     = $this->apiKey();

		if ( '' !== $key ) {
			$headers['Authorization'] = 'Bearer ' . $key;
		}

		if ( 'openrouter' === (string) $this->settings->get( 'router.preset', 'custom' ) ) {
			if ( function_exists( 'home_url' ) ) {
				$headers['HTTP-Referer'] = home_url( '/' );
			}
			if ( function_exists( 'get_bloginfo' ) ) {
				$headers['X-Title'] = (string) get_bloginfo( 'name' );
			}
		}

		return $headers;
	}

	/**
	 * Router endpoints vary in structured-output support. JSON is requested via
	 * the system prompt and enforced by the local response validator instead.
	 */
	protected function supportsJsonResponseFormat(): bool {
		return false;
	}
}
