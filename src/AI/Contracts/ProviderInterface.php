<?php
/**
 * AI provider contract.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI\Contracts;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

interface ProviderInterface {
	public function getId(): string;

	public function getLabel(): string;

	/**
	 * @return array<string, string>
	 */
	public function getModels(): array;

	public function getDefaultModel(): string;

	/**
	 * @param array<string, mixed> $request
	 * @return array{content: string, prompt_tokens: int, completion_tokens: int, model: string, raw: array<string, mixed>}|WP_Error
	 */
	public function complete( array $request ): array|WP_Error;

	public function testConnection(): true|WP_Error;
}
