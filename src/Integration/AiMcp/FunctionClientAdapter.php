<?php
/**
 * Adapts aivmcp_get_ai_client() to the local contract.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Integration\AiMcp;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\Core\PrivacyScrubber;
use WooAICopilot\Integration\AiMcp\Contracts\ClientInterface;
use WP_Error;

final class FunctionClientAdapter implements ClientInterface {
	private object $client;

	public function __construct( object $client ) {
		$this->client = $client;
	}

	public function getVersion(): string {
		if ( method_exists( $this->client, 'get_version' ) ) {
			return (string) $this->client->get_version();
		}

		if ( method_exists( $this->client, 'getVersion' ) ) {
			return (string) $this->client->getVersion();
		}

		return defined( 'AIVMCP_VERSION' ) ? (string) AIVMCP_VERSION : '';
	}

	public function isConfigured(): bool {
		if ( method_exists( $this->client, 'is_configured' ) ) {
			return (bool) $this->client->is_configured();
		}

		if ( method_exists( $this->client, 'isConfigured' ) ) {
			return (bool) $this->client->isConfigured();
		}

		return true;
	}

	public function complete( array $request ): array|WP_Error {
		if ( ! method_exists( $this->client, 'complete' ) ) {
			return new WP_Error(
				'wac_aivmcp_contract_missing',
				__( 'The AI MCP client does not implement complete().', 'woo-ai-copilot' )
			);
		}

		try {
			$result = $this->client->complete( $request );
		} catch ( \Throwable $exception ) {
			return new WP_Error(
				'wac_aivmcp_exception',
				sprintf(
					/* translators: %s: error message */
					__( 'AI MCP call failed: %s', 'woo-ai-copilot' ),
					PrivacyScrubber::limit( $exception->getMessage(), 200 )
				)
			);
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! is_array( $result ) ) {
			return new WP_Error(
				'wac_aivmcp_invalid_response',
				__( 'AI MCP returned an unexpected response type.', 'woo-ai-copilot' )
			);
		}

		return $result;
	}
}
