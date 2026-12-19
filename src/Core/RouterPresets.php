<?php
/**
 * Presets for OpenAI-compatible router endpoints.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Core;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RouterPresets {
	public const CUSTOM = 'custom';

	/**
	 * @return array<string, array{label: string, base_url: string, model_placeholder: string, key_required: bool}>
	 */
	public static function all(): array {
		return array(
			'openrouter' => array(
				'label'             => __( 'OpenRouter', 'woo-ai-copilot' ),
				'base_url'          => 'https://openrouter.ai/api/v1',
				'model_placeholder' => 'openai/gpt-4o-mini',
				'key_required'      => true,
			),
			'together'   => array(
				'label'             => __( 'Together AI', 'woo-ai-copilot' ),
				'base_url'          => 'https://api.together.xyz/v1',
				'model_placeholder' => 'meta-llama/Llama-3.3-70B-Instruct-Turbo',
				'key_required'      => true,
			),
			'groq'       => array(
				'label'             => __( 'Groq', 'woo-ai-copilot' ),
				'base_url'          => 'https://api.groq.com/openai/v1',
				'model_placeholder' => 'llama-3.3-70b-versatile',
				'key_required'      => true,
			),
			'mistral'    => array(
				'label'             => __( 'Mistral AI', 'woo-ai-copilot' ),
				'base_url'          => 'https://api.mistral.ai/v1',
				'model_placeholder' => 'mistral-large-latest',
				'key_required'      => true,
			),
			'ollama'     => array(
				'label'             => __( 'Ollama (local)', 'woo-ai-copilot' ),
				'base_url'          => 'http://localhost:11434/v1',
				'model_placeholder' => 'llama3.1',
				'key_required'      => false,
			),
			self::CUSTOM => array(
				'label'             => __( 'Custom endpoint', 'woo-ai-copilot' ),
				'base_url'          => '',
				'model_placeholder' => 'model-id',
				'key_required'      => false,
			),
		);
	}

	/**
	 * @return array<int, string>
	 */
	public static function ids(): array {
		return array_keys( self::all() );
	}

	public static function exists( string $preset ): bool {
		return array_key_exists( $preset, self::all() );
	}

	/**
	 * @return array{label: string, base_url: string, model_placeholder: string, key_required: bool}
	 */
	public static function get( string $preset ): array {
		$presets = self::all();

		return $presets[ $preset ] ?? $presets[ self::CUSTOM ];
	}

	/**
	 * Normalize and validate an OpenAI-compatible base URL.
	 *
	 * The returned URL always ends with the API root, never /chat/completions.
	 */
	public static function normalizeBaseUrl( string $url ): string {
		$url = trim( $url );

		if ( '' === $url || preg_match( '/\s/', $url ) ) {
			return '';
		}

		$url = (string) preg_replace( '~/chat/completions/?$~i', '', $url );
		$url = rtrim( $url, '/' );

		$parts = parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		if ( empty( $parts['host'] ) ) {
			return '';
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		if ( isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * Presets exposed to the admin app.
	 *
	 * @return array<string, array{label: string, base_url: string, model_placeholder: string, key_required: bool}>
	 */
	public static function publicList(): array {
		return self::all();
	}
}
