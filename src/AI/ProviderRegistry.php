<?php
/**
 * Provider registry.
 *
 * @package WooAICopilot
 */

declare(strict_types=1);

namespace WooAICopilot\AI;


if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WooAICopilot\AI\Contracts\ProviderInterface;

final class ProviderRegistry {
	/**
	 * @var array<string, ProviderInterface>
	 */
	private array $providers = array();

	public function register( ProviderInterface $provider ): void {
		$this->providers[ $provider->getId() ] = $provider;
	}

	public function get( string $id ): ?ProviderInterface {
		return $this->providers[ $id ] ?? null;
	}

	/**
	 * @return array<string, ProviderInterface>
	 */
	public function all(): array {
		return $this->providers;
	}

	/**
	 * @return array<string, string>
	 */
	public function labels(): array {
		$labels = array();
		foreach ( $this->providers as $id => $provider ) {
			$labels[ $id ] = $provider->getLabel();
		}
		return $labels;
	}
}
