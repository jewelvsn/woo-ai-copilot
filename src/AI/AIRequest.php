<?php
/**
 * AI request value object.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AIRequest {
	/**
	 * @param array<string, mixed>|null $schema
	 * @param array<string, mixed>      $options
	 */
	public function __construct(
		public readonly string $system,
		public readonly string $prompt,
		public readonly ?array $schema = null,
		public readonly array $options = array()
	) {
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	public static function fromArray( array $payload ): self {
		return new self(
			(string) ( $payload['system'] ?? '' ),
			(string) ( $payload['prompt'] ?? $payload['user'] ?? '' ),
			isset( $payload['schema'] ) && is_array( $payload['schema'] ) ? $payload['schema'] : null,
			isset( $payload['options'] ) && is_array( $payload['options'] ) ? $payload['options'] : array()
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toProviderPayload( string $model ): array {
		return array(
			'model'       => $model,
			'system'      => $this->system,
			'prompt'      => $this->prompt,
			'schema'      => $this->schema,
			'max_tokens'  => (int) ( $this->options['max_tokens'] ?? 1200 ),
			'temperature' => (float) ( $this->options['temperature'] ?? 0.2 ),
			'timeout'     => (int) ( $this->options['timeout'] ?? 45 ),
		);
	}
}
