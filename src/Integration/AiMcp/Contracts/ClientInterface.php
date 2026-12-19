<?php
/**
 * AI MCP client contract. Both plugins target this versioned interface.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Integration\AiMcp\Contracts;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

interface ClientInterface {
	/**
	 * Version reported by the AI MCP client.
	 */
	public function getVersion(): string;

	/**
	 * Whether AI MCP has a usable provider configuration.
	 */
	public function isConfigured(): bool;

	/**
	 * Perform a completion.
	 *
	 * Request keys:
	 * - system (string)
	 * - prompt (string)
	 * - model (string|null)
	 * - max_tokens (int)
	 * - temperature (float)
	 * - json (bool)
	 * - action_type (string)
	 *
	 * Response keys:
	 * - content (string)
	 * - provider (string|null)
	 * - model (string|null)
	 * - usage (array{prompt_tokens?: int, completion_tokens?: int, cost_usd?: float|null})
	 *
	 * @param array<string, mixed> $request Request.
	 * @return array<string, mixed>|WP_Error
	 */
	public function complete( array $request ): array|WP_Error;
}
