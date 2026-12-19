<?php
/**
 * Coordinates optional AI MCP integration.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\Integration\AiMcp;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\Contracts\ProviderInterface;
use WooAICopilot\Core\RedactingLogger;
use WooAICopilot\Core\Settings;

final class IntegrationManager {
	private Settings $settings;

	private Compatibility $compatibility;

	private UsageNormalizer $normalizer;

	private RedactingLogger $logger;

	private bool $gateway_resolved = false;

	private ?ProviderInterface $gateway = null;

	public function __construct(
		Settings $settings,
		Compatibility $compatibility,
		UsageNormalizer $normalizer,
		RedactingLogger $logger
	) {
		$this->settings      = $settings;
		$this->compatibility = $compatibility;
		$this->normalizer    = $normalizer;
		$this->logger        = $logger;
	}

	public function isAvailable(): bool {
		return $this->compatibility->detect();
	}

	/**
	 * AI MCP routing is used only when the merchant opted in and the contract is proven.
	 */
	public function isEnabled(): bool {
		if ( ! (bool) $this->settings->get( 'use_aivmcp_key', false ) ) {
			return false;
		}

		return $this->compatibility->isCompatible();
	}

	public function gateway(): ?ProviderInterface {
		if ( $this->gateway_resolved ) {
			return $this->gateway;
		}

		$this->gateway_resolved = true;

		if ( ! $this->compatibility->isCompatible() ) {
			return null;
		}

		try {
			$client = aivmcp_get_ai_client();
		} catch ( \Throwable $exception ) {
			$this->logger->error(
				'AI MCP client could not be created.',
				array( 'error' => $exception->getMessage() )
			);
			return null;
		}

		if ( is_wp_error( $client ) || ! is_object( $client ) ) {
			return null;
		}

		$adapter = $client instanceof Contracts\ClientInterface
			? $client
			: new FunctionClientAdapter( $client );

		$this->gateway = new AiMcpGateway( $adapter, $this->normalizer, $this->settings );

		return $this->gateway;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function getCompatibilityStatus(): array {
		if ( ! $this->isAvailable() ) {
			return array(
				'status'           => 'missing',
				'contract_version' => $this->compatibility->contractVersion(),
				'detail'           => __( 'AI MCP is not active.', 'woo-ai-copilot' ),
			);
		}

		$cached = $this->compatibility->getCachedStatus();
		if ( array() === $cached ) {
			return $this->compatibility->refresh();
		}

		return $cached;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function refreshCompatibility(): array {
		$this->gateway_resolved = false;
		$this->gateway          = null;
		return $this->compatibility->refresh();
	}

	public function isSharedKeyEnabled(): bool {
		return $this->isEnabled();
	}
}
